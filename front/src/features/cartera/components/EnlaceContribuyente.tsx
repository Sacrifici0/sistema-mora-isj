import { Link } from 'react-router'

export function EnlaceContribuyente({ persona }: { persona: { id: number; nombre: string | null } }) {
  return <Link to={`/contribuyentes/${persona.id}`} className="break-words underline underline-offset-2 hover:text-marca-texto focus-visible:outline-2 focus-visible:outline-ring">
    {persona.nombre ?? 'Nombre no informado'}
  </Link>
}
