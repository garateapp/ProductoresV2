<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Inventory\Concerns\AuthorizesInventory;
use App\Models\InventoryLocation;
use App\Models\InventoryMaterial;
use App\Models\InventoryMovementType;
use App\Models\InventoryPersonDelivery;
use App\Models\InventoryPersonDeliveryItem;
use App\Models\InventoryPersonDeliveryReturn;
use App\Models\InventoryPersonDeliveryReturnItem;
use App\Models\Personal;
use App\Services\Inventory\MovementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PersonDeliveryReturnController extends Controller
{
    use AuthorizesInventory;

    public function create(Request $request): Response
    {
        $this->authorizeInventory($request);

        return Inertia::render('Inventory/PersonDeliveries/ReturnCreate', [
            'people' => Personal::query()
                ->orderBy('nombre')
                ->get(['id', 'nombre', 'email', 'cargo', 'area']),
            'materials' => InventoryMaterial::query()
                ->with('unit:id,codigo')
                ->where('activo', true)
                ->orderBy('nombre')
                ->get(['id', 'codigo', 'nombre', 'unit_id'])
                ->map(fn (InventoryMaterial $material) => [
                    'id' => $material->id,
                    'codigo' => $material->codigo,
                    'nombre' => $material->nombre,
                    'unit' => $material->unit?->codigo,
                ]),
            'centralLocation' => $this->presentCentralLocation($this->resolveCentralLocation(false)),
        ]);
    }

    public function personItems(Request $request, Personal $personal)
    {
        $this->authorizeInventory($request);

        $deliveries = InventoryPersonDelivery::query()
            ->with([
                'originLocation:id,nombre',
                'movement.reversedBy:id,reversal_of_movement_id',
                'items.material:id,codigo,nombre,unit_id',
                'items.material.unit:id,codigo',
            ])
            ->where('person_id', $personal->id)
            ->whereHas('movement', fn ($query) => $query->whereIn('estado', ['aplicado', 'confirmado']))
            ->latest('delivered_at')
            ->get()
            ->filter(fn (InventoryPersonDelivery $delivery) => $delivery->movement?->reversedBy?->isEmpty() ?? true)
            ->values();

        $itemIds = $deliveries->flatMap(fn (InventoryPersonDelivery $delivery) => $delivery->items->pluck('id'))->all();

        $returnedByItem = empty($itemIds)
            ? collect()
            : InventoryPersonDeliveryReturnItem::query()
                ->whereIn('person_delivery_item_id', $itemIds)
                ->selectRaw('person_delivery_item_id, SUM(cantidad) as cantidad_devuelta')
                ->groupBy('person_delivery_item_id')
                ->pluck('cantidad_devuelta', 'person_delivery_item_id');

        $payload = $deliveries->map(function (InventoryPersonDelivery $delivery) use ($returnedByItem) {
            $items = $delivery->items->map(function (InventoryPersonDeliveryItem $item) use ($returnedByItem) {
                $entregada = round((float) $item->cantidad, 4);
                $devuelta = round((float) ($returnedByItem[$item->id] ?? 0), 4);
                $pendiente = round(max($entregada - $devuelta, 0), 4);

                return [
                    'id' => $item->id,
                    'material_id' => $item->material_id,
                    'cantidad_entregada' => $entregada,
                    'cantidad_devuelta' => $devuelta,
                    'cantidad_pendiente' => $pendiente,
                    'material' => $item->material ? [
                        'id' => $item->material->id,
                        'codigo' => $item->material->codigo,
                        'nombre' => $item->material->nombre,
                        'unit' => $item->material->unit?->codigo,
                    ] : null,
                ];
            })->filter(fn (array $item) => $item['cantidad_pendiente'] > 0.0001)->values();

            return [
                'id' => $delivery->id,
                'codigo' => $delivery->codigo,
                'numero_referencia' => $delivery->numero_referencia,
                'delivered_at' => optional($delivery->delivered_at)->toISOString(),
                'origin_location' => $delivery->originLocation?->nombre,
                'items' => $items,
            ];
        })->filter(fn (array $delivery) => count($delivery['items']) > 0)->values();

        return response()->json([
            'person' => [
                'id' => $personal->id,
                'nombre' => $personal->nombre,
                'cargo' => $personal->cargo,
                'area' => $personal->area,
            ],
            'deliveries' => $payload,
        ]);
    }

    public function store(Request $request, MovementService $movementService): RedirectResponse
    {
        $this->authorizeInventory($request);

        $data = $request->validate([
            'person_id' => ['nullable', 'integer', 'exists:personal,id'],
            'person_name' => ['nullable', 'string', 'max:150'],
            'person_position' => ['nullable', 'string', 'max:150'],
            'person_area' => ['nullable', 'string', 'max:150'],
            'returned_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.material_id' => ['required', 'exists:inventory_materials,id'],
            'items.*.cantidad' => ['required', 'numeric', 'gt:0'],
            'items.*.person_delivery_item_id' => ['nullable', 'integer', 'exists:inventory_person_delivery_items,id'],
        ]);

        $items = $this->normalizeItems($data['items']);

        if ($items->isEmpty()) {
            throw ValidationException::withMessages([
                'items' => 'Debes agregar al menos un material con cantidad mayor a cero.',
            ]);
        }

        $return = DB::transaction(function () use ($data, $items, $movementService, $request): InventoryPersonDeliveryReturn {
            $central = $this->resolveCentralLocation(true);
            $person = filled($data['person_id'] ?? null)
                ? Personal::query()->findOrFail((int) $data['person_id'])
                : null;

            if (! $person && blank($data['person_name'] ?? null) && $this->hasOnlyFreeItems($items)) {
                // devolución libre sin persona identificada: permitido
            } elseif (! $person && blank($data['person_name'] ?? null)) {
                throw ValidationException::withMessages([
                    'person_id' => 'Selecciona una persona o indica a quién corresponde la devolución.',
                ]);
            }

            $materialNames = InventoryMaterial::query()
                ->whereIn('id', $items->pluck('material_id')->all())
                ->pluck('nombre', 'id');

            $resolvedItems = $this->resolveItems($items, $person);
            $code = 'DEV-PERS-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4));

            $deliveryReturn = InventoryPersonDeliveryReturn::query()->create([
                'codigo' => $code,
                'created_by' => (int) $request->user()->id,
                'destination_location_id' => $central->id,
                'person_id' => $person?->id,
                'person_name' => $person?->nombre ?? ($data['person_name'] ?? null),
                'person_position' => $person?->cargo ?? ($data['person_position'] ?? null),
                'person_area' => $person?->area ?? ($data['person_area'] ?? null),
                'returned_at' => $data['returned_at'] ?? now(),
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($resolvedItems as $item) {
                $deliveryReturn->items()->create([
                    'person_delivery_item_id' => $item['person_delivery_item_id'],
                    'material_id' => $item['material_id'],
                    'cantidad' => $item['cantidad'],
                ]);
            }

            $movementType = InventoryMovementType::query()->where('codigo', 'AJUSTE_POS')->firstOrFail();
            $movement = $movementService->create([
                'movement_type_id' => $movementType->id,
                'fecha_movimiento' => $deliveryReturn->returned_at,
                'destination_location_id' => $central->id,
                'referencia_tipo' => 'inventory_person_delivery_return',
                'referencia_id' => $deliveryReturn->id,
                'motivo' => 'Devolución de materiales de persona a bodega central',
                'observacion' => $data['notes'] ?? null,
                'metadata' => [
                    'workflow' => 'person_delivery_return',
                    'person_delivery_return_id' => $deliveryReturn->id,
                    'person_id' => $person?->id,
                    'person_name' => $deliveryReturn->person_name,
                    'person_area' => $deliveryReturn->person_area,
                    'source_delivery_item_ids' => collect($resolvedItems)->pluck('person_delivery_item_id')->filter()->values()->all(),
                ],
                'details' => $resolvedItems->map(fn (array $item) => [
                    'material_id' => $item['material_id'],
                    'cantidad' => $item['cantidad'],
                    'sentido' => 'entrada',
                    'observacion' => ($materialNames->get($item['material_id']) ?? 'Material').' devuelto a bodega central',
                ])->all(),
            ], (int) $request->user()->id, true);

            $deliveryReturn->forceFill(['movement_id' => $movement->id])->save();

            return $deliveryReturn;
        });

        return redirect()
            ->route('inventory.person-deliveries.index')
            ->with('success', 'Devolución registrada y stock ingresado a Bodega Central.');
    }

    private function normalizeItems(array $items): Collection
    {
        return collect($items)
            ->map(fn (array $item) => [
                'material_id' => (int) ($item['material_id'] ?? 0),
                'cantidad' => round((float) ($item['cantidad'] ?? 0), 4),
                'person_delivery_item_id' => filled($item['person_delivery_item_id'] ?? null)
                    ? (int) $item['person_delivery_item_id']
                    : null,
            ])
            ->filter(fn (array $item) => $item['material_id'] > 0 && $item['cantidad'] > 0)
            ->values();
    }

    private function hasOnlyFreeItems(Collection $items): bool
    {
        return $items->isNotEmpty() && $items->every(fn (array $item) => empty($item['person_delivery_item_id']));
    }

    private function resolveItems(Collection $items, ?Personal $person): Collection
    {
        $sourceIds = $items->pluck('person_delivery_item_id')->filter()->values();

        $sourceItems = $sourceIds->isEmpty()
            ? collect()
            : InventoryPersonDeliveryItem::query()
                ->with(['delivery:id,person_id,person_name,movement_id', 'material:id,nombre'])
                ->whereIn('id', $sourceIds->all())
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

        $returnedByItem = $sourceIds->isEmpty()
            ? collect()
            : InventoryPersonDeliveryReturnItem::query()
                ->whereIn('person_delivery_item_id', $sourceIds->all())
                ->selectRaw('person_delivery_item_id, SUM(cantidad) as cantidad_devuelta')
                ->groupBy('person_delivery_item_id')
                ->lockForUpdate()
                ->pluck('cantidad_devuelta', 'person_delivery_item_id');

        $requestedBySource = [];

        return $items->map(function (array $item) use ($person, $sourceItems, $returnedByItem, &$requestedBySource): array {
            $sourceId = $item['person_delivery_item_id'];

            if (! $sourceId) {
                return $item;
            }

            /** @var InventoryPersonDeliveryItem|null $source */
            $source = $sourceItems->get($sourceId);
            if (! $source) {
                throw ValidationException::withMessages([
                    'items' => 'Una de las líneas a devolver no corresponde a una entrega válida.',
                ]);
            }

            if ((int) $source->material_id !== (int) $item['material_id']) {
                throw ValidationException::withMessages([
                    'items' => 'El material seleccionado no coincide con la entrega original.',
                ]);
            }

            $delivery = $source->delivery;
            if ($person && $delivery && $delivery->person_id && (int) $delivery->person_id !== (int) $person->id) {
                throw ValidationException::withMessages([
                    'items' => 'Una de las líneas seleccionadas no pertenece a la persona indicada.',
                ]);
            }

            if ($delivery && $delivery->movement) {
                $delivery->loadMissing('movement.reversedBy:id,reversal_of_movement_id');
                if ($delivery->movement->reversedBy->isNotEmpty()) {
                    throw ValidationException::withMessages([
                        'items' => 'No se puede devolver material de una entrega que ya fue revertida.',
                    ]);
                }
            }

            $entregada = round((float) $source->cantidad, 4);
            $yaDevuelta = round((float) ($returnedByItem[$sourceId] ?? 0), 4);
            $solicitadaAntes = round((float) ($requestedBySource[$sourceId] ?? 0), 4);
            $pendiente = round($entregada - $yaDevuelta - $solicitadaAntes, 4);

            if ($item['cantidad'] - $pendiente > 0.0001) {
                throw ValidationException::withMessages([
                    'items' => "La cantidad a devolver supera lo pendiente para el material {$source->material?->nombre}. Pendiente: {$pendiente}.",
                ]);
            }

            $requestedBySource[$sourceId] = round($solicitadaAntes + $item['cantidad'], 4);

            return $item;
        });
    }

    private function resolveCentralLocation(bool $required): ?InventoryLocation
    {
        $location = InventoryLocation::query()
            ->where('activo', true)
            ->where(function ($query) {
                $query->where('es_bodega_central', true)
                    ->orWhere('codigo', 'BODEGA_CENTRAL');
            })
            ->orderByDesc('es_bodega_central')
            ->orderBy('id')
            ->first();

        if (! $location && $required) {
            throw ValidationException::withMessages([
                'destination_location_id' => 'No existe una Bodega Central activa configurada para recibir la devolución.',
            ]);
        }

        return $location;
    }

    private function presentCentralLocation(?InventoryLocation $location): ?array
    {
        if (! $location) {
            return null;
        }

        return [
            'id' => $location->id,
            'codigo' => $location->codigo,
            'nombre' => $location->nombre,
        ];
    }
}

