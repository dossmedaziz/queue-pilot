import { formatDuration } from '@/lib/format'
import type { JobDetail } from '@/lib/types'
import { cn } from '@/lib/utils'
import { Timestamp } from './Timestamp'

interface Step {
  key: string
  label: string
  at: string | null
  detail?: string
  tone: 'muted' | 'info' | 'success' | 'danger' | 'warning' | 'pending'
}

function diff(from: string | null, to: string | null): number | null {
  if (!from || !to) return null
  const ms = new Date(to).getTime() - new Date(from).getTime()
  return Number.isFinite(ms) && ms >= 0 ? ms : null
}

export function timelineSteps(job: JobDetail): Step[] {
  const steps: Step[] = [
    {
      key: 'queued',
      label: 'Queued',
      at: job.queued_at,
      detail: `on ${job.connection} / ${job.queue}`,
      tone: 'muted',
    },
  ]

  const delay = diff(job.queued_at, job.available_at)
  if (delay !== null && delay >= 1000 && job.status !== 'released') {
    steps.push({
      key: 'available',
      label: 'Available',
      at: job.available_at,
      detail: `after a ${formatDuration(delay)} delay`,
      tone: 'warning',
    })
  }

  if (job.started_at) {
    const wait = job.wait_ms ?? diff(job.available_at ?? job.queued_at, job.started_at)
    steps.push({
      key: 'started',
      label: job.attempts > 1 ? `Attempt ${job.attempts} started` : 'Started',
      at: job.started_at,
      detail: [
        wait !== null ? `waited ${formatDuration(wait)}` : null,
        job.worker_host ? `on ${job.worker_host}` : null,
      ]
        .filter(Boolean)
        .join(' · '),
      tone: 'info',
    })
  }

  switch (job.status) {
    case 'processing':
      steps.push({ key: 'running', label: 'Running', at: null, detail: 'still in progress', tone: 'pending' })
      break
    case 'completed':
      steps.push({
        key: 'completed',
        label: 'Completed',
        at: job.finished_at,
        detail: `ran for ${formatDuration(job.runtime_ms)}`,
        tone: 'success',
      })
      break
    case 'failed':
      steps.push({
        key: 'failed',
        label: 'Failed',
        at: job.failed_at ?? job.finished_at,
        detail: job.exception_class ? job.exception_class : undefined,
        tone: 'danger',
      })
      break
    case 'released':
      steps.push({
        key: 'released',
        label: 'Released back to the queue',
        at: job.finished_at,
        detail: job.exception_message ? 'after an exception' : undefined,
        tone: 'warning',
      })
      steps.push({ key: 'retry', label: 'Next attempt available', at: job.available_at, tone: 'pending' })
      break
    case 'delayed':
    case 'queued':
      if (!job.started_at)
        steps.push({ key: 'waiting', label: 'Waiting for a worker', at: null, tone: 'pending' })
      break
  }

  return steps
}

const DOT: Record<Step['tone'], string> = {
  muted: 'bg-status-queued',
  info: 'bg-status-processing',
  success: 'bg-status-completed',
  danger: 'bg-status-failed',
  warning: 'bg-status-delayed',
  pending: 'border-2 border-dashed border-muted-foreground/50 bg-card',
}

export function JobTimeline({ job }: { job: JobDetail }) {
  const steps = timelineSteps(job)

  return (
    <ol className="relative">
      {steps.map((step, index) => (
        <li key={step.key} className="relative flex gap-3 pb-5 last:pb-0">
          {index < steps.length - 1 && (
            <span className="absolute top-4 bottom-0 left-[5px] w-px bg-border" aria-hidden />
          )}
          <span
            className={cn(
              'relative mt-1 size-[11px] shrink-0 rounded-full ring-4 ring-card',
              DOT[step.tone],
              step.tone === 'pending' && 'animate-pulse',
            )}
          />
          <div className="min-w-0 flex-1">
            <div className="flex flex-wrap items-baseline justify-between gap-x-3">
              <span className={cn('text-sm font-medium', step.tone === 'pending' && 'text-muted-foreground')}>
                {step.label}
              </span>
              {step.at && (
                <span className="text-xs text-muted-foreground">
                  <Timestamp value={step.at} mode="absolute" />
                </span>
              )}
            </div>
            {step.detail && (
              <p className="truncate text-xs text-muted-foreground" title={step.detail}>
                {step.detail}
              </p>
            )}
          </div>
        </li>
      ))}
    </ol>
  )
}
