import { ArrowLeft, ArrowRight, FolderOpen, MagnifyingGlass } from '@phosphor-icons/react'
import { Link, useLocation, useNavigate } from 'react-router'
import { Button } from '@/components/ui/button'
import { useAuth } from '@/shared/auth/useAuth'
import { destinoInicial } from '@/shared/auth/accesos'

export function PaginaNoEncontrada() {
  const { usuario } = useAuth()
  const inicio = usuario ? destinoInicial(usuario) : '/ingresar'
  const navegar = useNavigate()
  const { pathname } = useLocation()
  const volver = () => {
    if (typeof window.history.state?.idx === 'number' && window.history.state.idx > 0) {
      void navegar(-1)
    } else {
      void navegar(inicio, { replace: true })
    }
  }

  return <section aria-labelledby="titulo-no-encontrada" className="mx-auto grid min-h-[calc(100svh-9rem)] max-w-6xl items-center gap-8 py-8 sm:py-12 lg:grid-cols-[1fr_1.1fr] lg:gap-12">
    <div className="order-2 min-w-0 lg:order-1">
      <div className="mb-6 inline-flex items-center gap-2 rounded-full border border-marca/20 bg-marca/5 px-3 py-1.5 text-xs font-medium text-marca-texto">
        <span className="size-1.5 rounded-full bg-marca" aria-hidden="true" />
        Página no encontrada
      </div>
      <h2 id="titulo-no-encontrada" className="max-w-lg text-3xl font-semibold leading-[1.12] tracking-tight sm:text-4xl xl:text-5xl">
        <span className="sr-only">Error 404. </span>No encontramos la página que buscás.
      </h2>
      <p className="mt-5 max-w-md text-base leading-relaxed text-muted-foreground">
        Puede que el enlace haya cambiado o que la dirección esté incompleta. Volvé a tu inicio para continuar.
      </p>
      <div className="mt-7 min-w-0 border-l-2 border-border-strong pl-4">
        <p className="text-xs text-muted-foreground">Dirección consultada</p>
        <p className="mt-1 break-all font-mono text-xs leading-relaxed text-foreground/75">{pathname}</p>
      </div>
      <div className="mt-8 flex flex-wrap items-center gap-3">
        <Button asChild className="h-11 gap-3 px-5"><Link to={inicio} replace>Ir a mi inicio<ArrowRight aria-hidden /></Link></Button>
        <Button variant="ghost" className="h-11 gap-2 px-4" onClick={volver}><ArrowLeft aria-hidden />Volver atrás</Button>
      </div>
    </div>
    <div aria-hidden="true" className="relative order-1 isolate mx-auto aspect-[1.15] w-full max-w-lg overflow-hidden rounded-[2rem] bg-muted/35 lg:order-2">
      <svg className="absolute inset-0 size-full text-border-strong/45" viewBox="0 0 460 400" fill="none">
        <path d="M0 80H460M0 160H460M0 240H460M0 320H460M76 0V400M153 0V400M230 0V400M307 0V400M384 0V400" stroke="currentColor" strokeWidth=".5" />
        <circle cx="230" cy="200" r="155" stroke="currentColor" strokeDasharray="3 7" />
        <path d="M20 330H90Q110 330 110 310V270Q110 250 130 250H330Q350 250 350 230V90Q350 70 370 70H440" className="text-marca/40" stroke="currentColor" strokeWidth="1.5" strokeDasharray="5 6" />
        <circle cx="20" cy="330" r="4" className="fill-marca" />
        <circle cx="440" cy="70" r="4" className="fill-marca" />
      </svg>
      <div className="absolute inset-x-0 top-[8%] text-center font-marca text-[clamp(6rem,16vw,11rem)] font-bold leading-none tracking-[-0.06em] text-marca/15">404</div>
      <div className="absolute left-[24%] top-[34%] h-[46%] w-[48%] -rotate-12 rounded-xl border border-border-strong bg-muted shadow-sm" />
      <div className="absolute left-[29%] top-[30%] flex h-[49%] w-[48%] rotate-6 flex-col rounded-xl border border-border-strong bg-card p-[6%] shadow-xl shadow-foreground/5">
        <div className="flex items-center justify-between border-b border-border pb-3">
          <FolderOpen className="size-7 text-marca-texto" weight="duotone" />
          <span className="h-1.5 w-8 rounded-full bg-border" />
        </div>
        <div className="mt-4 space-y-2.5">
          <div className="h-2 w-4/5 rounded-full bg-border-strong/60" />
          <div className="h-1.5 w-full rounded-full bg-border" />
          <div className="h-1.5 w-3/5 rounded-full bg-border" />
        </div>
        <div className="mt-auto flex items-center gap-2 pt-3">
          <span className="size-2 rounded-full bg-marca/40" />
          <span className="h-1.5 w-16 rounded-full bg-marca/15" />
        </div>
      </div>
      <div className="absolute bottom-[12%] right-[13%] flex size-[22%] -rotate-12 items-center justify-center rounded-full border-[5px] border-background bg-marca text-white shadow-lg shadow-marca/15">
        <MagnifyingGlass className="size-1/2" weight="bold" />
      </div>
    </div>
  </section>
}
