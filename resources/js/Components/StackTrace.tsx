import { useMemo, useState } from 'react'
import { cn } from '@/lib/utils'
import { Button } from './ui/button'

export interface TraceFrame {
  index: string | null
  text: string
  vendor: boolean
}

/** Split a Laravel exception trace ("#0 /path/file.php(12): fn()") into frames. */
export function parseTrace(trace: string): { header: string[]; frames: TraceFrame[] } {
  const header: string[] = []
  const frames: TraceFrame[] = []

  for (const line of trace.split('\n')) {
    const match = /^#(\d+)\s+(.*)$/.exec(line.trim())

    if (match) {
      const text = match[2] ?? ''
      frames.push({
        index: match[1] ?? null,
        text,
        vendor: /[\\/]vendor[\\/]|^\[internal function\]|^\{main\}$/.test(text),
      })
    } else if (frames.length === 0) {
      header.push(line)
    } else if (line.trim() !== '') {
      frames.push({ index: null, text: line, vendor: false })
    }
  }

  return { header: header.filter((line) => line.trim() !== '' && line.trim() !== 'Stack trace:'), frames }
}

/**
 * "RuntimeException: Boom in /app/Jobs/X.php:30" → "/app/Jobs/X.php:30" when
 * the class and message are already shown elsewhere; otherwise the full header.
 */
export function throwLocation(
  header: string[],
  exceptionClass: string | null,
  message: string | null,
): string | null {
  const text = header.join('\n').trim()
  if (text === '') return null

  const prefix = exceptionClass && message !== null ? `${exceptionClass}: ${message}` : null
  if (prefix && text.startsWith(prefix)) {
    const rest = text.slice(prefix.length).trim()
    return rest.startsWith('in ') ? rest.slice(3) : rest === '' ? null : rest
  }

  return text
}

export function StackTrace({
  trace,
  exceptionClass = null,
  message = null,
}: {
  trace: string
  exceptionClass?: string | null
  message?: string | null
}) {
  const { header, frames } = useMemo(() => parseTrace(trace), [trace])
  const vendorCount = frames.filter((frame) => frame.vendor).length
  // With no application frames at all, hiding vendor frames would leave nothing.
  const [showVendor, setShowVendor] = useState(vendorCount === frames.length)
  const visible = showVendor ? frames : frames.filter((frame) => !frame.vendor)
  const location = throwLocation(header, exceptionClass, message)
  const locationOnly = location !== null && location !== header.join('\n').trim()

  return (
    <div className="font-mono text-xs">
      {location !== null &&
        (locationOnly ? (
          <p className="mb-3 font-sans text-xs text-muted-foreground">
            Thrown in <span className="font-mono break-all text-foreground">{location}</span>
          </p>
        ) : (
          <pre className="mb-3 rounded-md bg-destructive/5 p-3 whitespace-pre-wrap text-destructive">
            {location}
          </pre>
        ))}
      {vendorCount > 0 && vendorCount < frames.length && (
        <div className="mb-2 flex items-center justify-between font-sans">
          <span className="text-xs text-muted-foreground">
            {frames.length} frames{!showVendor && `, ${vendorCount} from vendor hidden`}
          </span>
          <Button variant="ghost" size="sm" onClick={() => setShowVendor(!showVendor)}>
            {showVendor ? 'Hide vendor frames' : 'Show vendor frames'}
          </Button>
        </div>
      )}
      <ol className="divide-y rounded-md border">
        {visible.map((frame, position) => (
          <li
            key={`${frame.index ?? 'x'}-${position}`}
            className={cn('flex gap-3 px-3 py-1.5', frame.vendor && 'text-muted-foreground')}
          >
            <span className="w-6 shrink-0 text-right text-muted-foreground tabular-nums">
              {frame.index ?? ''}
            </span>
            <span className="break-all">{frame.text}</span>
          </li>
        ))}
      </ol>
    </div>
  )
}
