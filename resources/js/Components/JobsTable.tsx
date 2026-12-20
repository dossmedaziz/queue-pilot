import { Link } from '@inertiajs/react'
import { InboxIcon, RotateCcwIcon } from 'lucide-react'
import type { ReactNode } from 'react'
import { formatDuration } from '@/lib/format'
import { route } from '@/lib/routes'
import type { Job, Paginated, SortDirection, SortKey } from '@/lib/types'
import type { Selection } from '@/lib/use-selection'
import { cn } from '@/lib/utils'
import { EmptyState } from './EmptyState'
import { Pagination } from './Pagination'
import { SortableHeader } from './SortableHeader'
import { StatusBadge } from './StatusBadge'
import { Timestamp } from './Timestamp'
import { Badge } from './ui/badge'
import { Checkbox } from './ui/checkbox'
import { Skeleton } from './ui/skeleton'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from './ui/table'
import { Tooltip } from './ui/tooltip'

export interface JobsTableProps {
  jobs: Paginated<Job>
  sort: SortKey | null
  direction: SortDirection
  onSort: (column: SortKey, direction: SortDirection) => void
  only: string[]
  variant?: 'all' | 'failed'
  loading?: boolean
  empty?: ReactNode
  /** Adds a checkbox column when given. */
  selection?: Selection
}

export function JobsTable({
  jobs,
  sort,
  direction,
  onSort,
  only,
  variant = 'all',
  loading = false,
  empty,
  selection,
}: JobsTableProps) {
  const sortProps = { sort, direction, onSort }

  if (jobs.data.length === 0) {
    return (
      <>
        {empty ?? (
          <EmptyState
            icon={InboxIcon}
            title="No jobs found"
            description="No tracked jobs match these filters."
          />
        )}
      </>
    )
  }

  return (
    <div className={cn('transition-opacity', loading && 'opacity-60')}>
      <Table>
        <TableHeader>
          <TableRow className="hover:bg-transparent">
            {selection && (
              <TableHead className="w-px pr-0">
                <Checkbox
                  checked={selection.pageState}
                  onCheckedChange={selection.togglePage}
                  aria-label="Select all jobs on this page"
                />
              </TableHead>
            )}
            <TableHead>Job</TableHead>
            <TableHead>Queue</TableHead>
            {variant === 'all' && <SortableHeader label="Status" column="status" {...sortProps} />}
            {variant === 'failed' && <TableHead>Exception</TableHead>}
            <SortableHeader label="Attempts" column="attempts" {...sortProps} className="text-right" />
            <SortableHeader label="Runtime" column="runtime" {...sortProps} className="text-right" />
            <SortableHeader label="Queued" column="queued_at" {...sortProps} />
            <SortableHeader
              label={variant === 'failed' ? 'Failed' : 'Finished'}
              column="finished_at"
              {...sortProps}
            />
          </TableRow>
        </TableHeader>
        <TableBody>
          {jobs.data.map((job) => (
            <TableRow
              key={job.uuid}
              className="group"
              data-state={selection?.isSelected(job.uuid) ? 'selected' : undefined}
            >
              {selection && (
                <TableCell className="w-px pr-0">
                  <Checkbox
                    checked={selection.isSelected(job.uuid)}
                    onCheckedChange={() => selection.toggle(job.uuid)}
                    aria-label={`Select ${job.short_name} ${job.uuid}`}
                  />
                </TableCell>
              )}
              <TableCell className="max-w-80">
                <Link
                  href={route('jobs.show', { uuid: job.uuid })}
                  className="block min-w-0 focus-visible:outline-none"
                >
                  <span className="flex items-center gap-1.5">
                    <span className="truncate font-medium group-hover:text-primary" title={job.display_name}>
                      {job.short_name}
                    </span>
                    {job.retried_from_uuid && (
                      <Tooltip content="Retry of an earlier job">
                        <RotateCcwIcon className="size-3.5 shrink-0 text-muted-foreground" />
                      </Tooltip>
                    )}
                    {job.retried && job.status === 'failed' && (
                      <Tooltip content="A newer copy of this job was pushed back onto the queue">
                        <Badge variant="outline" className="shrink-0 px-1.5 py-0 text-[11px] font-normal">
                          Retried
                        </Badge>
                      </Tooltip>
                    )}
                  </span>
                  <span className="block truncate font-mono text-xs text-muted-foreground">{job.uuid}</span>
                </Link>
                {job.tags.length > 0 && (
                  <span className="mt-1 flex flex-wrap gap-1">
                    {job.tags.slice(0, 3).map((tag) => (
                      <span
                        key={tag}
                        className="rounded bg-muted px-1.5 py-px text-[11px] text-muted-foreground"
                      >
                        {tag}
                      </span>
                    ))}
                    {job.tags.length > 3 && (
                      <span className="text-[11px] text-muted-foreground">+{job.tags.length - 3}</span>
                    )}
                  </span>
                )}
              </TableCell>
              <TableCell>
                <span className="text-sm">{job.queue}</span>
                <span className="block text-xs text-muted-foreground">{job.connection}</span>
              </TableCell>
              {variant === 'all' && (
                <TableCell>
                  <StatusBadge status={job.status} />
                </TableCell>
              )}
              {variant === 'failed' && (
                <TableCell className="max-w-96">
                  <span className="block truncate text-sm" title={job.exception_message ?? undefined}>
                    {job.exception_message ?? '—'}
                  </span>
                  <span className="block truncate font-mono text-xs text-muted-foreground">
                    {job.exception_class}
                  </span>
                </TableCell>
              )}
              <TableCell className="text-right tabular-nums">
                {job.attempts}
                {job.max_tries ? <span className="text-muted-foreground">/{job.max_tries}</span> : null}
              </TableCell>
              <TableCell className="text-right tabular-nums">{formatDuration(job.runtime_ms)}</TableCell>
              <TableCell className="text-muted-foreground">
                <Timestamp value={job.queued_at} />
              </TableCell>
              <TableCell className="text-muted-foreground">
                <Timestamp value={variant === 'failed' ? job.failed_at : job.finished_at} />
              </TableCell>
            </TableRow>
          ))}
        </TableBody>
      </Table>
      <Pagination page={jobs} only={only} />
    </div>
  )
}

export function JobsTableSkeleton({ rows = 8 }: { rows?: number }) {
  return (
    <div className="divide-y" aria-busy="true" aria-label="Loading jobs">
      {Array.from({ length: rows }, (_, index) => (
        <div key={index} className="flex items-center gap-6 px-5 py-3.5">
          <div className="flex-1 space-y-1.5">
            <Skeleton className="h-4 w-48" />
            <Skeleton className="h-3 w-72" />
          </div>
          <Skeleton className="h-4 w-16" />
          <Skeleton className="h-5 w-20 rounded-full" />
          <Skeleton className="h-4 w-12" />
          <Skeleton className="h-4 w-24" />
        </div>
      ))}
    </div>
  )
}
