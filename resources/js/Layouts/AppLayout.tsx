import { Link, usePage } from '@inertiajs/react'
import {
  ActivityIcon,
  CircleAlertIcon,
  LayersIcon,
  LayoutDashboardIcon,
  ListIcon,
  type LucideIcon,
} from 'lucide-react'
import type { ReactNode } from 'react'
import { AssetsBanner } from '@/Components/AssetsBanner'
import { FlashToaster } from '@/Components/FlashToaster'
import { ThemeToggle } from '@/Components/ThemeToggle'
import { TooltipProvider } from '@/Components/ui/tooltip'
import { isCurrentRoute, route, setRoutes, type ParameterlessRoute } from '@/lib/routes'
import { useTheme } from '@/lib/theme'
import { cn } from '@/lib/utils'

const NAVIGATION: Array<{ name: ParameterlessRoute; label: string; icon: LucideIcon; exact?: boolean }> = [
  { name: 'dashboard', label: 'Dashboard', icon: LayoutDashboardIcon, exact: true },
  { name: 'jobs.index', label: 'Jobs', icon: ListIcon },
  { name: 'failed.index', label: 'Failed', icon: CircleAlertIcon },
  { name: 'queues.index', label: 'Queues', icon: LayersIcon },
]

function environmentClasses(environment: string): string {
  if (environment === 'production') return 'border-destructive/30 bg-destructive/10 text-destructive'
  if (environment === 'local')
    return 'border-status-completed/30 bg-status-completed/10 text-status-completed'
  return 'border-status-delayed/30 bg-status-delayed/10 text-status-delayed'
}

export function AppLayout({ children }: { children: ReactNode }) {
  const page = usePage()
  const { appName, environment, routes } = page.props.queuePilot
  const [theme, setTheme] = useTheme()

  // Normally set once at boot; kept in step in case the server's map changes.
  setRoutes(routes)

  return (
    <TooltipProvider delayDuration={300}>
      <div className="flex min-h-screen flex-col md:flex-row">
        <aside className="border-b bg-sidebar md:sticky md:top-0 md:flex md:h-screen md:w-56 md:shrink-0 md:flex-col md:border-r md:border-b-0">
          <div className="flex h-14 items-center gap-2 px-4 md:px-5">
            <div className="flex size-7 items-center justify-center rounded-md bg-primary text-primary-foreground">
              <ActivityIcon className="size-4" />
            </div>
            <div className="min-w-0 leading-tight">
              <div className="text-sm font-semibold">QueuePilot</div>
              <div className="truncate text-xs text-muted-foreground" title={appName}>
                {appName}
              </div>
            </div>
            <div className="ml-auto md:hidden">
              <ThemeToggle theme={theme} onChange={setTheme} />
            </div>
          </div>

          <nav
            aria-label="QueuePilot"
            className="flex gap-1 overflow-x-auto px-3 pb-2 md:flex-col md:px-3 md:pt-2"
          >
            {NAVIGATION.map(({ name, label, icon: Icon, exact }) => {
              const active = isCurrentRoute(name, page.url, exact)

              return (
                <Link
                  key={name}
                  href={route<ParameterlessRoute>(name)}
                  aria-current={active ? 'page' : undefined}
                  className={cn(
                    'flex shrink-0 items-center gap-2.5 rounded-md px-3 py-2 text-sm font-medium text-muted-foreground transition-colors hover:bg-accent hover:text-accent-foreground',
                    active && 'bg-accent text-foreground',
                  )}
                >
                  <Icon className="size-4" />
                  {label}
                </Link>
              )
            })}
          </nav>

          <div className="mt-auto hidden items-center justify-between gap-2 border-t px-5 py-3 md:flex">
            <span
              className={cn(
                'rounded-full border px-2 py-0.5 text-xs font-medium',
                environmentClasses(environment),
              )}
            >
              {environment}
            </span>
            <ThemeToggle theme={theme} onChange={setTheme} />
          </div>
        </aside>

        <div className="flex min-w-0 flex-1 flex-col">
          <AssetsBanner />
          <main className="mx-auto w-full max-w-7xl flex-1 px-4 py-6 sm:px-6 lg:px-8">{children}</main>
        </div>
      </div>
      <FlashToaster theme={theme} />
    </TooltipProvider>
  )
}
