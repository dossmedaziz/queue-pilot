import { RotateCcwIcon, Trash2Icon } from 'lucide-react'
import { useState } from 'react'
import { filtersPayload, type FiltersPayload } from '@/lib/filters'
import { pluralize } from '@/lib/format'
import { route } from '@/lib/routes'
import type { Filters } from '@/lib/types'
import { useAction } from '@/lib/use-action'
import { ConfirmDialog } from './ConfirmDialog'
import { Button } from './ui/button'
import { Label } from './ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from './ui/select'

const AGES = [
  { value: 'all', label: 'All failed jobs' },
  { value: '24', label: 'Failed more than a day ago' },
  { value: '168', label: 'Failed more than a week ago' },
] as const

/** "Retry all" and "Delete all" for the failed-jobs page header. */
export function FailedActions({
  filters,
  total,
  filtered,
}: {
  filters: Filters
  total: number
  filtered: boolean
}) {
  const [confirm, setConfirm] = useState<'retry' | 'delete' | null>(null)
  const [age, setAge] = useState<string>('all')
  const bulk = useAction({ action: 'retry', all: true, filters: {} as FiltersPayload })
  const flush = useAction({ hours: null as number | null })
  const processing = bulk.processing || flush.processing
  const jobs = pluralize(total, 'failed job')
  const close = () => setConfirm(null)

  if (total === 0) return null

  const runBulk = (action: 'retry' | 'delete') =>
    bulk.submit('post', route('jobs.bulk'), {
      data: { action, all: true, filters: filtersPayload({ ...filters, status: ['failed'] }) },
      onSuccess: close,
    })

  return (
    <>
      <Button size="sm" onClick={() => setConfirm('retry')}>
        <RotateCcwIcon /> Retry {filtered ? 'matching' : 'all'}
      </Button>
      <Button
        size="sm"
        variant="outline"
        className="text-destructive hover:text-destructive"
        onClick={() => setConfirm('delete')}
      >
        <Trash2Icon /> Delete {filtered ? 'matching' : 'all'}
      </Button>

      <ConfirmDialog
        open={confirm === 'retry'}
        onOpenChange={(open) => !open && close()}
        title={`Retry ${filtered ? 'the ' : 'all '}${jobs}${filtered ? ' matching these filters' : ''}?`}
        description="Each job is pushed back onto its queue as a new copy. Jobs that were already retried are skipped. Large numbers are processed in the background."
        confirmLabel="Retry"
        processing={processing}
        onConfirm={() => runBulk('retry')}
      />
      <ConfirmDialog
        open={confirm === 'delete'}
        onOpenChange={(open) => !open && close()}
        title={filtered ? `Delete the ${jobs} matching these filters?` : 'Delete failed jobs?'}
        description="Deleted jobs are removed from QueuePilot and from Laravel's failed_jobs, and can't be retried. This can't be undone."
        confirmLabel="Delete"
        destructive
        processing={processing}
        onConfirm={() =>
          filtered
            ? runBulk('delete')
            : flush.submit('delete', route('failed.flush'), {
                data: { hours: age === 'all' ? null : Number(age) },
                onSuccess: close,
              })
        }
      >
        {!filtered && (
          <div className="grid gap-1.5">
            <Label>Which jobs</Label>
            <Select value={age} onValueChange={setAge}>
              <SelectTrigger aria-label="Which failed jobs to delete">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {AGES.map((option) => (
                  <SelectItem key={option.value} value={option.value}>
                    {option.label}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
        )}
      </ConfirmDialog>
    </>
  )
}
