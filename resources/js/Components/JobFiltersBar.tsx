import {
  CheckIcon,
  ChevronDownIcon,
  FilterIcon,
  LoaderCircleIcon,
  SearchIcon,
  SlidersHorizontalIcon,
  XIcon,
} from 'lucide-react'
import { useEffect, useRef, useState, type ReactNode } from 'react'
import { activeFilterCount, emptyFilters } from '@/lib/filters'
import { classBasename, formatDate, formatDuration } from '@/lib/format'
import { route } from '@/lib/routes'
import type { DateField, Filters, JobStatus, ListOptions } from '@/lib/types'
import { useQueuePilot } from '@/lib/use-queue-pilot'
import { cn } from '@/lib/utils'
import { STATUS_DOT, STATUS_LABELS } from './StatusBadge'
import { Button } from './ui/button'
import {
  DropdownMenu,
  DropdownMenuCheckboxItem,
  DropdownMenuContent,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from './ui/dropdown-menu'
import { Input, Label, inputClasses } from './ui/input'
import { Popover, PopoverContent, PopoverTrigger } from './ui/popover'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from './ui/select'

export interface JobFiltersBarProps {
  filters: Filters
  options: ListOptions
  onChange: (changes: Partial<Filters>) => void
  loading?: boolean
  /** Hide the status filter (the failed list is always "failed"). */
  hideStatus?: boolean
}

function toggle<T>(list: T[], value: T): T[] {
  return list.includes(value) ? list.filter((item) => item !== value) : [...list, value]
}

function FilterButton({ label, count, children }: { label: string; count: number; children: ReactNode }) {
  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        <Button variant="outline" size="sm" className={cn(count > 0 && 'border-primary/40 bg-primary/5')}>
          {label}
          {count > 0 && (
            <span className="rounded bg-primary px-1.5 text-[11px] text-primary-foreground tabular-nums">
              {count}
            </span>
          )}
          <ChevronDownIcon className="size-3.5 opacity-60" />
        </Button>
      </DropdownMenuTrigger>
      <DropdownMenuContent align="start" className="w-56">
        {children}
      </DropdownMenuContent>
    </DropdownMenu>
  )
}

function SearchBox({ value, onSearch }: { value: string | null; onSearch: (value: string | null) => void }) {
  const [text, setText] = useState(value ?? '')
  const sent = useRef(value ?? '')

  // Follow outside changes (e.g. "Clear filters"), not the echo of our own.
  useEffect(() => {
    if ((value ?? '') !== sent.current) {
      sent.current = value ?? ''
      setText(value ?? '')
    }
  }, [value])

  useEffect(() => {
    if (text === sent.current) return

    const timer = window.setTimeout(() => {
      sent.current = text
      onSearch(text.trim() === '' ? null : text.trim())
    }, 350)

    return () => window.clearTimeout(timer)
  }, [text, onSearch])

  return (
    <div className="relative w-full sm:w-72">
      <SearchIcon className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
      <Input
        type="search"
        value={text}
        onChange={(event) => setText(event.target.value)}
        placeholder="Search class, UUID, tag, exception…"
        aria-label="Search jobs"
        className="h-8 pl-8"
      />
    </div>
  )
}

function JobClassFilter({
  value,
  onSelect,
}: {
  value: string | null
  onSelect: (value: string | null) => void
}) {
  const [open, setOpen] = useState(false)
  const [search, setSearch] = useState('')
  const [classes, setClasses] = useState<string[]>([])
  const [loading, setLoading] = useState(false)

  useEffect(() => {
    if (!open) return

    const controller = new AbortController()
    const timer = window.setTimeout(async () => {
      setLoading(true)
      try {
        const response = await fetch(route('job-classes', { search: search || undefined }), {
          headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
          credentials: 'same-origin',
          signal: controller.signal,
        })
        if (response.ok) {
          const json = (await response.json()) as { data: string[] }
          setClasses(json.data)
        }
      } catch {
        // aborted or offline: keep the previous suggestions
      } finally {
        if (!controller.signal.aborted) setLoading(false)
      }
    }, 200)

    return () => {
      controller.abort()
      window.clearTimeout(timer)
    }
  }, [open, search])

  const choose = (jobClass: string | null) => {
    onSelect(jobClass)
    setOpen(false)
    setSearch('')
  }

  return (
    <Popover open={open} onOpenChange={setOpen}>
      <PopoverTrigger asChild>
        <Button
          variant="outline"
          size="sm"
          className={cn('max-w-64', value && 'border-primary/40 bg-primary/5')}
        >
          <span className="truncate">{value ? classBasename(value) : 'Job class'}</span>
          <ChevronDownIcon className="size-3.5 opacity-60" />
        </Button>
      </PopoverTrigger>
      <PopoverContent className="w-96 p-0">
        <div className="flex items-center gap-2 border-b px-3">
          {loading ? (
            <LoaderCircleIcon className="size-4 animate-spin text-muted-foreground" />
          ) : (
            <SearchIcon className="size-4 text-muted-foreground" />
          )}
          <input
            autoFocus
            value={search}
            onChange={(event) => setSearch(event.target.value)}
            placeholder="Find a job class…"
            aria-label="Find a job class"
            className="h-10 w-full bg-transparent text-sm outline-none placeholder:text-muted-foreground"
          />
        </div>
        <div className="max-h-72 overflow-y-auto p-1" role="listbox" aria-label="Job classes">
          {value && (
            <button
              type="button"
              onClick={() => choose(null)}
              className="flex w-full items-center gap-2 rounded-sm px-2 py-1.5 text-left text-sm text-muted-foreground hover:bg-accent"
            >
              <XIcon className="size-4" /> Any job class
            </button>
          )}
          {classes.length === 0 && !loading && (
            <p className="px-2 py-6 text-center text-sm text-muted-foreground">No job classes found.</p>
          )}
          {classes.map((jobClass) => (
            <button
              key={jobClass}
              type="button"
              role="option"
              aria-selected={value === jobClass}
              onClick={() => choose(jobClass)}
              className="flex w-full items-center gap-2 rounded-sm px-2 py-1.5 text-left hover:bg-accent"
            >
              <CheckIcon
                className={cn('size-4 shrink-0', value === jobClass ? 'opacity-100' : 'opacity-0')}
              />
              <span className="min-w-0">
                <span className="block truncate text-sm font-medium">{classBasename(jobClass)}</span>
                <span className="block truncate font-mono text-xs text-muted-foreground">{jobClass}</span>
              </span>
            </button>
          ))}
        </div>
      </PopoverContent>
    </Popover>
  )
}

/** ISO timestamp → value for <input type="datetime-local"> in the display timezone. */
function toLocalInput(iso: string | null, timezone: string): string {
  return iso ? formatDate(iso, 'Y-m-d\\TH:i', timezone) : ''
}

function MoreFilters({
  filters,
  onApply,
}: {
  filters: Filters
  onApply: (changes: Partial<Filters>) => void
}) {
  const { timezone } = useQueuePilot()
  const [open, setOpen] = useState(false)
  const [tag, setTag] = useState('')
  const [dateField, setDateField] = useState<DateField>('queued_at')
  const [from, setFrom] = useState('')
  const [to, setTo] = useState('')
  const [runtime, setRuntime] = useState('')

  const reset = () => {
    setTag(filters.tag ?? '')
    setDateField(filters.date_field)
    setFrom(toLocalInput(filters.from, timezone))
    setTo(toLocalInput(filters.to, timezone))
    setRuntime(filters.runtime_gt === null ? '' : String(filters.runtime_gt))
  }

  const count = [filters.tag, filters.from, filters.to, filters.runtime_gt !== null].filter(Boolean).length

  return (
    <Popover
      open={open}
      onOpenChange={(next) => {
        if (next) reset()
        setOpen(next)
      }}
    >
      <PopoverTrigger asChild>
        <Button variant="outline" size="sm" className={cn(count > 0 && 'border-primary/40 bg-primary/5')}>
          <SlidersHorizontalIcon />
          More
          {count > 0 && (
            <span className="rounded bg-primary px-1.5 text-[11px] text-primary-foreground tabular-nums">
              {count}
            </span>
          )}
        </Button>
      </PopoverTrigger>
      <PopoverContent className="w-80">
        <form
          className="grid gap-3"
          onSubmit={(event) => {
            event.preventDefault()
            const runtimeValue = runtime.trim() === '' ? null : Math.max(0, Math.round(Number(runtime)))
            onApply({
              tag: tag.trim() === '' ? null : tag.trim(),
              date_field: dateField,
              from: from === '' ? null : from,
              to: to === '' ? null : to,
              runtime_gt: runtimeValue === null || Number.isNaN(runtimeValue) ? null : runtimeValue,
            })
            setOpen(false)
          }}
        >
          <div className="grid gap-1.5">
            <Label htmlFor="qp-tag">Tag</Label>
            <Input
              id="qp-tag"
              value={tag}
              onChange={(event) => setTag(event.target.value)}
              placeholder="e.g. order:1001"
              className="h-8"
            />
          </div>
          <div className="grid gap-1.5">
            <Label>Date</Label>
            <Select value={dateField} onValueChange={(value) => setDateField(value as DateField)}>
              <SelectTrigger className="h-8" aria-label="Date field">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="queued_at">Queued at</SelectItem>
                <SelectItem value="finished_at">Finished at</SelectItem>
              </SelectContent>
            </Select>
            <div className="grid grid-cols-[auto_1fr] items-center gap-x-2 gap-y-1.5">
              <Label htmlFor="qp-from">From</Label>
              <input
                id="qp-from"
                type="datetime-local"
                value={from}
                onChange={(event) => setFrom(event.target.value)}
                className={cn(inputClasses, 'h-8')}
              />
              <Label htmlFor="qp-to">To</Label>
              <input
                id="qp-to"
                type="datetime-local"
                value={to}
                onChange={(event) => setTo(event.target.value)}
                className={cn(inputClasses, 'h-8')}
              />
            </div>
            <p className="text-xs text-muted-foreground">Times are in {timezone}.</p>
          </div>
          <div className="grid gap-1.5">
            <Label htmlFor="qp-runtime">Runtime longer than (ms)</Label>
            <Input
              id="qp-runtime"
              type="number"
              min={0}
              step={1}
              value={runtime}
              onChange={(event) => setRuntime(event.target.value)}
              placeholder="e.g. 1000"
              className="h-8"
            />
          </div>
          <div className="flex justify-end gap-2 pt-1">
            <Button variant="ghost" size="sm" onClick={() => setOpen(false)}>
              Cancel
            </Button>
            <Button type="submit" size="sm">
              Apply
            </Button>
          </div>
        </form>
      </PopoverContent>
    </Popover>
  )
}

function Chip({ label, onRemove }: { label: ReactNode; onRemove: () => void }) {
  return (
    <span className="inline-flex max-w-full items-center gap-1 rounded-full border bg-card py-0.5 pr-1 pl-2.5 text-xs">
      <span className="truncate">{label}</span>
      <button
        type="button"
        onClick={onRemove}
        className="rounded-full p-0.5 text-muted-foreground hover:bg-muted hover:text-foreground"
        aria-label="Remove filter"
      >
        <XIcon className="size-3" />
      </button>
    </span>
  )
}

export function JobFiltersBar({
  filters,
  options,
  onChange,
  loading = false,
  hideStatus = false,
}: JobFiltersBarProps) {
  const { dateFormat, timezone } = useQueuePilot()
  const active = activeFilterCount(filters, hideStatus)
  const dateLabel = filters.date_field === 'finished_at' ? 'Finished' : 'Queued'

  const chips: Array<{ key: string; label: ReactNode; remove: Partial<Filters> }> = []
  if (filters.job_class)
    chips.push({
      key: 'job_class',
      label: (
        <>
          Class: <b className="font-medium">{classBasename(filters.job_class)}</b>
        </>
      ),
      remove: { job_class: null },
    })
  if (filters.tag)
    chips.push({
      key: 'tag',
      label: (
        <>
          Tag: <b className="font-medium">{filters.tag}</b>
        </>
      ),
      remove: { tag: null },
    })
  if (filters.exception)
    chips.push({
      key: 'exception',
      label: (
        <>
          Exception: <b className="font-medium">{filters.exception}</b>
        </>
      ),
      remove: { exception: null },
    })
  if (filters.from)
    chips.push({
      key: 'from',
      label: (
        <>
          {dateLabel} after {formatDate(filters.from, dateFormat, timezone)}
        </>
      ),
      remove: { from: null },
    })
  if (filters.to)
    chips.push({
      key: 'to',
      label: (
        <>
          {dateLabel} before {formatDate(filters.to, dateFormat, timezone)}
        </>
      ),
      remove: { to: null },
    })
  if (filters.runtime_gt !== null)
    chips.push({
      key: 'runtime',
      label: <>Runtime &gt; {formatDuration(filters.runtime_gt)}</>,
      remove: { runtime_gt: null },
    })

  return (
    <div className="space-y-3 border-b px-5 py-4">
      <div className="flex flex-wrap items-center gap-2">
        <SearchBox value={filters.search} onSearch={(search) => onChange({ search })} />

        {!hideStatus && (
          <FilterButton label="Status" count={filters.status.length}>
            <DropdownMenuLabel>Status</DropdownMenuLabel>
            {options.statuses.map((status: JobStatus) => (
              <DropdownMenuCheckboxItem
                key={status}
                checked={filters.status.includes(status)}
                onSelect={(event) => event.preventDefault()}
                onCheckedChange={() => onChange({ status: toggle(filters.status, status) })}
              >
                <span className={cn('size-2 rounded-full', STATUS_DOT[status])} />
                {STATUS_LABELS[status]}
              </DropdownMenuCheckboxItem>
            ))}
          </FilterButton>
        )}

        {options.queues.length > 0 && (
          <FilterButton label="Queue" count={filters.queue.length}>
            <DropdownMenuLabel>Queue</DropdownMenuLabel>
            {options.queues.map((queue) => (
              <DropdownMenuCheckboxItem
                key={queue}
                checked={filters.queue.includes(queue)}
                onSelect={(event) => event.preventDefault()}
                onCheckedChange={() => onChange({ queue: toggle(filters.queue, queue) })}
              >
                {queue}
              </DropdownMenuCheckboxItem>
            ))}
          </FilterButton>
        )}

        {options.connections.length > 1 && (
          <FilterButton
            label={filters.connection ? `Connection: ${filters.connection}` : 'Connection'}
            count={0}
          >
            <DropdownMenuLabel>Connection</DropdownMenuLabel>
            <DropdownMenuCheckboxItem
              checked={filters.connection === null}
              onCheckedChange={() => onChange({ connection: null })}
            >
              Any connection
            </DropdownMenuCheckboxItem>
            <DropdownMenuSeparator />
            {options.connections.map((connection) => (
              <DropdownMenuCheckboxItem
                key={connection}
                checked={filters.connection === connection}
                onCheckedChange={() =>
                  onChange({ connection: filters.connection === connection ? null : connection })
                }
              >
                {connection}
              </DropdownMenuCheckboxItem>
            ))}
          </FilterButton>
        )}

        <JobClassFilter value={filters.job_class} onSelect={(job_class) => onChange({ job_class })} />
        <MoreFilters filters={filters} onApply={onChange} />

        <div className="ml-auto flex items-center gap-2">
          {loading && (
            <LoaderCircleIcon className="size-4 animate-spin text-muted-foreground" aria-label="Loading" />
          )}
          <Select
            value={String(filters.per_page)}
            onValueChange={(value) => onChange({ per_page: Number(value) })}
          >
            <SelectTrigger className="h-8 w-auto gap-1.5" aria-label="Jobs per page">
              <SelectValue />
            </SelectTrigger>
            <SelectContent align="end">
              {options.per_page.map((size) => (
                <SelectItem key={size} value={String(size)}>
                  {size} / page
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
      </div>

      {(chips.length > 0 || active > 0) && (
        <div className="flex flex-wrap items-center gap-2">
          <FilterIcon className="size-3.5 text-muted-foreground" />
          {chips.map((chip) => (
            <Chip key={chip.key} label={chip.label} onRemove={() => onChange(chip.remove)} />
          ))}
          {active > 0 && (
            <Button
              variant="link"
              size="sm"
              className="h-auto px-1 text-xs"
              onClick={() => {
                const cleared = emptyFilters(filters)
                onChange(hideStatus ? { ...cleared, status: filters.status } : cleared)
              }}
            >
              Clear filters
            </Button>
          )}
        </div>
      )}
    </div>
  )
}
