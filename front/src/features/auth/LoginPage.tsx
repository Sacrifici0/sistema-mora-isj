import { useId, useState, type FormEvent } from 'react'
import { CircleNotch, Eye, EyeSlash } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { ApiError } from '@/shared/api/http'
import { useAuth } from '@/shared/auth/useAuth'
import { ThemeToggle } from '@/shared/theme/ThemeToggle'

/**
 * Lectura de diseño (skill taste): redisenio preserve de una superficie de
 * autenticacion de sector publico para funcionarios municipales, lenguaje
 * institucional, sobre los tokens del proyecto.
 * Dials: variance 3 / motion 2 / density 4.
 *
 * Composicion tomada de la referencia (Remote): columna unica centrada, escudo
 * arriba, campos angostos y fila de "mantener la sesion".
 * Lo que no se toma: etiquetas visibles en vez de placeholder como etiqueta, y
 * sin enlaces a flujos que el sistema no tiene (alta de cuenta, recuperacion de
 * contrasena, SSO).
 */
export function LoginPage() {
  const { ingresar } = useAuth()
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [recordarme, setRecordarme] = useState(false)
  const [verPassword, setVerPassword] = useState(false)
  const [error, setError] = useState<string>()
  const [enviando, setEnviando] = useState(false)
  const idError = useId()

  async function onSubmit(evento: FormEvent) {
    evento.preventDefault()
    setError(undefined)
    setEnviando(true)
    try {
      await ingresar(email, password, recordarme)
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
    <main className="relative flex min-h-svh items-center justify-center bg-background px-6 py-12">
      <div className="absolute right-4 top-4">
        <ThemeToggle />
      </div>
      <form onSubmit={onSubmit} className="w-full max-w-[20rem]" noValidate>
        <div className="flex flex-col items-center text-center">
          <img
            src="/escudo-imsj.png"
            alt="Escudo de la Intendencia de San José"
            className="size-14 rounded-sm bg-white/95 p-1.5"
          />
          <p className="mt-3 text-sm text-muted-foreground">Intendencia de San José</p>
          <h1 className="mt-1.5 text-xl font-semibold tracking-tight">
            Sistema de Gestión de Morosidad
          </h1>
        </div>

        <div className="mt-9 space-y-5">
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
              aria-describedby={error ? idError : undefined}
              className="rounded-sm"
            />
          </div>

          <div className="space-y-1.5">
            <Label htmlFor="password" className="text-xs font-normal text-muted-foreground">
              Contraseña
            </Label>
            <div className="relative">
              <Input
                id="password"
                name="password"
                type={verPassword ? 'text' : 'password'}
                autoComplete="current-password"
                required
                value={password}
                onChange={(e) => setPassword(e.target.value)}
                aria-invalid={Boolean(error)}
                aria-describedby={error ? idError : undefined}
                className="rounded-sm pr-10"
              />
              <button
                type="button"
                onClick={() => setVerPassword((v) => !v)}
                aria-label={verPassword ? 'Ocultar contraseña' : 'Mostrar contraseña'}
                aria-pressed={verPassword}
                className="absolute right-0 top-0 flex h-full w-10 items-center justify-center rounded-sm text-muted-foreground transition-colors hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
              >
                {verPassword ? (
                  <EyeSlash className="size-4" aria-hidden />
                ) : (
                  <Eye className="size-4" aria-hidden />
                )}
              </button>
            </div>
          </div>

          <div className="flex items-center gap-2.5">
            <Checkbox
              id="recordarme"
              name="recordarme"
              checked={recordarme}
              onCheckedChange={(valor) => setRecordarme(valor === true)}
            />
            <Label htmlFor="recordarme" className="text-xs font-normal text-muted-foreground">
              Mantener la sesión iniciada
            </Label>
          </div>

          {error && (
            <p
              id={idError}
              role="alert"
              className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm"
            >
              {error}
            </p>
          )}

          <Button
            type="submit"
            className="w-full rounded-sm active:translate-y-px"
            disabled={enviando}
          >
            {enviando && <CircleNotch className="size-4 animate-spin" aria-hidden />}
            {enviando ? 'Verificando' : 'Ingresar'}
          </Button>
        </div>

        <p className="mt-9 border-t border-border pt-4 text-center text-xs leading-relaxed text-muted-foreground">
          Si no podés ingresar, contactá a la administración del sistema. La integración con el
          directorio de usuarios de la Intendencia está pendiente de definición.
        </p>
      </form>
    </main>
  )
}
