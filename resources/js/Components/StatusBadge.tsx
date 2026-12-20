import { cn } from '@/lib/utils'
import type { JobStatus } from '@/lib/types'

export const STATUS_LABELS: Record<JobStatus, string> = {
  queued: 'Queued',
  delayed: 'Delayed',
  processing: 'Processing',
  completed: 'Completed',
  failed: 'Failed',
  released: 'Released',
}

const STATUS_CLASSES: Record<JobStatus, string> = {
  queued: 'text-status-queued bg-status-queued/10 border-status-queued/25',
  delayed: 'text-status-delayed bg-status-delayed/10 border-status-delayed/25',
  processing: 'text-status-processing bg-status-processing/10 border-status-processing/25',
  completed: 'text-status-completed bg-status-completed/10 border-status-completed/25',
  failed: 'text-status-failed bg-status-failed/10 border-status-failed/25',
  released: 'text-status-released bg-status-released/10 border-status-released/25',
}

export const STATUS_DOT: Record<JobStatus, string> = {
  queued: 'bg-status-queued',
  delayed: 'bg-status-delayed',
  processing: 'bg-status-processing',
  completed: 'bg-status-completed',
  failed: 'bg-status-failed',
  released: 'bg-status-released',
}

export function StatusBadge({ status, className }: { status: JobStatus; className?: string }) {
  return (
    <span
      className={cn(
        'inline-flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-xs font-medium whitespace-nowrap',
        STATUS_CLASSES[status],
        className,
      )}
    >
      <span
        className={cn(
          'size-1.5 rounded-full',
          STATUS_DOT[status],
          status === 'processing' && 'animate-pulse',
        )}
      />
      {STATUS_LABELS[status]}
    </span>
  )
}
