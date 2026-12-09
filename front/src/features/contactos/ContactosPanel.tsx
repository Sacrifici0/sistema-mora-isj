import { useEffect, useId, useRef, useState, type FormEvent } from 'react'
import { Dialog } from 'radix-ui'
import { AddressBook, ArrowCounterClockwise, Check, CircleNotch, DeviceMobile, Envelope, FloppyDisk, MapPin, PencilSimple, Phone, Plus, Prohibit, X } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Checkbox } from '@/components/ui/checkbox'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { api, ApiError } from '@/shared/api/http'
import { useAuth } from '@/shared/auth/useAuth'
import { HistorialContactos } from './HistorialContactos'

type Contacto = {
  id: number
  padron_id: number | null
  contribuyente_id: number | null
  padron?: { cm: string } | null
  tipo: string
  valor: string
  principal: boolean
  pertenece_a_tercero: boolean
  titular_descripcion: string | null
  estado: string
  motivo_baja: string | null
  fuente: { nombre: string } | null
  clave_institucional: string | null
  modificado_manualmente: boolean
  origenes: { id: number; padron_id: number; persona_informada: string | null; fuente: { nombre: string }; padron: { cm: string } }[]
}
const nuevo = { tipo: 'Celular', valor: '', titular_descripcion: '', principal: false, pertenece_a_tercero: false }
const tipos: Record<string, string> = { Celular: 'Teléfono celular', TelefonoLinea: 'Teléfono de línea', Email: 'Correo electrónico', Carta: 'Dirección' }
const etiquetas: Record<string, string> = { ...tipos, Llamada: 'Teléfono', SMS: 'Teléfono (registrado como SMS)', WhatsApp: 'Teléfono (registrado como WhatsApp)' }
const campos: Record<string, string> = { Celular: 'Número de celular', TelefonoLinea: 'Número de teléfono', Email: 'Correo electrónico', Carta: 'Dirección' }

function validarContacto(tipo: string, valor: string): string {
  const texto = valor.trim()
  if (!texto) return `Completá el campo ${(campos[tipo] ?? 'Número de teléfono').toLowerCase()}.`
  if (texto.length > 255) return 'El dato de contacto no puede superar los 255 caracteres.'
  if (tipo === 'Email' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(texto)) return 'Ingresá un correo válido, por ejemplo: nombre@dominio.com.'
  if (tipo !== 'Email' && tipo !== 'Carta' && (!/^\+?[0-9\s().-]+$/.test(texto) || texto.replace(/\D/g, '').length < 3)) return 'Ingresá un teléfono válido, con números y, si corresponde, el prefijo del país.'
  return ''
}

export function ContactosPanel({ ambito, entidadId, soloLectura = false, incluirPadrones = false, compacto = false }: { ambito: 'padrones' | 'contribuyentes'; entidadId: number; soloLectura?: boolean; incluirPadrones?: boolean; compacto?: boolean }) {
  const { puede } = useAuth()
  const id = useId()
  const [contactos, setContactos] = useState<Contacto[]>([])
  const [cargando, setCargando] = useState(true)
  const [error, setError] = useState('')
  const [editor, setEditor] = useState<number | 'nuevo' | null>(null)
  const [baja, setBaja] = useState<Contacto | null>(null)
  const [bajaAbierta, setBajaAbierta] = useState(false)
  const [motivo, setMotivo] = useState('')
  const [tituloEditor, setTituloEditor] = useState('Agregar contacto')
  const [formulario, setFormulario] = useState(nuevo)
  const [guardando, setGuardando] = useState(false)
  const [validar, setValidar] = useState(false)
  const campoValor = useRef<HTMLInputElement>(null)
  const errorValor = validar ? validarContacto(formulario.tipo, formulario.valor) : ''
  const disparador = useRef<HTMLButtonElement | null>(null)
  const editable = !soloLectura && puede('editar_contactos')
  const ruta = `/${ambito}/${entidadId}/contactos`
  const rutaConsulta = incluirPadrones ? `${ruta}?incluir_padrones=1` : ruta

  useEffect(() => {
    let vigente = true
    let version = 0
    const cargar = async () => {
      const actual = ++version
      try {
        const datos = await api.get<Contacto[]>(rutaConsulta)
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
  }, [rutaConsulta])

  async function ejecutar(operacion: () => Promise<unknown>) {
    setGuardando(true)
    setError('')
    try {
      await operacion()
      setEditor(null)
      setBajaAbierta(false)
      window.dispatchEvent(new Event('contactos-actualizados'))
    } catch (e) {
      setError(e instanceof ApiError ? Object.values(e.errors).flat().join(' ') || e.message : 'No se pudo guardar el contacto.')
    } finally {
      setGuardando(false)
    }
  }

  function guardar(evento: FormEvent) {
    evento.preventDefault()
    setValidar(true)
    setError('')
    if (validarContacto(formulario.tipo, formulario.valor)) {
      campoValor.current?.focus()
      return
    }
    const datos = { ...formulario, valor: formulario.valor.trim() }
    void ejecutar(() => editor === 'nuevo' ? api.post(ruta, datos) : api.put(`/contactos/${editor}`, datos))
  }

  const visibles = compacto ? contactos.filter(c => c.estado === 'activo') : contactos
  return <section className={compacto ? 'space-y-1' : 'space-y-3'}>
    <div className="flex flex-wrap items-center justify-between gap-3">
      <h3 className="flex items-center gap-2 font-heading text-base font-semibold"><AddressBook className="size-4 text-primary" aria-hidden />{compacto ? 'Contactos' : ambito === 'padrones' ? 'Contactos del padrón' : 'Contactos del contribuyente'}</h3>
       <div className="flex flex-wrap items-center gap-1">{compacto && ambito === 'contribuyentes' && <HistorialContactos ruta={ruta} editable={editable} />}
       {editable && <Button size="sm" variant="outline" disabled={guardando || cargando} onClick={e => { disparador.current = e.currentTarget; setBaja(null); setError(''); setValidar(false); setTituloEditor('Agregar contacto'); setEditor('nuevo'); setFormulario(nuevo) }}><Plus aria-hidden />Agregar contacto</Button>}</div>
    </div>
    {error && editor === null && !bajaAbierta && <p role="alert" className="text-sm text-destructive">{error}</p>}
    {cargando ? <p role="status" className="text-sm text-muted-foreground">Cargando contactos…</p> : <>
      {!error && !visibles.length && <p className={compacto ? 'text-sm text-muted-foreground' : 'border-y bg-muted/30 px-4 py-4 text-sm text-muted-foreground'}>{compacto ? 'Sin contactos activos.' : 'Sin contactos registrados.'}{editable && !compacto && ' Podés agregar un teléfono, un correo o una dirección.'}</p>}
      <ul className={compacto ? 'grid grid-cols-[repeat(auto-fit,minmax(min(100%,19rem),1fr))] gap-x-5 gap-y-2' : 'divide-y divide-border'}>
         {visibles.map(contacto => {
           const cantidadPadrones = new Set(contacto.origenes.map(origen => origen.padron_id)).size
           const puedeEditar = editable && (!incluirPadrones || contacto.contribuyente_id === entidadId)
          const Icono = contacto.tipo === 'Celular' ? DeviceMobile : contacto.tipo === 'Email' ? Envelope : contacto.tipo === 'Carta' ? MapPin : Phone
          return <li key={contacto.id} className={compacto ? 'flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1.5 border-t pt-2 text-sm' : 'space-y-1 py-3 text-sm'}>
           <p className="flex flex-wrap items-center gap-2 font-semibold"><Icono className="size-4 shrink-0 text-primary" aria-hidden /><span className="min-w-0 break-words">{contacto.valor}{contacto.estado === 'baja' && ' · Dado de baja'}</span>{contacto.principal && <span className="rounded-full bg-primary/10 px-2 py-0.5 text-xs text-primary">Principal</span>}</p>
           <div className={compacto ? 'order-last flex min-w-0 basis-full flex-wrap items-baseline gap-x-3 gap-y-1 [overflow-wrap:anywhere]' : 'space-y-1'}>
           {!compacto && <><p className="text-xs text-muted-foreground">{etiquetas[contacto.tipo] ?? contacto.tipo}{contacto.pertenece_a_tercero && ' · Pertenece a un tercero'}</p>
           {contacto.estado === 'baja' && contacto.motivo_baja && <p className="text-xs text-muted-foreground">Motivo de baja: {contacto.motivo_baja}</p>}
          <p className="text-xs text-muted-foreground">
            {contacto.clave_institucional ? 'Contacto importado · Sin verificación automática' : 'Contacto cargado por un usuario'}
            {contacto.modificado_manualmente && contacto.clave_institucional && ' · Modificado por un usuario'}
          </p>
          {contacto.origenes.filter(origen => ambito !== 'padrones' || origen.padron_id === entidadId).map(origen => <p key={origen.id} className="text-xs text-muted-foreground">
            Contacto informado por {origen.fuente.nombre} para este padrón · CM {origen.padron.cm}
            {origen.persona_informada && ` · Persona informada: ${origen.persona_informada}`}
          </p>)}</>}
           {contacto.titular_descripcion && <p className="text-xs text-muted-foreground">Persona o referencia: {contacto.titular_descripcion}</p>}
           {incluirPadrones && contacto.padron && <p className="text-xs text-muted-foreground">Contacto del padrón · CM {contacto.padron.cm}</p>}
           {compacto && cantidadPadrones > 0 && <details className="basis-full text-xs text-muted-foreground">
             <summary className="cursor-pointer">Informado por {cantidadPadrones === 1 ? '1 padrón' : `${cantidadPadrones} padrones`}</summary>
             <ul>{contacto.origenes.map(origen => <li key={origen.id}>{origen.fuente.nombre} · CM {origen.padron.cm}</li>)}</ul>
           </details>}
           </div>
           {puedeEditar && contacto.estado === 'activo' && <div className={compacto ? 'ms-auto flex flex-wrap gap-1' : 'flex gap-2'}>
            <Button size="sm" variant="outline" disabled={guardando} onClick={e => {
              disparador.current = e.currentTarget
              setError('')
              setValidar(false)
               setEditor(contacto.id)
               setBaja(null)
              setTituloEditor('Editar contacto')
              setFormulario({ tipo: contacto.tipo, valor: contacto.valor, titular_descripcion: contacto.titular_descripcion ?? '', principal: contacto.principal && !contacto.pertenece_a_tercero, pertenece_a_tercero: contacto.pertenece_a_tercero })
            }}><PencilSimple aria-hidden />Editar</Button>
             <Button size="sm" variant="ghost" disabled={guardando} onClick={e => { disparador.current = e.currentTarget; setError(''); setMotivo(''); setBaja(contacto); setBajaAbierta(true) }}><Prohibit aria-hidden />Dar de baja</Button>
           </div>}
           {editable && contacto.estado === 'baja' && <Button size="sm" variant="outline" disabled={guardando} onClick={() => void ejecutar(() => api.post(`/contactos/${contacto.id}/reactivar`, {}))}><ArrowCounterClockwise aria-hidden />Reactivar</Button>}
        </li>})}
      </ul>
    </>}
    {editable && <Dialog.Root open={editor !== null || bajaAbierta} onOpenChange={abierto => { if (!abierto && !guardando) { setEditor(null); setBajaAbierta(false); setError('') } }}>
      <Dialog.Portal>
        <Dialog.Overlay className="panel-fondo fixed inset-0 z-50 bg-black/50" />
        <Dialog.Content onCloseAutoFocus={e => { e.preventDefault(); disparador.current?.focus() }} className="panel-superficie panel-centrado fixed left-1/2 top-1/2 z-50 max-h-[90dvh] w-[calc(100%-2rem)] max-w-lg -translate-x-1/2 -translate-y-1/2 overflow-y-auto rounded-lg border border-border bg-card p-6 shadow-lg">
        {baja ? <>
          <Dialog.Title className="text-lg font-semibold">Dar de baja contacto</Dialog.Title>
          <Dialog.Description className="mt-2 break-words text-sm">El contacto <strong>{baja.valor}</strong> quedará inactivo. Podés reactivarlo más adelante.</Dialog.Description>
          <form className="mt-5 space-y-3" onSubmit={e => { e.preventDefault(); if (motivo.trim() && !guardando) void ejecutar(() => api.delete(`/contactos/${baja.id}`, { motivo_baja: motivo.trim() })) }}>
            <Label htmlFor={`${id}-motivo`}>Motivo de la baja (obligatorio)</Label>
            <Input id={`${id}-motivo`} required maxLength={255} disabled={guardando} value={motivo} onChange={e => setMotivo(e.target.value)} />
            {error && <p role="alert" className="text-sm text-destructive">{error}</p>}
            <div className="flex gap-2"><Button type="button" variant="outline" disabled={guardando} onClick={() => { setBajaAbierta(false); setError('') }}><X aria-hidden />Cancelar</Button>
              <Button type="submit" variant="destructive" disabled={guardando || !motivo.trim()}>{guardando ? <CircleNotch aria-hidden className="animate-spin" /> : <Check aria-hidden />}Confirmar baja</Button></div>
          </form>
        </> : <><Dialog.Title className="text-lg font-semibold">{tituloEditor}</Dialog.Title>
        <Dialog.Description className="mt-1 text-sm text-muted-foreground">Completá los datos de contacto {ambito === 'padrones' ? 'del padrón' : 'del contribuyente'}.</Dialog.Description>
        <form noValidate onSubmit={guardar} className="mt-5 space-y-3">
        {error && <p role="alert" className="text-sm text-destructive">{error}</p>}
        <Label htmlFor={`${id}-tipo`}>Tipo</Label>
        <Select value={formulario.tipo} onValueChange={tipo => setFormulario({ ...formulario, tipo })} disabled={guardando}>
          <SelectTrigger id={`${id}-tipo`}><SelectValue /></SelectTrigger>
          <SelectContent>{!tipos[formulario.tipo] && <SelectItem value={formulario.tipo}>{etiquetas[formulario.tipo] ?? 'Teléfono'}</SelectItem>}{Object.entries(tipos).map(([valor, etiqueta]) => <SelectItem key={valor} value={valor}>{etiqueta}</SelectItem>)}</SelectContent>
        </Select>
        <Label htmlFor={`${id}-valor`}>{campos[formulario.tipo] ?? 'Número de teléfono'}</Label>
        <Input ref={campoValor} id={`${id}-valor`} type={formulario.tipo === 'Email' ? 'email' : formulario.tipo === 'Carta' ? 'text' : 'tel'} required aria-invalid={!!errorValor} aria-describedby={errorValor ? `${id}-valor-error` : undefined} maxLength={255} disabled={guardando} value={formulario.valor} onBlur={() => setValidar(true)} onChange={e => setFormulario({ ...formulario, valor: e.target.value })} />
        {errorValor && <p id={`${id}-valor-error`} role="alert" className="text-sm text-destructive">{errorValor}</p>}
        <Label htmlFor={`${id}-persona`}>Persona o referencia</Label>
        <Input id={`${id}-persona`} maxLength={255} disabled={guardando} value={formulario.titular_descripcion} onChange={e => setFormulario({ ...formulario, titular_descripcion: e.target.value })} />
        <div className="flex items-center gap-2">
          <Checkbox id={`${id}-principal`} checked={formulario.principal} disabled={guardando} onCheckedChange={valor => setFormulario({ ...formulario, principal: valor === true, pertenece_a_tercero: valor === true ? false : formulario.pertenece_a_tercero })} />
          <Label htmlFor={`${id}-principal`}>Contacto principal</Label>
        </div>
        <div className="flex items-center gap-2">
          <Checkbox id={`${id}-tercero`} checked={formulario.pertenece_a_tercero} disabled={guardando} onCheckedChange={valor => setFormulario({ ...formulario, pertenece_a_tercero: valor === true, principal: valor === true ? false : formulario.principal })} />
          <Label htmlFor={`${id}-tercero`}>Pertenece a un tercero</Label>
        </div>
        <div className="flex gap-2">
          <Button type="submit" size="sm" disabled={guardando}>{guardando ? <CircleNotch className="animate-spin" aria-hidden /> : <FloppyDisk aria-hidden />}{guardando ? 'Guardando…' : 'Guardar'}</Button>
          <Button type="button" size="sm" variant="ghost" disabled={guardando} onClick={() => { setEditor(null); setError('') }}><X aria-hidden />Cancelar</Button>
        </div>
        </form></>}
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>}
  </section>
}
