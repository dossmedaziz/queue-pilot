import { Deferred, Head } from '@inertiajs/react'
import { useMemo } from 'react'
import { InboxIcon } from 'lucide-react'
import { BulkActionBar } from '@/Components/BulkActionBar'
import { EmptyState } from '@/Components/EmptyState'
import { JobFiltersBar } from '@/Components/JobFiltersBar'
import { JobsTable, JobsTableSkeleton } from '@/Components/JobsTable'
import { LiveToggle } from '@/Components/LiveToggle'
import { PageHeader } from '@/Components/PageHeader'
import { Button } from '@/Components/ui/button'
import { Card } from '@/Components/ui/card'
import { activeFilterCount, emptyFilters } from '@/lib/filters'
import type { JobsIndexProps } from '@/lib/types'
import { useFilters } from '@/lib/use-filters'
import { useSelection } from '@/lib/use-selection'
import { useLive } from '@/lib/use-live'
import { useQueuePilot } from '@/lib/use-queue-pilot'

const ONLY = ['jobs']

export default function JobsIndex({ filters, jobs, options }: JobsIndexProps) {
  const { pollInterval, canManage } = useQueuePilot()
  const { apply, sort, loading } = useFilters(filters, 'jobs.index', ONLY, options.default_per_page)
  const onFirstPage = jobs === undefined || jobs.meta.current_page === 1
  const filtered = activeFilterCount(filters) > 0
  const pageUuids = useMemo(() => jobs?.data.map((job) => job.uuid) ?? [], [jobs])
  const selection = useSelection(
    pageUuids,
    jobs?.meta.total ?? 0,
    JSON.stringify([filters, jobs?.meta.current_page]),
  )
  // Polling would shuffle rows under a selection; pause it while selecting.
  const selecting = selection.count > 0
  const { live, setLive } = useLive([...ONLY, 'options'], onFirstPage && !selecting)

  return (
    <>
      <Head title="Jobs" />
      <PageHeader
        title="Jobs"
        description="Every job QueuePilot has tracked, newest first."
        actions={
          <LiveToggle
            live={live && onFirstPage && !selecting}
            onChange={setLive}
            seconds={Math.round(pollInterval / 1000)}
          />
        }
      />

      <Card className="overflow-hidden">
        <JobFiltersBar filters={filters} options={options} onChange={apply} loading={loading} />
        {canManage && jobs && (
          <BulkActionBar
            selection={selection}
            filters={filters}
            total={jobs.meta.total}
            pageCount={jobs.data.length}
          />
        )}
        <Deferred data="jobs" fallback={<JobsTableSkeleton />}>
          {jobs && (
            <JobsTable
              selection={canManage ? selection : undefined}
              jobs={jobs}
              sort={filters.sort}
              direction={filters.direction}
              onSort={sort}
              only={ONLY}
              loading={loading}
              empty={
                filtered ? (
                  <EmptyState
                    icon={InboxIcon}
                    title="No jobs match these filters"
                    action={
                      <Button variant="outline" size="sm" onClick={() => apply(emptyFilters(filters))}>
                        Clear filters
                      </Button>
                    }
                  />
                ) : (
                  <EmptyState
                    icon={InboxIcon}
                    title="No jobs tracked yet"
                    description="Jobs appear here as soon as they are dispatched to a queue."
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
