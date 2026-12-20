import { cn } from '@/lib/utils'
import { Button } from './ui/button'
import { Tooltip } from './ui/tooltip'

export function LiveToggle({
  live,
  onChange,
  seconds,
}: {
  live: boolean
  onChange: (live: boolean) => void
  seconds: number
}) {
  return (
    <Tooltip
      content={
        live ? `Refreshing every ${seconds}s. Click to pause.` : 'Paused. Click to refresh automatically.'
      }
    >
      <Button variant="outline" size="sm" onClick={() => onChange(!live)} aria-pressed={live}>
        <span
          className={cn(
            'size-2 rounded-full',
            live ? 'animate-pulse bg-status-completed' : 'bg-muted-foreground/50',
          )}
        />
        {live ? 'Live' : 'Paused'}
      </Button>
    </Tooltip>
  )
}
