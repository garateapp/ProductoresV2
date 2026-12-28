<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class InventoryStockDetailSheet implements FromArray, WithColumnWidths, WithEvents, WithTitle
{
    public const TITLE_ROW = 1;

    public const FILTERS_ROW = 2;

    public const HEADER_ROW = 4;

    public const FIRST_DATA_ROW = 5;

    public const HEADER_COLOR = 'FF1F4E79';

    private const HEADERS = [
        'Cód. Ubicación',
        'Ubicación',
        'Tipo Ubicación',
        'Cód. Material',
        'Material',
        'Servicio',
        'Familia',
        'Unidad',
        'Lote',
        'LPN',
        'Prefijo',
        'Columna',
        'Fila',
        'Coordenada',
        'Cantidad en Posición',
        'Estado Posición',
    ];

    public function __construct(
        private readonly Collection $positions,
        private readonly string $filtersSummary = '',
    ) {
    }

    public function array(): array
    {
        $rows = [
            ['REPORTE DE STOCK POR UBICACIÓN - DETALLE DE POSICIONES'],
            [$this->filtersSummary],
            [''],
            self::HEADERS,
        ];

        foreach ($this->positions as $position) {
            $material = $position->material;
            $location = $position->location;
            $lpn = $position->logisticUnit;
            $prefix = $lpn?->spatial_prefix ?: '';
            $column = $lpn?->spatial_column ?: '';
            $row = $lpn?->spatial_row ?: '';
            $coordinate = implode(' · ', array_filter([
                $prefix !== '' ? 'Prefijo '.$prefix : null,
                $column !== '' ? 'Columna '.$column : null,
                $row !== '' ? 'Fila '.$row : null,
            ]));

            $rows[] = [
                (string) ($location?->codigo ?? ''),
                (string) ($location?->nombre ?? ''),
                (string) ($location?->tipo ?? ''),
                (string) ($material?->codigo ?? ''),
                (string) ($material?->nombre ?? ''),
                (string) ($material?->service?->name ?? '-'),
                (string) ($material?->family?->nombre ?? '-'),
                (string) ($material?->unit?->codigo ?? '-'),
                (string) ($position->lot_code ?? '-'),
                (string) ($lpn?->license_plate_number ?? '-'),
                $prefix !== '' ? $prefix : '-',
                $column !== '' ? $column : '-',
                $row !== '' ? $row : '-',
                $coordinate !== '' ? $coordinate : 'Sin coordenadas',
                (float) $position->quantity,
                (string) ($position->status ?? ''),
            ];
        }

        if (count($rows) === self::HEADER_ROW) {
            $rows[] = ['Sin datos para los filtros seleccionados'];
        }

        return $rows;
    }

    public function title(): string
    {
        return InventoryStockExport::SHEET_DETAIL;
    }

    /**
     * @return array<string, float>
     */
    public function columnWidths(): array
    {
        return [
            'A' => 16,
            'B' => 30,
            'C' => 16,
            'D' => 18,
            'E' => 44,
            'F' => 22,
            'G' => 22,
            'H' => 10,
            'I' => 22,
            'J' => 22,
            'K' => 12,
            'L' => 12,
            'M' => 12,
            'N' => 34,
            'O' => 18,
            'P' => 16,
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet;
                $lastColumn = Coordinate::stringFromColumnIndex(count(self::HEADERS));

                $sheet->mergeCells('A'.self::TITLE_ROW.':'.$lastColumn.self::TITLE_ROW);
                $sheet->getStyle('A'.self::TITLE_ROW)->applyFromArray([
                    'font' => ['bold' => true, 'size' => 14, 'color' => ['argb' => 'FFFFFFFF']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => self::HEADER_COLOR]],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                ]);
                $sheet->getRowDimension(self::TITLE_ROW)->setRowHeight(24);

                $sheet->mergeCells('A'.self::FILTERS_ROW.':'.$lastColumn.self::FILTERS_ROW);
                $sheet->getStyle('A'.self::FILTERS_ROW)->applyFromArray([
                    'font' => ['italic' => true, 'size' => 10, 'color' => ['argb' => 'FF404040']],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
                ]);

                $sheet->getStyle('A'.self::HEADER_ROW.':'.$lastColumn.self::HEADER_ROW)->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => self::HEADER_COLOR]],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                    'borders' => [
                        'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FFFFFFFF']],
                    ],
                ]);

                $lastRow = max(self::FIRST_DATA_ROW, $sheet->getHighestRow());
                $sheet->getStyle('O'.self::FIRST_DATA_ROW.':O'.$lastRow)->getNumberFormat()->setFormatCode('#,##0.0000');

                $sheet->freezePane('A'.self::FIRST_DATA_ROW);
                $sheet->setAutoFilter('A'.self::HEADER_ROW.':'.$lastColumn.self::HEADER_ROW);
            },
        ];
    }
}
