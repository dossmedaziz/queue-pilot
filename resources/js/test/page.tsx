import type { ReactNode } from 'react'
import { vi } from 'vitest'
import type { QueuePilotConfig, SharedProps } from '@/lib/types'

export const config: QueuePilotConfig = {
  appName: 'Test App',
  environment: 'testing',
  basePath: '/queue-pilot',
  routes: {
    dashboard: '/queue-pilot',
    'jobs.index': '/queue-pilot/jobs',
    'jobs.show': '/queue-pilot/jobs/{uuid}',
    'failed.index': '/queue-pilot/failed',
    'queues.index': '/queue-pilot/queues',
    'job-classes': '/queue-pilot/api/job-classes',
    'jobs.bulk': '/queue-pilot/jobs/bulk',
    'jobs.retry': '/queue-pilot/jobs/{uuid}/retry',
    'jobs.rerun': '/queue-pilot/jobs/{uuid}/rerun',
    'jobs.destroy': '/queue-pilot/jobs/{uuid}',
    'failed.flush': '/queue-pilot/failed',
    'queues.pause': '/queue-pilot/queues/pause',
    'queues.resume': '/queue-pilot/queues/resume',
    'queues.clear': '/queue-pilot/queues/clear',
  },
  pollInterval: 5000,
  canManage: true,
  storePayload: true,
  dateFormat: 'Y-m-d H:i:s',
  timezone: 'UTC',
  assets: { published: true, current: true },
}

export const page = {
  props: { queuePilot: config, flash: null, errors: {} } as SharedProps,
  url: '/queue-pilot/jobs',
  component: 'Jobs/Index',
}

export const router = { get: vi.fn(), reload: vi.fn(), visit: vi.fn(), on: vi.fn(() => () => {}) }

/**
 * Test double for @inertiajs/react. Use in a test file with:
 *   vi.mock('@inertiajs/react', async (original) => (await import('@/test/page')).inertia(await original()))
 */
export function inertia(actual: Record<string, unknown>) {
  return {
    ...actual,
    router,
    usePage: () => page,
    usePoll: () => ({ start: vi.fn(), stop: vi.fn(), polling: false }),
    Link: ({ href, children, ...rest }: { href: string; children?: ReactNode; [key: string]: unknown }) => (
      <a href={href} {...rest}>
        {children}
      </a>
    ),
  }
}
