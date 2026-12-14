<?php

namespace App\Services\Inventory;

use App\Models\InventoryMaterial;
use App\Models\Personal;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PersonDeliveryReturnReportService
{
    public const AREA_SIN_DEFINIR = 'SIN ÁREA';

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function normalizeFilters(array $filters): array
    {
        return [
            'date_from' => trim((string) ($filters['date_from'] ?? '')),
            'date_to' => trim((string) ($filters['date_to'] ?? '')),
            'material_id' => trim((string) ($filters['material_id'] ?? '')),
            'area' => trim((string) ($filters['area'] ?? '')),
            'person_id' => trim((string) ($filters['person_id'] ?? '')),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function detail(array $filters): Collection
    {
        $filters = $this->normalizeFilters($filters);

        $query = DB::table('inventory_person_delivery_return_items as ri')
            ->join('inventory_person_delivery_returns as r', 'r.id', '=', 'ri.person_delivery_return_id')
            ->join('inventory_materials as m', 'm.id', '=', 'ri.material_id')
            ->leftJoin('inventory_units as u', 'u.id', '=', 'm.unit_id')
            ->leftJoin('inventory_locations as l', 'l.id', '=', 'r.destination_location_id')
            ->leftJoin('users as usr', 'usr.id', '=', 'r.created_by')
            ->leftJoin('inventory_person_delivery_items as di', 'di.id', '=', 'ri.person_delivery_item_id')
            ->leftJoin('inventory_person_deliveries as d', 'd.id', '=', 'di.person_delivery_id')
            ->select([
                'r.id as return_id',
                'r.codigo as return_codigo',
                'r.person_id',
                'r.person_name',
                'r.person_position',
                'r.person_area',
                'r.returned_at',
                'r.notes',
                'ri.cantidad',
                'm.id as material_id',
                'm.codigo as material_codigo',
                'm.nombre as material_nombre',
                'u.codigo as unit_codigo',
                'l.nombre as destination_location',
                'usr.name as creator_name',
                'd.codigo as delivery_codigo',
                'd.numero_referencia as delivery_numero_referencia',
            ]);

        $this->applyFilters($query, $filters);

        return $query
            ->orderByRaw("CASE WHEN r.person_area IS NULL OR TRIM(r.person_area) = '' THEN 1 ELSE 0 END")
            ->orderBy('r.person_area')
            ->orderBy('r.person_name')
            ->orderBy('m.codigo')
            ->orderBy('r.returned_at')
            ->orderBy('r.id')
            ->get()
            ->map(fn (object $row) => $this->mapDetailRow($row))
            ->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $detail
     * @return array<int, array<string, mixed>>
     */
    public function consolidatedByArea(Collection $detail): array
    {
        $rows = [];
        $returns = collect();
        $persons = collect();

        foreach ($detail->groupBy('area') as $area => $items) {
            foreach ($items->groupBy('material_id') as $materialItems) {
                $first = $materialItems->first();
                $rows[] = [
                    'type' => 'detail',
                    'area' => (string) $area,
                    'material_codigo' => (string) $first['material_codigo'],
                    'material_nombre' => (string) $first['material_nombre'],
                    'unit_codigo' => (string) $first['unit_codigo'],
                    'cantidad' => round((float) $materialItems->sum('cantidad'), 4),
                    'num_devoluciones' => $materialItems->pluck('return_codigo')->unique()->count(),
                    'num_personas' => $materialItems->pluck('person_id')->unique()->count(),
                    'ultima_devolucion' => $this->maxDate($materialItems->pluck('returned_at')),
                ];
            }

            $areaReturns = $items->pluck('return_codigo')->unique();
            $areaPersons = $items->pluck('person_id')->unique();
            $returns = $returns->merge($areaReturns);
            $persons = $persons->merge($areaPersons);

            $rows[] = [
                'type' => 'subtotal',
                'area' => (string) $area,
                'material_codigo' => '',
                'material_nombre' => 'SUBTOTAL ÁREA',
                'unit_codigo' => '',
                'cantidad' => round((float) $items->sum('cantidad'), 4),
                'num_devoluciones' => $areaReturns->count(),
                'num_personas' => $areaPersons->count(),
                'ultima_devolucion' => $this->maxDate($items->pluck('returned_at')),
            ];
        }

        if ($rows !== []) {
            $rows[] = [
                'type' => 'total',
                'area' => 'TOTAL GENERAL',
                'material_codigo' => '',
                'material_nombre' => 'TODAS LAS ÁREAS',
                'unit_codigo' => '',
                'cantidad' => round((float) $detail->sum('cantidad'), 4),
                'num_devoluciones' => $returns->unique()->count(),
                'num_personas' => $persons->unique()->count(),
                'ultima_devolucion' => $this->maxDate($detail->pluck('returned_at')),
            ];
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    public function filterOptions(): array
    {
        return [
            'materials' => InventoryMaterial::query()
                ->where('activo', true)
                ->orderBy('nombre')
                ->get(['id', 'codigo', 'nombre'])
                ->map(fn (InventoryMaterial $material) => [
                    'id' => $material->id,
                    'codigo' => $material->codigo,
                    'nombre' => $material->nombre,
                ])->all(),
            'people' => Personal::query()
                ->orderBy('nombre')
                ->get(['id', 'nombre', 'cargo', 'area'])
                ->map(fn (Personal $person) => [
                    'id' => $person->id,
                    'nombre' => $person->nombre,
                    'cargo' => $person->cargo,
                    'area' => $person->area,
                ])->all(),
            'areas' => $this->areas(),
        ];
    }

    /**
     * @return list<string>
     */
    public function areas(): array
    {
        $returnAreas = DB::table('inventory_person_delivery_returns')
            ->distinct()
            ->pluck('person_area')
            ->map(fn ($value) => trim((string) $value))
            ->filter(fn (string $value) => $value !== '')
            ->values();

        $personalAreas = DB::table('personal')
            ->distinct()
            ->pluck('area')
            ->map(fn ($value) => trim((string) $value))
            ->filter(fn (string $value) => $value !== '')
            ->values();

        $hasUndefinedArea = DB::table('inventory_person_delivery_returns')
            ->where(function ($query): void {
                $query->whereNull('person_area')->orWhere('person_area', '=', '');
            })
            ->exists();

        $areas = $returnAreas->merge($personalAreas)->unique()->sort()->values();
        if ($hasUndefinedArea) {
            $areas->push(self::AREA_SIN_DEFINIR);
        }

        return $areas->all();
    }

    private function applyFilters($query, array $filters): void
    {
        if ($filters['date_from'] !== '') {
            $query->whereDate('r.returned_at', '>=', $filters['date_from']);
        }
        if ($filters['date_to'] !== '') {
            $query->whereDate('r.returned_at', '<=', $filters['date_to']);
        }
        if ($filters['material_id'] !== '') {
            $query->where('ri.material_id', (int) $filters['material_id']);
        }
        if ($filters['area'] !== '') {
            $query->whereRaw(
                "COALESCE(NULLIF(TRIM(r.person_area), ''), ?) = ?",
                [self::AREA_SIN_DEFINIR, $filters['area']]
            );
        }
        if ($filters['person_id'] !== '') {
            $query->where('r.person_id', (int) $filters['person_id']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function mapDetailRow(object $row): array
    {
        return [
            'returned_at' => Carbon::parse($row->returned_at),
            'area' => $this->normalizeArea($row->person_area),
            'person_id' => $row->person_id ? (int) $row->person_id : null,
            'person_name' => (string) ($row->person_name ?: ''),
            'person_position' => (string) ($row->person_position ?: ''),
            'material_id' => (int) $row->material_id,
            'material_codigo' => (string) ($row->material_codigo ?: ''),
            'material_nombre' => (string) ($row->material_nombre ?: ''),
            'unit_codigo' => (string) ($row->unit_codigo ?: ''),
            'cantidad' => round((float) $row->cantidad, 4),
            'return_id' => (int) $row->return_id,
            'return_codigo' => (string) $row->return_codigo,
            'delivery_codigo' => (string) ($row->delivery_codigo ?: ''),
            'delivery_numero_referencia' => $row->delivery_numero_referencia,
            'destination_location' => (string) ($row->destination_location ?: ''),
            'creator_name' => (string) ($row->creator_name ?: ''),
            'notes' => (string) ($row->notes ?: ''),
        ];
    }

    private function normalizeArea(?string $area): string
    {
        $area = trim((string) $area);
        return $area !== '' ? $area : self::AREA_SIN_DEFINIR;
    }

    /**
     * @param  Collection<int, mixed>  $dates
     */
    private function maxDate(Collection $dates): ?Carbon
    {
        $valid = $dates->filter(fn ($value) => $value instanceof DateTimeInterface);
        if ($valid->isEmpty()) {
            return null;
        }
        return Carbon::instance($valid->max());
    }
}
