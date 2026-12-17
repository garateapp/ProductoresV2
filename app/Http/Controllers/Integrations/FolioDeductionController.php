<?php

namespace App\Http\Controllers\Integrations;

use App\Http\Controllers\Controller;
use App\Models\FolioDeduction;
use Illuminate\Http\Request;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use Illuminate\Support\Facades\DB;

class FolioDeductionController extends Controller
{
    /**
     * Obtiene los IDs de PKG_G_Produccion (SQL Server) que cumplen los filtros
     * de especie, fecha y turno, devolviendo un mapa id => datos del proceso.
     */
    private function obtenerProduccionesFiltradas(array $filtros): array
    {
        $especie = $filtros['especie'] ?? '';
        $desde = $filtros['desde'] ?? '';
        $hasta = $filtros['hasta'] ?? '';
        $turno = $filtros['turno'] ?? '';

        $query = DB::connection('sqlsrv')
            ->table('PKG_G_Produccion as p')
            ->leftJoin('PRO_P_Especies as e', 'p.id_pro_p_especies_filtro', '=', 'e.id')
            ->leftJoin('PRO_P_Turnos as t', 'p.Id_Pro_p_Turnos_Principal', '=', 't.id')
            ->select(
                'p.id as produccion_id',
                'p.numero_i',
                'p.fecha',
                'e.nombre as especie',
                't.codigo as turno_codigo',
                't.nombre as turno_nombre',
            );

        if ($especie !== '') {
            $query->where('e.nombre', 'like', '%'.$especie.'%');
        }

        if ($desde !== '') {
            $query->whereDate('p.fecha', '>=', $desde);
        }

        if ($hasta !== '') {
            $query->whereDate('p.fecha', '<=', $hasta);
        }

        if ($turno !== '') {
            $query->where(function ($q) use ($turno) {
                $q->where('t.codigo', 'like', '%'.$turno.'%')
                  ->orWhere('t.nombre', 'like', '%'.$turno.'%');
            });
        }

        $rows = $query->get();

        $mapa = [];
        foreach ($rows as $r) {
            $mapa[(int) $r->produccion_id] = [
                'numero_i' => $r->numero_i,
                'fecha' => $r->fecha,
                'especie' => $r->especie,
                'turno_codigo' => $r->turno_codigo,
                'turno_nombre' => $r->turno_nombre,
            ];
        }

        return $mapa;
    }

    public function index(Request $request)
    {
        $validated = $request->validate([
            'especie' => ['nullable', 'string', 'max:100'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
            'turno' => ['nullable', 'string', 'max:100'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $mapaProducciones = $this->obtenerProduccionesFiltradas($validated);
        $idsProduccion = array_keys($mapaProducciones);

        $query = FolioDeduction::query();

        if (!empty($validated['q'])) {
            $query->where('folio', 'like', '%'.$validated['q'].'%');
        }

        if (!empty($idsProduccion)) {
            $query->whereIn('process_id', $idsProduccion);
        } else {
            $query->whereRaw('1 = 0');
        }

        $rows = $query->orderByDesc('scanned_at')->paginate(25)->withQueryString();

        // Enriquecer cada fila con datos de producción SQL Server
        $rows->getCollection()->transform(function ($fd) use ($mapaProducciones) {
            $produccion = $mapaProducciones[$fd->process_id] ?? null;
            $fd->numero_i = $produccion['numero_i'] ?? null;
            $fd->fecha_proceso = $produccion['fecha'] ? \Carbon\Carbon::parse($produccion['fecha'])->format('Y-m-d') : null;
            $fd->especie = $produccion['especie'] ?? null;
            $fd->turno_codigo = $produccion['turno_codigo'] ?? null;
            $fd->turno_nombre = $produccion['turno_nombre'] ?? null;
            return $fd;
        });

        $especies = DB::connection('sqlsrv')
            ->table('PRO_P_Especies')
            ->select('nombre')
            ->distinct()
            ->orderBy('nombre')
            ->pluck('nombre')
            ->filter()
            ->values()
            ->all();

        $turnos = DB::connection('sqlsrv')
            ->table('PRO_P_Turnos')
            ->select('codigo', 'nombre')
            ->orderBy('codigo')
            ->get();

        return Inertia::render('Integrations/FolioDeductions/Index', [
            'rows' => $rows,
            'filters' => $validated,
            'especies' => $especies,
            'turnos' => $turnos,
        ]);
    }

    public function exportExcel(Request $request)
    {
        $validated = $request->validate([
            'especie' => ['nullable', 'string', 'max:100'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
            'turno' => ['nullable', 'string', 'max:100'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $mapaProducciones = $this->obtenerProduccionesFiltradas($validated);
        $idsProduccion = array_keys($mapaProducciones);

        $query = FolioDeduction::query();

        if (!empty($validated['q'])) {
            $query->where('folio', 'like', '%'.$validated['q'].'%');
        }

        if (!empty($idsProduccion)) {
            $query->whereIn('process_id', $idsProduccion);
        } else {
            $query->whereRaw('1 = 0');
        }

        $rows = $query->orderByDesc('scanned_at')->get();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Folios Rebajados');

        $headers = [
            'FOLIO', 'CANTIDAD', 'FECHA_ESCANEO', 'ESPECIE', 'FECHA_PROCESO',
            'N_PROCESO', 'TURNO_CODIGO', 'TURNO_NOMBRE',
        ];
        $sheet->fromArray($headers, null, 'A1');

        $row = 2;
        foreach ($rows as $r) {
            $produccion = $mapaProducciones[$r->process_id] ?? null;
            $sheet->setCellValue("A{$row}", $r->folio);
            $sheet->setCellValue("B{$row}", (int) $r->quantity);
            $sheet->setCellValue("C{$row}", $r->scanned_at ? \Carbon\Carbon::parse($r->scanned_at)->format('d/m/Y H:i:s') : '');
            $sheet->setCellValue("D{$row}", $produccion['especie'] ?? '');
            $sheet->setCellValue("E{$row}", $produccion['fecha'] ? \Carbon\Carbon::parse($produccion['fecha'])->format('d/m/Y') : '');
            $sheet->setCellValue("F{$row}", $produccion['numero_i'] ?? '');
            $sheet->setCellValue("G{$row}", $produccion['turno_codigo'] ?? '');
            $sheet->setCellValue("H{$row}", $produccion['turno_nombre'] ?? '');
            $row++;
        }

        $sheet->getStyle('A1:H1')->getFont()->setBold(true);
        $sheet->getStyle('A1:H1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('D9D9D9');
        foreach (range('A', 'H') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $writer = new Xlsx($spreadsheet);
        $filename = 'Folios_Rebajados_'.now()->format('Ymd_His').'.xlsx';

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
