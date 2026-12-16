import React, { useMemo, useState } from 'react'
import { Link, router } from '@inertiajs/react'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout'
import { Button } from '@/Components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card'
import { Badge } from '@/Components/ui/badge'
import { Printer, FileDown, Pencil, Bookmark, Save } from 'lucide-react'

function fmtDate(dateString) {
  if (!dateString) return '-'
  const d = new Date(`${dateString}T12:00:00Z`)
  if (Number.isNaN(d.getTime())) return '-'
  return new Intl.DateTimeFormat('es-CL', { timeZone: 'America/Santiago' }).format(d)
}

function fmtTime(dateTimeString) {
  if (!dateTimeString) return ''
  const raw = String(dateTimeString)
  const normalized = raw.includes(' ') && !raw.includes('T') ? raw.replace(' ', 'T') : raw
  const d = new Date(normalized)
  if (Number.isNaN(d.getTime())) return ''
  return new Intl.DateTimeFormat('es-CL', { timeZone: 'America/Santiago', hour: '2-digit', minute: '2-digit', second: '2-digit' }).format(d)
}

function statusTone(status) {
  const value = String(status?.value ?? status ?? '')
  const map = {
    BORRADOR: 'bg-slate-100 text-slate-800 border-slate-200',
    CONFLICTO: 'bg-red-50 text-red-800 border-red-200',
    CONFIRMADO: 'bg-green-50 text-green-800 border-green-200',
    EN_PROCESO: 'bg-blue-50 text-blue-800 border-blue-200',
    CERRADO: 'bg-slate-200 text-slate-900 border-slate-300',
  }
  return map[value] || 'bg-slate-50 text-slate-700 border-slate-200'
}

function changedCellClass(changedCells, key) {
  return changedCells?.[key] ? 'changed-cell' : ''
}

function instructionLotRowKey(row) {
  const id = Number(row?.id || 0)
  if (id > 0) return `id:${id}`
  return `row:${[
    String(row?.process_id ?? '').trim(),
    String(row?.n_g_recepcion ?? '').trim(),
    String(row?.source_key ?? '').trim(),
    String(row?.orden ?? '').trim(),
  ].join('|')}`
}

function instructionPackagingRowKey(row, index) {
  const key = String(row?.key ?? '').trim()
  if (key) return `key:${key}`
  return `row:${index}|${String(row?.destino ?? '').trim()}|${String(row?.c_item ?? '').trim()}`
}

function InstructionCss() {
  return (
    <style>{`
      .instructionDoc{font-family:Arial,Helvetica,sans-serif;color:#111}
      .instructionDoc h1{font-size:20px;margin:0 0 8px 0;font-weight:900}
      .instructionDoc h2{font-size:16px;margin:18px 0 8px 0;font-weight:900}
      .instructionDoc .table-wrap{overflow:auto;border:1px solid #ddd;border-radius:10px;padding:10px;background:#fff}
      .instructionDoc table{border-collapse:collapse;width:max-content;min-width:100%}
      .instructionDoc th,.instructionDoc td{border:1px solid #e5e5e5;padding:6px 10px;vertical-align:top;white-space:pre-wrap;font-size:11px}
      .instructionDoc th{position:sticky;top:0;background:#f7f7f7;font-weight:800}
      .instructionDoc tr:nth-child(even) td{background:#fcfcfc}
      .instructionDoc .changed-cell{background:#fde68a!important;color:#713f12!important}
      .instructionDoc .meta-grid{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:8px;margin:10px 0 10px 0}
      .instructionDoc .meta-box{border:1px solid #e5e5e5;border-radius:10px;padding:8px 10px;background:#fff}
      .instructionDoc .meta-label{font-size:11px;color:#6b7280;margin-bottom:2px}
      .instructionDoc .meta-value{font-weight:900;color:#111827;font-size:12px}
      @media (max-width: 900px){ .instructionDoc .meta-grid{grid-template-columns:repeat(2,minmax(0,1fr));} }
    `}</style>
  )
}

function defectSummaryText(rows) {
  const data = Array.isArray(rows) ? rows : []
  if (data.length === 0) return ''
  return data
    .map((d) => `${String(d?.detalle_item || '-')}: ${Number(d?.porcentaje_muestra || 0).toLocaleString('es-CL', { minimumFractionDigits: 0, maximumFractionDigits: 2 })}%`)
    .join(', ')
}

function commentsByLots(lots) {
  const rows = Array.isArray(lots) ? lots : []
  const lines = rows
    .map((lot) => {
      const sourceType = String(lot?.source_type || '').trim().toLowerCase()
      const lote = sourceType === 'reembalaje'
        ? String(lot?.source_key || lot?.n_g_recepcion || '').trim()
        : String(lot?.n_g_recepcion || '').trim()
      if (!lote) return null
      const cal = defectSummaryText(lot?.defectos_calidad)
      const con = defectSummaryText(lot?.defectos_condicion)
      if (!cal && !con) return null
      return `${lote}: ${cal ? `Calidad [${cal}]` : ''}${cal && con ? ' · ' : ''}${con ? `Condición [${con}]` : ''}`
    })
    .filter(Boolean)

  return lines
}

function LotsTable({ lots, changedCells, sheetKey }) {
  const rows = Array.isArray(lots) ? lots : []
  const hasMexico = rows.some((r) => String(r?.destino || '').trim().toUpperCase() === 'MEXICO')
  const sumBins = rows.reduce((acc, r) => acc + Number(r?.cantidad_bins || 0), 0)
  const sumTotes = rows.reduce((acc, r) => acc + Number(r?.cantidad_totes || 0), 0)
  const sumKgs = rows.reduce((acc, r) => acc + Number(r?.peso_neto || 0), 0)
  const promedioEnvase = sumTotes > 0 ? sumKgs / sumTotes : 0

  return (
    <div className="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Hr Inicio Proceso</th>
            <th>Hr Término Proceso</th>
            <th>N° Proceso</th>
            <th>Lote</th>
            <th>Sispro</th>
            <th>Tipo Proceso</th>
            <th>Variedad Original</th>
            <th>Productor Real</th>
            <th>CSG</th>
            <th>Categoria</th>
            {hasMexico ? <th>Huerto</th> : null}
            <th>Pulpa</th>
            <th>Fecha Recepción</th>
            <th>% Exportación</th>
            <th>Cantidad (bins)</th>
            <th>Totes</th>
            <th>Kilos</th>
            <th>Peso prom. env.</th>
            <th>SDP</th>
            <th>Nota Calidad</th>
            <th>Exportadora/Cliente</th>
            <th>Variedad Rotulada</th>
            <th>Hrs Estimadas</th>
          </tr>
        </thead>
        <tbody>
          {rows.map((r) => {
            const rowKey = instructionLotRowKey(r)
            const cellClass = (field) => changedCellClass(changedCells, `lot:${sheetKey}:${rowKey}:${field}`)

            return (
              <tr key={String(r?.id || `${r?.process_id}-${r?.n_g_recepcion}-${r?.source_key || ''}`)}>
                <td className={cellClass('inicio')}>{fmtTime(r?.inicio) || ''}</td>
                <td className={cellClass('fin')}>{fmtTime(r?.fin) || ''}</td>
                <td className={cellClass('numproceso')}>{r?.numproceso || ''}</td>
                <td className={cellClass('lote')}>
                  {String(r?.source_type || '').trim().toLowerCase() === 'reembalaje'
                    ? `Folio ${String(r?.source_key || r?.n_g_recepcion || '')}`
                    : (r?.n_g_recepcion || '')}
                  {String(r?.source_type || '').trim().toLowerCase() === 'reembalaje' ? (
                    <div className="text-[10px] text-gray-600">
                      N° Proceso {r?.source_n_g_proceso || '-'} · Lote {r?.source_lote || r?.n_g_recepcion || '-'}
                    </div>
                  ) : null}
                </td>
                <td className={cellClass('sispro')}>{r?.sispro || ''}</td>
                <td className={cellClass('tipo_proceso')}>{r?.tipo_proceso || 'Normal'}</td>
                <td className={cellClass('variedad_original')}>{r?.variedad_original || ''}</td>
                <td className={cellClass('productor_real')}>{r?.productor_real || ''}</td>
                <td className={cellClass('csg_productor')}>{r?.csg_productor || ''}</td>
                <td className={cellClass('categoria_origen')}>{r?.categoria_origen || 'Cat 1'}</td>
                {hasMexico ? <td className={cellClass('huerto')}>{String(r?.destino || '').trim().toUpperCase() === 'MEXICO' ? (r?.huerto || '') : ''}</td> : null}
                <td className={cellClass('pulpa')}>{r?.pulpa || ''}</td>
                <td className={cellClass('fecha_recepcion')}>{r?.fecha_recepcion ? fmtDate(String(r.fecha_recepcion).slice(0, 10)) : ''}</td>
                <td className={cellClass('porcentaje_exportacion')}>
                  {r?.porcentaje_exportacion !== null && r?.porcentaje_exportacion !== undefined
                    ? `${Number(r.porcentaje_exportacion).toLocaleString('es-CL', { minimumFractionDigits: 0, maximumFractionDigits: 2 })}%`
                    : ''}
                </td>
                <td className={cellClass('cantidad_bins')}>{Number(r?.cantidad_bins || 0) ? Number(r.cantidad_bins).toLocaleString('es-CL') : ''}</td>
                <td className={cellClass('cantidad_totes')}>{Number(r?.cantidad_totes || 0) ? Number(r.cantidad_totes).toLocaleString('es-CL') : ''}</td>
                <td className={cellClass('peso_neto')}>{Number(r?.peso_neto || 0) ? Math.round(Number(r.peso_neto)).toLocaleString('es-CL') : ''}</td>
                <td className={cellClass('peso_promedio_envase')}>{Number(r?.peso_promedio_envase || 0) ? Number(r.peso_promedio_envase).toLocaleString('es-CL', { minimumFractionDigits: 3, maximumFractionDigits: 3 }) : ''}</td>
                <td className={cellClass('sdp_centrocosto')}>{r?.sdp_centrocosto || ''}</td>
                <td className={cellClass('nota_calidad')}>{r?.nota_calidad || ''}</td>
                <td className={cellClass('exportadora')}>{r?.exportadora || ''}</td>
                <td className={cellClass('n_variedad')}>{r?.n_variedad || ''}</td>
                <td>{''}</td>
              </tr>
            )
          })}
          <tr>
            <td colSpan={hasMexico ? 14 : 13} className="font-bold">TOTAL</td>
            <td className="font-bold">{sumBins ? sumBins.toLocaleString('es-CL') : ''}</td>
            <td className="font-bold">{sumTotes ? sumTotes.toLocaleString('es-CL') : ''}</td>
            <td className="font-bold">{sumKgs ? Math.round(sumKgs).toLocaleString('es-CL') : ''}</td>
            <td className="font-bold">{promedioEnvase ? promedioEnvase.toLocaleString('es-CL', { minimumFractionDigits: 3, maximumFractionDigits: 3 }) : ''}</td>
            <td colSpan={5} />
          </tr>
        </tbody>
      </table>
    </div>
  )
}

function PackagingTable({ rows, changedCells, sheetKey }) {
  const data = Array.isArray(rows) ? rows : []
  return (
    <div className="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Destino</th>
            <th>Código Embalaje</th>
            <th>Descripcion de Embalaje</th>
            <th>Etiqueta</th>
            <th>Peso Estandar</th>
            <th>Envases/Pallet</th>
            <th>Altura</th>
            <th>Calibres</th>
            <th>Indicaciones</th>
            <th>Observaciones</th>
            <th>count</th>
            <th>Pedido</th>
          </tr>
        </thead>
        <tbody>
          {data.length ? data.map((r, index) => {
            const rowKey = instructionPackagingRowKey(r, index)
            const cellClass = (field) => changedCellClass(changedCells, `pack:${sheetKey}:${rowKey}:${field}`)

            return (
              <tr key={String(r?.key || `${r?.destino}-${r?.c_item}`)}>
                <td className={cellClass('destino')}>{r?.destino || ''}</td>
                <td className={`font-bold ${cellClass('c_item')}`}>{r?.c_item || ''}</td>
                <td className={cellClass('desc_embalaje')}>{r?.desc_embalaje || ''}</td>
                <td className={cellClass('etiqueta')}>{r?.etiqueta || ''}</td>
                <td className={cellClass('peso_caja')}>{r?.peso_caja != null ? Number(r.peso_caja).toLocaleString('es-CL', { maximumFractionDigits: 1 }) : ''}</td>
                <td className={cellClass('cp2')}>{r?.cp2 ?? ''}</td>
                <td className={cellClass('altura')}>{r?.altura || ''}</td>
                <td className={cellClass('calibres')}>{r?.calibres || ''}</td>
                <td className={cellClass('indications')}>{r?.indications || ''}</td>
                <td className={cellClass('observaciones')}>{r?.observaciones || ''}</td>
                <td className={cellClass('count')}>{r?.count || ''}</td>
                <td className={cellClass('pedido')}>{r?.pedido || ''}</td>
              </tr>
            )
          }) : (
            <tr>
              <td colSpan={12} className="text-gray-600">Sin embalajes sugeridos (falta destino y/o embalaje en los lotes).</td>
            </tr>
          )}
        </tbody>
      </table>
    </div>
  )
}

export default function Show({ process, shift, lineSheets, metaByLineId, comparisonMetaByLineId = {}, hasComparisonBaselineByLineId = {}, changedCells }) {
  const sheets = Array.isArray(lineSheets) ? lineSheets : []
  const status = process?.estado
  const [savingBaselineLineId, setSavingBaselineLineId] = useState(null)

  const saveBaseline = (lineId) => {
    const id = Number(lineId || 0)
    if (id <= 0 || savingBaselineLineId !== null) return
    if (!window.confirm('¿Guardar el estado actual como versión base de comparación?')) return
    setSavingBaselineLineId(id)
    router.post(
      route('planning.processes.instruction.baseline', process.id),
      { line_id: id, reason: 'Base de comparación' },
      {
        preserveScroll: true,
        onFinish: () => setSavingBaselineLineId(null),
      },
    )
  }

  const headerMini = useMemo(() => {
    const date = fmtDate(process?.fecha)
    const shiftLabel = shift ? `${shift.codigo || ''}${shift.nombre ? ` · ${shift.nombre}` : ''}` : '-'
    return `${date} · ${shiftLabel}`
  }, [process?.fecha, shift])

  return (
    <div className="space-y-4 px-8">
      <InstructionCss />

      <div className="flex items-start justify-between gap-3">
        <div className="min-w-0">
          <div className="text-lg font-bold truncate">Instructivo</div>
          <div className="text-sm text-gray-600 truncate">{headerMini}</div>
          <div className={`inline-flex items-center mt-2 rounded-full border px-2.5 py-1 text-xs font-semibold ${statusTone(status)}`}>
            {String(status || '-')}
          </div>
        </div>
        <div className="flex items-center gap-2">
          <Link href={route('planning.processes.show', process.id)}>
            <Button variant="outline">Volver</Button>
          </Link>
        </div>
      </div>

      {sheets.map((s) => {
        const comments = commentsByLots(s?.lots)
        const lineId = Number(s?.lineId || 0)
        const speciesLabel = String(s?.speciesLabel || '').trim()
        const speciesQuery = speciesLabel && speciesLabel.toUpperCase() !== 'VARIAS'
          ? `&species=${encodeURIComponent(speciesLabel)}`
          : ''
        const sheetKey = String(s?.sheetKey || `${lineId}-${speciesLabel || 'VARIAS'}`)
        const meta = metaByLineId?.[lineId] || null
        const version = meta?.version ? Number(meta.version) : null
        const comparisonMeta = comparisonMetaByLineId?.[lineId] || null
        const comparisonVersion = comparisonMeta?.version ? Number(comparisonMeta.version) : null
        const isBaselineCurrent = Boolean(comparisonVersion && comparisonVersion === version)
        const hasComparisonBaseline = Boolean(hasComparisonBaselineByLineId?.[lineId] || comparisonMeta)
        const sheetChangedCells = hasComparisonBaseline ? changedCells : {}
        const pdfUrl = `${route('planning.processes.instruction', process.id)}?format=pdf&download=1&line_id=${lineId}${version ? `&version=${version}` : ''}${speciesQuery}`
        const editUrl = `${route('planning.processes.instruction.edit', process.id)}?line_id=${lineId}${speciesQuery}`
        const hasSheetChanges = Object.keys(sheetChangedCells || {}).some((key) => (
          key.startsWith(`sheet:${sheetKey}:`) || key.startsWith(`lot:${sheetKey}:`) || key.startsWith(`pack:${sheetKey}:`)
        ))

        return (
          <Card key={sheetKey}>
            <CardHeader className="flex flex-row items-start justify-between gap-3">
              <div className="min-w-0">
                <CardTitle className="truncate">{s?.lineName || 'Línea'}</CardTitle>
                <div className="text-xs text-gray-600 mt-1">
                  {s?.speciesLabel ? `Especie: ${s.speciesLabel}` : null}
                  {version ? ` · Versión ${version}` : ''}
                  {meta?.publicada ? (
                    <span className="text-emerald-600 font-semibold ml-1">Publicado</span>
                  ) : (
                    <span className="text-amber-600 font-semibold ml-1">Borrador</span>
                  )}
                </div>
                {meta?.reason ? (
                  <div className="text-xs text-gray-600 mt-1">
                    <span className="font-semibold">Motivo:</span> {meta.reason}
                  </div>
                ) : null}
                {comparisonVersion ? (
                  <div className="text-xs text-gray-600 mt-1">
                    {isBaselineCurrent
                      ? `Base actual: v${comparisonVersion}`
                      : `Comparando con base v${comparisonVersion}`}
                  </div>
                ) : null}
                {hasSheetChanges ? (
                  <div className="text-xs text-amber-700 mt-1 font-semibold">Cambios resaltados en amarillo</div>
                ) : null}
              </div>
                <div className="flex items-center gap-2">
                  <Button
                    variant="outline"
                    onClick={() => saveBaseline(lineId)}
                    disabled={savingBaselineLineId !== null}
                    title="Guardar el estado actual como versión base de comparación"
                  >
                    <Bookmark className="h-4 w-4 mr-2" />
                    {savingBaselineLineId === lineId
                      ? 'Guardando…'
                      : (isBaselineCurrent ? 'Base actual' : 'Guardar como base')}
                  </Button>
                  <a href={editUrl}>
                    <Button variant="outline">
                      <Pencil className="h-4 w-4 mr-2" />
                      Editar
                    </Button>
                  </a>
                  {!meta?.publicada ? (
                    <Button
                      variant="outline"
                      onClick={() => {
                        if (!window.confirm('¿Publicar este instructivo como versión vigente?')) return
                        router.post(route('planning.processes.instruction.publish', process.id), {
                          line_id: lineId,
                          reason: 'Publicación desde visualizador',
                        }, {
                          preserveScroll: true,
                          onSuccess: () => {
                            toast.success('Instructivo publicado como versión vigente.')
                            window.location.reload()
                          },
                          onError: () => {
                            toast.error('No se pudo publicar el instructivo.')
                          },
                        })
                      }}
                    >
                      <Save className="h-4 w-4 mr-2" />
                      Publicar
                    </Button>
                  ) : null}
                  <a href={pdfUrl}>
                    <Button variant="secondary">
                      <FileDown className="h-4 w-4 mr-2" />
                      Descargar PDF
                    </Button>
                  </a>
                </div>
            </CardHeader>
            <CardContent>
              <div className="instructionDoc">
                <h1>INSTRUCTIVO DE EMBALAJE</h1>
                <div className="meta-grid">
                  <div className={`meta-box ${changedCellClass(sheetChangedCells, `sheet:${sheetKey}:speciesLabel`)}`}>
                    <div className="meta-label">Especie</div>
                    <div className="meta-value">{s?.speciesLabel || 'VARIAS'}</div>
                  </div>
                  {/* <div className="meta-box">
                    <div className="meta-label">Exportadora</div>
                    <div className="meta-value">{s?.exportadoraLabel || '-'}</div>
                  </div> */}
                  <div className="meta-box">
                    <div className="meta-label">Fecha Proceso</div>
                    <div className="meta-value">{fmtDate(process?.fecha)}</div>
                  </div>
                  <div className="meta-box">
                    <div className="meta-label">Versión</div>
                    <div className="meta-value">{version || '-'}</div>
                  </div>
                  {meta?.publicada && meta?.publicada_en ? (
                    <div className="meta-box" style={{ gridColumn: 'span 3' }}>
                      <div className="meta-label">Publicado</div>
                      <div className="meta-value text-emerald-700">
                        v{meta.version} · {fmtDate(meta.publicada_en)} · {meta.publicada_por_name || '—'}
                      </div>
                    </div>
                  ) : null}
                  <div className="meta-box">
                    <div className="meta-label">Turno</div>
                    <div className="meta-value">{shift ? `${shift.nombre ? ` · ${shift.nombre}` : ''}` : '-'}</div>
                  </div>
                  <div className="meta-box">
                    <div className="meta-label">Línea Proceso</div>
                    <div className="meta-value">{s?.lineName || '-'}</div>
                  </div>
                  <div className={`meta-box ${changedCellClass(sheetChangedCells, `sheet:${sheetKey}:kilos`)}`}>
                    <div className="meta-label">Kilos</div>
                    <div className="meta-value">{Number(s?.kilos || 0) ? Math.round(Number(s.kilos)).toLocaleString('es-CL') : '0'}</div>
                  </div>
                  <div className={`meta-box ${changedCellClass(sheetChangedCells, `sheet:${sheetKey}:pedidosLabel`)}`} style={{ gridColumn: 'span 6' }}>
                    <div className="meta-label">Pedidos</div>
                    <div className="meta-value">{s?.pedidosLabel || '-'}</div>
                  </div>
                </div>

                <h2>Procesos / lotes</h2>
                <LotsTable lots={s?.lots} changedCells={sheetChangedCells} sheetKey={sheetKey} />

                <h2>Destino + Embalajes</h2>
                <PackagingTable rows={s?.packagingSummary} changedCells={sheetChangedCells} sheetKey={sheetKey} />

                <div className="mt-3 text-sm">
                  <span className="font-bold">Comentarios:</span>
                  {comments.length > 0 ? (
                    <div className="mt-1 space-y-1">
                      {comments.map((line, idx) => (
                        <div key={`cmt-${lineId}-${idx}`} className="text-xs text-gray-700">{line}</div>
                      ))}
                    </div>
                  ) : (
                    <span> Camara {s?.lineName || ''}/</span>
                  )}
                </div>
              </div>
            </CardContent>
          </Card>
        )
      })}

      {(!sheets || sheets.length === 0) ? (
        <Card>
          <CardContent className="py-10 text-center text-sm text-gray-600">
            No hay datos para generar el instructivo.
          </CardContent>
        </Card>
      ) : null}
    </div>
  )
}

Show.layout = (page) => (
  <AuthenticatedLayout
    children={page}
    header={<h2 className="font-semibold text-xl text-gray-800 leading-tight">Planificación</h2>}
  />
)
