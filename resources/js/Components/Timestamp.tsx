import { formatDate, relativeTime } from '@/lib/format'
import { useQueuePilot } from '@/lib/use-queue-pilot'
import { cn } from '@/lib/utils'
import { Tooltip } from './ui/tooltip'

/**
 * A timestamp shown relative ("3 minutes ago") with the absolute time in the
 * configured format and timezone on hover, or the other way around.
 */
export function Timestamp({
  value,
  mode = 'relative',
  className,
}: {
  value: string | null | undefined
  mode?: 'relative' | 'absolute'
  className?: string
}) {
  const { dateFormat, timezone } = useQueuePilot()

  if (!value) return <span className="text-muted-foreground">—</span>

  const absolute = formatDate(value, dateFormat, timezone)
  const relative = relativeTime(value)

  return (
    <Tooltip content={mode === 'relative' ? `${absolute} (${timezone})` : relative}>
      <time dateTime={value} className={cn('whitespace-nowrap tabular-nums', className)}>
        {mode === 'relative' ? relative : absolute}
      </time>
    </Tooltip>
  )
}
