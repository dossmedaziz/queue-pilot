import { RotateCcwIcon, Trash2Icon, XIcon } from 'lucide-react'
import { useState } from 'react'
import { filtersPayload, type FiltersPayload } from '@/lib/filters'
import { formatNumber, pluralize } from '@/lib/format'
import { route } from '@/lib/routes'
import type { Filters } from '@/lib/types'
import { useAction } from '@/lib/use-action'
import type { Selection } from '@/lib/use-selection'
import { ConfirmDialog } from './ConfirmDialog'
import { Button } from './ui/button'

type BulkActionName = 'retry' | 'delete'

/**
 * Appears above a job list while rows are selected: offers "select all
 * matching", then retry / delete through the bulk endpoint.
 */
export function BulkActionBar({
  selection,
  filters,
  total,
  pageCount,
  variant = 'all',
}: {
  selection: Selection
  filters: Filters
  total: number
  pageCount: number
  variant?: 'all' | 'failed'
}) {
  const [confirm, setConfirm] = useState<BulkActionName | null>(null)
  const { submit, processing } = useAction({
    action: 'retry' as BulkActionName,
    uuids: [] as string[],
    all: false,
    filters: {} as FiltersPayload,
  })

  if (selection.count === 0) return null

  const jobs = pluralize(selection.count, 'job')
  const run = (action: BulkActionName) =>
    submit('post', route('jobs.bulk'), {
      data: {
        action,
        uuids: selection.allMatching ? [] : [...selection.selected],
        all: selection.allMatching,
        filters: selection.allMatching
          ? filtersPayload(variant === 'failed' ? { ...filters, status: ['failed'] } : filters)
          : {},
      },
      onSuccess: () => {
        setConfirm(null)
        selection.clear()
      },
    })

  return (
    <div
      className="flex flex-wrap items-center gap-x-4 gap-y-2 border-b bg-accent/40 px-5 py-2.5 text-sm"
      role="region"
      aria-label="Bulk actions"
    >
      <span className="font-medium tabular-nums">
        {selection.allMatching ? `All ${jobs} matching these filters` : `${jobs} selected`}
      </span>
      {!selection.allMatching && selection.pageState === true && total > pageCount && (
        <Button variant="link" size="sm" className="h-auto px-0" onClick={selection.selectAllMatching}>
          Select all {formatNumber(total)} matching jobs
        </Button>
      )}
      <div className="ml-auto flex items-center gap-2">
        <Button size="sm" onClick={() => setConfirm('retry')} disabled={processing}>
          <RotateCcwIcon /> {variant === 'failed' ? 'Retry' : 'Retry failed'}
        </Button>
        <Button
          size="sm"
          variant="outline"
          className="text-destructive hover:text-destructive"
          onClick={() => setConfirm('delete')}
          disabled={processing}
        >
          <Trash2Icon /> Delete
        </Button>
        <Button size="icon-sm" variant="ghost" onClick={selection.clear} aria-label="Clear selection">
          <XIcon />
        </Button>
      </div>

      <ConfirmDialog
        open={confirm === 'retry'}
        onOpenChange={(open) => !open && setConfirm(null)}
        title={`Retry ${jobs}?`}
        description={
          <>
            Failed jobs are pushed back onto their queues as new copies.
            {variant === 'all' && ' Jobs that have not failed are skipped.'}
            {selection.count > 100 && ' Large selections are processed in the background.'}
          </>
        }
        confirmLabel="Retry"
        processing={processing}
        onConfirm={() => run('retry')}
      />
      <ConfirmDialog
        open={confirm === 'delete'}
        onOpenChange={(open) => !open && setConfirm(null)}
        title={`Delete ${jobs}?`}
        description="Completed and failed jobs are removed from QueuePilot (failed ones from failed_jobs too). Jobs still waiting or running are skipped. This can't be undone."
        confirmLabel="Delete"
        destructive
        processing={processing}
        onConfirm={() => run('delete')}
      />
    </div>
  )
}
