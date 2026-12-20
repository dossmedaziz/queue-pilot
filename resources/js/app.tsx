import '../css/app.css'

import { createInertiaApp } from '@inertiajs/react'
import type { ComponentType } from 'react'
import { createRoot } from 'react-dom/client'
import { AppLayout } from './Layouts/AppLayout'
import { setRoutes } from './lib/routes'

const pages = import.meta.glob<{ default: ComponentType }>('./Pages/**/*.tsx')

void createInertiaApp({
  title: (title) => (title ? `${title} · QueuePilot` : 'QueuePilot'),
  resolve: async (name) => {
    const page = pages[`./Pages/${name}.tsx`]

    if (!page) {
      throw new Error(`[QueuePilot] Unknown page "${name}".`)
    }

    return (await page()).default
  },
  layout: () => AppLayout,
  setup({ el, App, props }) {
    setRoutes(props.initialPage.props.queuePilot.routes)
    createRoot(el).render(<App {...props} />)
  },
  progress: { color: 'oklch(0.6 0.18 277)', delay: 250 },
})
