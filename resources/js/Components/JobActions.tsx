import { PlayIcon, RotateCcwIcon, Trash2Icon } from 'lucide-react'
import { useState } from 'react'
import { route } from '@/lib/routes'
import type { JobDetail, JobShowProps } from '@/lib/types'
import { useAction } from '@/lib/use-action'
import { ConfirmDialog } from './ConfirmDialog'
import { Button } from './ui/button'
import { Label } from './ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from './ui/select'
import { Tooltip } from './ui/tooltip'

type Dialog = 'retry' | 'rerun' | 'delete' | null

function QueuePicker({
  value,
  onChange,
  queues,
}: {
  value: string
  onChange: (queue: string) => void
  queues: string[]
}) {
  return (
    <div className="grid gap-1.5">
      <Label>Queue</Label>
      <Select value={value} onValueChange={onChange}>
        <SelectTrigger aria-label="Queue">
          <SelectValue />
        </SelectTrigger>
        <SelectContent>
          {queues.map((queue) => (
            <SelectItem key={queue} value={queue}>
              {queue}
            </SelectItem>
          ))}
        </SelectContent>
      </Select>
    </div>
  )
}

/** Retry / re-run / delete buttons for the job detail page. */
export function JobActions({
  job,
  actions,
  queues,
}: {
  job: JobDetail
  actions: JobShowProps['actions']
  queues: string[]
}) {
  const [dialog, setDialog] = useState<Dialog>(null)
  const { form, submit, processing } = useAction({ queue: job.queue })
  const queueOptions = Array.from(new Set([job.queue, ...queues])).sort()

  const close = () => setDialog(null)
  const send = (kind: 'retry' | 'rerun') =>
    submit('post', route(kind === 'retry' ? 'jobs.retry' : 'jobs.rerun', { uuid: job.uuid }), {
      data: { queue: form.data.queue === job.queue ? '' : form.data.queue },
      onSuccess: close,
    })

  const showRetry = job.status === 'failed' && (actions.retry || actions.retry_disabled_reason)
  const showRerun = job.status === 'completed' && (actions.rerun || actions.rerun_disabled_reason)

  return (
    <div className="flex flex-wrap items-center gap-2">
      {showRetry && (
        <Tooltip content={actions.retry_disabled_reason}>
          {/* A span keeps the tooltip working on a disabled button. */}
          <span tabIndex={actions.retry ? undefined : 0}>
            <Button size="sm" disabled={!actions.retry} onClick={() => setDialog('retry')}>
              <RotateCcwIcon /> Retry
            </Button>
          </span>
        </Tooltip>
      )}
      {showRerun && (
        <Tooltip content={actions.rerun_disabled_reason}>
          <span tabIndex={actions.rerun ? undefined : 0}>
            <Button size="sm" variant="outline" disabled={!actions.rerun} onClick={() => setDialog('rerun')}>
              <PlayIcon /> Run again
            </Button>
          </span>
        </Tooltip>
      )}
      {actions.delete && (
        <Button
          size="sm"
          variant="outline"
          className="text-destructive hover:text-destructive"
          onClick={() => setDialog('delete')}
        >
          <Trash2Icon /> Delete
        </Button>
      )}

      <ConfirmDialog
        open={dialog === 'retry'}
        onOpenChange={(open) => !open && close()}
        title="Retry this job?"
        description={
          <>
            The job is pushed back onto the queue with its attempts reset. It is tracked as a new copy, so
            this failure stays in its history.
          </>
        }
        confirmLabel="Retry job"
        processing={processing}
        onConfirm={() => send('retry')}
      >
        <QueuePicker
          value={form.data.queue}
          onChange={(queue) => form.setData('queue', queue)}
          queues={queueOptions}
        />
      </ConfirmDialog>

      <ConfirmDialog
        open={dialog === 'rerun'}
        onOpenChange={(open) => !open && close()}
        title="Run this job again?"
        description="A copy of this completed job is dispatched with the same data. Anything the job does (emails, payments, API calls) happens again."
        confirmLabel="Run again"
        processing={processing}
        onConfirm={() => send('rerun')}
      >
        <QueuePicker
          value={form.data.queue}
          onChange={(queue) => form.setData('queue', queue)}
          queues={queueOptions}
        />
      </ConfirmDialog>

      <ConfirmDialog
        open={dialog === 'delete'}
        onOpenChange={(open) => !open && close()}
        title="Delete this job?"
        description={
          job.status === 'failed'
            ? "The job is removed from QueuePilot and from Laravel's failed_jobs. It can't be retried afterwards."
            : 'The job is removed from QueuePilot. This does not undo anything the job did.'
        }
        confirmLabel="Delete job"
        destructive
        processing={processing}
        onConfirm={() => submit('delete', route('jobs.destroy', { uuid: job.uuid }), { onSuccess: close })}
      />
    </div>
  )
}
