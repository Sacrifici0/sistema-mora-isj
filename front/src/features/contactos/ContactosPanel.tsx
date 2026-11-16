import { useEffect, useId, useState, type FormEvent } from 'react'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Checkbox } from '@/components/ui/checkbox'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { api, ApiError } from '@/shared/api/http'
import { useAuth } from '@/shared/auth/useAuth'

type Contacto = {
  id: number
  padron_id: number | null
  tipo: string
  valor: string
  principal: boolean
  pertenece_a_tercero: boolean
  titular_descripcion: string | null
  estado: string
  fuente: { nombre: string } | null
  clave_institucional: string | null
  modificado_manualmente: boolean
  origenes: { id: number; padron_id: number; persona_informada: string | null; fuente: { nombre: string }; padron: { cm: string } }[]
}
const nuevo = { tipo: 'Llamada', valor: '', titular_descripcion: '', principal: false, pertenece_a_tercero: false }
const tipos: Record<string, string> = { Llamada: 'Teléfono', SMS: 'SMS', WhatsApp: 'WhatsApp', Email: 'Correo electrónico', Carta: 'Dirección postal' }

export function ContactosPanel({ ambito, entidadId }: { ambito: 'padrones' | 'contribuyentes'; entidadId: number }) {
  const { puede } = useAuth()
  const id = useId()
  const [contactos, setContactos] = useState<Contacto[]>([])
  const [cargando, setCargando] = useState(true)
  const [error, setError] = useState('')
  const [editor, setEditor] = useState<number | 'nuevo' | null>(null)
  const [formulario, setFormulario] = useState(nuevo)
  const [guardando, setGuardando] = useState(false)
  const ruta = `/${ambito}/${entidadId}/contactos`

  useEffect(() => {
    let vigente = true
    let version = 0
    const cargar = async () => {
      const actual = ++version
      try {
        const datos = await api.get<Contacto[]>(ruta)
        if (vigente && actual === version) { setContactos(datos); setError('') }
      } catch {
        if (vigente && actual === version) setError('No se pudieron cargar los contactos.')
      } finally {
        if (vigente && actual === version) setCargando(false)
      }
    }
    void cargar()
    window.addEventListener('contactos-actualizados', cargar)
    return () => { vigente = false; window.removeEventListener('contactos-actualizados', cargar) }
  }, [ruta])

  async function ejecutar(operacion: () => Promise<unknown>) {
    setGuardando(true)
    setError('')
    try {
      await operacion()
      setEditor(null)
      window.dispatchEvent(new Event('contactos-actualizados'))
    } catch (e) {
      setError(e instanceof ApiError ? Object.values(e.errors).flat().join(' ') || e.message : 'No se pudo guardar el contacto.')
    } finally {
      setGuardando(false)
    }
  }

  function guardar(evento: FormEvent) {
    evento.preventDefault()
    void ejecutar(() => editor === 'nuevo' ? api.post(ruta, formulario) : api.put(`/contactos/${editor}`, formulario))
  }

  return <section className="space-y-3">
    <h3 className="text-sm font-semibold">Contactos {ambito === 'padrones' ? 'del padrón' : 'del contribuyente'}</h3>
    {error && <p role="alert" className="text-sm text-destructive">{error}</p>}
    {cargando ? <p role="status" className="text-sm text-muted-foreground">Cargando contactos…</p> : <>
      {!contactos.length && <p className="text-sm text-muted-foreground">Sin contactos registrados.</p>}
      <ul className="divide-y divide-border">
        {contactos.map(contacto => <li key={contacto.id} className="space-y-1 py-3 text-sm">
          <p className="break-words font-medium">{contacto.valor}{contacto.estado !== 'activo' && ' · Eliminado'}</p>
          <p className="text-xs text-muted-foreground">{tipos[contacto.tipo] ?? contacto.tipo}{contacto.principal && ' · Principal'}{contacto.pertenece_a_tercero && ' · Pertenece a un tercero'}</p>
          <p className="text-xs text-muted-foreground">
            {contacto.clave_institucional ? 'Contacto importado · Sin verificación automática' : 'Contacto cargado por un usuario'}
            {contacto.modificado_manualmente && contacto.clave_institucional && ' · Modificado por un usuario'}
          </p>
          {contacto.origenes.filter(origen => ambito !== 'padrones' || origen.padron_id === entidadId).map(origen => <p key={origen.id} className="text-xs text-muted-foreground">
            Contacto informado por {origen.fuente.nombre} para este padrón · CM {origen.padron.cm}
            {origen.persona_informada && ` · Persona informada: ${origen.persona_informada}`}
          </p>)}
          {contacto.titular_descripcion && <p className="text-xs text-muted-foreground">Persona o referencia: {contacto.titular_descripcion}</p>}
          {puede('editar_contactos') && contacto.estado === 'activo' && <div className="flex gap-2">
            <Button size="sm" variant="outline" disabled={guardando} onClick={() => {
              setEditor(contacto.id)
              setFormulario({ tipo: contacto.tipo, valor: contacto.valor, titular_descripcion: contacto.titular_descripcion ?? '', principal: contacto.principal, pertenece_a_tercero: contacto.pertenece_a_tercero })
            }}>Editar</Button>
            <Button size="sm" variant="ghost" disabled={guardando} onClick={() => void ejecutar(() => api.delete(`/contactos/${contacto.id}`))}>Eliminar</Button>
          </div>}
        </li>)}
      </ul>
    </>}
    {puede('editar_contactos') && (editor === null
      ? <Button size="sm" variant="outline" disabled={guardando || cargando} onClick={() => { setEditor('nuevo'); setFormulario(nuevo) }}>Agregar contacto</Button>
      : <form onSubmit={guardar} className="space-y-3 rounded-sm border border-border p-3">
        <h4 className="text-sm font-medium">{editor === 'nuevo' ? 'Nuevo contacto' : 'Editar contacto'}</h4>
        <Label htmlFor={`${id}-tipo`}>Tipo</Label>
        <Select value={formulario.tipo} onValueChange={tipo => setFormulario({ ...formulario, tipo })} disabled={guardando}>
          <SelectTrigger id={`${id}-tipo`}><SelectValue /></SelectTrigger>
          <SelectContent>{Object.entries(tipos).map(([valor, etiqueta]) => <SelectItem key={valor} value={valor}>{etiqueta}</SelectItem>)}</SelectContent>
        </Select>
        <Label htmlFor={`${id}-valor`}>Valor</Label>
        <Input id={`${id}-valor`} required maxLength={255} disabled={guardando} value={formulario.valor} onChange={e => setFormulario({ ...formulario, valor: e.target.value })} />
        <Label htmlFor={`${id}-persona`}>Persona o referencia</Label>
        <Input id={`${id}-persona`} maxLength={255} disabled={guardando} value={formulario.titular_descripcion} onChange={e => setFormulario({ ...formulario, titular_descripcion: e.target.value })} />
        <div className="flex items-center gap-2">
          <Checkbox id={`${id}-principal`} checked={formulario.principal} disabled={guardando} onCheckedChange={valor => setFormulario({ ...formulario, principal: valor === true })} />
          <Label htmlFor={`${id}-principal`}>Contacto principal</Label>
        </div>
        <div className="flex items-center gap-2">
          <Checkbox id={`${id}-tercero`} checked={formulario.pertenece_a_tercero} disabled={guardando} onCheckedChange={valor => setFormulario({ ...formulario, pertenece_a_tercero: valor === true })} />
          <Label htmlFor={`${id}-tercero`}>Pertenece a un tercero</Label>
        </div>
        <div className="flex gap-2">
          <Button type="submit" size="sm" disabled={guardando}>{guardando ? 'Guardando…' : 'Guardar'}</Button>
          <Button type="button" size="sm" variant="ghost" disabled={guardando} onClick={() => setEditor(null)}>Cancelar</Button>
        </div>
      </form>)}
  </section>
}
