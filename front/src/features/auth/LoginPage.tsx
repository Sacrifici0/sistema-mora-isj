import { useId, useState, type FormEvent } from 'react'
import { CircleNotch, Eye, EyeSlash, SignIn } from '@phosphor-icons/react'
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
 * Composicion tomada de la referencia (Remote): columna unica centrada, campos
 * angostos y fila de "mantener la sesion". El escudo de San José y el nombre de
 * la aplicación, con la estructura y una tipografía cercana a la del logo,
 * encabezan el formulario.
 * El formulario va sobre la superficie `card`, sin borde y con sombra tenida al tono
 * del tema, para separarlo del fondo de la página en ambos temas.
 * Campos y botón de 40 px, etiquetas de 14 px en color de texto y el azul
 * institucional (`--marca`, que es `--primary`) como único acento.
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
      <form
        onSubmit={onSubmit}
        className="w-full max-w-[24rem] rounded-md bg-card px-6 py-9 text-card-foreground shadow-[0_1px_3px_oklch(0.215_0.014_258/0.08),0_16px_40px_-16px_oklch(0.215_0.014_258/0.25)] sm:px-8 dark:shadow-[0_1px_2px_oklch(0.10_0.014_258/0.5),0_20px_48px_-16px_oklch(0.10_0.014_258/0.8)]"
        noValidate
      >
        <img
          src={`${import.meta.env.BASE_URL}escudo-san-jose.png`}
          alt="Escudo de San José"
          width={266}
          height={241}
          className="mx-auto h-16 w-auto"
        />
        {/* Nombre de la aplicación con la misma estructura del logo: primera línea liviana y segunda en negrita. */}
        <h1 className="mt-5 text-center font-marca text-[1.75rem] leading-[1.05] text-marca-texto">
          <span className="block font-normal">Sistema de</span>
          <strong className="block font-bold">Gestión de Morosidad</strong>
        </h1>

        <div className="mt-7 space-y-5 border-t border-border pt-7">
          <div className="space-y-2">
            <Label htmlFor="email" className="text-sm font-medium">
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
              className="h-10 rounded-sm"
            />
          </div>

          <div className="space-y-2">
            <Label htmlFor="password" className="text-sm font-medium">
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
                className="h-10 rounded-sm pr-10"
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
            <Label htmlFor="recordarme" className="text-sm font-normal text-muted-foreground">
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
            className="mt-1 h-10 w-full rounded-sm active:translate-y-px"
            disabled={enviando}
          >
            {enviando ? <CircleNotch className="size-4 animate-spin" aria-hidden /> : <SignIn className="size-4" aria-hidden />}
            {enviando ? 'Verificando' : 'Ingresar'}
          </Button>
        </div>
      </form>
    </main>
  )
}
