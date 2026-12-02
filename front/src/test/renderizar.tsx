import type { ReactNode } from 'react'
import { render } from '@testing-library/react'
import { MemoryRouter } from 'react-router'
import { TooltipProvider } from '@/components/ui/tooltip'
import { ThemeProvider } from '@/shared/theme/ThemeProvider'

/** Mismos providers que app/main.tsx, con un router en memoria. */
export function renderizar(ui: ReactNode) {
  return render(
    <ThemeProvider>
      <TooltipProvider>
        <MemoryRouter>{ui}</MemoryRouter>
      </TooltipProvider>
    </ThemeProvider>,
  )
}
