<?php

namespace App\Services\Garces\PalletBox;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SqlServerReader
{
    /**
     * Columnas deseadas de la vista de cabeceras (inventario/resumen).
     * Se cruzan con las que realmente existen en la vista configurada.
     */
    private const CABECERA_COLUMNS = [
        'folio',
        'fecha_produccion',
        'id_especie',
        'n_especie',
        'id_variedad',
        'n_variedad',
        'id_embalaje',
        'c_embalaje',
        'n_embalaje',
        'c_envase',
        'id_contenedor',
        'c_contenedor',
        'n_contenedor',
        'id_categoria',
        'c_categoria',
        'n_categoria',
        't_categoria',
        'id_etiqueta',
        'c_etiqueta',
        'n_etiqueta',
        'id_altura',
        'cantidad',
        'peso_neto',
        'Nota_Calidad',
        'id_exportadora',
        'c_exportadora',
        'n_exportadora',
    ];

    public function connection(): string
    {
        return (string) config('services.termo.auto_consumption.conexion', 'sqlsrv');
    }

    public function viewCabecera(): string
    {
        return (string) config('services.garces_pallet_box.sqlsrv_view', 'V_PKG_Stock_Inventario');
    }

    public function viewSalidas(): string
    {
        return (string) config('services.termo.sqlsrv_view', 'V_PKG_Produccion_Salidas_XXX');
    }

    /**
     * @return Collection<int,object>
     */
    public function getCabeceras(array $folios = []): Collection
    {
        $view = $this->viewCabecera();
        $folios = array_values(array_unique(array_map(fn ($f) => trim((string) $f), $folios)));
        $folios = array_values(array_filter($folios, fn ($f) => $f !== ''));
        $columns = $this->availableColumns($view, self::CABECERA_COLUMNS);

        if (! in_array('folio', $columns, true)) {
            Log::error('GARCES_PALLETBOX_SQLSRV_CAB', [
                'error' => 'La vista no expone la columna folio.',
                'view' => $view,
            ]);

            return collect();
        }

        $groupBy = [];
        foreach ($columns as $col) {
            if (in_array($col, ['cantidad', 'peso_neto'], true)) {
                continue;
            }
            $groupBy[] = $col;
        }

        $aggSelect = implode(",\n                           ", array_map(function ($col) use ($columns) {
            if ($col === 'cantidad') {
                return 'SUM(cantidad) AS cantidad';
            }
            if ($col === 'peso_neto') {
                return 'SUM(peso_neto) AS peso_neto';
            }

            return $col;
        }, $columns));

        $groupByClause = implode(', ', $groupBy);

        // id_g_produccion no existe en todas las vistas (p. ej. V_PKG_Stock_Inventario),
        // así que se ordena por la primera columna de orden disponible.
        $orderColumn = $this->orderColumn($view);
        $orderClause = $orderColumn !== null ? "ORDER BY MAX({$orderColumn}) DESC" : '';

        try {
            if ($folios !== []) {
                $folios = array_values(array_unique(array_map(fn ($f) => trim((string) $f), $folios)));
                $placeholders = implode(',', array_fill(0, count($folios), '?'));

                $rows = DB::connection($this->connection())->select(
                    <<<SQL
                    SELECT TOP 5000
                           $aggSelect
                      FROM {$view}
                     WHERE folio IN ({$placeholders})
                     --AND  creacion_tipo in ('PRN','REI','RCL','RPL')
                     GROUP BY $groupByClause
                     $orderClause
                    SQL,
                    $folios
                );
                //, 'RPL','REI','RCL'
            } else {
                $rows = DB::connection($this->connection())->select(
                    <<<SQL
                    SELECT TOP 500
                           $aggSelect
                      FROM {$view}
                     GROUP BY $groupByClause
                     $orderClause
                    SQL
                );
            }
        } catch (\Throwable $e) {
            Log::error('GARCES_PALLETBOX_SQLSRV_CAB', [
                'error' => $e->getMessage(),
                'view' => $view,
            ]);

            return collect();
        }

        $cabeceras = collect($rows)->filter(fn ($r) => ! empty($r->folio))->values();

        // Folios ya despachados: no están en inventario, se buscan por folio
        // exacto en la vista de salidas de producción.
        if ($folios !== []) {
            $found = $cabeceras->pluck('folio')->map(fn ($f) => trim((string) $f))->filter()->unique()->all();
            $missing = array_values(array_diff($folios, $found));

            if ($missing !== []) {
                $cabeceras = $cabeceras->concat($this->getCabecerasSalidas($missing))->values();
            }
        }

        Log::info('GarcesPalletBoxService: getCabeceras', [
            'view' => $view,
            'count' => $cabeceras->count(),
        ]);
        return $cabeceras;
    }

    /**
     * Cabeceras de folios rezagados (despachados) desde la vista de salidas.
     *
     * @return Collection<int,object>
     */
    public function getCabecerasSalidas(array $folios): Collection
    {
        $folios = array_values(array_unique(array_map(fn ($f) => trim((string) $f), $folios)));
        $folios = array_values(array_filter($folios, fn ($f) => $f !== ''));

        if ($folios === []) {
            return collect();
        }

        $view = $this->viewSalidas();
        $placeholders = implode(',', array_fill(0, count($folios), '?'));

        try {
            $rows = DB::connection($this->connection())->select(
                <<<SQL
                SELECT folio,
                       MIN(fecha_produccion) AS fecha_produccion,
                       MAX(id_especie) AS id_especie,
                       MAX(c_especie) AS c_especie,
                       MAX(n_especie) AS n_especie,
                       MAX(id_variedad) AS id_variedad,
                       MAX(c_variedad) AS c_variedad,
                       MAX(n_variedad) AS n_variedad,
                       MAX(id_embalaje) AS id_embalaje,
                       MAX(c_embalaje) AS c_embalaje,
                       MAX(n_embalaje) AS n_embalaje,
                       MAX(id_contenedor) AS id_contenedor,
                       MAX(c_contenedor) AS c_contenedor,
                       MAX(n_contenedor) AS n_contenedor,
                       MAX(c_contenedor) AS c_envase,
                       MAX(id_categoria) AS id_categoria,
                       MAX(n_categoria) AS n_categoria,
                       MAX(t_categoria) AS t_categoria,
                       MAX(id_calibre) AS id_calibre,
                       MAX(c_calibre) AS c_calibre,
                       MAX(n_calibre) AS n_calibre,
                       MAX(c_productor) AS c_productor,
                       MAX(n_productor) AS n_productor,
                       MAX(id_etiqueta) AS id_etiqueta,
                       MAX(c_etiqueta) AS c_etiqueta,
                       MAX(n_etiqueta) AS n_etiqueta,
                       MAX(id_altura) AS id_altura,
                       SUM(cantidad) AS cantidad,
                       SUM(peso_neto) AS peso_neto,
                       MAX(NotaCalidad) AS Nota_Calidad,
                       MAX(id_exportadora) AS id_exportadora,
                       MAX(c_exportadora) AS c_exportadora,
                       MAX(n_exportadora) AS n_exportadora,
                       MAX(id_empresa) AS id_empresa,
                       MAX(numero_g_produccion) AS numero_g_produccion
                  FROM {$view}
                 WHERE folio IN ({$placeholders})
                 GROUP BY folio
                SQL,
                $folios
            );
        } catch (\Throwable $e) {
            Log::error('GARCES_PALLETBOX_SQLSRV_CAB_SALIDAS', [
                'error' => $e->getMessage(),
                'view' => $view,
            ]);

            return collect();
        }

        return collect($rows)->filter(fn ($r) => ! empty($r->folio))->values();
    }

    /**
     * @return Collection<int,object>
     */
    public function getDetalles(array $folios = []): Collection
    {
        $conn = $this->connection();
        $rows = [];
        $folios = array_values(array_filter(
            array_unique(array_map(fn ($f) => trim((string) $f), $folios)),
            fn ($f) => $f !== ''
        ));

        try {
            if ($folios !== []) {
                $placeholders = implode(',', array_fill(0, count($folios), '?'));

                $rows = DB::connection($conn)->select(
                    <<<SQL
                    SELECT
                           c.ncaja AS idCaja,
                           d.n_g_proceso AS numeroProceso,
                           d.recepciones_trazabilidad AS lote,
                           d.c_productor_original AS productorReal,
                           d.c_productor AS productor,
                           (SELECT id_variedad FROM PRO_P_Variedades as pv WHERE pv.codigo=d.c_variedad_original) AS variedadReal,
                           d.id_variedad AS variedadComercial,
                           d.fecha_produccion AS fechaEmbalaje,
                           d.c_calibre AS calibre,
                           d.cantidad AS cajas,
                           d.peso_std_embalaje AS kilos,
                           '' AS clasificacion,
                           d.id_categoria AS categoria,
                           d.id_etiqueta AS etiqueta,
                           d.folio,
                           d.nota_calidad,
                           d.n_g_recepcion,
                           d.recepciones_trazabilidad
                      FROM V_PKG_Cajas AS c
                      INNER JOIN V_PKG_Stock_Inventario AS d ON c.id_pkg_stock_det = d.id_pkg_stock_det
                     WHERE c.folio IN ({$placeholders})
                    SQL,
                    $folios
                );
            } else {
                $rows = DB::connection($conn)->select(
                    <<<'SQL'
                    SELECT
                           c.ncaja AS idCaja,
                           d.n_g_proceso AS numeroProceso,
                           d.recepciones_trazabilidad AS lote,
                           d.c_productor_original AS productorReal,
                           d.c_productor AS productor,
                            (SELECT id_variedad FROM PRO_P_Variedades as pv WHERE pv.codigo=d.c_variedad_original) AS variedadReal,
                           d.id_variedad AS variedadComercial,
                           d.fecha_produccion AS fechaEmbalaje,
                           d.c_calibre AS calibre,
                            d.cantidad AS cajas,
                           d.peso_std_embalaje AS kilos,
                           '' AS clasificacion,
                           d.id_categoria AS categoria,
                           d.id_etiqueta AS etiqueta,
                           d.folio,
                           d.nota_calidad,
                           d.n_g_recepcion
                      FROM V_PKG_Cajas AS c
                      INNER JOIN V_PKG_Stock_Inventario AS d ON c.id_pkg_stock_det = d.id_pkg_stock_det
                    SQL
                );
            }
        } catch (\Throwable $e) {
            Log::error('GARCES_PALLETBOX_SQLSRV_DET', [
                'error' => $e->getMessage(),
            ]);
        }

        $detalles = collect($rows)->filter(fn ($r) => ! empty($r->folio))->values();

        if ($folios !== []) {
            $found = $detalles->pluck('folio')->map(fn ($f) => trim((string) $f))->filter()->unique()->all();
            $missing = array_values(array_diff($folios, $found));

            if ($missing !== []) {
                $detalles = $detalles->concat($this->getDetallesSalidas($missing))->values();
            }

            if ($detalles->isEmpty()) {
                $detalles = $this->getDetallesFallback($folios);
            }
        }
        Log::info('GarcesPalletBoxService: getDetalles', [
            'count' => count($detalles),
            'fallback' => $detalles->isEmpty() ? 'yes' : 'no',
        ]);
        return $detalles;
    }

    /**
     * Detalle de cajas de folios rezagados (despachados) desde las tablas
     * históricas de stock, usando la vista de salidas para los datos del folio.
     *
     * @return Collection<int,object>
     */
    public function getDetallesSalidas(array $folios): Collection
    {
        $conn = $this->connection();
        $folios = array_values(array_filter(
            array_unique(array_map(fn ($f) => trim((string) $f), $folios)),
            fn ($f) => $f !== ''
        ));

        if ($folios === []) {
            return collect();
        }

        $view = $this->viewSalidas();
        $placeholders = implode(',', array_fill(0, count($folios), '?'));

        try {
            $headers = DB::connection($conn)->select(
                <<<SQL
                SELECT folio,
                       MAX(numero_g_produccion) AS numero_g_produccion,
                       MAX(c_productor) AS c_productor,
                       MAX(n_productor) AS n_productor,
                       MAX(id_variedad) AS id_variedad,
                       MAX(c_calibre) AS c_calibre,
                       MAX(id_categoria) AS id_categoria,
                       MAX(id_etiqueta) AS id_etiqueta,
                       MAX(peso_std_embalaje) AS peso_std_embalaje,
                       MAX(ngd_recepcion) AS ngd_recepcion
                  FROM {$view}
                 WHERE folio IN ({$placeholders})
                 GROUP BY folio
                SQL,
                $folios
            );

            $rows = DB::connection($conn)->select(
                <<<SQL
                SELECT c.ncaja AS idCaja,
                       d.recepciones_trazabilidad AS lote,
                       d.fecha_produccion AS fechaEmbalaje,
                       d.cantidad AS cajas,
                       '' AS clasificacion,
                       d.id_pro_p_categorias AS categoria,
                       d.id_pro_p_etiquetas AS etiqueta,
                       d.folio,
                       d.Nota_Calidad AS nota_calidad,
                       d.recepciones_trazabilidad AS n_g_recepcion
                  FROM PKG_Stock_Det AS d
                  INNER JOIN PKG_Stock_Cajas AS c ON c.id_pkg_stock_det_creacion = d.id
                 WHERE d.folio IN ({$placeholders})
                 ORDER BY d.folio, c.ncaja
                SQL,
                $folios
            );
        } catch (\Throwable $e) {
            Log::error('GARCES_PALLETBOX_SQLSRV_DET_SALIDAS', [
                'error' => $e->getMessage(),
                'view' => $view,
            ]);

            return collect();
        }

        $headersByFolio = collect($headers)->keyBy(fn ($h) => trim((string) $h->folio));

        return collect($rows)
            ->filter(fn ($r) => ! empty($r->folio))
            ->map(function ($row) use ($headersByFolio) {
                $folio = trim((string) $row->folio);
                $header = $headersByFolio->get($folio);

                $row->folio = $folio;
                $row->numeroProceso = $header->numero_g_produccion ?? '';
                $productor = $header->n_productor ?? ($header->c_productor ?? '');
                $row->productorReal = $productor;
                $row->productor = $productor;
                $row->variedadReal = $header->id_variedad ?? '';
                $row->variedadComercial = $header->id_variedad ?? '';
                $row->calibre = $header->c_calibre ?? '';
                $row->categoria = $row->categoria ?: ($header->id_categoria ?? '');
                $row->etiqueta = $row->etiqueta ?: ($header->id_etiqueta ?? '');
                $row->kilos = $header->peso_std_embalaje ?? 0;

                return $row;
            })
            ->values();
    }

    /**
     * @return Collection<int,object>
     */
    public function getDetallesFallback(array $folios = []): Collection
    {
        if ($folios === []) {
            return collect();
        }

        $conn = $this->connection();
        $folios = array_values(array_unique(array_map(fn ($f) => trim((string) $f), $folios)));
        $placeholders = implode(',', array_fill(0, count($folios), '?'));

        try {
            $rows = DB::connection($conn)->select(
                <<<SQL
                SELECT * FROM (
                    SELECT
                           LEFT(d.folio, LEN(d.folio) - 1) AS idCaja,
                           d.n_g_proceso AS numeroProceso,
                           d.recepciones_trazabilidad AS lote,
                           d.c_productor_original AS productorReal,
                           d.c_productor AS productor,
                           (SELECT id_variedad FROM PRO_P_Variedades as pv WHERE pv.codigo=d.c_variedad_original) AS variedadReal,
                           d.id_variedad AS variedadComercial,
                           d.fecha_produccion AS fechaEmbalaje,
                           d.c_calibre AS calibre,
                           d.cantidad AS cajas,
                           d.peso_neto AS kilos,
                           '' AS clasificacion,
                           d.id_categoria AS categoria,
                           d.id_etiqueta AS etiqueta,
                           d.folio,
                           d.nota_calidad,
                           d.n_g_recepcion,
                           ROW_NUMBER() OVER (PARTITION BY d.folio ORDER BY d.fecha_produccion DESC) AS rn
                      FROM V_PKG_Stock_Inventario AS d
                     WHERE d.folio IN ({$placeholders})
                ) t
                WHERE t.rn = 1
                SQL,
                $folios
            );
        } catch (\Throwable $e) {
            Log::error('GARCES_PALLETBOX_SQLSRV_DET_FALLBACK', [
                'error' => $e->getMessage(),
            ]);

            return collect();
        }

        return collect($rows)->filter(fn ($r) => ! empty($r->folio))->values();
    }

    /**
     * Primera columna de orden que existe en la vista.
     */
    private function orderColumn(string $view): ?string
    {
        foreach (['id_g_produccion', 'id_pkg_stock_det', 'id_pkg_stock'] as $candidate) {
            try {
                $rows = DB::connection($this->connection())->select(
                    'SELECT TOP 1 COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = ? AND COLUMN_NAME = ?',
                    [$view, $candidate]
                );
            } catch (\Throwable) {
                return null;
            }

            if ($rows !== []) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Columnas de $wanted que existen realmente en la tabla/vista indicada.
     */
    private function availableColumns(string $table, array $wanted): array
    {
        try {
            $rows = DB::connection($this->connection())->select(
                'SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = ?',
                [$table]
            );
        } catch (\Throwable $e) {
            Log::warning('GARCES_PALLETBOX_SQLSRV_COLUMNS', [
                'error' => $e->getMessage(),
                'table' => $table,
            ]);

            return $wanted;
        }

        $available = array_map(fn ($r) => (string) $r->COLUMN_NAME, $rows);

        if ($available === []) {
            Log::warning('GARCES_PALLETBOX_SQLSRV_COLUMNS', [
                'error' => 'No se pudieron resolver columnas.',
                'table' => $table,
            ]);

            return $wanted;
        }

        $missing = array_values(array_diff($wanted, $available));

        if ($missing !== []) {
            Log::warning('GARCES_PALLETBOX_SQLSRV_COLUMNS_FALTANTES', [
                'table' => $table,
                'missing' => $missing,
            ]);
        }

        return array_values(array_intersect($wanted, $available));
    }
}
