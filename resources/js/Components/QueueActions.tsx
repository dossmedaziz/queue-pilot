import { EllipsisIcon, PauseIcon, PlayIcon, Trash2Icon } from 'lucide-react'
import { useState } from 'react'
import { formatNumber } from '@/lib/format'
import { route } from '@/lib/routes'
import type { QueueRow } from '@/lib/types'
import { useAction } from '@/lib/use-action'
import { ConfirmDialog } from './ConfirmDialog'
import { Button } from './ui/button'
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from './ui/dropdown-menu'

/** Pause / resume / clear menu for one row of the queues table. */
export function QueueActions({ queue, canPause }: { queue: QueueRow; canPause: boolean }) {
  const [confirmClear, setConfirmClear] = useState(false)
  const { submit, processing } = useAction({ connection: queue.connection, queue: queue.queue })
  const showPause = canPause && queue.paused !== null

  if (!showPause && !queue.clearable) return null

  const post = (name: 'queues.pause' | 'queues.resume' | 'queues.clear', onSuccess?: () => void) =>
    submit('post', route(name), { onSuccess })

  return (
    <>
      <DropdownMenu>
        <DropdownMenuTrigger asChild>
          <Button
            variant="ghost"
            size="icon-sm"
            aria-label={`Actions for the ${queue.queue} queue`}
            disabled={processing}
          >
            <EllipsisIcon />
          </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end">
          {showPause &&
            (queue.paused ? (
              <DropdownMenuItem onSelect={() => post('queues.resume')}>
                <PlayIcon /> Resume queue
              </DropdownMenuItem>
            ) : (
              <DropdownMenuItem onSelect={() => post('queues.pause')}>
                <PauseIcon /> Pause queue
              </DropdownMenuItem>
            ))}
          {showPause && queue.clearable && <DropdownMenuSeparator />}
          {queue.clearable && (
            <DropdownMenuItem variant="destructive" onSelect={() => setConfirmClear(true)}>
              <Trash2Icon /> Clear queue…
            </DropdownMenuItem>
          )}
        </DropdownMenuContent>
      </DropdownMenu>

      <ConfirmDialog
        open={confirmClear}
        onOpenChange={setConfirmClear}
        title={`Clear the ${queue.queue} queue?`}
        description={
          <>
            {queue.pending !== null && queue.pending > 0
              ? `${formatNumber(queue.pending)} waiting ${queue.pending === 1 ? 'job is' : 'jobs are'} deleted from the ${queue.connection} connection without running. `
              : `Every waiting job on the ${queue.connection} connection is deleted without running. `}
            Jobs that are already running are not affected. This can&apos;t be undone.
          </>
        }
        confirmLabel="Clear queue"
        destructive
        processing={processing}
        onConfirm={() => post('queues.clear', () => setConfirmClear(false))}
      />
    </>
  )
}
