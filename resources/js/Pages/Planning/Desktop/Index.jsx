import React, { useEffect, useState } from 'react'
import { Head, router } from '@inertiajs/react'

function formatNumber(value, digits = 0) {
  const number = Number(value || 0)
  if (!Number.isFinite(number)) return '0'
  return number.toLocaleString('es-CL', {
    minimumFractionDigits: digits,
    maximumFractionDigits: digits,
  })
}

function formatPorcentaje(value) {
  if (value === null || value === undefined || value === '') return '—'
  const number = Number(value)
  if (!Number.isFinite(number)) return '—'
  return `${formatNumber(number, Number.isInteger(number) ? 0 : 2)}%`
}

function filterValue(value) {
  return Array.isArray(value) ? value[0] || '' : value || ''
}

function formatInicio(value) {
  const text = String(value || '').trim()
  if (!text) return '—'
  const match = text.match(/^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2})/)
  return match ? `${match[1]} ${match[2]}` : text
}

function groupVelocidadPorLinea(rows) {
  const lines = new Map()
  for (const row of rows || []) {
    const codigo = String(row?.linea_codigo ?? '').trim()
    if (!codigo) continue
    const current = lines.get(codigo) || {
      linea_codigo: codigo,
      linea: String(row?.linea ?? '').trim() || `Línea ${codigo}`,
      total: 0,
      muestras: 0,
      turnos: [],
    }
    current.total += Number(row?.kg_hora || 0)
    current.muestras += 1
    const turno = String(row?.turno ?? '').trim()
    if (turno && !current.turnos.includes(turno)) current.turnos.push(turno)
    lines.set(codigo, current)
  }
  return Array.from(lines.values()).map(({ total, muestras, turnos, ...line }) => ({
    ...line,
    kg_hora: muestras ? total / muestras : 0,
    turnos: turnos.join(' · '),
  }))
}

const ESTADO_OPTIONS = [
  { value: 'planificado', label: 'Planificado' },
  { value: 'procesado', label: 'Procesado' },
  { value: 'sin_planificar', label: 'Sin planificar' },
]

function FilterSelect({ label, value, options, onChange, allLabel }) {
  return (
    <label className="block">
      <span className="text-xs font-semibold uppercase tracking-wide text-gray-500">{label}</span>
      <select
        className="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:ring-2 focus:ring-gray-900 focus:border-gray-900 outline-none"
        value={filterValue(value)}
        onChange={(event) => onChange(event.target.value)}
      >
        <option value="">{allLabel}</option>
        {(options || []).map((option) => (
          <option key={String(option.value)} value={String(option.value)}>{option.label}</option>
        ))}
      </select>
    </label>
  )
}

function LotCard({ fila, compact = false }) {
  const [open, setOpen] = useState(false)
  const planned = Boolean(fila.planned)
  const procesado = fila.estado === 'Procesado'
  const enProceso = Boolean(fila.procesando) && !procesado
  const especie = String(fila.especie ?? '').trim()
  const avanceFuente = String(fila.avance_fuente ?? 'unitec')
  const estadoKey = procesado ? 'procesado' : enProceso ? 'en_proceso' : 'planificado'

  const ESTADO_BADGE = {
    planificado: 'bg-red-100 border-red-200 text-red-800',
    procesado: 'bg-amber-100 border-amber-200 text-amber-800',
    en_proceso: 'bg-emerald-100 border-emerald-200 text-emerald-800',
  }

  return (
    <article
      className={`rounded-lg border p-3 shadow-sm mb-3 transition-all hover:shadow-md ${
        procesado ? 'border-amber-200 bg-amber-50' : planned ? 'border-red-200 bg-red-50' : 'border-gray-200 bg-white'
      }`}
    >
      <div className="flex items-start justify-between gap-2 mb-2">
        <div className="flex-1 min-w-0">
          <div className="flex items-center gap-2">
            <div className={`${compact ? 'text-xs' : 'text-sm'} font-bold text-gray-900 truncate`}>
              N° lote {fila.n_g_recepcion}
            </div>
            <span className={`inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-bold border ${ESTADO_BADGE[estadoKey]}`}>
              {procesado ? 'Procesado' : enProceso ? 'En proceso' : 'Planificado'}
            </span>
          </div>
          <div className="mt-1 text-[10px] text-gray-600">
            {planned ? `N° proceso ${fila.numproceso} · Exportación ${formatPorcentaje(fila.porcentaje_exportacion)}` : 'Sin proceso'}
          </div>
          {especie && especie !== '—' && (
            <div className="mt-0.5 text-[10px] text-gray-500 uppercase tracking-wider">{especie}</div>
          )}
        </div>
        <div className="text-right">
          <div className={`${compact ? 'text-sm' : 'text-base'} font-bold text-gray-900`}>
            {formatNumber(fila.cantidad_bins)} bins
          </div>
          <div className="text-[10px] text-gray-500">{formatNumber(fila.peso_neto)} kg</div>
        </div>
      </div>

      {!compact && (
        <div className="mt-2 grid grid-cols-3 gap-2">
          <div className="rounded-lg bg-gray-50 p-2">
            <div className="text-[10px] text-gray-500 uppercase">Kilos</div>
            <div className="text-sm font-bold text-gray-900">{formatNumber(fila.peso_neto)}</div>
          </div>
          <div className="rounded-lg bg-gray-50 p-2">
            <div className="text-[10px] text-gray-500 uppercase">Bins</div>
            <div className="text-sm font-bold text-gray-900">{formatNumber(fila.cantidad_bins)}</div>
          </div>
          <div className="col-span-2 grid grid-cols-2 gap-2 text-xs">
            <div>
              <div className="text-gray-500">Variedad</div>
              <div className="font-semibold text-gray-800">{fila.n_variedad}</div>
            </div>
            <div>
              <div className="text-gray-500">Exportadora</div>
              <div className="font-semibold text-gray-800">{fila.n_exportadora}</div>
            </div>
          </div>
        </div>
      )}

      <button
        type="button"
        className="mt-2 w-full rounded-lg border border-gray-300 px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50 transition-colors"
        aria-expanded={open}
        onClick={() => setOpen((current) => !current)}
      >
        {procesado ? (open ? 'Ocultar lote' : 'Ver lote') : open ? 'Ocultar detalle' : 'Ver detalle'}
      </button>

      {open ? (
        <dl className="mt-2 grid grid-cols-2 gap-2 border-t border-gray-100 pt-2 text-xs">
          {Object.entries(fila.detalle || {}).map(([key, value]) => (
            <div key={key} className="flex justify-between gap-2">
              <dt className="capitalize text-gray-500">{key.replaceAll('_', ' ')}</dt>
              <dd className="text-right font-semibold text-gray-800">{String(value)}</dd>
            </div>
          ))}
        </dl>
      ) : null}
    </article>
  )
}

export default function DesktopPlanningIndex({ filters = {}, options = {}, enCurso = [], grupos = [], resumen = {}, velocidad = [] }) {
  const apply = (patch) => {
    router.get(route('planning.desktop.index'), { ...filters, ...patch }, { preserveState: true, preserveScroll: true, replace: true })
  }

  const limpiar = () => {
    router.get(route('planning.desktop.index'), {}, { preserveState: true, preserveScroll: true, replace: true })
  }

  const planes = resumen.planificados || {}
  const disponibles = resumen.disponibles || {}
  const velocidadPorLinea = groupVelocidadPorLinea(velocidad)

  const hayCereza = grupos.some((turno) =>
    turno.lineas.some((linea) =>
      linea.procesos.some((proceso) => String(proceso.especie ?? '').trim().toLowerCase() === 'cereza')
    )
  )

  // Proceso activo: primero con porcentaje > 0 o en proceso
  const procesoActivo = grupos.flatMap((turno) =>
    turno.lineas.flatMap((linea) =>
      (linea.procesos ?? []).map((proceso) => ({
        ...proceso,
        _turno: turno.turno,
        _linea: linea.linea,
      }))
    )
  ).find((p) => {
    const tieneAvance = p.porcentaje_avance !== null && Number(p.porcentaje_avance) > 0
    const tieneFilasProcesando = (p.filas || []).some((f) => f.procesando || f.estado === 'En proceso')
    return tieneAvance || tieneFilasProcesando
  })

  const splitList = (value) => String(value || '')
    .split('·')
    .map((item) => item.trim())
    .filter(Boolean)

  const embalajesActivo = (procesoActivo?.embalajes?.length
    ? procesoActivo.embalajes
    : splitList(procesoActivo?.embalaje)
  ).filter(Boolean)
  const descripcionEmbalaje = new Map(
    (procesoActivo?.embalajes_detalle || []).map((item) => [String(item.c_item), String(item.descripcion || '')])
  )
  const embalajesDetalleActivo = Array.isArray(procesoActivo?.embalajes_detalle) && procesoActivo.embalajes_detalle.length > 0
    ? procesoActivo.embalajes_detalle
    : embalajesActivo.map((embalaje) => ({
      key: String(embalaje),
      destino: '',
      c_item: String(embalaje),
      descripcion: descripcionEmbalaje.get(String(embalaje)) || '',
      pedido: '',
      calibres: '',
      indications: '',
    }))

  // key: "PAIS|C_ITEM|ESPECIE" (o key nueva); se usa como identidad país/embalaje.
  const embalajesPorDestino = (() => {
    const groups = new Map()
    embalajesDetalleActivo.forEach((item, index) => {
      const parts = String(item.key || '').split('|')
      const keyDestino = parts.length >= 2 ? String(parts[0] || '').trim() : ''
      const keyEmbalaje = parts.length >= 2 ? String(parts[1] || '').trim() : ''
      const destino = String(item.destino || keyDestino || 'Sin destino').trim() || 'Sin destino'
      const embalaje = {
        ...item,
        pairKey: `${destino}|${item.c_item || keyEmbalaje || 'sin-embalaje'}|${index}`,
        destino,
        c_item: String(item.c_item || keyEmbalaje || '').trim(),
      }
      if (!groups.has(destino)) groups.set(destino, [])
      groups.get(destino).push(embalaje)
    })
    return Array.from(groups.entries()).map(([destino, embalajes]) => ({ destino, embalajes }))
  })()

  // Recolectar lotes del proceso activo y lotes pendientes
  const lotesActivo = []
  const lotesPendientes = []

  grupos.forEach((turno) => {
    turno.lineas.forEach((linea) => {
      linea.procesos.forEach((proceso) => {
        const esActivo = (proceso.porcentaje_avance !== null && Number(proceso.porcentaje_avance) > 0)
          || (proceso.filas || []).some((f) => f.procesando || f.estado === 'En proceso')
        proceso.filas.forEach((fila) => {
          if (esActivo) {
            lotesActivo.push({ ...fila, _turno: turno.turno, _linea: linea.linea, _proceso: proceso.proceso, _especie: proceso.especie })
          } else if (!fila.procesado && !fila.procesando) {
            lotesPendientes.push({ ...fila, _turno: turno.turno, _linea: linea.linea, _proceso: proceso.proceso, _especie: proceso.especie })
          }
        })
      })
    })
  })

  useEffect(() => {
    const timer = window.setInterval(() => {
      router.reload({ preserveState: true, preserveScroll: true })
    }, 30000)
    return () => window.clearInterval(timer)
  }, [])

  return (
    <>
      <Head title="Planificación - Packing Desktop" />

      <main className="min-h-screen bg-gray-50 p-0 m-0">
        {/* Barra superior compacta */}
        <header className="border-b border-gray-200 bg-white px-4 py-3 shadow-sm flex flex-col md:flex-row md:items-center justify-between gap-3">
          <div>
            <h1 className="text-base font-bold text-gray-900">Planificación de Packing</h1>
            <p className="text-[10px] text-gray-500">Línea de packing · estados y avance en tiempo real</p>
          </div>
          <div className="flex flex-col md:flex-row gap-3 w-full md:w-auto">
            <div className="flex items-center gap-2">
              <span className="w-2 h-2 rounded-full bg-emerald-500"></span>
              <span className="text-xs text-gray-600">Actualiza cada 30 s</span>
            </div>
            <button
              type="button"
              className="rounded-lg bg-gray-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-gray-800 transition-colors"
              onClick={limpiar}
            >
              Limpiar
            </button>
          </div>
        </header>

        <div className="grid grid-cols-3 gap-0 h-[calc(100vh-56px)] overflow-hidden">
          {/* Panel izquierdo 2/3: proceso y lote activo */}
          <div className="col-span-2 bg-white border-r border-gray-200 overflow-y-auto p-4">
            <div className="mb-4">
              <h2 className="text-sm font-bold text-gray-900 uppercase tracking-wider">Proceso en ejecución</h2>
              <p className="text-[10px] text-gray-500">Indicadores del lote que se está procesando</p>
            </div>

            {/* Resumen rápido */}
            <div className="grid grid-cols-2 md:grid-cols-4 gap-3 mb-6">
              <div className="rounded-xl border border-gray-200 bg-white p-3">
                <div className="text-[10px] text-gray-500 uppercase">Total kilos</div>
                <div className="text-xl font-bold text-gray-900">{formatNumber(resumen.kilos)}</div>
              </div>
              <div className="rounded-xl border border-gray-200 bg-white p-3">
                <div className="text-[10px] text-gray-500 uppercase">Total bins</div>
                <div className="text-xl font-bold text-gray-900">{formatNumber(resumen.bins)}</div>
              </div>
              <div className="rounded-xl border border-red-200 bg-red-50 p-3">
                <div className="text-[10px] text-red-700 uppercase">Planificados</div>
                <div className="text-xl font-bold text-red-800">{formatNumber(planes.kilos)} kg</div>
              </div>
              <div className="rounded-xl border border-emerald-200 bg-emerald-50 p-3">
                <div className="text-[10px] text-emerald-700 uppercase">Disponibles</div>
                <div className="text-xl font-bold text-emerald-800">{formatNumber(disponibles.kilos)} kg</div>
              </div>
            </div>

            {/* Velocidad */}
            {hayCereza && (
              <div className="mb-6 rounded-xl border border-sky-200 bg-sky-50 p-3">
                <div className="flex items-start justify-between gap-3 mb-2">
                  <div>
                    <div className="text-xs text-sky-700 uppercase font-semibold">Velocidad de línea</div>
                    {velocidadPorLinea.length > 0 ? (
                      velocidadPorLinea.map((linea) => (
                        <div key={linea.linea_codigo} className="text-[10px] text-sky-600">{linea.linea}</div>
                      ))
                    ) : (
                      <div className="text-[10px] text-sky-600">todas las líneas</div>
                    )}
                  </div>
                  <div className="text-2xl font-bold text-sky-900">
                    {velocidadPorLinea.length > 0
                      ? velocidadPorLinea.reduce((a, b) => a + Number(b.kg_hora || 0), 0).toLocaleString('es-CL')
                      : '—'
                    } kg/h
                  </div>
                </div>
                <div className="text-[10px] text-sky-600">Actualiza cada 30 segundos</div>
              </div>
            )}

            {/* Lote activo */}
            {procesoActivo ? (
              <section className="rounded-xl border border-emerald-200 bg-emerald-50/60 p-4 mb-6">
                <div className="flex items-start justify-between gap-3 mb-3">
                  <div>
                    <div className="text-sm font-bold text-emerald-900">Proceso {procesoActivo.proceso}</div>
                    <div className="text-[10px] text-emerald-700">
                      Especie: {procesoActivo.especie} · Línea {procesoActivo._linea ?? '—'} · Turno {procesoActivo._turno ?? '—'}
                    </div>
                  </div>
                  <div className="text-right text-xl font-bold text-emerald-700">
                    {formatNumber(procesoActivo.porcentaje_avance, 1)}%
                  </div>
                </div>
                <div className="h-2 w-full overflow-hidden rounded-full bg-emerald-100 mb-2">
                  <div
                    className="h-full rounded-full bg-emerald-600"
                    style={{ width: `${Math.min(100, Math.max(0, Number(procesoActivo.porcentaje_avance || 0)))}%` }}
                  />
                </div>
                <div className="text-sm text-emerald-700">
                  {formatNumber(procesoActivo.kilos_vaciados)} / {formatNumber(procesoActivo.kilos_planificados)} kg
                </div>
                {procesoActivo.avance_fuente === 'folios' && procesoActivo.kilos_planificados > procesoActivo.kilos_vaciados && (
                  <div className="mt-2 flex items-center gap-1 text-[10px] text-amber-700">
                    <span className="font-semibold">Faltan por pasar:</span>
                    <span className="font-bold">{formatNumber(procesoActivo.kilos_planificados - procesoActivo.kilos_vaciados)} bins</span>
                  </div>
                )}
                {/* Bins pasados compacto */}
                <div className="mt-4">
                <div className="grid grid-cols-1 gap-0">
                  <div className="flex justify-between mb-1 text-[10px] text-gray-500 uppercase tracking-wider font-semibold">
                    <span>Bins pasados</span>
                    <span>Bins totales</span>
                  </div>
                  <div className="grid grid-cols-8 gap-0">
                    {Array.from({ length: Number(procesoActivo.kilos_planificados || 0) }).map((_, i) => {
                      const binNumber = i + 1
                      const estaPasado = binNumber <= Number(procesoActivo.kilos_vaciados)
                      return (
                        <div
                          key={i}
                          className={`w-2.5 h-2.5 rounded border flex items-center justify-center ${
                            estaPasado ? 'bg-emerald-500 border-emerald-500' : 'bg-gray-200 border-gray-300'
                          }`}
                          title={`Bin ${binNumber}${estaPasado ? ' · pasado' : ''}`}
                        />
                      )
                    })}
                  </div>
                </div>
                </div>
                <div className="mt-4 rounded-lg border border-emerald-200 bg-white p-3">
                  <div className="flex justify-between items-center mb-2 text-[10px] text-gray-500 uppercase tracking-wider font-semibold">
                    <span>Destinos y embalajes del instructivo</span>
                    {procesoActivo.instructivo_version_cambiado && procesoActivo.instructivo_version ? (
                      <span className="rounded bg-amber-100 px-1.5 py-0.5 text-[9px] font-bold text-amber-800">
                        v{procesoActivo.instructivo_version}
                      </span>
                    ) : null}
                  </div>
                  {embalajesPorDestino.length > 0 ? (
                    <div className="space-y-2 text-xs">
                      {embalajesPorDestino.map(({ destino, embalajes }) => (
                        <div key={destino} className="rounded-lg border border-gray-300 bg-gray-50 p-2">
                          <div className="mb-1.5 flex items-center justify-between gap-2">
                            <span className="rounded-full border border-gray-300 bg-white px-2 py-0.5 text-[11px] font-bold text-gray-900">
                              {destino}
                            </span>
                            <span className="text-[10px] text-gray-500">
                              {embalajes.length} embalaje{embalajes.length === 1 ? '' : 's'}
                            </span>
                          </div>
                          <ul className="space-y-1.5">
                            {embalajes.map((item) => (
                              <li key={item.pairKey} className="rounded border border-gray-200 bg-white p-2">
                                <div className="font-semibold text-gray-900">
                                  {item.c_item || '—'}
                                  {item.descripcion ? <span className="font-normal text-gray-600"> · {item.descripcion}</span> : null}
                                </div>
                                <div className="mt-1 grid grid-cols-1 md:grid-cols-3 gap-1 text-[10px] text-gray-600">
                                  <div>
                                    <span className="font-semibold uppercase text-gray-500">Pedido:</span>{' '}
                                    <span className="text-gray-800">{item.pedido || '—'}</span>
                                  </div>
                                  <div>
                                    <span className="font-semibold uppercase text-gray-500">Calibres:</span>{' '}
                                    <span className="text-gray-800">{item.calibres || '—'}</span>
                                  </div>
                                  <div>
                                    <span className="font-semibold uppercase text-gray-500">Indications:</span>{' '}
                                    <span className="whitespace-pre-line text-gray-800">{item.indications || '—'}</span>
                                  </div>
                                </div>
                              </li>
                            ))}
                          </ul>
                        </div>
                      ))}
                    </div>
                  ) : (
                    <div className="text-xs text-gray-500">—</div>
                  )}
                </div>
              </section>
            ) : (
              <div className="rounded-xl border border-gray-200 bg-white p-6 text-center text-sm text-gray-600 mb-6">
                No hay proceso en ejecución.
              </div>
            )}

            {/* Detalle de lotes del proceso activo */}
            <div className="mb-6">
              <h3 className="text-xs font-bold text-gray-700 uppercase tracking-wider mb-3">Lotes del proceso actual</h3>
              <div className="space-y-2">
                {lotesActivo.length > 0 ? (
                  lotesActivo.map((fila) => <LotCard key={String(fila.clave)} fila={fila} />)
                ) : (
                  <div className="rounded-lg border border-gray-200 bg-white p-4 text-center text-sm text-gray-600">
                    Sin lotes asignados.
                  </div>
                )}
              </div>
            </div>
          </div>

          {/* Panel derecho 1/3: lotes pendientes */}
          <div className="bg-white overflow-y-auto p-4">
            <div className="mb-4">
              <h2 className="text-sm font-bold text-gray-900 uppercase tracking-wider">Pendientes por procesar</h2>
              <p className="text-[10px] text-gray-500">Lotes que continúan a ser procesados</p>
            </div>
            <div className="space-y-2">
              {lotesPendientes.length > 0 ? (
                lotesPendientes.map((fila) => <LotCard key={String(fila.clave)} fila={fila} compact />)
              ) : (
                <div className="rounded-lg border border-gray-200 bg-white p-6 text-center text-sm text-gray-600">
                  Sin lotes pendientes.
                </div>
              )}
            </div>
          </div>
        </div>
      </main>
    </>
  )
}
