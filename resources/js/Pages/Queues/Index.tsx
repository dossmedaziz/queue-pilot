import { Head, Link, router } from '@inertiajs/react'
import { InboxIcon, ScanSearchIcon, XIcon } from 'lucide-react'
import { useState } from 'react'
import { EmptyState } from '@/Components/EmptyState'
import { LiveToggle } from '@/Components/LiveToggle'
import { PageHeader } from '@/Components/PageHeader'
import { QueueActions } from '@/Components/QueueActions'
import { QueuesTable } from '@/Components/QueuesTable'
import { Timestamp } from '@/Components/Timestamp'
import { Badge } from '@/Components/ui/badge'
import { Button } from '@/Components/ui/button'
import { Card, CardHeader, CardTitle } from '@/Components/ui/card'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table'
import { classBasename } from '@/lib/format'
import { route } from '@/lib/routes'
import type { QueueRow, QueuesIndexProps } from '@/lib/types'
import { useLive } from '@/lib/use-live'
import { useQueuePilot } from '@/lib/use-queue-pilot'
import { cn } from '@/lib/utils'

export default function QueuesIndex({ queues, capabilities, inspected }: QueuesIndexProps) {
  const { pollInterval } = useQueuePilot()
  const { live, setLive } = useLive(['queues', 'inspected'])
  const [loading, setLoading] = useState(false)

  const inspect = (queue: QueueRow | null) => {
    router.get(
      route('queues.index', queue ? { connection: queue.connection, inspect: queue.queue } : {}),
      {},
      {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: ['inspected'],
        onStart: () => setLoading(true),
        onFinish: () => setLoading(false),
      },
    )
  }

  const isInspected = (queue: QueueRow) =>
    inspected?.connection === queue.connection && inspected.queue === queue.queue

  return (
    <>
      <Head title="Queues" />
      <PageHeader
        title="Queues"
        description={
          capabilities.pause
            ? 'Live sizes per queue, where the driver can report them.'
            : 'Live sizes per queue, where the driver can report them. Pausing queues needs Laravel 12 or newer.'
        }
        actions={<LiveToggle live={live} onChange={setLive} seconds={Math.round(pollInterval / 1000)} />}
      />

      <Card className="overflow-hidden">
        <QueuesTable
          queues={queues}
          paused={(queue) => queue.paused}
          actions={(queue) => (
            <div className="flex items-center justify-end gap-1">
              {queue.inspectable && (
                <Button
                  variant={isInspected(queue) ? 'secondary' : 'ghost'}
                  size="sm"
                  onClick={() => inspect(isInspected(queue) ? null : queue)}
                >
                  <ScanSearchIcon /> Inspect
                </Button>
              )}
              {capabilities.manage && <QueueActions queue={queue} canPause={capabilities.pause} />}
            </div>
          )}
        />
      </Card>

      {inspected && (
        <Card className={cn('mt-6 overflow-hidden transition-opacity', loading && 'opacity-60')}>
          <CardHeader className="pb-3">
            <div>
              <CardTitle>
                Next jobs on {inspected.queue}{' '}
                <span className="font-normal text-muted-foreground">({inspected.connection})</span>
              </CardTitle>
              <p className="text-xs text-muted-foreground">Up to 50 jobs, read straight from the queue.</p>
            </div>
            <Button
              variant="ghost"
              size="icon-sm"
              className="ml-auto"
              onClick={() => inspect(null)}
              aria-label="Close"
            >
              <XIcon />
            </Button>
          </CardHeader>
          {inspected.jobs.length === 0 ? (
            <EmptyState icon={InboxIcon} title="The queue is empty" />
          ) : (
            <Table>
              <TableHeader>
                <TableRow className="hover:bg-transparent">
                  <TableHead>Job</TableHead>
                  <TableHead className="text-right">Attempts</TableHead>
                  <TableHead>Queued</TableHead>
                  <TableHead>Available</TableHead>
                  <TableHead />
                </TableRow>
              </TableHeader>
              <TableBody>
                {inspected.jobs.map((job, index) => (
                  <TableRow key={job.uuid ?? index}>
                    <TableCell>
                      {job.uuid ? (
                        <Link
                          href={route('jobs.show', { uuid: job.uuid })}
                          className="font-medium hover:text-primary"
                        >
                          {classBasename(job.display_name)}
                        </Link>
                      ) : (
                        <span className="font-medium">{classBasename(job.display_name)}</span>
                      )}
                      <span className="block font-mono text-xs text-muted-foreground">
                        {job.uuid ?? job.job_class}
                      </span>
                    </TableCell>
                    <TableCell className="text-right tabular-nums">{job.attempts}</TableCell>
                    <TableCell className="text-muted-foreground">
                      <Timestamp value={job.queued_at} />
                    </TableCell>
                    <TableCell className="text-muted-foreground">
                      <Timestamp value={job.available_at} />
                    </TableCell>
                    <TableCell className="text-right">
                      {job.reserved && <Badge variant="secondary">Reserved</Badge>}
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          )}
        </Card>
      )}
    </>
  )
}
