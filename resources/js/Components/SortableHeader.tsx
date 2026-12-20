import { ArrowDownIcon, ArrowUpDownIcon, ArrowUpIcon } from 'lucide-react'
import type { SortDirection, SortKey } from '@/lib/types'
import { cn } from '@/lib/utils'
import { TableHead } from './ui/table'

export function SortableHeader({
  label,
  column,
  sort,
  direction,
  onSort,
  className,
}: {
  label: string
  column: SortKey
  sort: SortKey | null
  direction: SortDirection
  onSort: (column: SortKey, direction: SortDirection) => void
  className?: string
}) {
  const active = sort === column
  const Icon = active ? (direction === 'asc' ? ArrowUpIcon : ArrowDownIcon) : ArrowUpDownIcon

  return (
    <TableHead
      className={className}
      aria-sort={active ? (direction === 'asc' ? 'ascending' : 'descending') : 'none'}
    >
      <button
        type="button"
        onClick={() => onSort(column, active && direction === 'desc' ? 'asc' : 'desc')}
        className={cn(
          '-ml-1 inline-flex items-center gap-1 rounded px-1 py-0.5 hover:text-foreground',
          active && 'text-foreground',
        )}
      >
        {label}
        <Icon className={cn('size-3.5', !active && 'opacity-40')} />
      </button>
    </TableHead>
  )
}
