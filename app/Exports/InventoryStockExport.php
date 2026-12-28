<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithProperties;

class InventoryStockExport implements WithMultipleSheets, WithProperties
{
    public const SHEET_DETAIL = 'Detalle por Ubicación';

    public const SHEET_SUMMARY = 'Resumen por Ubicación';

    /**
     * @param  Collection<int, \App\Models\InventoryStockLocation>  $stocks
     * @param  Collection<string, mixed>  $distributionsByPair
     * @param  Collection<int, \App\Models\InventoryStockPosition>  $positions
     */
    public function __construct(
        Collection $stocks,
        Collection $distributionsByPair,
        private readonly Collection $positions,
        private readonly array $meta = [],
        private readonly string $lot = '',
        private readonly Collection $lotMaterialTotals = new Collection(),
    ) {
        $this->stocks = $stocks;
        $this->distributionsByPair = $distributionsByPair;
    }

    private Collection $stocks;

    private Collection $distributionsByPair;

    public function sheets(): array
    {
        return [
            self::SHEET_DETAIL => new InventoryStockDetailSheet($this->positions, $this->filtersSummary()),
            self::SHEET_SUMMARY => new InventoryStockSummarySheet($this->stocks, $this->distributionsByPair, $this->lot, $this->lotMaterialTotals),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function properties(): array
    {
        return [
            'creator' => 'GreenEx',
            'title' => 'Reporte de stock por ubicación',
            'subject' => 'Detalle de posiciones y resumen por ubicación',
            'description' => 'Stock detallado por ubicación con filtros aplicados (incluye filtro por lote).',
        ];
    }

    private function filtersSummary(): string
    {
        $parts = [];

        $generatedAt = (string) ($this->meta['generated_at'] ?? '');
        if ($generatedAt !== '') {
            $parts[] = 'Generado: '.$generatedAt;
        }

        foreach ((array) ($this->meta['filters'] ?? []) as $label => $value) {
            $parts[] = $label.': '.$value;
        }

        return implode(' | ', $parts);
    }
}
