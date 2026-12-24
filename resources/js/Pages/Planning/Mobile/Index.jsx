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

function listValues(values, fallback) {
  if (Array.isArray(values) && values.length > 0) {
    return values.map((value) => String(value ?? '').trim()).filter(Boolean)
  }
  return String(fallback || '')
    .split('·')
    .map((value) => value.trim())
    .filter(Boolean)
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
    if (turno && !current.turnos.includes(turno)) {
      current.turnos.push(turno)
    }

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
        className="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900"
        value={filterValue(value)}
        onChange={(event) => onChange(event.target.value)}
      >
        <option value="">{allLabel}</option>
        {(options || []).map((option) => (
          <option key={String(option.value)} value={String(option.value)}>
            {option.label}
          </option>
        ))}
      </select>
    </label>
  )
}

function LotCard({ fila }) {
  const [open, setOpen] = useState(false)
  const planned = Boolean(fila.planned)
  const procesado = fila.estado === 'Procesado'
  const enProceso = Boolean(fila.procesando) && !procesado
  const especie = String(fila.especie ?? '').trim()
  const avanceFuente = String(fila.avance_fuente ?? 'unitec')

  return (
    <article
      className={`rounded-xl border bg-white p-3 shadow-sm ${
        procesado ? 'border-amber-200' : planned ? 'border-red-200' : 'border-gray-200'
      }`}
    >
      <div className="flex items-start justify-between gap-2">
        <div>
          <div className="text-sm font-bold text-gray-900">N° lote {fila.n_g_recepcion}</div>
          <div className="mt-0.5 text-xs text-gray-600">
            {planned
              ? `N° proceso ${fila.numproceso} · Exportación ${formatPorcentaje(fila.porcentaje_exportacion)}`
              : 'Sin proceso'}
          </div>
        </div>
        <div className="flex gap-1">
          {enProceso ? (
            <span className="rounded-full bg-emerald-100 px-2 py-1 text-[10px] font-semibold text-emerald-800">
              En proceso
            </span>
          ) : null}
          {procesado ? (
            <span className="rounded-full bg-amber-100 px-2 py-1 text-[10px] font-semibold text-amber-800">
              Procesado
            </span>
          ) : null}
          {planned && !enProceso && !procesado ? (
            <span className="rounded-full bg-red-100 px-2 py-1 text-[10px] font-semibold text-red-800">
              Planificado
            </span>
          ) : null}
        </div>
      </div>

      {procesado && !open ? (
        <div className="mt-2 text-xs text-gray-600">
          {formatNumber(fila.peso_neto)} kg · {formatNumber(fila.cantidad_bins)} bins
        </div>
      ) : (
        <div className="mt-3 grid grid-cols-2 gap-2">
          <div className="rounded-lg bg-gray-50 p-2">
            <div className="text-[11px] text-gray-500">Kilos</div>
            <div className="text-sm font-bold text-gray-900">{formatNumber(fila.peso_neto)}</div>
          </div>
          <div className="rounded-lg bg-gray-50 p-2">
            <div className="text-[11px] text-gray-500">Bins</div>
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
        className="mt-3 w-full rounded-lg border border-gray-300 px-3 py-2 text-xs font-semibold text-gray-700"
        aria-expanded={open}
        onClick={() => setOpen((current) => !current)}
      >
        {procesado
          ? open
            ? 'Ocultar lote'
            : 'Ver lote'
          : open
            ? 'Ocultar detalle'
            : 'Ver detalle'}
      </button>

      {open ? (
        <dl className="mt-3 grid grid-cols-1 gap-2 border-t border-gray-100 pt-3 text-xs">
          {Object.entries(fila.detalle || {}).map(([key, value]) => (
            <div key={key} className="flex justify-between gap-3">
              <dt className="capitalize text-gray-500">{key.replaceAll('_', ' ')}</dt>
              <dd className="text-right font-semibold text-gray-800">{String(value)}</dd>
            </div>
          ))}
        </dl>
      ) : null}
    </article>
  )
}

export default function MobilePlanningIndex({ filters = {}, options = {}, enCurso = [], grupos = [], resumen = {}, velocidad = [] }) {
  const apply = (patch) => {
    router.get(
      route('planning.mobile.index'),
      { ...filters, ...patch },
      { preserveState: true, preserveScroll: true, replace: true },
    )
  }

  const limpiar = () => {
    router.get(route('planning.mobile.index'), {}, { preserveState: true, preserveScroll: true, replace: true })
  }

  const planes = resumen.planificados || {}
  const disponibles = resumen.disponibles || {}
  const velocidadPorLinea = groupVelocidadPorLinea(velocidad)

  const hayCereza = grupos.some((turno) =>
    turno.lineas.some((linea) =>
      linea.procesos.some((proceso) =>
        String(proceso.especie ?? '').trim().toLowerCase() === 'cereza'
      )
    )
  )

  useEffect(() => {
    const timer = window.setInterval(() => {
      router.reload({ preserveState: true, preserveScroll: true })
    }, 30000)

    return () => window.clearInterval(timer)
  }, [])

  return (
    <>
      <Head title="Planificación móvil" />

      <main className="min-h-screen bg-gray-50 pb-10">
        <div className="mx-auto w-full max-w-md px-3 py-4">
          <header className="mb-4">
            <h1 className="text-xl font-bold text-gray-900">Planificación del día</h1>
            <p className="mt-1 text-xs text-gray-600">Procesos, lotes y existencias disponibles</p>
          </header>

          <section className="rounded-xl border border-gray-200 bg-white p-3 shadow-sm">
            <div className="grid grid-cols-2 gap-3">
              <FilterSelect
                label="Variedad"
                value={filters.variedad}
                options={options.variedades}
                allLabel="Todas"
                onChange={(value) => apply({ variedad: value })}
              />
              <FilterSelect
                label="Línea"
                value={filters.linea}
                options={options.lineas}
                allLabel="Todas"
                onChange={(value) => apply({ linea: value })}
              />
              <FilterSelect
                label="Turno"
                value={filters.turno}
                options={options.turnos}
                allLabel="Todos"
                onChange={(value) => apply({ turno: value })}
              />
              <FilterSelect
                label="Exportadora"
                value={filters.exportadora}
                options={options.exportadoras}
                allLabel="Todas"
                onChange={(value) => apply({ exportadora: value })}
              />
              <FilterSelect
                label="Estado"
                value={filters.estado}
                options={ESTADO_OPTIONS}
                allLabel="Todo"
                onChange={(value) => apply({ estado: value })}
              />
            </div>

            <label className="mt-3 block">
              <span className="text-xs font-semibold uppercase tracking-wide text-gray-500">Fecha</span>
              <input
                type="date"
                className="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900"
                value={filterValue(filters.fecha)}
                onChange={(event) => apply({ fecha: event.target.value })}
              />
            </label>

            <button
              type="button"
              className="mt-3 w-full rounded-lg bg-gray-900 px-3 py-2 text-xs font-semibold text-white"
              onClick={limpiar}
            >
              Limpiar filtros
            </button>
          </section>

          <section className="mt-4 grid grid-cols-2 gap-2">
            <div className="rounded-xl border border-gray-200 bg-white p-3">
              <div className="text-[11px] text-gray-500">Total kilos</div>
              <div className="text-lg font-bold text-gray-900">{formatNumber(resumen.kilos)}</div>
            </div>
            <div className="rounded-xl border border-gray-200 bg-white p-3">
              <div className="text-[11px] text-gray-500">Total bins</div>
              <div className="text-lg font-bold text-gray-900">{formatNumber(resumen.bins)}</div>
            </div>
            <div className="rounded-xl border border-red-200 bg-red-50 p-3">
              <div className="text-[11px] text-red-700">Planificados</div>
              <div className="text-lg font-bold text-red-800">{formatNumber(planes.kilos)} kg</div>
              <div className="text-[11px] text-red-700">{formatNumber(planes.lotes)} lotes</div>
            </div>
            <div className="rounded-xl border border-emerald-200 bg-emerald-50 p-3">
              <div className="text-[11px] text-emerald-700">Disponibles</div>
              <div className="text-lg font-bold text-emerald-800">{formatNumber(disponibles.kilos)} kg</div>
              <div className="text-[11px] text-emerald-700">{formatNumber(disponibles.lotes)} lotes</div>
            </div>
            {hayCereza ? (
              velocidadPorLinea.length > 0 ? (
                velocidadPorLinea.map((linea) => (
                  <div key={linea.linea_codigo} className="col-span-2 rounded-xl border border-sky-200 bg-sky-50 p-3">
                    <div className="flex items-start justify-between gap-3">
                      <div>
                        <div className="text-[11px] text-sky-700">Velocidad · {linea.linea}</div>
                        <div className="text-[11px] text-sky-700">{linea.turnos || 'Unitec en vivo'}</div>
                      </div>
                      <div className="text-lg font-bold text-sky-900">{formatNumber(linea.kg_hora, 0)} kg/h</div>
                    </div>
                    <div className="mt-1 text-[10px] text-sky-600">Actualiza cada 2 min</div>
                  </div>
                ))
              ) : (
                <div className="col-span-2 rounded-xl border border-sky-200 bg-sky-50 p-3">
                  <div className="text-[11px] text-sky-700">Velocidad · todas las líneas</div>
                  <div className="text-lg font-bold text-sky-900">—</div>
                  <div className="text-[10px] text-sky-700">Unitec en vivo · actualiza cada 2 min</div>
                </div>
              )
            ) : null}
          </section>

          {enCurso.length > 0 ? (
            <section className="mt-4 rounded-xl border border-emerald-200 bg-emerald-50/60 p-3">
              <div className="mb-2 flex items-center justify-between gap-2">
                <div>
                  <h2 className="text-sm font-bold text-emerald-900">Procesos en curso</h2>
                  <p className="text-[11px] text-emerald-700">Avance recuperado desde Unitec</p>
                </div>
                <span className="rounded-full bg-white px-2 py-0.5 text-[10px] font-semibold text-emerald-700">
                  {enCurso.length} en curso
                </span>
              </div>
              <div className="space-y-2">
                {enCurso.map((avance) => (
                  <article key={`en-curso-${avance.numero_proceso}`} className="rounded-lg border border-emerald-200 bg-white p-3">
                    <div className="flex items-start justify-between gap-2">
                      <div>
                        <div className="text-sm font-bold text-gray-900">Proceso {avance.numero_proceso}</div>
                        <div className="text-[11px] text-gray-500">Inicio {formatInicio(avance.inicio)}</div>
                      </div>
                      <div className="text-right text-sm font-bold text-emerald-700">
                        {formatNumber(avance.porcentaje_avance, 1)}%
                        {avance.fuente === 'folios' && <span className="text-[10px] ml-1 text-emerald-500">(folios)</span>}
                      </div>
                    </div>
                    <div className="mt-2 h-2 w-full overflow-hidden rounded-full bg-emerald-100">
                      <div
                        className="h-full rounded-full bg-emerald-600"
                        style={{ width: `${Math.min(100, Math.max(0, Number(avance.porcentaje_avance || 0)))}%` }}
                      />
                    </div>
                    <div className="mt-1 text-[10px] text-emerald-700">
                      {formatNumber(avance.kilos_vaciados)} / {formatNumber(avance.kilos_planificados)} kg
                    </div>
                  </article>
                ))}
              </div>
            </section>
          ) : null}

          <section className="mt-4 space-y-4">
            {grupos.length === 0 ? (
              <div className="rounded-xl border border-gray-200 bg-white p-6 text-center text-sm text-gray-600">
                Sin datos para los filtros seleccionados.
              </div>
            ) : (
              grupos.map((turno) => (
                <div key={`turno-${turno.turno}`} className="rounded-xl border border-gray-200 bg-white p-3 shadow-sm">
                  <div className="flex items-start justify-between gap-2 border-b border-gray-100 pb-2">
                    <div>
                      <h2 className="text-sm font-bold text-gray-900">Turno {turno.turno}</h2>
                      <p className="text-[11px] text-gray-500">{formatNumber(turno.lotes)} lotes</p>
                    </div>
                    <div className="text-right">
                      <div className="text-sm font-bold text-gray-900">{formatNumber(turno.kilos)} kg</div>
                      <div className="text-[11px] text-gray-500">{formatNumber(turno.bins)} bins</div>
                    </div>
                  </div>

                  <div className="mt-3 space-y-4">
                    {turno.lineas.map((linea) => (
                      <div key={`${turno.turno}-${linea.linea}`}>
                        <div className="mb-2 flex items-center justify-between gap-2">
                          <div className="text-xs font-bold text-gray-700">Línea {linea.linea}</div>
                          <div className="text-right text-[11px] text-gray-500">
                            {formatNumber(linea.kilos)} kg · {formatNumber(linea.bins)} bins
                          </div>
                        </div>
                        <div className="space-y-3">
                          {linea.procesos.map((proceso) => (
                            <div key={`${turno.turno}-${linea.linea}-${proceso.proceso}`}>
                              <div className="mb-2 flex items-center justify-between gap-2">
                                <div className="flex items-center gap-2 flex-wrap">
                                  <span className="text-xs font-semibold text-gray-800">
                                    {proceso.proceso === 'Sin proceso' ? 'Sin proceso' : `Proceso ${proceso.proceso}`}
                                  </span>
                                  {proceso.especie && proceso.especie !== '—' ? (
                                    <span className="text-[10px] text-gray-500 uppercase tracking-wider">{proceso.especie}</span>
                                  ) : null}
                                  {proceso.procesado ? (
                                    <span className="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold text-amber-800">
                                      Procesado
                                    </span>
                                  ) : null}
                                  {proceso.procesando ? (
                                    <span className="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-semibold text-emerald-800">
                                      En proceso
                                    </span>
                                  ) : null}
                                  {!proceso.procesando && !proceso.procesado && proceso.planificados > 0 ? (
                                    <span className="rounded-full bg-red-100 px-2 py-0.5 text-[10px] font-semibold text-red-800">
                                      Planificado
                                    </span>
                                  ) : null}
                                </div>
                                <div className="text-right text-[11px] text-gray-500">
                                  {formatNumber(proceso.kilos)} kg · {formatNumber(proceso.bins)} bins
                                </div>
                              </div>
                              {proceso.porcentaje_avance !== null && Number(proceso.porcentaje_avance) > 0 ? (
                                <>
                                  <div className="mb-2 rounded-lg border rounded-lg bg-emerald-50 p-3">
                                    <div className="mb-2 flex items-center justify-between">
                                      <div className="flex items-center gap-2">
                                        <span className="text-xs font-semibold text-emerald-900 uppercase">
                                          Avance del proceso
                                        </span>
                                        {proceso.avance_fuente === 'folios' ? (
                                          <span className="rounded-full bg-emerald-200 px-2 py-0.5 text-[10px] font-semibold text-emerald-800">
                                            Folios
                                          </span>
                                        ) : null}
                                        <span className="text-[10px] font-bold text-emerald-700">
                                          {formatNumber(proceso.porcentaje_avance, 1)}%
                                        </span>
                                      </div>
                                      <div className="w-10 h-10 rounded-full border-4 border-emerald-200 border-t-emerald-600 flex items-center justify-center relative overflow-hidden">
                                        <div className="absolute inset-0 flex items-center justify-center">
                                          <span className="text-[10px] font-bold text-emerald-900">
                                            {Math.round(Number(proceso.porcentaje_avance || 0))}%
                                          </span>
                                        </div>
                                        <div
                                          className="absolute inset-0 border-4 border-transparent border-t-emerald-600 rounded-full"
                                          style={{
                                transform: `rotate(${Math.min(100, Math.max(0, Number(proceso.porcentaje_avance || 0)) / 100 * 360)}deg)`,
                              }}
                                        />
                                      </div>
                                    </div>
                                    <div className="mt-2 h-2 w-full overflow-hidden rounded-full bg-emerald-100">
                                      <div
                                        className="h-full rounded-full bg-emerald-600 transition-all duration-500"
                                        style={{
                                          width: `${Math.min(100, Math.max(0, Number(proceso.porcentaje_avance || 0)))}%`,
                                        }}
                                      />
                                    </div>
                                    <div className="mt-1 flex justify-between text-[10px] text-emerald-700">
                                      <span>
                                        {proceso.avance_fuente === 'folios'
                                          ? `${formatNumber(proceso.kilos_vaciados)} / ${formatNumber(proceso.kilos_planificados)} bins`
                                          : `${formatNumber(proceso.kilos_vaciados)} / ${formatNumber(proceso.kilos_planificados)} kg`}
                                      </span>
                                      <span className="text-emerald-500">1 folio = 1 bin</span>
                                    </div>
                                    {proceso.avance_fuente === 'folios' && proceso.kilos_procesados > 0 ? (
                                      <div className="mt-1 flex items-center gap-1 text-[10px] text-emerald-700">
                                        <span className="font-semibold">Kilos procesados:</span>
                                        <span className="font-bold">{formatNumber(proceso.kilos_procesados)} kg</span>
                                      </div>
                                    ) : null}
                                    {proceso.avance_fuente === 'folios' && proceso.kilos_planificados > proceso.kilos_vaciados ? (
                                      <div className="mt-1 flex items-center gap-1 text-[10px] text-amber-700">
                                        <span className="font-semibold">Faltan por pasar:</span>
                                        <span className="font-bold">
                                          {formatNumber(proceso.kilos_planificados - proceso.kilos_vaciados)} bins
                                        </span>
                                      </div>
                                    ) : null}
                                  </div>
                                  <div className="mb-2 mt-3">
                                    <div className="flex justify-between mb-2 text-[10px] text-gray-500 uppercase tracking-wider font-semibold">
                                      <span>Bins pasados</span>
                                      <span>Bins totales</span>
                                    </div>
                                    <div className="grid grid-cols-8 gap-0">
                                      {Array.from({ length: Number(proceso.kilos_planificados || 0) }).map((_, i) => {
                                        const binNumber = i + 1
                                        const estaPasado = proceso.avance_fuente === 'folios'
                                          ? binNumber <= Number(proceso.kilos_vaciados)
                                          : Number(proceso.porcentaje_avance || 0) >= (binNumber / Number(proceso.kilos_planificados || 1)) * 100
                                        return (
                                          <div
                                            key={i}
                                            className={`w-2.5 h-2.5 rounded border flex items-center justify-center ${
                                              estaPasado
                                                ? 'bg-emerald-500 border-emerald-500'
                                                : 'bg-gray-200 border-gray-300'
                                            }`}
                                            title={`Bin ${binNumber}${estaPasado ? ' · pasado' : ''}`}
                                          />
                                        )
                                      })}
                                    </div>
                                  </div>
                                </>
                              ) : null}
                              {(() => {
                                const destinos = listValues(proceso.destinos, proceso.destino)
                                const embalajes = listValues(proceso.embalajes, proceso.embalaje)
                                const detalle = Array.isArray(proceso.embalajes_detalle) ? proceso.embalajes_detalle : []
                                const embalajesDetalle = detalle.length > 0
                                  ? detalle
                                  : embalajes.map((embalaje) => ({ key: String(embalaje), destino: '', c_item: String(embalaje), descripcion: '' }))

                                if (destinos.length === 0 && embalajesDetalle.length === 0) return null

                                return (
                                  <div className="mb-2 mt-3 rounded-lg border border-gray-200 bg-gray-50 p-2">
                                    <div className="flex justify-between mb-1 text-[10px] text-gray-500 uppercase tracking-wider font-semibold">
                                      <span>Destinos y embalajes del instructivo</span>
                                      {proceso.instructivo_version_cambiado ? (
                                        <span className="rounded bg-amber-100 px-1.5 py-0.5 text-[9px] font-bold text-amber-800">
                                          v{proceso.instructivo_version || ''}
                                        </span>
                                      ) : null}
                                    </div>
                                    <div className="grid grid-cols-1 gap-2 text-xs">
                                      <div className="rounded bg-white border border-gray-300 px-2 py-1">
                                        <div className="text-gray-500">Destinos</div>
                                        {destinos.length > 0 ? (
                                          <div className="mt-1 flex flex-wrap gap-1">
                                            {destinos.map((destino) => (
                                              <span key={destino} className="rounded-full border border-gray-300 bg-gray-50 px-2 py-0.5 font-semibold text-gray-900">
                                                {destino}
                                              </span>
                                            ))}
                                          </div>
                                        ) : (
                                          <div className="font-semibold text-gray-900">—</div>
                                        )}
                                      </div>
                                      <div className="rounded bg-white border border-gray-300 px-2 py-1">
                                        <div className="text-gray-500">Embalajes</div>
                                        {embalajesDetalle.length > 0 ? (
                                          <ul className="mt-1 space-y-1">
                                            {embalajesDetalle.map((item, index) => (
                                              <li key={`${item.key || item.c_item}-${item.destino || ''}-${index}`}>
                                                {item.destino ? (
                                                  <span className="mr-1 rounded bg-gray-200 px-1.5 py-0.5 text-[10px] font-bold text-gray-700">
                                                    {item.destino}
                                                  </span>
                                                ) : null}
                                                <span className="font-semibold text-gray-900">{item.c_item || '—'}</span>
                                                {item.descripcion ? <span className="text-gray-600"> · {item.descripcion}</span> : null}
                                              </li>
                                            ))}
                                          </ul>
                                        ) : (
                                          <div className="font-semibold text-gray-900">—</div>
                                        )}
                                      </div>
                                    </div>
                                  </div>
                                )
                              })()}
                              <div className="space-y-2">
                                {proceso.filas.map((fila) => (
                                  <LotCard key={String(fila.clave)} fila={fila} />
                                ))}
                              </div>
                            </div>
                          ))}
                        </div>
                      </div>
                    ))}
                  </div>
                </div>
              ))
            )}
          </section>
        </div>
      </main>
    </>
  )
}
