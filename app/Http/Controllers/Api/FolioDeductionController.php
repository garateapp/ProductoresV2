<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FolioDeduction;
use App\Models\PackingLineMonitor;
use App\Models\PackingProcess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class FolioDeductionController extends Controller
{
    /**
     * Endpoint público para consumo desde Excel (Power Query).
     * GET /api/folios-rebajados
     */
    public function publicIndex(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'folio' => ['nullable', 'string', 'max:100'],
            'process_id' => ['nullable', 'integer'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $query = FolioDeduction::query()->orderByDesc('scanned_at');

        if (! empty($validated['folio'])) {
            $query->where('folio', 'like', '%'.$validated['folio'].'%');
        }
        if (! empty($validated['process_id'])) {
            $query->where('process_id', $validated['process_id']);
        }
        if (! empty($validated['desde'])) {
            $query->whereDate('scanned_at', '>=', $validated['desde']);
        }
        if (! empty($validated['hasta'])) {
            $query->whereDate('scanned_at', '<=', $validated['hasta']);
        }

        $rows = $query->get(['id', 'process_id', 'folio', 'user_id', 'quantity', 'scanned_at'])
            ->map(fn (FolioDeduction $fd) => [
                'id' => $fd->id,
                'folio' => $fd->folio,
                'cantidad' => (int) $fd->quantity,
                'fecha_escaneo' => $fd->scanned_at?->format('Y-m-d H:i:s'),
                'process_id' => $fd->process_id,
                'user_id' => $fd->user_id,
            ]);

        return response()->json($rows);
    }

    public function deduct(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'processNumber' => ['required', 'string'],
            'barcode' => ['required', 'string'],
            'turnoId' => ['nullable', 'integer'],
        ]);

        $processId = $validated['processNumber'];
        $folio = $validated['barcode'];
        $turnoId = $validated['turnoId'] ?? null;
        Log::debug("Received request to deduct folio {$folio} for process {$processId}");
        // Validación local opcional para reembalaje:
        // si el número coincide con un proceso de planificación local y este contiene lotes
        // de reembalaje, exigimos que el folio esté planificado en source_key.
        $localProcess = null;
        if (is_numeric($processId)) {
            $localProcess = PackingProcess::query()
                ->with(['lots:id,process_id,source_type,source_key,packing_line_id'])
                ->find((int) $processId);
        }

        if ($localProcess) {
            $plannedFolios = $localProcess->lots
                ->filter(fn ($l) => strtolower(trim((string) ($l->source_type ?? ''))) === 'reembalaje')
                ->pluck('source_key')
                ->map(fn ($v) => trim((string) $v))
                ->filter(fn ($v) => $v !== '')
                ->unique()
                ->values();

            if ($plannedFolios->isNotEmpty() && ! $plannedFolios->contains($folio)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Folio no planificado para este reembalaje',
                    'error' => [
                        'code' => 'FOLIO_NOT_PLANNED',
                        'details' => "El folio {$folio} no está planificado en el proceso {$processId}",
                    ],
                ], 400);
            }
        }


        //$packingProcessLot = PackingProcessLot::where('process_id', $processId)->first();

        $lote_recepcion=substr($folio, 0, 4); // Asumiendo que el número de lote está en los primeros 10 caracteres del código de barras

        // if (! $packingProcessLot) {
        //     return response()->json([
        //         'success' => false,
        //         'message' => 'Proceso no encontrado',
        //         'error' => [
        //             'code' => 'PROCESS_NOT_FOUND',
        //             'details' => "No existe el proceso {$processId}",
        //         ],
        //     ], 404);
        // }
         // Verificar que no se haya escaneado antes (duplicado)


         $produccion = DB::connection('sqlsrv')
            ->table('PKG_G_Produccion')
            ->where('numero_i', $processId)
            ->select('id', 'numero_i')
            ->first();
        $existing = FolioDeduction::where('process_id', $produccion->id)
            ->where('folio', $folio)
            ->first();

        if ($existing) {
            return response()->json([
                'success' => false,
                'message' => 'Folio ya fue escaneado para este proceso',
                'error' => [
                    'code' => 'DUPLICATE_SCAN',
                    'details' => "El folio {$folio} ya fue rebajado en el proceso {$processId} el {$existing->scanned_at->format('d/m/Y H:i')}",
                ],
            ], 409);
        }

        $foliosLote=DB::connection('sqlsrv')
        ->table('V_PKG_Recepcion_FG')
        ->select('folio')
        //->where('numero_g_Recepcion',$lote_recepcion)
        ->where('id_empresa','1')
        ->where('destruccion_tipo','')
        ->where('destruccion_id',0)
        ->get();


        if( !$foliosLote->contains('folio', strtoupper($folio)) ) {
            Log::warning("Folio {$folio} is not valid for process {$processId}");
            return response()->json([
                'success' => false,
                'message' => 'Folio no válido para este proceso',
                'error' => [
                    'code' => 'INVALID_FOLIO',
                    'details' => "El folio {$folio} no pertenece al proceso {$processId}",
                ],
            ], 400);
        }
        // Validar que el proceso exista en SQL Server


        if (! $produccion) {
            return response()->json([
                'success' => false,
                'message' => 'Proceso no encontrado',
                'error' => [
                    'code' => 'PROCESS_NOT_FOUND',
                    'details' => "No existe el proceso con numero_i {$processId}",
                ],
            ], 404);
        }

        // Validar que el folio exista en SQL Server
        $stockDet = DB::connection('sqlsrv')
            ->table('PKG_Stock_Det')
            ->where('folio', $folio)
            ->select('id', 'folio')
            ->first();

        if (! $stockDet) {
            return response()->json([
                'success' => false,
                'message' => 'Folio no encontrado',
                'error' => [
                    'code' => 'FOLIO_NOT_FOUND',
                    'details' => "No existe el folio {$folio} en stock",
                ],
            ], 404);
        }


        // Registrar la rebaja
        $deduction = FolioDeduction::create([
            'process_id' => $produccion->id,
            'folio' => $folio,
            'user_id' => $request->user()?->id,
            'quantity' => 1,
            'scanned_at' => now(),
        ]);
        $totalDeductions = FolioDeduction::where('process_id', $produccion->id)->count();

        // Vincular proceso SQL al monitor de línea al descontar el primer folio
        if ($totalDeductions === 1 && $localProcess) {
            $firstLot = $localProcess->lots->first();
            $packingLineId = $firstLot?->packing_line_id ?? null;

            if ($packingLineId !== null) {
                PackingLineMonitor::query()->updateOrCreate(
                    [
                        'packing_line_id' => (int) $packingLineId,
                        'fecha' => $localProcess->fecha ?? now()->toDateString(),
                        'shift_id' => $localProcess->shift_id,
                    ],
                    [
                        'sqlsrv_production_id' => (int) $produccion->id,
                        'sqlsrv_production_number' => (string) $produccion->numero_i,
                        'linked_by' => $request->user()?->id,
                        'linked_at' => now(),
                    ]
                );
            }
        }

        if ($turnoId === null) {
            Log::warning("No se envió turnoId para folio {$folio}. Se actualiza PKG_Stock_Det sin id_pro_p_turno_destruccion.");
        }

        $stockUpdateData = [
            'destruccion_tipo' => 'PRN',
            'destruccion_id' => $produccion->id,
        ];

        if ($turnoId !== null) {
            $stockUpdateData['id_pro_p_turnos_destruccion'] = $turnoId;
        }
        Log::debug("Updating stock det with id {$stockDet->id} to set destruccion_tipo=PRN, destruccion_id={$produccion->id}" . ($turnoId !== null ? " and id_pro_p_turnos_destruccion={$turnoId}" : ''));
             DB::connection('sqlsrv')
             ->table('PKG_Stock_Det')
             ->where('id', $stockDet->id)
             ->update($stockUpdateData);

        return response()->json([
            'success' => true,
            'message' => 'Folio rebajado exitosamente',
            'data' => [
                'processNumber' => $processId,
                'barcode' => $folio,
                'folioName' => $folio,
                'previousQuantity' => $totalDeductions,
                'deductedQuantity' => 1,
                'remainingQuantity' => $totalDeductions,
                'timestamp' => $deduction->scanned_at->toIso8601String(),
            ],
        ]);
    }
}
