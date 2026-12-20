import { Deferred, Head } from '@inertiajs/react'
import { useMemo } from 'react'
import { CircleCheckIcon, FilterIcon } from 'lucide-react'
import { BulkActionBar } from '@/Components/BulkActionBar'
import { EmptyState } from '@/Components/EmptyState'
import { FailedActions } from '@/Components/FailedActions'
import { JobFiltersBar } from '@/Components/JobFiltersBar'
import { JobsTable, JobsTableSkeleton } from '@/Components/JobsTable'
import { PageHeader } from '@/Components/PageHeader'
import { Timestamp } from '@/Components/Timestamp'
import { Button } from '@/Components/ui/button'
import { Card, CardHeader, CardTitle } from '@/Components/ui/card'
import { Skeleton } from '@/Components/ui/skeleton'
import { activeFilterCount, emptyFilters } from '@/lib/filters'
import { classBasename, formatNumber } from '@/lib/format'
import type { FailedIndexProps, FailureGroup } from '@/lib/types'
import { useFilters } from '@/lib/use-filters'
import { useQueuePilot } from '@/lib/use-queue-pilot'
import { useSelection } from '@/lib/use-selection'
import { cn } from '@/lib/utils'

const ONLY = ['jobs', 'groups']

function FailureGroups({
  groups,
  selected,
  onSelect,
}: {
  groups: FailureGroup[]
  selected: string | null
  onSelect: (message: string | null) => void
}) {
  if (groups.length === 0) return null

  const max = Math.max(...groups.map((group) => group.count))

  return (
    <Card className="mb-6 overflow-hidden">
      <CardHeader className="pb-3">
        <CardTitle>Most common failures</CardTitle>
        {selected && (
          <Button
            variant="link"
            size="sm"
            className="ml-auto h-auto px-0 text-xs"
            onClick={() => onSelect(null)}
          >
            Show all failures
          </Button>
        )}
      </CardHeader>
      <ul className="divide-y border-t">
        {groups.map((group) => {
          const active = selected !== null && group.exception_message === selected

          return (
            <li key={`${group.exception_class}|${group.exception_message}`}>
              <button
                type="button"
                onClick={() => onSelect(active ? null : group.exception_message)}
                aria-pressed={active}
                className={cn(
                  'flex w-full items-center gap-4 px-5 py-3 text-left hover:bg-muted/50',
                  active && 'bg-accent/60',
                )}
              >
                <div className="min-w-0 flex-1">
                  <p className="truncate text-sm font-medium" title={group.exception_message ?? undefined}>
                    {group.exception_message || (
                      <span className="text-muted-foreground italic">No message</span>
                    )}
                  </p>
                  <p
                    className="truncate font-mono text-xs text-muted-foreground"
                    title={group.exception_class ?? undefined}
                  >
                    {group.exception_class ? classBasename(group.exception_class) : 'Unknown exception'}
                    {' · last failed '}
                    <Timestamp value={group.last_failed_at} />
                  </p>
                </div>
                <div className="hidden w-32 sm:block" aria-hidden>
                  <div className="h-1.5 overflow-hidden rounded-full bg-muted">
                    <div
                      className="h-full rounded-full bg-status-failed"
                      style={{ width: `${(group.count / max) * 100}%` }}
                    />
                  </div>
                </div>
                <span className="w-12 text-right text-sm font-semibold tabular-nums">
                  {formatNumber(group.count)}
                </span>
                <FilterIcon className={cn('size-3.5 text-muted-foreground', !active && 'opacity-0')} />
              </button>
            </li>
          )
        })}
      </ul>
    </Card>
  )
}

export default function FailedIndex({ filters, jobs, options, groups }: FailedIndexProps) {
  const { apply, sort, loading } = useFilters(filters, 'failed.index', ONLY, options.default_per_page)
  const filtered = activeFilterCount(filters, true) > 0
  const { canManage } = useQueuePilot()
  const pageUuids = useMemo(() => jobs?.data.map((job) => job.uuid) ?? [], [jobs])
  const selection = useSelection(
    pageUuids,
    jobs?.meta.total ?? 0,
    JSON.stringify([filters, jobs?.meta.current_page]),
  )

  return (
    <>
      <Head title="Failed jobs" />
      <PageHeader
        title="Failed jobs"
        description={
          jobs
            ? `${formatNumber(jobs.meta.total)} failed ${jobs.meta.total === 1 ? 'job' : 'jobs'}${filtered ? ' match these filters' : ''}.`
            : 'Jobs that ran out of attempts or failed explicitly.'
        }
        actions={
          canManage && jobs ? (
            <FailedActions filters={filters} total={jobs.meta.total} filtered={filtered} />
          ) : undefined
        }
      />

      <Deferred data="groups" fallback={<Skeleton className="mb-6 h-40 rounded-xl" />}>
        {groups && (
          <FailureGroups
            groups={groups}
            selected={filters.exception}
            onSelect={(exception) => apply({ exception })}
          />
        )}
      </Deferred>

      <Card className="overflow-hidden">
        <JobFiltersBar filters={filters} options={options} onChange={apply} loading={loading} hideStatus />
        {canManage && jobs && (
          <BulkActionBar
            selection={selection}
            filters={filters}
            total={jobs.meta.total}
            pageCount={jobs.data.length}
            variant="failed"
          />
        )}
        <Deferred data="jobs" fallback={<JobsTableSkeleton />}>
          {jobs && (
            <JobsTable
              jobs={jobs}
              selection={canManage ? selection : undefined}
              variant="failed"
              sort={filters.sort}
              direction={filters.direction}
              onSort={sort}
              only={ONLY}
              loading={loading}
              empty={
                filtered ? (
                  <EmptyState
                    icon={CircleCheckIcon}
                    title="No failed jobs match these filters"
                    action={
                      <Button
                        variant="outline"
                        size="sm"
                        onClick={() => apply({ ...emptyFilters(filters), status: filters.status })}
                      >
                        Clear filters
                      </Button>
                    }
                  />
                ) : (
                  <EmptyState
                    icon={CircleCheckIcon}
                    title="No failed jobs"
                    description="Nothing has failed. Nice."
                  />
                )
              }
            />
          )}
        </Deferred>
      </Card>
    </>
  )
}
