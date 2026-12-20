/*
 * Formatting helpers. Dates arrive from the server as ISO-8601 UTC strings
 * and are displayed in the configured timezone and PHP-style date format.
 */

export function formatDuration(ms: number | null | undefined): string {
  if (ms === null || ms === undefined || Number.isNaN(ms)) return '—'
  if (ms < 1000) return `${Math.round(ms)} ms`

  const seconds = ms / 1000
  if (seconds < 60) return `${seconds.toFixed(seconds < 10 ? 2 : 1)} s`

  const totalSeconds = Math.round(seconds)
  const hours = Math.floor(totalSeconds / 3600)
  const minutes = Math.floor((totalSeconds % 3600) / 60)
  const rest = totalSeconds % 60

  if (hours > 0) return `${hours}h ${String(minutes).padStart(2, '0')}m`

  return `${minutes}m ${String(rest).padStart(2, '0')}s`
}

export function formatBytes(bytes: number | null | undefined): string {
  if (bytes === null || bytes === undefined) return '—'

  const units = ['B', 'KB', 'MB', 'GB', 'TB']
  let value = bytes
  let unit = 0

  while (value >= 1024 && unit < units.length - 1) {
    value /= 1024
    unit++
  }

  return `${value.toFixed(unit === 0 || value >= 100 ? 0 : 1)} ${units[unit]}`
}

export function formatNumber(value: number | null | undefined, maximumFractionDigits = 0): string {
  if (value === null || value === undefined) return '—'

  return new Intl.NumberFormat(undefined, { maximumFractionDigits }).format(value)
}

export function formatPercent(value: number | null | undefined): string {
  if (value === null || value === undefined) return '—'

  return `${new Intl.NumberFormat(undefined, { maximumFractionDigits: value < 10 ? 2 : 1 }).format(value)}%`
}

const RELATIVE_UNITS: Array<[Intl.RelativeTimeFormatUnit, number]> = [
  ['year', 365 * 24 * 3600],
  ['month', 30 * 24 * 3600],
  ['week', 7 * 24 * 3600],
  ['day', 24 * 3600],
  ['hour', 3600],
  ['minute', 60],
  ['second', 1],
]

/** "3 minutes ago", "in 2 hours", "just now". */
export function relativeTime(iso: string | null | undefined, now: Date = new Date()): string {
  if (!iso) return '—'

  const date = new Date(iso)
  if (Number.isNaN(date.getTime())) return '—'

  const diff = Math.round((date.getTime() - now.getTime()) / 1000)

  if (Math.abs(diff) < 5) return 'just now'

  const rtf = new Intl.RelativeTimeFormat(undefined, { numeric: 'auto' })

  for (const [unit, seconds] of RELATIVE_UNITS) {
    if (Math.abs(diff) >= seconds || unit === 'second') {
      return rtf.format(Math.round(diff / seconds), unit)
    }
  }

  return '—'
}

type Parts = Record<
  'year' | 'month' | 'day' | 'hour' | 'minute' | 'second' | 'weekday' | 'monthName' | 'tz',
  string
>

function partsIn(date: Date, timeZone: string): Parts {
  const options: Intl.DateTimeFormatOptions = {
    timeZone,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
    hourCycle: 'h23',
    weekday: 'short',
    timeZoneName: 'short',
  }

  let formatter: Intl.DateTimeFormat
  try {
    formatter = new Intl.DateTimeFormat('en-US', options)
  } catch {
    formatter = new Intl.DateTimeFormat('en-US', { ...options, timeZone: 'UTC' })
  }

  const parts = Object.fromEntries(formatter.formatToParts(date).map((p) => [p.type, p.value]))
  const monthName = new Intl.DateTimeFormat('en-US', {
    timeZone: formatter.resolvedOptions().timeZone,
    month: 'short',
  }).format(date)

  return {
    year: parts.year ?? '',
    month: parts.month ?? '',
    day: parts.day ?? '',
    hour: parts.hour === '24' ? '00' : (parts.hour ?? ''),
    minute: parts.minute ?? '',
    second: parts.second ?? '',
    weekday: parts.weekday ?? '',
    monthName,
    tz: parts.timeZoneName ?? '',
  }
}

/**
 * Format a date with a PHP date() format string (the subset that matters for
 * timestamps: Y y m n d j H G h g i s v A a M D T), in the given timezone.
 * Characters can be escaped with a backslash, as in PHP.
 */
export function formatDate(iso: string | null | undefined, format = 'Y-m-d H:i:s', timeZone = 'UTC'): string {
  if (!iso) return '—'

  const date = new Date(iso)
  if (Number.isNaN(date.getTime())) return '—'

  const p = partsIn(date, timeZone)
  const hour = Number(p.hour)
  const hour12 = hour % 12 === 0 ? 12 : hour % 12

  const tokens: Record<string, () => string> = {
    Y: () => p.year,
    y: () => p.year.slice(-2),
    m: () => p.month,
    n: () => String(Number(p.month)),
    d: () => p.day,
    j: () => String(Number(p.day)),
    H: () => p.hour,
    G: () => String(hour),
    h: () => String(hour12).padStart(2, '0'),
    g: () => String(hour12),
    i: () => p.minute,
    s: () => p.second,
    v: () => String(date.getUTCMilliseconds()).padStart(3, '0'),
    A: () => (hour < 12 ? 'AM' : 'PM'),
    a: () => (hour < 12 ? 'am' : 'pm'),
    M: () => p.monthName,
    D: () => p.weekday,
    T: () => p.tz,
  }

  let out = ''

  for (let i = 0; i < format.length; i++) {
    const char = format[i]!

    if (char === '\\' && i + 1 < format.length) {
      out += format[++i]
      continue
    }

    out += tokens[char]?.() ?? char
  }

  return out
}

/** "App\Jobs\SendInvoice" → "SendInvoice". */
export function classBasename(name: string): string {
  const parts = name.split('\\')

  return parts[parts.length - 1] ?? name
}

export function pluralize(count: number, singular: string, plural = `${singular}s`): string {
  return `${formatNumber(count)} ${count === 1 ? singular : plural}`
}
