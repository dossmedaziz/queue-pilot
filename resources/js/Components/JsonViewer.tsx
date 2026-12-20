import { ChevronRightIcon } from 'lucide-react'
import { useState } from 'react'
import { cn } from '@/lib/utils'

type Json = null | boolean | number | string | Json[] | { [key: string]: Json }

const MASK = '********'

function isObject(value: unknown): value is Record<string, Json> {
  return typeof value === 'object' && value !== null && !Array.isArray(value)
}

function Scalar({ value }: { value: unknown }) {
  if (value === null || value === undefined) return <span className="text-muted-foreground italic">null</span>
  if (typeof value === 'boolean') return <span className="text-status-released">{String(value)}</span>
  if (typeof value === 'number') return <span className="text-status-processing">{value}</span>

  const text = String(value)

  if (text === MASK) {
    return (
      <span className="rounded bg-muted px-1 text-muted-foreground" title="Masked (sensitive key)">
        {text}
      </span>
    )
  }

  return <span className="break-all text-status-completed">&quot;{text}&quot;</span>
}

function Node({
  name,
  value,
  depth,
  defaultOpenDepth,
}: {
  name: string | null
  value: unknown
  depth: number
  defaultOpenDepth: number
}) {
  const container = isObject(value) || Array.isArray(value)
  const [open, setOpen] = useState(depth < defaultOpenDepth)

  const label = name !== null && (
    <span className={cn('text-foreground', name === '__class' && 'text-muted-foreground')}>
      {name}
      <span className="text-muted-foreground">: </span>
    </span>
  )

  if (!container) {
    return (
      <div className="py-px pl-5">
        {label}
        <Scalar value={value} />
      </div>
    )
  }

  const entries: Array<[string, unknown]> = Array.isArray(value)
    ? value.map((item, index) => [String(index), item])
    : Object.entries(value as Record<string, unknown>)

  const className = isObject(value) && typeof value.__class === 'string' ? value.__class : null
  const summary = Array.isArray(value) ? `[${entries.length}]` : className ? className : `{${entries.length}}`

  return (
    <div>
      <button
        type="button"
        onClick={() => setOpen(!open)}
        className="flex items-center gap-1 rounded py-px text-left hover:bg-muted/60"
        aria-expanded={open}
      >
        <ChevronRightIcon
          className={cn('size-4 shrink-0 text-muted-foreground transition-transform', open && 'rotate-90')}
        />
        {label}
        <span className="text-muted-foreground">{summary}</span>
      </button>
      {open && (
        <div className="ml-2 border-l pl-2">
          {entries.length === 0 && <div className="pl-5 text-muted-foreground italic">empty</div>}
          {entries
            .filter(([key]) => !(className && key === '__class'))
            .map(([key, item]) => (
              <Node key={key} name={key} value={item} depth={depth + 1} defaultOpenDepth={defaultOpenDepth} />
            ))}
        </div>
      )}
    </div>
  )
}

/** Collapsible JSON tree. Masked values and object class names are highlighted. */
export function JsonViewer({
  data,
  defaultOpenDepth = 2,
  className,
}: {
  data: unknown
  defaultOpenDepth?: number
  className?: string
}) {
  return (
    <div className={cn('overflow-x-auto font-mono text-xs leading-relaxed', className)}>
      <Node name={null} value={data} depth={0} defaultOpenDepth={defaultOpenDepth} />
    </div>
  )
}
