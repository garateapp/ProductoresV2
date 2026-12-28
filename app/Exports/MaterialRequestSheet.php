<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class MaterialRequestSheet implements FromArray, WithColumnWidths, WithEvents, WithTitle
{
    public const TITLE_ROW = 1;

    public const FILTERS_ROW = 2;

    public const HEADER_ROW = 4;

    public const FIRST_DATA_ROW = 5;

    public const HEADER_COLOR = 'FF1F4E79';

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, mixed>>  $rows
     * @param  array<int, float>  $columnWidths
     * @param  array<string, string>  $numberFormats  Column letter => format code
     */
    public function __construct(
        private readonly string $sheetTitle,
        private readonly string $reportTitle,
        private readonly array $headers,
        private readonly array $rows,
        private readonly array $columnWidths = [],
        private readonly array $numberFormats = [],
        private readonly string $filtersSummary = '',
    ) {
    }

    public function array(): array
    {
        $rows = [
            [$this->reportTitle],
            [$this->filtersSummary],
            [''],
            $this->headers,
        ];

        foreach ($this->rows as $row) {
            $rows[] = $row;
        }

        if (count($rows) === self::HEADER_ROW) {
            $rows[] = ['Sin datos para los filtros seleccionados'];
        }

        return $rows;
    }

    public function title(): string
    {
        return $this->sheetTitle;
    }

    /**
     * @return array<string, float>
     */
    public function columnWidths(): array
    {
        $widths = [];
        foreach ($this->columnWidths as $index => $width) {
            $widths[Coordinate::stringFromColumnIndex($index + 1)] = $width;
        }

        return $widths;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet;
                $lastColumn = Coordinate::stringFromColumnIndex(max(1, count($this->headers)));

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
                foreach ($this->numberFormats as $column => $format) {
                    $sheet->getStyle($column.self::FIRST_DATA_ROW.':'.$column.$lastRow)
                        ->getNumberFormat()
                        ->setFormatCode($format);
                }

                $sheet->freezePane('A'.self::FIRST_DATA_ROW);
                $sheet->setAutoFilter('A'.self::HEADER_ROW.':'.$lastColumn.self::HEADER_ROW);
            },
        ];
    }
}
