<?php

namespace App\Http\Controllers\Integrations;

use App\Http\Controllers\Controller;
use App\Models\FolioDeduction;
use App\Models\PackingProcess;
use App\Models\Shift;
use Illuminate\Http\Request;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class FolioDeductionController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'especie' => ['nullable', 'string', 'max:100'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
            'turno' => ['nullable', 'string', 'max:100'],
        ]);

        $query = FolioDeduction::query()
            ->join('processes', 'folio_deductions.process_id', '=', 'processes.id')
            ->leftJoin('shifts', 'processes.shift_id', '=', 'shifts.id')
            ->select(
                'folio_deductions.id',
                'folio_deductions.folio',
                'folio_deductions.quantity',
                'folio_deductions.scanned_at',
                'folio_deductions.created_at',
                'processes.especie',
                'processes.fecha',
                'processes.numproceso',
                'shifts.codigo as turno_codigo',
                'shifts.nombre as turno_nombre',
            );

        if ($validated['especie']) {
            $query->where('processes.especie', 'like', '%'.$validated['especie'].'%');
        }

        if ($validadoDesde = $validated['desde']) {
            $query->whereDate('processes.fecha', '>=', $validadoDesde);
        }

        if ($validadoHasta = $validated['hasta']) {
            $query->whereDate('processes.fecha', '<=', $validadoHasta);
        }

        if ($validated['turno']) {
            $query->where(function ($q) use ($validated['turno']) {
                $q->where('shifts.codigo', 'like', '%'.$validated['turno'].'%')
                  ->orWhere('shifts.nombre', 'like', '%'.$validated['turno'].'%');
            });
        }

        $rows = $query->orderByDesc('folio_deductions.scanned_at')
            ->paginate(25)
            ->withQueryString();

        $especies = PackingProcess::distinct()->pluck('especie')->sort()->filter()->values()->all();
        $turnos = Shift::where('activo', true)->pluck('codigo', 'id')->all();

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
        ]);

        $query = FolioDeduction::query()
            ->join('processes', 'folio_deductions.process_id', '=', 'processes.id')
            ->leftJoin('shifts', 'processes.shift_id', '=', 'shifts.id')
            ->select(
                'folio_deductions.folio',
                'folio_deductions.quantity',
                'folio_deductions.scanned_at',
                'processes.especie',
                'processes.fecha',
                'processes.numproceso',
                'shifts.codigo as turno_codigo',
                'shifts.nombre as turno_nombre',
            );

        if ($validated['especie']) {
            $query->where('processes.especie', 'like', '%'.$validated['especie'].'%');
        }

        if ($validadoDesde = $validated['desde']) {
            $query->whereDate('processes.fecha', '>=', $validadoDesde);
        }

        if ($validadoHasta = $validated['hasta']) {
            $query->whereDate('processes.fecha', '<=', $validadoHasta);
        }

        if ($validated['turno']) {
            $query->where(function ($q) use ($validated['turno']) {
                $q->where('shifts.codigo', 'like', '%'.$validated['turno'].'%')
                  ->orWhere('shifts.nombre', 'like', '%'.$validated['turno'].'%');
            });
        }

        $rows = $query->orderByDesc('folio_deductions.scanned_at')->get();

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
            $sheet->setCellValue("A{$row}", $r->folio);
            $sheet->setCellValue("B{$row}", (int) $r->quantity);
            $sheet->setCellValue("C{$row}", $r->scanned_at ? \Carbon\Carbon::parse($r->scanned_at)->format('d/m/Y H:i:s') : '');
            $sheet->setCellValue("D{$row}", $r->especie ?? '');
            $sheet->setCellValue("E{$row}", $r->fecha ? \Carbon\Carbon::parse($r->fecha)->format('d/m/Y') : '');
            $sheet->setCellValue("F{$row}", $r->numproceso ?? '');
            $sheet->setCellValue("G{$row}", $r->turno_codigo ?? '');
            $sheet->setCellValue("H{$row}", $r->turno_nombre ?? '');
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
