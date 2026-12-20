import { usePage } from '@inertiajs/react'
import type { QueuePilotConfig } from './types'

/** The "queuePilot" shared prop: app name, routes, permissions, display settings. */
export function useQueuePilot(): QueuePilotConfig {
  return usePage().props.queuePilot
}
