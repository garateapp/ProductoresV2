import { useMemo, useState } from 'react'
import { Head, Link, useForm } from '@inertiajs/react'
import axios from 'axios'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout'
import SearchableSelect from '@/Components/SearchableSelect'
import { Button } from '@/Components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card'
import { Input } from '@/Components/ui/input'
import { Label } from '@/Components/ui/label'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table'
import { Textarea } from '@/Components/ui/textarea'
import { ArrowLeft, Plus, RotateCcw, Trash2 } from 'lucide-react'
import { toast, Toaster } from 'sonner'

const formatQuantity = (value) => Number(value || 0).toLocaleString('es-CL', { maximumFractionDigits: 4 })
const formatDate = (value) => (value ? new Date(value).toLocaleString('es-CL', { dateStyle: 'short', timeStyle: 'short' }) : '-')

const emptyFreeItem = () => ({ material_id: '', cantidad: '', notas: '' })

export default function PersonDeliveryReturnCreate({ people = [], materials = [], centralLocation = null }) {
  const [selectedPerson, setSelectedPerson] = useState(null)
  const [loadingItems, setLoadingItems] = useState(false)
  const [deliveries, setDeliveries] = useState([])

  const { data, setData, post, processing, errors, transform } = useForm({
    person_id: '',
    person_name: '',
    person_position: '',
    person_area: '',
    returned_at: '',
    notes: '',
    delivery_items: [],
    free_items: [emptyFreeItem()],
  })

  const personOptions = useMemo(
    () => people.map((person) => ({
      value: String(person.id),
      label: person.area ? `${person.nombre} (${person.area})` : person.nombre,
      person,
    })),
    [people]
  )

  const materialOptions = useMemo(
    () => materials.map((material) => ({
      value: String(material.id),
      label: `${material.codigo} · ${material.nombre}${material.unit ? ` (${material.unit})` : ''}`,
      material,
    })),
    [materials]
  )

  const loadPersonItems = async (person) => {
    setSelectedPerson(person)
    setData((current) => ({
      ...current,
      person_id: person ? String(person.id) : '',
      person_name: person?.nombre || '',
      person_position: person?.cargo || '',
      person_area: person?.area || '',
      delivery_items: [],
    }))
    setDeliveries([])

    if (!person) return

    setLoadingItems(true)
    try {
      const response = await axios.get(route('inventory.person-deliveries.returns.person-items', person.id))
      const rows = (response.data?.deliveries || []).flatMap((delivery) =>
        (delivery.items || []).map((item) => ({
          key: `${delivery.id}-${item.id}`,
          person_delivery_item_id: item.id,
          material_id: item.material_id,
          cantidad: '',
          max: Number(item.cantidad_pendiente || 0),
          entrega: delivery.codigo,
          referencia: delivery.numero_referencia,
          fecha: delivery.delivered_at,
          material: item.material,
          pendiente: Number(item.cantidad_pendiente || 0),
          entregada: Number(item.cantidad_entregada || 0),
        }))
      )
      setDeliveries(response.data?.deliveries || [])
      setData((current) => ({ ...current, delivery_items: rows }))
    } catch (error) {
      toast.error('No se pudieron cargar los materiales entregados a la persona.')
    } finally {
      setLoadingItems(false)
    }
  }

  const updateDeliveryQty = (key, value) => {
    setData('delivery_items', data.delivery_items.map((row) => (
      row.key === key ? { ...row, cantidad: value } : row
    )))
  }

  const fillPending = (key) => {
    setData('delivery_items', data.delivery_items.map((row) => (
      row.key === key ? { ...row, cantidad: String(row.pendiente) } : row
    )))
  }

  const addFreeItem = () => setData('free_items', [...data.free_items, emptyFreeItem()])
  const removeFreeItem = (index) => setData('free_items', data.free_items.filter((_, i) => i !== index))
  const updateFreeItem = (index, field, value) => {
    const next = [...data.free_items]
    next[index] = { ...next[index], [field]: value }
    setData('free_items', next)
  }

  const selectedDeliveryItems = data.delivery_items
    .filter((row) => Number(row.cantidad) > 0)
    .map((row) => ({
      person_delivery_item_id: row.person_delivery_item_id,
      material_id: row.material_id,
      cantidad: row.cantidad,
    }))

  const selectedFreeItems = data.free_items
    .filter((row) => row.material_id && Number(row.cantidad) > 0)
    .map((row) => ({ material_id: Number(row.material_id), cantidad: row.cantidad, person_delivery_item_id: null }))

  const totalToReturn = [...selectedDeliveryItems, ...selectedFreeItems].length

  const submit = (event) => {
    event.preventDefault()
    const items = [...selectedDeliveryItems, ...selectedFreeItems]
    if (items.length === 0) {
      toast.error('Ingresa al menos una cantidad a devolver.')
      return
    }

    transform((formData) => ({
      ...formData,
      items,
    }))

    post(route('inventory.person-deliveries.returns.store'), {
      preserveScroll: true,
      onError: (formErrors) => {
        const message = Object.values(formErrors).flat().join(', ')
        toast.error(message || 'No se pudo registrar la devolución.')
      },
    })
  }

  return (
    <AuthenticatedLayout
      header={
        <div className="flex items-center justify-between gap-4">
          <div>
            <h2 className="font-semibold text-xl text-gray-800 leading-tight">Devolución de Materiales de Personas</h2>
            <p className="text-sm text-slate-600">Devuelve materiales a Bodega Central, con o sin entrega asociada.</p>
          </div>
          <Link href={route('inventory.person-deliveries.index')}>
            <Button variant="outline"><ArrowLeft className="w-4 h-4 mr-2" />Volver</Button>
          </Link>
        </div>
      }
    >
      <Head title="Devolución de Materiales" />
      <Toaster position="top-right" richColors />

      <div className="py-10">
        <div className="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-4">
          <form onSubmit={submit} className="space-y-4">
            <Card>
              <CardHeader><CardTitle>Datos de devolución</CardTitle></CardHeader>
              <CardContent className="grid gap-4 md:grid-cols-3">
                <div className="md:col-span-2">
                  <Label>Persona (opcional para devolución libre)</Label>
                  <SearchableSelect
                    options={personOptions}
                    value={personOptions.find((item) => item.value === String(data.person_id)) || null}
                    onChange={(option) => loadPersonItems(option?.person || null)}
                    placeholder="Buscar persona..."
                  />
                  {errors.person_id && <p className="text-sm text-red-600 mt-1">{errors.person_id}</p>}
                </div>
                <div>
                  <Label>Fecha devolución</Label>
                  <Input type="datetime-local" value={data.returned_at} onChange={(e) => setData('returned_at', e.target.value)} />
                </div>
                <div>
                  <Label>Destino</Label>
                  <Input value={centralLocation ? `${centralLocation.codigo} · ${centralLocation.nombre}` : 'Bodega Central no configurada'} disabled />
                  {errors.destination_location_id && <p className="text-sm text-red-600 mt-1">{errors.destination_location_id}</p>}
                </div>
                <div>
                  <Label>Cargo</Label>
                  <Input value={data.person_position} onChange={(e) => setData('person_position', e.target.value)} placeholder="Cargo" />
                </div>
                <div>
                  <Label>Área</Label>
                  <Input value={data.person_area} onChange={(e) => setData('person_area', e.target.value)} placeholder="Área" />
                </div>
                {!data.person_id && (
                  <div className="md:col-span-3">
                    <Label>Nombre persona (si no está en listado)</Label>
                    <Input value={data.person_name} onChange={(e) => setData('person_name', e.target.value)} placeholder="Nombre de quien devuelve" />
                  </div>
                )}
                <div className="md:col-span-3">
                  <Label>Observación</Label>
                  <Textarea value={data.notes} onChange={(e) => setData('notes', e.target.value)} rows={2} />
                </div>
              </CardContent>
            </Card>

            <Card>
              <CardHeader>
                <CardTitle>Materiales entregados a la persona</CardTitle>
                <p className="text-sm text-slate-600">Selecciona cuánto devolver. Solo se muestran líneas con saldo pendiente.</p>
              </CardHeader>
              <CardContent>
                {!selectedPerson && <p className="text-sm text-slate-500">Selecciona una persona para cargar sus entregas pendientes.</p>}
                {selectedPerson && loadingItems && <p className="text-sm text-slate-500">Cargando entregas...</p>}
                {selectedPerson && !loadingItems && data.delivery_items.length === 0 && (
                  <p className="text-sm text-slate-500">La persona no tiene materiales pendientes de devolución. Puedes usar la devolución libre.</p>
                )}
                {data.delivery_items.length > 0 && (
                  <Table>
                    <TableHeader>
                      <TableRow>
                        <TableHead>Acta</TableHead>
                        <TableHead>Fecha</TableHead>
                        <TableHead>Material</TableHead>
                        <TableHead className="text-right">Entregado</TableHead>
                        <TableHead className="text-right">Pendiente</TableHead>
                        <TableHead className="w-40 text-right">A devolver</TableHead>
                      </TableRow>
                    </TableHeader>
                    <TableBody>
                      {data.delivery_items.map((row) => (
                        <TableRow key={row.key}>
                          <TableCell className="font-mono text-xs">{row.referencia ?? row.entrega}</TableCell>
                          <TableCell>{formatDate(row.fecha)}</TableCell>
                          <TableCell>{row.material?.codigo} · {row.material?.nombre}</TableCell>
                          <TableCell className="text-right">{formatQuantity(row.entregada)}</TableCell>
                          <TableCell className="text-right font-medium">{formatQuantity(row.pendiente)}</TableCell>
                          <TableCell>
                            <div className="flex gap-2">
                              <Input
                                type="number"
                                min="0"
                                max={row.pendiente}
                                step="0.0001"
                                value={row.cantidad}
                                onChange={(e) => updateDeliveryQty(row.key, e.target.value)}
                              />
                              <Button type="button" variant="outline" size="sm" onClick={() => fillPending(row.key)}>Todo</Button>
                            </div>
                          </TableCell>
                        </TableRow>
                      ))}
                    </TableBody>
                  </Table>
                )}
                {errors.items && <p className="text-sm text-red-600 mt-2">{errors.items}</p>}
              </CardContent>
            </Card>

            <Card>
              <CardHeader className="flex flex-row items-center justify-between">
                <div>
                  <CardTitle>Devolución libre (sin entrega asociada)</CardTitle>
                  <p className="text-sm text-slate-600">Usa esta sección cuando no exista una entrega previa registrada.</p>
                </div>
                <Button type="button" variant="outline" size="sm" onClick={addFreeItem}>
                  <Plus className="w-4 h-4 mr-2" />Agregar material
                </Button>
              </CardHeader>
              <CardContent>
                <Table>
                  <TableHeader>
                    <TableRow>
                      <TableHead>Material</TableHead>
                      <TableHead className="w-48 text-right">Cantidad</TableHead>
                      <TableHead className="w-16"></TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {data.free_items.map((row, index) => (
                      <TableRow key={index}>
                        <TableCell>
                          <SearchableSelect
                            options={materialOptions}
                            value={materialOptions.find((item) => item.value === String(row.material_id)) || null}
                            onChange={(option) => updateFreeItem(index, 'material_id', option?.value || '')}
                            placeholder="Buscar material..."
                          />
                        </TableCell>
                        <TableCell>
                          <Input
                            type="number"
                            min="0"
                            step="0.0001"
                            value={row.cantidad}
                            onChange={(e) => updateFreeItem(index, 'cantidad', e.target.value)}
                          />
                        </TableCell>
                        <TableCell className="text-right">
                          <Button type="button" variant="ghost" size="sm" onClick={() => removeFreeItem(index)} disabled={data.free_items.length === 1 && !row.material_id && !row.cantidad}>
                            <Trash2 className="w-4 h-4" />
                          </Button>
                        </TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              </CardContent>
            </Card>

            <div className="flex items-center justify-end gap-3">
              <Link href={route('inventory.person-deliveries.index')}><Button type="button" variant="ghost">Cancelar</Button></Link>
              <Button type="submit" disabled={processing || !centralLocation}>
                <RotateCcw className="w-4 h-4 mr-2" />
                Registrar devolución ({totalToReturn})
              </Button>
            </div>
          </form>
        </div>
      </div>
    </AuthenticatedLayout>
  )
}
