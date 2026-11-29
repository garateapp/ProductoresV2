import React from 'react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, useForm, usePage } from '@inertiajs/react';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/Components/ui/table';
import { Textarea } from '@/Components/ui/textarea';

const formatCell = (value) => {
  if (value === null || value === undefined) return 'NULL';
  if (typeof value === 'object') return JSON.stringify(value);
  return String(value);
};

export default function QueryRunnerIndex({
  connections = [],
  connection = '',
  sql = '',
  limit = 200,
  columns = [],
  rows = [],
  error = null,
  meta = null,
}) {
  const { auth } = usePage().props;
  const form = useForm({
    connection: connection || connections[0]?.name || '',
    sql: sql || '',
    limit: limit || 200,
  });

  const submit = (event) => {
    event.preventDefault();
    form.post(route('admin.query-runner.run'), {
      preserveScroll: true,
      preserveState: true,
    });
  };

  const selectedConnection = connections.find((item) => item.name === form.data.connection);

  return (
    <AuthenticatedLayout
      user={auth.user}
      header={<h2 className="font-semibold text-xl text-gray-800 leading-tight">Consultas SQL</h2>}
    >
      <Head title="Consultas SQL" />

      <div className="py-8">
        <div className="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
          <Card>
            <CardHeader>
              <CardTitle>Nueva consulta</CardTitle>
            </CardHeader>
            <CardContent>
              <form className="space-y-4" onSubmit={submit}>
                <div className="grid grid-cols-1 gap-4 md:grid-cols-[2fr_1fr]">
                  <div>
                    <Label htmlFor="connection">Conexión</Label>
                    <Select
                      value={form.data.connection || 'none'}
                      onValueChange={(value) => form.setData('connection', value)}
                    >
                      <SelectTrigger id="connection">
                        <SelectValue placeholder="Seleccione una conexión" />
                      </SelectTrigger>
                      <SelectContent>
                        {connections.map((item) => (
                          <SelectItem key={item.name} value={item.name}>
                            {item.label} · {item.driver} · {item.database || 'sin base'}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                    {form.errors.connection && (
                      <p className="mt-1 text-xs text-red-600">{form.errors.connection}</p>
                    )}
                  </div>

                  <div>
                    <Label htmlFor="limit">Máximo de filas</Label>
                    <Input
                      id="limit"
                      type="number"
                      min="1"
                      max="1000"
                      value={form.data.limit}
                      onChange={(event) => form.setData('limit', event.target.value)}
                    />
                    {form.errors.limit && (
                      <p className="mt-1 text-xs text-red-600">{form.errors.limit}</p>
                    )}
                  </div>
                </div>

                <div>
                  <Label htmlFor="sql">Query</Label>
                  <Textarea
                    id="sql"
                    value={form.data.sql}
                    onChange={(event) => form.setData('sql', event.target.value)}
                    placeholder="SELECT * FROM tabla WHERE ..."
                    className="h-56 font-mono text-xs"
                    spellCheck={false}
                  />
                  {form.errors.sql && (
                    <p className="mt-1 text-xs text-red-600">{form.errors.sql}</p>
                  )}
                </div>

                <div className="flex flex-wrap items-center gap-3">
                  <Button type="submit" disabled={form.processing || !form.data.sql.trim()}>
                    {form.processing ? 'Ejecutando...' : 'Ejecutar'}
                  </Button>
                  <Button
                    type="button"
                    variant="outline"
                    disabled={form.processing}
                    onClick={() => form.reset('sql')}
                  >
                    Limpiar query
                  </Button>
                  <span className="text-xs text-gray-500">
                    Solo lectura: SELECT/WITH. Máximo 1000 filas.
                  </span>
                </div>
              </form>
            </CardContent>
          </Card>

          {selectedConnection && (
            <div className="text-xs text-gray-500">
              Conexión actual: {selectedConnection.label} · {selectedConnection.driver} ·{' '}
              {selectedConnection.database || 'sin base'}
            </div>
          )}

          {error && (
            <div className="rounded-md border border-red-200 bg-red-50 p-4 text-sm text-red-700">
              {error}
            </div>
          )}

          {meta && !error && (
            <div className="text-sm text-gray-600">
              {meta.row_count} filas mostradas
              {meta.truncated ? ` de ${meta.total_rows}` : ''} · {meta.duration_ms} ms
            </div>
          )}

          <Card>
            <CardHeader>
              <CardTitle>Resultados</CardTitle>
            </CardHeader>
            <CardContent>
              {columns.length > 0 ? (
                <Table className="min-w-max table-auto">
                  <TableHeader>
                    <TableRow>
                      <TableHead className="w-12">#</TableHead>
                      {columns.map((column) => (
                        <TableHead key={column} className="whitespace-nowrap">
                          {column}
                        </TableHead>
                      ))}
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {rows.map((row, index) => (
                      <TableRow key={index}>
                        <TableCell className="text-xs text-gray-500">{index + 1}</TableCell>
                        {columns.map((column) => (
                          <TableCell key={column} className="whitespace-nowrap font-mono text-xs">
                            {formatCell(row[column])}
                          </TableCell>
                        ))}
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              ) : (
                <p className="text-sm text-gray-500">
                  Ejecuta una consulta SELECT para ver los resultados aquí.
                </p>
              )}
            </CardContent>
          </Card>
        </div>
      </div>
    </AuthenticatedLayout>
  );
}
