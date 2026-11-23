import { Link } from 'react-router'

export function EnlaceContribuyente({ id, nombre }: { id?: number | null; nombre?: string | null }) {
  if (!nombre?.trim()) return <span className="text-muted-foreground">Persona no informada</span>
  if (id == null) return <span>{nombre}</span>
  return <Link to={`/contribuyentes/${id}`} className="break-words underline underline-offset-2 hover:text-marca-texto focus-visible:outline-2 focus-visible:outline-ring">
    {nombre}
  </Link>
}
