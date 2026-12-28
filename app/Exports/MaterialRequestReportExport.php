<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithProperties;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class MaterialRequestReportExport implements WithMultipleSheets, WithProperties
{
    public const SHEET_REQUESTS = 'Solicitudes';

    public const SHEET_DETAIL = 'Detalle Materiales';

    public const SHEET_MATERIALS = 'Resumen Materiales';

    public const SHEET_STATUSES = 'Resumen por Estado';

    /**
     * @param  Collection<int, \App\Models\InventoryMaterialRequest>  $requests
     * @param  Collection<string, float>  $stockByPair  Key: "{location_id}-{material_id}"
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        private readonly Collection $requests,
        private readonly Collection $stockByPair,
        private readonly array $meta = [],
    ) {
    }

    public function sheets(): array
    {
        $filtersSummary = $this->filtersSummary();
        $numberFormat = '#,##0.0000';

        $requestRows = [];
        $detailRows = [];
        $materialSummary = [];
        $statusSummary = [];

        foreach ($this->requests as $request) {
            $items = $request->items;
            $totalRequested = (float) $items->sum(fn ($item) => (float) $item->cantidad_solicitada);
            $estado = (string) $request->estado;

            if (! isset($statusSummary[$estado])) {
                $statusSummary[$estado] = [
                    'count' => 0,
                    'items' => 0,
                    'requested' => 0.0,
                ];
            }
            $statusSummary[$estado]['count']++;
            $statusSummary[$estado]['items'] += $items->count();
            $statusSummary[$estado]['requested'] += $totalRequested;

            $requestRows[] = [
                (string) $request->codigo,
                $request->fecha_solicitud ? Date::PHPToExcel($request->fecha_solicitud) : '',
                $request->fecha_requerida ? Date::PHPToExcel($request->fecha_requerida) : '',
                (string) ($request->creator?->name ?? ''),
                (string) ($request->originLocation?->nombre ?? ''),
                (string) ($request->destinationLocation?->nombre ?? ''),
                strtoupper($estado),
                $items->count(),
                $totalRequested,
                (string) ($request->observacion ?? ''),
                $request->updated_at ? Date::PHPToExcel($request->updated_at) : '',
            ];

            foreach ($items as $item) {
                $material = $item->material;
                $materialId = (int) $item->material_id;
                $stockKey = $request->origin_location_id.'-'.$materialId;
                $stockActual = $this->stockByPair->has($stockKey)
                    ? (float) $this->stockByPair->get($stockKey)
                    : null;
                $cantidadSolicitada = (float) $item->cantidad_solicitada;
                $cantidadEntregada = (float) ($item->cantidad_entregada ?? 0);

                $detailRows[] = [
                    (string) $request->codigo,
                    $request->fecha_solicitud ? Date::PHPToExcel($request->fecha_solicitud) : '',
                    strtoupper($estado),
                    (string) ($request->creator?->name ?? ''),
                    (string) ($request->originLocation?->nombre ?? ''),
                    (string) ($request->destinationLocation?->nombre ?? ''),
                    (string) ($material?->codigo ?? ''),
                    (string) ($material?->nombre ?? ''),
                    (string) ($material?->unit?->codigo ?? ''),
                    $cantidadSolicitada,
                    $cantidadEntregada,
                    $stockActual,
                    (string) ($item->notas ?? ''),
                ];

                if (! isset($materialSummary[$materialId])) {
                    $materialSummary[$materialId] = [
                        'codigo' => (string) ($material?->codigo ?? ''),
                        'nombre' => (string) ($material?->nombre ?? ''),
                        'unidad' => (string) ($material?->unit?->codigo ?? ''),
                        'solicitudes' => [],
                        'solicitada' => 0.0,
                        'entregada' => 0.0,
                    ];
                }
                $materialSummary[$materialId]['solicitudes'][$request->id] = true;
                $materialSummary[$materialId]['solicitada'] += $cantidadSolicitada;
                $materialSummary[$materialId]['entregada'] += $cantidadEntregada;
            }
        }

        $materialRows = [];
        uasort($materialSummary, fn ($a, $b) => strcmp($a['codigo'], $b['codigo']));
        foreach ($materialSummary as $summary) {
            $materialRows[] = [
                $summary['codigo'],
                $summary['nombre'],
                $summary['unidad'],
                count($summary['solicitudes']),
                $summary['solicitada'],
                $summary['entregada'],
            ];
        }

        $statusRows = [];
        foreach ($statusSummary as $estado => $summary) {
            $statusRows[] = [
                strtoupper($estado),
                $summary['count'],
                $summary['items'],
                $summary['requested'],
            ];
        }

        return [
            self::SHEET_REQUESTS => new MaterialRequestSheet(
                self::SHEET_REQUESTS,
                'REPORTE DE SOLICITUDES DE MATERIALES - SOLICITUDES',
                [
                    'Folio',
                    'Fecha solicitud',
                    'Fecha requerida',
                    'Solicitante',
                    'Ubicación origen',
                    'Ubicación destino',
                    'Estado',
                    'N° ítems',
                    'Total cantidad solicitada',
                    'Observación',
                    'Última actualización',
                ],
                $requestRows,
                [16, 18, 16, 26, 24, 24, 14, 10, 16, 40, 18],
                ['B' => 'dd-mm-yyyy hh:mm', 'C' => 'dd-mm-yyyy', 'I' => $numberFormat, 'K' => 'dd-mm-yyyy hh:mm'],
                $filtersSummary,
            ),
            self::SHEET_DETAIL => new MaterialRequestSheet(
                self::SHEET_DETAIL,
                'REPORTE DE SOLICITUDES DE MATERIALES - DETALLE DE MATERIALES',
                [
                    'Folio',
                    'Fecha solicitud',
                    'Estado',
                    'Solicitante',
                    'Ubicación origen',
                    'Ubicación destino',
                    'Código material',
                    'Material',
                    'Unidad',
                    'Cantidad solicitada',
                    'Cantidad entregada',
                    'Stock actual en origen',
                    'Notas',
                ],
                $detailRows,
                [16, 18, 14, 26, 24, 24, 16, 44, 10, 16, 16, 16, 36],
                ['B' => 'dd-mm-yyyy hh:mm', 'J' => $numberFormat, 'K' => $numberFormat, 'L' => $numberFormat],
                $filtersSummary,
            ),
            self::SHEET_MATERIALS => new MaterialRequestSheet(
                self::SHEET_MATERIALS,
                'REPORTE DE SOLICITUDES DE MATERIALES - RESUMEN POR MATERIAL',
                [
                    'Código material',
                    'Material',
                    'Unidad',
                    'N° solicitudes',
                    'Cantidad solicitada total',
                    'Cantidad entregada total',
                ],
                $materialRows,
                [16, 44, 10, 14, 18, 18],
                ['E' => $numberFormat, 'F' => $numberFormat],
                $filtersSummary,
            ),
            self::SHEET_STATUSES => new MaterialRequestSheet(
                self::SHEET_STATUSES,
                'REPORTE DE SOLICITUDES DE MATERIALES - RESUMEN POR ESTADO',
                [
                    'Estado',
                    'N° solicitudes',
                    'N° ítems',
                    'Cantidad solicitada total',
                ],
                $statusRows,
                [18, 14, 12, 18],
                ['D' => $numberFormat],
                $filtersSummary,
            ),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function properties(): array
    {
        return [
            'creator' => 'GreenEx',
            'title' => 'Reporte de solicitudes de materiales',
            'subject' => 'Solicitudes de materiales, detalle de materiales solicitados y estados',
            'description' => 'Reporte detallado de solicitudes de materiales con filtros aplicados.',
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
