import { Link } from '@inertiajs/react'
import { CircleAlertIcon, LayersIcon, PauseIcon } from 'lucide-react'
import type { ReactNode } from 'react'
import { formatDuration, formatNumber } from '@/lib/format'
import { route } from '@/lib/routes'
import type { QueueStats } from '@/lib/types'
import { EmptyState } from './EmptyState'
import { Badge } from './ui/badge'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from './ui/table'
import { Tooltip } from './ui/tooltip'

function Count({ value, title }: { value: number | null; title?: string }) {
  if (value === null) {
    return (
      <Tooltip content={title ?? 'Not available for this driver'}>
        <span className="text-muted-foreground">—</span>
      </Tooltip>
    )
  }

  return <span className={value === 0 ? 'text-muted-foreground' : undefined}>{formatNumber(value)}</span>
}

export function QueuesTable<T extends QueueStats>({
  queues,
  paused,
  actions,
}: {
  queues: T[]
  paused?: (queue: T) => boolean | null
  actions?: (queue: T) => ReactNode
}) {
  if (queues.length === 0) {
    return (
      <EmptyState
        icon={LayersIcon}
        title="No queues yet"
        description="Queues show up once jobs are dispatched to them."
      />
    )
  }

  return (
    <Table>
      <TableHeader>
        <TableRow className="hover:bg-transparent">
          <TableHead>Queue</TableHead>
          <TableHead className="text-right">Pending</TableHead>
          <TableHead className="text-right">Delayed</TableHead>
          <TableHead className="text-right">Reserved</TableHead>
          <TableHead className="text-right">Processing</TableHead>
          <TableHead className="text-right">Failed (24h)</TableHead>
          <TableHead className="text-right">Avg wait</TableHead>
          <TableHead className="text-right">Avg runtime</TableHead>
          {actions && <TableHead className="w-px" />}
        </TableRow>
      </TableHeader>
      <TableBody>
        {queues.map((queue) => {
          const isPaused = paused?.(queue) ?? null

          return (
            <TableRow key={`${queue.connection}:${queue.queue}`}>
              <TableCell>
                <div className="flex items-center gap-2">
                  <Link
                    href={route('jobs.index', { queue: [queue.queue], connection: queue.connection })}
                    className="font-medium hover:text-primary"
                  >
                    {queue.queue}
                  </Link>
                  {isPaused && (
                    <Badge variant="outline" className="border-status-delayed/40 text-status-delayed">
                      <PauseIcon /> Paused
                    </Badge>
                  )}
                  {queue.error && (
                    <Tooltip content={`Could not read the queue: ${queue.error}`}>
                      <CircleAlertIcon
                        className="size-4 text-status-failed"
                        aria-label="Queue could not be inspected"
                      />
                    </Tooltip>
                  )}
                </div>
                <div className="text-xs text-muted-foreground">
                  {queue.connection}
                  {queue.driver && queue.driver !== queue.connection ? ` · ${queue.driver}` : ''}
                  {!queue.live && !queue.error && (
                    <Tooltip content="Live sizes are not available for this driver; pending is estimated from tracked jobs.">
                      <span className="ml-1 cursor-help underline decoration-dotted">estimated</span>
                    </Tooltip>
                  )}
                </div>
              </TableCell>
              <TableCell className="text-right tabular-nums">
                <Count value={queue.pending} />
              </TableCell>
              <TableCell className="text-right tabular-nums">
                <Count value={queue.delayed} />
              </TableCell>
              <TableCell className="text-right tabular-nums">
                <Count value={queue.reserved} />
              </TableCell>
              <TableCell className="text-right tabular-nums">
                <Count value={queue.processing} />
              </TableCell>
              <TableCell className="text-right tabular-nums">
                {queue.failed > 0 ? (
                  <Link
                    href={route('failed.index', { queue: [queue.queue], connection: queue.connection })}
                    className="font-medium text-status-failed hover:underline"
                  >
                    {formatNumber(queue.failed)}
                  </Link>
                ) : (
                  <span className="text-muted-foreground">0</span>
                )}
              </TableCell>
              <TableCell className="text-right tabular-nums">{formatDuration(queue.avg_wait_ms)}</TableCell>
              <TableCell className="text-right tabular-nums">
                {formatDuration(queue.avg_runtime_ms)}
              </TableCell>
              {actions && <TableCell className="text-right whitespace-nowrap">{actions(queue)}</TableCell>}
            </TableRow>
          )
        })}
      </TableBody>
    </Table>
  )
}

export function QueuesTableSkeleton() {
  return (
    <div className="space-y-3 p-5" aria-busy="true" aria-label="Loading queues">
      {Array.from({ length: 3 }, (_, index) => (
        <div key={index} className="h-9 animate-pulse rounded-md bg-muted" />
      ))}
    </div>
  )
}
