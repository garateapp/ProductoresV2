<?php

namespace App\Services\Planning;

use App\Models\FolioDeduction;
use App\Models\PackingLine;
use App\Models\PackingProcess;
use App\Models\PackingProcessLot;
use App\Models\PlanningInstructionVersion;
use App\Models\Shift;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Collection;

class MobilePlanningService
{
    public function __construct(
        private readonly InventoryRepositorySqlsrv $inventory,
        private readonly ProcessProgressSqlsrvService $progress,
    ) {
    }

    public function build(array $filters = []): array
    {
        $fecha = trim((string) ($filters['fecha'] ?? now()->toDateString()));
        $variedades = $this->values($filters['variedad'] ?? null);
        $lineas = $this->values($filters['linea'] ?? null);
        $turnos = $this->values($filters['turno'] ?? null);
        $turnoIds = array_map(fn ($v) => (int) $v, array_filter($turnos, fn ($v) => is_numeric($v)));
        $exportadoras = $this->values($filters['exportadora'] ?? null);
        $estado = $this->estado($filters['estado'] ?? null);

        $avances = $this->progress->currentByProcess();
        $numerosLocales = PackingProcessLot::query()
            ->whereHas('process', fn ($query) => $query->whereDate('fecha', $fecha))
            ->whereNotNull('numproceso')
            ->pluck('numproceso')
            ->map(fn ($value) => ProcessProgressSqlsrvService::normalizeProcessNumber($value))
            ->filter()
            ->unique()
            ->values()
            ->all();
        $enCursoUnitec = collect($avances)
            ->reject(fn (array $avance, $numero) => in_array((string) $numero, $numerosLocales, true))
            ->map(fn (array $avance): array => [
                'numero_proceso' => (string) ($avance['numero_proceso'] ?? ''),
                'inicio' => (string) ($avance['inicio'] ?? ''),
                'porcentaje_avance' => (float) ($avance['porcentaje_avance'] ?? 0),
                'kilos_planificados' => (float) ($avance['kilos_planificados'] ?? 0),
                'kilos_vaciados' => (float) ($avance['kilos_vaciados'] ?? 0),
                'fuente' => 'unitec',
            ])
            ->values()
            ->all();

        // Procesos con folios rebajados (folio_deductions) en estado "En proceso" que no están en Unitec
        $enCursoFolios = [];
        foreach ($numerosLocales as $numeroLocal) {
            if (in_array($numeroLocal, array_column($enCursoUnitec, 'numero_proceso'), true)) {
                continue;
            }
            $folioProgreso = $this->folioProgreso($numeroLocal);
            if ($folioProgreso['estado'] === 'En proceso') {
                $enCursoFolios[] = [
                    'numero_proceso' => $numeroLocal,
                    'inicio' => '',
                    'porcentaje_avance' => (float) $folioProgreso['porcentaje_avance'],
                    'kilos_planificados' => (float) $folioProgreso['kilos_planificados'],
                    'kilos_vaciados' => (float) $folioProgreso['kilos_vaciados'],
                    'fuente' => 'folios',
                ];
            }
        }

        $enCurso = array_merge($enCursoUnitec, $enCursoFolios);
        $planificados = $this->plannedRows($fecha, $variedades, $lineas, $turnos, $exportadoras);
        $plannedNgs = $planificados
            ->pluck('n_g_recepcion')
            ->filter()
            ->unique()
            ->values()
            ->all();
        $stockNgs = $this->inventory->getStockNumbers($plannedNgs)
            ->map(fn ($value) => trim((string) $value))
            ->filter()
            ->values()
            ->all();

        $planificados = $planificados->map(function (array $fila) use ($stockNgs, $avances): array {
            $ng = trim((string) ($fila['n_g_recepcion'] ?? ''));
            $numproceso = $fila['numproceso'] ?? '';
            $esNoCherries = strcasecmp(trim((string) ($fila['especie'] ?? '')), 'Cherries') !== 0;

            $avance = $avances[ProcessProgressSqlsrvService::normalizeProcessNumber($numproceso ?? '')] ?? null;
            $fila['avance'] = $avance;

            if ($esNoCherries) {
                $folioProgreso = $this->folioProgreso($numproceso);
                $fila['porcentaje_avance'] = $folioProgreso['porcentaje_avance'];
                $fila['kilos_vaciados'] = $folioProgreso['kilos_vaciados'];
                $fila['kilos_planificados'] = $folioProgreso['kilos_planificados'];
                $fila['kilos_procesados'] = $folioProgreso['kilos_procesados'];
                $fila['avance_fuente'] = 'folios';
                $fila['procesado'] = $folioProgreso['estado'] === 'Procesado';
                $fila['procesando'] = $folioProgreso['estado'] === 'En proceso';
                $fila['estado'] = $folioProgreso['estado'] === 'Procesado' ? 'Procesado' : ($folioProgreso['estado'] === 'En proceso' ? 'En proceso' : 'Planificado');
            } else {
                $fila['porcentaje_avance'] = $avance['porcentaje_avance'] ?? null;
                $fila['kilos_vaciados'] = $avance['kilos_vaciados'] ?? 0;
                $fila['kilos_planificados'] = $avance['kilos_planificados'] ?? 0;
                $fila['avance_fuente'] = 'unitec';
                $fila['procesado'] = $avance !== null && (float) ($avance['porcentaje_avance'] ?? 0) >= 100;
                $fila['procesando'] = $avance !== null && !$fila['procesado'];
                $fila['estado'] = in_array($ng, $stockNgs, true) ? 'Planificado' : 'Procesado';
            }

            return $fila;

            return $fila;
        });
        $disponibles = $this->availableRows($fecha, $variedades, $exportadoras, $plannedNgs)
            ->map(function (array $fila): array {
                $fila['procesando'] = false;
                $fila['porcentaje_avance'] = null;
                $fila['avance'] = null;

                return $fila;
            });
        $planificados = $this->applyEstado($planificados, $estado, true);
        $disponibles = $this->applyEstado($disponibles, $estado, false);
        $filas = $planificados->concat($disponibles)->values();

        $publishedByLine = $this->publishedPackagingByLine($fecha, $turnoIds);

        return [
            'detalle' => $filas->all(),
            'en_curso' => $enCurso,
            'grupos' => $this->groupRows($filas, $publishedByLine),
            'resumen' => $this->resumen($planificados, $disponibles),
            'options' => [
                'lineas' => $this->lineOptions(),
                'turnos' => $this->shiftOptions(),
            ],
        ];
    }

    private function plannedRows(
        string $fecha,
        array $variedades,
        array $lineas,
        array $turnos,
        array $exportadoras,
    ): Collection {
        $query = PackingProcess::query()
            ->with(['lots' => fn ($query) => $query->with('packingLine')->orderBy('orden')->orderBy('id'), 'shift'])
            ->whereDate('fecha', $fecha);

        if ($exportadoras !== []) {
            $query->whereIn('exportadora', $exportadoras);
        }
        if ($turnos !== []) {
            $query->whereIn('shift_id', $turnos);
        }
        if ($variedades !== [] || $lineas !== []) {
            $query->whereHas('lots', function ($query) use ($variedades, $lineas) {
                if ($variedades !== []) {
                    $query->where(function ($query) use ($variedades) {
                        $query->whereIn('n_variedad', $variedades)
                            ->orWhereIn('variedad_original', $variedades);
                    });
                }
                if ($lineas !== []) {
                    $query->whereIn('packing_line_id', $lineas);
                }
            });
        }

        return $query
            ->get()
            ->flatMap(function (PackingProcess $process) use ($variedades, $lineas) {
                return $process->lots
                    ->filter(function (PackingProcessLot $lot) use ($variedades, $lineas) {
                        $variedad = trim((string) ($lot->n_variedad ?? $lot->variedad_original ?? ''));
                        if ($variedades !== [] && ! in_array($variedad, $variedades, true)) {
                            return false;
                        }
                        if ($lineas !== [] && ! in_array((string) $lot->packing_line_id, $lineas, true)) {
                            return false;
                        }
                        return true;
                    })
                    ->map(function (PackingProcessLot $lot) use ($process) {
                        $ng = trim((string) ($lot->n_g_recepcion ?? ''));
                        if ($ng === '') {
                            return null;
                        }

                        $variedad = trim((string) ($lot->n_variedad ?? $lot->variedad_original ?? ''));
                        $linea = trim((string) ($lot->packingLine?->nombre ?? '')) ?: 'Sin línea';
                        $turno = trim((string) ($process->shift?->nombre ?? $process->shift?->codigo ?? '')) ?: 'Sin turno';
                        $fechaRecepcion = $lot->fecha_recepcion;
                        if ($fechaRecepcion !== null && method_exists($fechaRecepcion, 'toDateString')) {
                            $fechaRecepcion = $fechaRecepcion->toDateString();
                        }
                        $numproceso = trim((string) ($lot->numproceso ?? ''));
                        if ($numproceso === '') {
                            $numproceso = '#'.$lot->id;
                        }

                        return [
                            'clave' => 'plan-'.$process->id.'-'.$lot->id,
                            'orden' => (int) ($lot->orden ?? 0),
                            'n_g_recepcion' => $ng,
                            'numproceso' => $numproceso,
                            'fecha_proceso' => $process->fecha?->toDateString(),
                            'cantidad_bins' => (int) ($lot->cantidad_bins ?? 0),
                            'peso_neto' => round((float) ($lot->peso_neto ?? 0), 3),
                            'porcentaje_exportacion' => $lot->porcentaje_exportacion === null
                                ? null
                                : round((float) $lot->porcentaje_exportacion, 2),
                            'n_variedad' => $variedad !== '' ? $variedad : '—',
                            'n_exportadora' => trim((string) ($process->exportadora ?? '')) ?: '(sin exportadora)',
                            'n_productor' => trim((string) ($lot->n_productor ?? $lot->csg_productor ?? '')) ?: '—',
                            'linea' => $linea,
                            'turno' => $turno,
                            'packing_line_id' => (int) ($lot->packing_line_id ?? 0),
                            'shift_id' => (int) ($process->shift_id ?? 0),
                            'planned' => true,
                            'estado' => 'Planificado',
                            'especie' => trim((string) ($process->especie ?? '')),
                            'destino' => trim((string) ($lot->destino ?? '')),
                            'embalaje' => trim((string) ($lot->c_embalaje ?? '')),
                            'instructivo_version_cambiado' => false,
                            'detalle' => [
                                'productor' => trim((string) ($lot->n_productor ?? $lot->csg_productor ?? '')) ?: '—',
                                'exportadora' => trim((string) ($process->exportadora ?? '')) ?: '(sin exportadora)',
                                'variedad' => $variedad !== '' ? $variedad : '—',
                                'fecha_proceso' => $process->fecha?->toDateString() ?? '—',
                                'fecha_recepcion' => $fechaRecepcion ?: '—',
                                'categoria' => trim((string) ($lot->categoria_origen ?? '')) ?: '—',
                                'nota_calidad' => trim((string) ($lot->setup_nota_calidad ?? '')) ?: '—',
                                'centro_costo' => trim((string) ($lot->sdp_centrocosto ?? '')) ?: '—',
                                'referencia' => trim((string) ($lot->sispro ?? '')) ?: '—',
                                'linea' => $linea,
                                'turno' => $turno,
                            ],
                        ];
                    })
                    ->filter();
            })
            ->values();
    }

    private function folioProgreso(string $numproceso): array
    {
        $numproceso = trim($numproceso);
        if ($numproceso === '') {
            return ['porcentaje_avance' => null, 'kilos_vaciados' => 0, 'kilos_planificados' => 0, 'kilos_procesados' => 0.0, 'estado' => 'Planificado'];
        }

        // FolioDeduction.process_id guarda el id de SQL Server (PKG_G_Produccion.id), no el id local de Laravel.
        $produccion = DB::connection('sqlsrv')
            ->table('PKG_G_Produccion')
            ->where('numero_i', $numproceso)
            ->select('id')
            ->first();

        $sqlsrvProductionId = $produccion?->id;

        $kilosProcesados = $sqlsrvProductionId !== null
            ? (float) DB::connection('sqlsrv')
                ->table('PKG_Stock_Det')
                ->where('destruccion_tipo', 'PRN')
                ->where('destruccion_id', $sqlsrvProductionId)
                ->sum('peso_neto')
            : 0.0;

        $descontados = $sqlsrvProductionId !== null
            ? FolioDeduction::where('process_id', $sqlsrvProductionId)->count()
            : 0;

        // Bins planificados desde lotes locales sin requerir PackingProcess existente
        $planificados = (int) PackingProcessLot::where('numproceso', $numproceso)->sum('cantidad_bins');

        $porcentaje = $planificados > 0 ? round(($descontados / $planificados) * 100, 1) : 0;
        if ($descontados === 0) {
            $estado = 'Planificado';
        } elseif ($descontados >= $planificados && $planificados > 0) {
            $estado = 'Procesado';
        } else {
            $estado = 'En proceso';
        }

        return [
            'porcentaje_avance' => $porcentaje,
            'kilos_vaciados' => (float) $descontados,
            'kilos_planificados' => (float) $planificados,
            'kilos_procesados' => $kilosProcesados,
            'estado' => $estado,
        ];
    }

    private function publishedPackagingByLine(string $fecha, array $turnoIds): array
    {
        $out = [];
        if (! Schema::hasTable('planning_instruction_versions')) {
            return $out;
        }

        $query = PlanningInstructionVersion::query()
            ->whereDate('fecha', $fecha);

        if (! empty($turnoIds)) {
            $query->whereIn('shift_id', $turnoIds);
        }

        $rows = $query
            ->get()
            ->groupBy('packing_line_id');

        $summarize = function (array $packSummaries): array {
            $destinos = [];
            $embalajes = [];
            $embalajesDetalle = [];

            foreach ($packSummaries as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $destino = trim((string) ($row['destino'] ?? ''));
                if ($destino !== '') {
                    $destinos[$destino] = $destino;
                }
                $code = trim((string) ($row['c_item'] ?? ''));
                $desc = trim((string) ($row['desc_embalaje'] ?? $row['n_item'] ?? ''));
                if ($desc === '-') {
                    $desc = '';
                }
                if ($code !== '') {
                    $embalajes[$code] = $code;
                }
                if ($code === '' && $destino === '') {
                    continue;
                }
                $embalajesDetalle[] = [
                    'key' => (string) ($row['key'] ?? ''),
                    'destino' => $destino,
                    'c_item' => $code,
                    'descripcion' => $desc,
                    'etiqueta' => trim((string) ($row['etiqueta'] ?? '')),
                    'pedido' => trim((string) ($row['pedido'] ?? '')),
                    'calibres' => trim((string) ($row['calibres'] ?? '')),
                    'indications' => trim((string) ($row['indications'] ?? '')),
                ];
            }

            return [
                'destinos' => array_values($destinos),
                'embalajes' => array_values($embalajes),
                'embalajes_detalle' => $embalajesDetalle,
            ];
        };

        foreach ($rows as $lineId => $versions) {
            $latest = $versions
                ->filter(fn ($version) => (bool) ($version->publicada ?? false))
                ->sortByDesc('version')
                ->first()
                ?: $versions->sortByDesc('version')->first();
            if (! $latest) {
                continue;
            }

            $sheets = is_array($latest->sheets) ? $latest->sheets : [];
            $linePackSummaries = [];
            $packByProcess = [];
            foreach ($sheets as $sheet) {
                if (! is_array($sheet)) {
                    continue;
                }
                $packRows = isset($sheet['packagingSummary']) && is_array($sheet['packagingSummary'])
                    ? $sheet['packagingSummary']
                    : [];
                $linePackSummaries = array_merge($linePackSummaries, $packRows);

                $processNumbers = collect($sheet['lots'] ?? [])
                    ->map(fn ($lot) => trim((string) ($lot['numproceso'] ?? '')))
                    ->filter(fn ($num) => $num !== '')
                    ->unique()
                    ->values()
                    ->all();
                foreach ($processNumbers as $numproceso) {
                    $packByProcess[$numproceso] = array_merge($packByProcess[$numproceso] ?? [], $packRows);
                }
            }

            $summary = $summarize($linePackSummaries);
            $porProceso = [];
            foreach ($packByProcess as $numproceso => $packRows) {
                $porProceso[(string) $numproceso] = $summarize($packRows);
            }

            $out[(int) $lineId] = [
                ...$summary,
                'por_proceso' => $porProceso,
                'version' => (int) ($latest->version ?? 0),
                'publicada_en' => $latest->publicada_en?->toDateTimeString(),
                'publicada_por_name' => $latest->publicador?->name ?? null,
            ];
        }

        return $out;
    }

    private function availableRows(
        string $fecha,
        array $variedades,
        array $exportadoras,
        array $plannedNgs,
    ): Collection {
        return $this->inventory
            ->getAvailableLots([
                'id_empresa' => 1,
                'creacion_tipo' => 'RFG',
                'variedad' => $variedades,
                'exportadora' => $exportadoras,
                'fecha_from' => $fecha,
                'fecha_to' => $fecha,
                'exclude_n_g_recepcion' => $plannedNgs,
                'limit' => 5000,
            ])
            ->filter(function (array $row) use ($variedades, $exportadoras, $plannedNgs) {
                $ng = trim((string) ($row['n_g_recepcion'] ?? ''));
                if ($ng === '' || in_array($ng, $plannedNgs, true)) {
                    return false;
                }

                $variedad = trim((string) ($row['n_variedad'] ?? $row['variedad'] ?? ''));
                if ($variedades !== [] && ! in_array($variedad, $variedades, true)) {
                    return false;
                }

                $exportadora = trim((string) ($row['n_exportadora'] ?? $row['c_exportadora'] ?? ''));
                if ($exportadoras !== [] && ! in_array($exportadora, $exportadoras, true)) {
                    return false;
                }

                return true;
            })
            ->map(function (array $row) {
                $ng = trim((string) ($row['n_g_recepcion'] ?? ''));
                $variedad = trim((string) ($row['n_variedad'] ?? $row['variedad'] ?? ''));
                $exportadora = trim((string) ($row['n_exportadora'] ?? $row['c_exportadora'] ?? ''));
                $fechaRecepcion = $row['fecha_recepcion'] ?? null;
                if ($fechaRecepcion !== null && method_exists($fechaRecepcion, 'toDateString')) {
                    $fechaRecepcion = $fechaRecepcion->toDateString();
                }

                return [
                    'clave' => 'stock-'.$ng,
                    'n_g_recepcion' => $ng,
                    'numproceso' => '—',
                    'fecha_proceso' => null,
                    'cantidad_bins' => (int) round((float) ($row['cantidad_bins'] ?? 0)),
                    'peso_neto' => round((float) ($row['peso_neto'] ?? 0), 3),
                    'porcentaje_exportacion' => null,
                    'n_variedad' => $variedad !== '' ? $variedad : '—',
                    'n_exportadora' => $exportadora !== '' ? $exportadora : '(sin exportadora)',
                    'n_productor' => trim((string) ($row['n_productor'] ?? $row['csg_productor'] ?? '')) ?: '—',
                    'linea' => 'Sin línea',
                    'turno' => 'Sin turno',
                    'planned' => false,
                    'estado' => 'Disponible',
                    'detalle' => [
                        'productor' => trim((string) ($row['n_productor'] ?? $row['csg_productor'] ?? '')) ?: '—',
                        'exportadora' => $exportadora !== '' ? $exportadora : '(sin exportadora)',
                        'variedad' => $variedad !== '' ? $variedad : '—',
                        'fecha_proceso' => '—',
                        'fecha_recepcion' => $fechaRecepcion ?: '—',
                        'categoria' => trim((string) ($row['n_categoria'] ?? '')) ?: '—',
                        'nota_calidad' => trim((string) ($row['nota_calidad_sqlsrv'] ?? '')) ?: '—',
                        'centro_costo' => trim((string) ($row['c_centrocosto'] ?? '')) ?: '—',
                        'referencia' => trim((string) ($row['referencias_recepcion'] ?? '')) ?: '—',
                        'linea' => 'Sin línea',
                        'turno' => 'Sin turno',
                    ],
                ];
            })
            ->values();
    }

    private function groupRows(Collection $filas, array $publishedByLine = []): array
{
    return $filas
        ->groupBy('turno')
        ->map(function (Collection $turnoRows, string|int $turno) use ($publishedByLine): array {
            $lineas = $turnoRows
                ->groupBy('linea')
                ->map(function (Collection $lineaRows, string|int $linea) use ($publishedByLine): array {
                    $packingLineId = (int) ($lineaRows->first()['packing_line_id'] ?? 0);
                    $published = $publishedByLine[$packingLineId] ?? null;

                    $procesos = $lineaRows
                        ->groupBy(fn (array $fila): string => ($fila['planned'] ?? false)
                            ? (string) ($fila['numproceso'] ?? 'Sin número')
                            : 'Sin proceso')
                        ->map(function (Collection $procesoRows, string $proceso) use ($published): array {
                            $filaPlanned = $procesoRows->firstWhere('planned', true);
                            $avance = $filaPlanned['avance'] ?? null;
                            $estadoFolios = $filaPlanned['estado'] ?? null;
                            $porcentaje = $filaPlanned['porcentaje_avance'] ?? null;

                            $procesando = $estadoFolios === 'En proceso'
                                || ($estadoFolios === null && $avance !== null);

                            $procesado = $estadoFolios === 'Procesado'
                                || ($estadoFolios === null && $avance === null && $porcentaje !== null && (float) $porcentaje >= 100);

                            $destino = $filaPlanned['destino'] ?? '';
                            $embalaje = $filaPlanned['embalaje'] ?? null;
                            $instructivoVersionCambiado = (bool) ($filaPlanned['instructivo_version_cambiado'] ?? false);
                            $packFallback = [
                                'destinos' => $procesoRows->pluck('destino')->filter(fn ($v) => trim((string) $v) !== '')->map(fn ($v) => trim((string) $v))->unique()->values()->all(),
                                'embalajes' => $procesoRows->pluck('embalaje')->filter(fn ($v) => trim((string) $v) !== '')->map(fn ($v) => trim((string) $v))->unique()->values()->all(),
                                'embalajes_detalle' => [],
                            ];

                            // Aplicar publicación solo a procesos planificados reales
                            $aplicaPublished = $published !== null && $proceso !== 'Sin proceso';
                            $publishedProcess = $aplicaPublished
                                ? ($published['por_proceso'][$proceso] ?? $published)
                                : null;
                            $destinos = $publishedProcess['destinos'] ?? $packFallback['destinos'];
                            $embalajes = $publishedProcess['embalajes'] ?? $packFallback['embalajes'];
                            $embalajesDetalle = $publishedProcess['embalajes_detalle'] ?? [];
                            $version = $aplicaPublished ? (int) ($published['version'] ?? 0) : 0;

                            if ($aplicaPublished) {
                                if ($destinos !== []) {
                                    $destino = implode(' · ', $destinos);
                                }
                                if ($embalajes !== []) {
                                    $embalaje = implode(' · ', $embalajes);
                                }
                                if ($version > 0) {
                                    $instructivoVersionCambiado = true;
                                }
                            } elseif ($destinos !== []) {
                                $destino = implode(' · ', $destinos);
                            }
                            if (! $aplicaPublished && $embalajes !== []) {
                                $embalaje = implode(' · ', $embalajes);
                            }

                            return [
                                'proceso' => $proceso,
                                'procesando' => $procesando,
                                'procesado' => $procesado,
                                'avance' => $avance,
                                'especie' => trim((string) ($procesoRows->first()['especie'] ?? '')),
                                'destino' => $destino,
                                'embalaje' => $embalaje,
                                'destinos' => $destinos,
                                'embalajes' => $embalajes,
                                'embalajes_detalle' => $embalajesDetalle,
                                'instructivo_version' => $version,
                                'instructivo_version_cambiado' => $instructivoVersionCambiado,
                                'porcentaje_avance' => $porcentaje,
                                'kilos_planificados' => $filaPlanned['kilos_planificados'] ?? 0.0,
                                'kilos_vaciados' => $filaPlanned['kilos_vaciados'] ?? 0.0,
                                'kilos_procesados' => $filaPlanned['kilos_procesados'] ?? 0.0,
                                'avance_fuente' => $filaPlanned['avance_fuente'] ?? 'unitec',
                                ...$this->summarizeRows($procesoRows),
                                'filas' => $procesoRows
                                    ->sort(fn (array $a, array $b): int => $this->compareFilas($a, $b))
                                    ->values()
                                    ->all(),
                            ];
                        })
                        ->sort(fn (array $a, array $b): int => $this->comparePriority($a, $b)
                            ?: $this->compareGroupLabels($a['proceso'], $b['proceso'], 'Sin proceso'))
                        ->values()
                        ->all();

                    return [
                        'linea' => (string) $linea,
                        'procesando' => collect($procesos)->contains('procesando', true),
                        ...$this->summarizeRows($lineaRows),
                        'procesos' => $procesos,
                    ];
                })
                ->sort(fn (array $a, array $b): int => $this->comparePriority($a, $b)
                    ?: $this->compareGroupLabels($a['linea'], $b['linea'], 'Sin línea'))
                ->values()
                ->all();

            return [
                'turno' => (string) $turno,
                'procesando' => collect($lineas)->contains('procesando', true),
                ...$this->summarizeRows($turnoRows),
                'lineas' => $lineas,
            ];
        })
        ->sort(fn (array $a, array $b): int => $this->comparePriority($a, $b)
            ?: $this->compareGroupLabels($a['turno'], $b['turno'], 'Sin turno'))
        ->values()
        ->all();
}

private function summarizeRows(Collection $rows): array
{
    $planificados = $rows->where('planned', true)->count();

    return [
        'lotes' => $rows->count(),
        'kilos' => round((float) $rows->sum('peso_neto'), 3),
        'bins' => (int) $rows->sum('cantidad_bins'),
        'planificados' => $planificados,
        'disponibles' => $rows->count() - $planificados,
    ];
}

    private function comparePriority(array $a, array $b): int
    {
        $aPriority = ! empty($a['procesando']) ? 0 : 1;
        $bPriority = ! empty($b['procesando']) ? 0 : 1;

        return $aPriority <=> $bPriority;
    }

    private function compareFilas(array $a, array $b): int
    {
        if (! empty($a['planned']) && ! empty($b['planned'])) {
            return ((int) ($a['orden'] ?? 0)) <=> ((int) ($b['orden'] ?? 0))
                ?: $this->compareGroupLabels($a['n_g_recepcion'], $b['n_g_recepcion'], '');
        }

        return $this->compareGroupLabels($a['n_g_recepcion'], $b['n_g_recepcion'], '');
    }

    private function compareGroupLabels(mixed $a, mixed $b, string $empty): int
    {
        $aText = trim((string) $a);
        $bText = trim((string) $b);
        $aEmpty = $aText === '' || $aText === '—' || $aText === $empty;
        $bEmpty = $bText === '' || $bText === '—' || $bText === $empty;

        if ($aEmpty !== $bEmpty) {
            return $aEmpty ? 1 : -1;
        }

        return strnatcasecmp($aText, $bText);
    }

    private function resumen(Collection $planificados, Collection $disponibles): array
    {
        return [
            'kilos' => round((float) $planificados->sum('peso_neto') + (float) $disponibles->sum('peso_neto'), 3),
            'bins' => (int) ($planificados->sum('cantidad_bins') + $disponibles->sum('cantidad_bins')),
            'lotes' => $planificados->count() + $disponibles->count(),
            'planificados' => [
                'lotes' => $planificados->count(),
                'kilos' => round((float) $planificados->sum('peso_neto'), 3),
                'bins' => (int) $planificados->sum('cantidad_bins'),
            ],
            'disponibles' => [
                'lotes' => $disponibles->count(),
                'kilos' => round((float) $disponibles->sum('peso_neto'), 3),
                'bins' => (int) $disponibles->sum('cantidad_bins'),
            ],
        ];
    }

    private function estado(mixed $estado): string
    {
        $estado = trim((string) $estado);

        return in_array($estado, ['todo', 'planificado', 'procesado', 'sin_planificar'], true) ? $estado : 'todo';
    }

    private function applyEstado(Collection $filas, string $estado, bool $planned): Collection
    {
        if ($estado === 'planificado') {
            return $planned ? $filas->where('estado', 'Planificado') : collect();
        }

        if ($estado === 'procesado') {
            return $planned ? $filas->where('estado', 'Procesado') : collect();
        }

        if ($estado === 'sin_planificar') {
            return $planned ? collect() : $filas;
        }

        return $filas;
    }

    private function lineOptions(): array
    {
        return PackingLine::query()
            ->where('activo', true)
            ->orderBy('nombre')
            ->get(['id', 'nombre'])
            ->map(fn ($linea) => ['value' => (string) $linea->id, 'label' => (string) $linea->nombre])
            ->all();
    }

    private function shiftOptions(): array
    {
        return Shift::query()
            ->where('activo', true)
            ->orderBy('hora_inicio')
            ->orderBy('nombre')
            ->get(['id', 'codigo', 'nombre'])
            ->map(fn ($turno) => [
                'value' => (string) $turno->id,
                'label' => trim((string) ($turno->nombre ?? $turno->codigo ?? '')) ?: (string) $turno->codigo,
            ])
            ->all();
    }

    private function values(mixed $values): array
    {
        if ($values === null || $values === '') {
            return [];
        }

        if (! is_array($values)) {
            $values = [$values];
        }

        return collect($values)
            ->flatMap(fn ($value) => preg_split('/\s*,\s*/', (string) $value) ?: [])
            ->map(fn ($value) => trim($value))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
