import { useState } from 'react'
import { Button } from '@/components/ui/button'

export default function App() {
  const [health, setHealth] = useState<string>()

  return (
    <main className="flex min-h-svh flex-col items-center justify-center gap-4">
      <h1 className="text-2xl font-semibold">Sistema de Gestion de Morosidad</h1>
      <Button
        onClick={async () => {
          const res = await fetch('/api/health')
          setHealth(JSON.stringify(await res.json()))
        }}
      >
        Probar /api/health
      </Button>
      {health && <pre className="text-sm text-muted-foreground">{health}</pre>}
    </main>
  )
}
