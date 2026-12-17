import React, { useEffect, useState } from 'react'
import { router, usePage } from '@inertiajs/react'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout'
import { Button } from '@/Components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card'
import { Input } from '@/Components/ui/input'
import { Label } from '@/Components/ui/label'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/Components/ui/table'

const formatNumber = (value, digits = 2) =>
  Number(value || 0).toLocaleString('es-CL', { maximumFractionDigits: digits })

const formatDate = (value) => {
  if (!value) return '—'
  const date = new Date(String(value).replace(' ', 'T'))
  return Number.isNaN(date.getTime()) ? String(value) : date.toLocaleDateString('es-CL')
}

const formatDateTime = (value) => {
  if (!value) return ''
  const date = new Date(String(value).replace(' ', 'T'))
  return Number.isNaN(date.getTime()) ? String(value) : date.toLocaleString('es-CL')
}

export default function FolioDeductionsIndex({ rows, filters, especies, turnos }) {
  const { props } = usePage()
  const flash = props?.flash || {}

  const [form, setForm] = useState({
    q: filters?.q || '',
    especie: filters?.especie || '',
    desde: filters?.desde || '',
    hasta: filters?.hasta || '',
    turno: filters?.turno || '',
  })

  const applyFilters = (e) => {
    e?.preventDefault()
    router.get(route('integrations.folio-deductions.index'), form, { preserveState: true, replace: true })
  }

  const exportExcel = async () => {
    try {
      const response = await window.axios.post(
        route('integrations.folio-deductions.export-excel'),
        form,
        { responseType: 'blob' }
      )

      const url = window.URL.createObjectURL(new Blob([response.data]))
      const link = document.createElement('a')
      link.href = url
      link.download = response.headers['content-disposition']?.match(/filename="(.+)"/)?.[1] || 'Folios_Rebajados.xlsx'
      document.body.appendChild(link)
      link.click()
      document.body.removeChild(link)
      window.URL.revokeObjectURL(url)
    } catch (e) {
      const data = e.response?.data
      const detail = data && typeof data === 'object' ? (data.message || JSON.stringify(data)) : e.message
      window.alert(`No se pudo exportar Excel: ${detail}`)
    }
  }

  const rowsData = rows?.data || []

  return (
    <div className="container mx-auto space-y-6 py-10">
      <div>
        <h1 className="text-2xl font-bold text-gray-900">Folios Rebajados</h1>
        <p className="text-gray-600">
          Listado de folios rebajados desde folio_deductions con información del proceso (PKG_G_Produccion).
        </p>
      </div>

      {flash.success && (
        <div className="rounded border border-green-300 bg-green-50 px-4 py-3 text-sm text-green-800">{flash.success}</div>
      )}
      {flash.error && (
        <div className="rounded border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">{flash.error}</div>
      )}

      <Card>
        <CardHeader>
          <CardTitle>Filtros</CardTitle>
        </CardHeader>
        <CardContent>
          <form onSubmit={applyFilters} className="grid gap-4 md:grid-cols-5">
            <div className="space-y-1 md:col-span-2">
              <Label>Folio</Label>
              <Input
                value={form.q}
                onChange={(e) => setForm({ ...form, q: e.target.value })}
                placeholder="Buscar por folio"
              />
            </div>
            <div className="space-y-1">
              <Label>Especie</Label>
              <select
                className="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:ring-2 focus:ring-gray-900 focus:border-gray-900 outline-none"
                value={form.especie}
                onChange={(e) => setForm({ ...form, especie: e.target.value })}
              >
                <option value="">Todas</option>
                {(especies || []).map((e) => (
                  <option key={e} value={e}>{e}</option>
                ))}
              </select>
            </div>
            <div className="space-y-1">
              <Label>Desde</Label>
              <Input type="date" value={form.desde} onChange={(e) => setForm({ ...form, desde: e.target.value })} />
            </div>
            <div className="space-y-1">
              <Label>Hasta</Label>
              <Input type="date" value={form.hasta} onChange={(e) => setForm({ ...form, hasta: e.target.value })} />
            </div>
            <div className="space-y-1">
              <Label>Turno</Label>
              <select
                className="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:ring-2 focus:ring-gray-900 focus:border-gray-900 outline-none"
                value={form.turno}
                onChange={(e) => setForm({ ...form, turno: e.target.value })}
              >
                <option value="">Todos</option>
                {(turnos || []).map((t) => (
                  <option key={t.codigo} value={t.codigo}>
                    {t.codigo} - {t.nombre}
                  </option>
                ))}
              </select>
            </div>
            <div className="md:col-span-5 flex items-end gap-3">
              <Button type="submit">Buscar</Button>
              <Button type="button" variant="outline" onClick={exportExcel}>
                Exportar Excel
              </Button>
            </div>
          </form>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>Folios Rebajados ({formatNumber(rows?.total || 0, 0)})</CardTitle>
        </CardHeader>
        <CardContent>
          <div className="overflow-x-auto">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Folio</TableHead>
                  <TableHead>Cantidad</TableHead>
                  <TableHead>Fecha Escaneo</TableHead>
                  <TableHead>Especie</TableHead>
                  <TableHead>Fecha Proceso</TableHead>
                  <TableHead>N° Proceso</TableHead>
                  <TableHead>Turno</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {rowsData.length === 0 && (
                  <TableRow>
                    <TableCell colSpan={7} className="text-center text-gray-500">
                      No hay folios rebajados para los filtros seleccionados.
                    </TableCell>
                  </TableRow>
                )}
                {rowsData.map((row) => (
                  <TableRow key={row.id}>
                    <TableCell className="font-medium">{row.folio}</TableCell>
                    <TableCell className="text-right">{formatNumber(row.quantity, 0)}</TableCell>
                    <TableCell>{formatDateTime(row.scanned_at)}</TableCell>
                    <TableCell>{row.especie || '—'}</TableCell>
                    <TableCell>{formatDate(row.fecha_proceso)}</TableCell>
                    <TableCell>{row.numero_i || '—'}</TableCell>
                    <TableCell>{row.turno_codigo || '—'}</TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </div>
        </CardContent>
      </Card>
    </div>
  )
}

FolioDeductionsIndex.layout = (page) => (
  <AuthenticatedLayout children={page} header={<h2 className="text-xl font-semibold leading-tight text-gray-800">Folios Rebajados</h2>} />
)
