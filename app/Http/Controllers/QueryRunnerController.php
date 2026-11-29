<?php

namespace App\Http\Controllers;

use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class QueryRunnerController extends Controller
{
    private const MAX_ROWS = 1000;

    private const ALLOWED_DRIVERS = ['sqlite', 'mysql', 'mariadb', 'pgsql', 'sqlsrv'];

    public function index(Request $request): Response
    {
        $this->authorizeAdmin($request);

        $connections = $this->connections();
        $default = config('database.default');

        return $this->render([
            'connection' => $connections->contains('name', $default) ? $default : ($connections->first()['name'] ?? ''),
            'sql' => '',
            'limit' => 200,
        ]);
    }

    public function run(Request $request): Response
    {
        $this->authorizeAdmin($request);

        $data = $request->validate([
            'connection' => ['required', 'string'],
            'sql' => ['required', 'string', 'max:20000'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_ROWS],
        ]);

        $connection = (string) $data['connection'];
        $sql = trim((string) $data['sql']);
        $limit = (int) ($data['limit'] ?? 200);

        if (! $this->connections()->contains('name', $connection)) {
            return $this->render([
                'connection' => $connection,
                'sql' => $sql,
                'limit' => $limit,
                'error' => 'La conexión seleccionada no está disponible.',
            ]);
        }

        $sql = trim($sql);
        $sql = ltrim($sql, "; \t\n\r\0\x0B");
        $sql = rtrim($sql, "; \t\n\r\0\x0B");
        $normalizedSql = $this->normalizedSql($sql);

        if (! preg_match('/^\s*(select|with)\b/i', $normalizedSql)) {
            return $this->render([
                'connection' => $connection,
                'sql' => $sql,
                'limit' => $limit,
                'error' => 'Solo se permiten consultas SELECT o WITH.',
            ]);
        }

        if (str_contains($normalizedSql, ';')
            || preg_match('/\b(insert|update|delete|drop|truncate|alter|create|grant|revoke|exec|execute|call|merge|attach|detach|pragma|shutdown|backup|restore)\b/i', $normalizedSql)
            || preg_match('/\binto\b/i', $normalizedSql)
            || preg_match('/\bfor\s+update\b/i', $normalizedSql)) {
            return $this->render([
                'connection' => $connection,
                'sql' => $sql,
                'limit' => $limit,
                'error' => 'La consulta debe ser de solo lectura. No se permiten sentencias de escritura ni múltiples consultas.',
            ]);
        }

        $startedAt = microtime(true);
        $rows = [];
        $error = null;

        try {
            $rows = DB::connection($connection)->select($sql);
        } catch (QueryException $exception) {
            $error = 'Error al ejecutar la consulta: '.$exception->getMessage();
        }

        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
        $total = count($rows);
        $visibleRows = array_slice($rows, 0, $limit);
        $columns = [];

        foreach ($visibleRows as $row) {
            foreach (array_keys((array) $row) as $column) {
                if (! in_array($column, $columns, true)) {
                    $columns[] = $column;
                }
            }
        }

        return $this->render([
            'connection' => $connection,
            'sql' => $sql,
            'limit' => $limit,
            'columns' => $columns,
            'rows' => collect($visibleRows)
                ->map(fn ($row) => collect((array) $row)
                    ->map(fn ($value) => $this->normalizeValue($value))
                    ->all())
                ->all(),
            'error' => $error,
            'meta' => [
                'row_count' => count($visibleRows),
                'total_rows' => $total,
                'truncated' => $total > count($visibleRows),
                'duration_ms' => $durationMs,
            ],
        ]);
    }

    protected function render(array $props = []): Response
    {
        return Inertia::render('Admin/QueryRunner/Index', array_merge([
            'connections' => $this->connections(),
            'connection' => '',
            'sql' => '',
            'limit' => 200,
            'columns' => [],
            'rows' => [],
            'error' => null,
            'meta' => null,
        ], $props));
    }

    protected function connections()
    {
        return collect(config('database.connections', []))
            ->map(fn ($config, $name) => [
                'name' => (string) $name,
                'label' => Str::headline((string) $name),
                'driver' => strtoupper((string) ($config['driver'] ?? '')),
                'database' => (string) ($config['database'] ?? ''),
            ])
            ->filter(fn ($connection) => in_array(strtolower($connection['driver']), self::ALLOWED_DRIVERS, true))
            ->values();
    }

    protected function normalizedSql(string $sql): string
    {
        $sql = preg_replace('/--[^\r\n]*/', ' ', $sql) ?? $sql;
        $sql = preg_replace('#/\*.*?\*/#s', ' ', $sql) ?? $sql;
        $sql = preg_replace("/'(?:''|[^'])*'/", "''", $sql) ?? $sql;
        $sql = preg_replace('/"(?:\\"\\"|[^"])*"/', '""', $sql) ?? $sql;

        return trim($sql);
    }

    protected function normalizeValue($value)
    {
        if ($value === null || is_scalar($value)) {
            return $value;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        if ($value instanceof \BackedEnum) {
            return $value->value;
        }

        if (is_object($value) && method_exists($value, '__toString')) {
            return (string) $value;
        }

        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: null;
    }

    protected function authorizeAdmin(Request $request): void
    {
        $user = $request->user();
        $isAdmin = $user
            && method_exists($user, 'hasRole')
            && $user->hasRole(['Admin', 'Administrador']);

        abort_unless($isAdmin, 403);
    }
}
