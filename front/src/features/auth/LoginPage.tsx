import { useState, type FormEvent } from 'react'
import { CircleNotch } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { ApiError } from '@/shared/api/http'
import { useAuth } from '@/shared/auth/useAuth'

/**
 * Lectura de diseño (skill taste): acceso a un sistema interno de cobranza para
 * funcionarios, lenguaje institucional, sobre el design system del proyecto.
 * Dials: variance 3 / motion 2 / density 5. Jerarquia por peso y color, no por
 * escala; sin gradientes, sin glassmorphism, sin display serif.
 */
export function LoginPage() {
  const { ingresar } = useAuth()
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [error, setError] = useState<string>()
  const [enviando, setEnviando] = useState(false)

  async function onSubmit(evento: FormEvent) {
    evento.preventDefault()
    setError(undefined)
    setEnviando(true)
    try {
      await ingresar(email, password)
    } catch (e) {
      setError(
        e instanceof ApiError
          ? (Object.values(e.errors)[0]?.[0] ?? e.message)
          : 'No se pudo conectar con el servidor.',
      )
    } finally {
      setEnviando(false)
    }
  }

  return (
    <div className="grid min-h-svh bg-background lg:grid-cols-[1fr_28rem]">
      <aside className="flex flex-col justify-between gap-12 border-b border-border bg-sidebar p-8 lg:border-b-0 lg:border-r lg:p-14">
        <div className="flex items-center gap-3">
          <img
            src="/escudo-imsj.png"
            alt="Intendencia de San Jose"
            className="size-11 rounded-sm bg-white/95 p-1"
          />
          <p className="text-sm font-medium leading-tight">
            Intendencia de
            <br />
            San Jose
          </p>
        </div>

        <div className="max-w-xl">
          <h1 className="text-2xl font-semibold tracking-tight lg:text-3xl">
            Sistema de Gestion de Morosidad
          </h1>
          <p className="mt-3 max-w-[60ch] text-sm leading-relaxed text-muted-foreground">
            Cartera de deudores por padron, registro de las gestiones de cobranza y seguimiento de
            convenios.
          </p>

          <dl className="mt-10 max-w-md divide-y divide-border border-y border-border text-sm">
            <div className="flex gap-4 py-3">
              <dt className="w-40 shrink-0 font-mono text-[11px] uppercase tracking-wide text-muted-foreground">
                Acceso
              </dt>
              <dd className="text-muted-foreground">Nominal, con credenciales institucionales</dd>
            </div>
            <div className="flex gap-4 py-3">
              <dt className="w-40 shrink-0 font-mono text-[11px] uppercase tracking-wide text-muted-foreground">
                Registro
              </dt>
              <dd className="text-muted-foreground">
                Cada accion queda en la bitacora de auditoria con usuario y fecha
              </dd>
            </div>
            <div className="flex gap-4 py-3">
              <dt className="w-40 shrink-0 font-mono text-[11px] uppercase tracking-wide text-muted-foreground">
                Alcance
              </dt>
              <dd className="text-muted-foreground">Uso exclusivo del personal autorizado</dd>
            </div>
          </dl>
        </div>

        <p className="font-mono text-[11px] text-muted-foreground">
          Proyecto Fin de Carrera 2026, Tecnologo en Informatica UTEC
        </p>
      </aside>

      <main className="flex items-center p-8 lg:p-12">
        <form onSubmit={onSubmit} className="w-full max-w-sm" noValidate>
          <h2 className="text-base font-semibold">Ingresar</h2>

          <div className="mt-7 space-y-5">
            <div className="space-y-1.5">
              <Label htmlFor="email" className="text-xs font-normal text-muted-foreground">
                Correo institucional
              </Label>
              <Input
                id="email"
                name="email"
                type="email"
                autoComplete="username"
                autoFocus
                required
                placeholder="nombre.apellido@imsj.gub.uy"
                value={email}
                onChange={(e) => setEmail(e.target.value)}
                aria-invalid={Boolean(error)}
                className="rounded-sm"
              />
            </div>

            <div className="space-y-1.5">
              <Label htmlFor="password" className="text-xs font-normal text-muted-foreground">
                Contrasena
              </Label>
              <Input
                id="password"
                name="password"
                type="password"
                autoComplete="current-password"
                required
                value={password}
                onChange={(e) => setPassword(e.target.value)}
                aria-invalid={Boolean(error)}
                aria-describedby={error ? 'error-login' : undefined}
                className="rounded-sm"
              />
            </div>

            {error && (
              <p
                id="error-login"
                role="alert"
                className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm"
              >
                {error}
              </p>
            )}

            <Button type="submit" className="w-full rounded-sm" disabled={enviando}>
              {enviando && <CircleNotch className="size-4 animate-spin" aria-hidden />}
              {enviando ? 'Verificando' : 'Ingresar'}
            </Button>
          </div>

          <p className="mt-10 border-t border-border pt-4 text-xs leading-relaxed text-muted-foreground">
            Si no podes ingresar, contacta a la administracion del sistema. La integracion con el
            directorio de usuarios de la Intendencia esta pendiente de definicion.
          </p>
        </form>
      </main>
    </div>
  )
}
