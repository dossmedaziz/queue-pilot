import { TableIcon, ChartColumnIcon } from 'lucide-react'
import { useMemo, useState } from 'react'
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import { formatDate, formatNumber } from '@/lib/format'
import type { ChartRange, SeriesPoint } from '@/lib/types'
import { useQueuePilot } from '@/lib/use-queue-pilot'
import { cn } from '@/lib/utils'
import { Button } from './ui/button'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from './ui/table'

const SERIES = [
  { key: 'processed', label: 'Processed', color: 'var(--color-chart-processed)' },
  { key: 'failed', label: 'Failed', color: 'var(--color-chart-failed)' },
] as const

const GAP = 2
const RADIUS = 4

interface ShapeProps {
  x?: number
  y?: number
  width?: number
  height?: number
  fill?: string
  payload?: SeriesPoint
}

/** Rounded data-end only on the top segment of each stack; 2px surface gap between segments. */
function segmentShape(segment: 'processed' | 'failed') {
  return function Segment({ x = 0, y = 0, width = 0, height = 0, fill, payload }: ShapeProps) {
    if (height <= 0 || width <= 0) return <g />

    const isTop = segment === 'failed' || (payload?.failed ?? 0) === 0
    const hasBelow = segment === 'failed' && (payload?.processed ?? 0) > 0
    const h = hasBelow ? Math.max(0, height - GAP) : height
    if (h <= 0) return <g />

    const r = isTop ? Math.min(RADIUS, width / 2, h) : 0
    const path = [
      `M${x},${y + h}`,
      `L${x},${y + r}`,
      r ? `Q${x},${y} ${x + r},${y}` : '',
      `L${x + width - r},${y}`,
      r ? `Q${x + width},${y} ${x + width},${y + r}` : '',
      `L${x + width},${y + h}`,
      'Z',
    ].join(' ')

    return <path d={path} fill={fill} />
  }
}

const ProcessedShape = segmentShape('processed')
const FailedShape = segmentShape('failed')

function tickFormat(range: ChartRange): string {
  return range === '7d' ? 'M j' : 'H:i'
}

function compact(value: number): string {
  return new Intl.NumberFormat(undefined, {
    notation: value >= 10000 ? 'compact' : 'standard',
    maximumFractionDigits: 1,
  }).format(value)
}

function ChartTooltip({
  active,
  point,
  range,
}: {
  active: boolean | undefined
  point: SeriesPoint | undefined
  range: ChartRange
}) {
  const { timezone } = useQueuePilot()

  if (!active || !point) return null

  return (
    <div className="min-w-40 rounded-md border bg-popover px-3 py-2 text-xs shadow-md">
      <div className="mb-1.5 text-muted-foreground">
        {formatDate(point.time, range === '7d' ? 'D M j, H:i' : 'H:i', timezone)}
      </div>
      {SERIES.map((series) => (
        <div key={series.key} className="flex items-center gap-2 py-0.5">
          <span className="h-0.5 w-3 rounded-full" style={{ background: series.color }} />
          <span className="text-muted-foreground">{series.label}</span>
          <span className="ml-auto font-semibold text-foreground tabular-nums">
            {formatNumber(point[series.key])}
          </span>
        </div>
      ))}
    </div>
  )
}

export function ThroughputChart({
  series,
  range,
  loading = false,
}: {
  series: SeriesPoint[]
  range: ChartRange
  loading?: boolean
}) {
  const { timezone } = useQueuePilot()
  const [view, setView] = useState<'chart' | 'table'>('chart')
  const totals = useMemo(
    () =>
      series.reduce(
        (sum, point) => ({ processed: sum.processed + point.processed, failed: sum.failed + point.failed }),
        { processed: 0, failed: 0 },
      ),
    [series],
  )
  const empty = totals.processed + totals.failed === 0

  return (
    <div className={cn('transition-opacity', loading && 'opacity-50')}>
      <div className="mb-3 flex flex-wrap items-center gap-x-5 gap-y-2 text-xs">
        {SERIES.map((item) => (
          <span key={item.key} className="flex items-center gap-1.5">
            <span className="size-2.5 rounded-[2px]" style={{ background: item.color }} />
            <span className="text-muted-foreground">{item.label}</span>
            <span className="font-medium tabular-nums">{formatNumber(totals[item.key])}</span>
          </span>
        ))}
        <Button
          variant="ghost"
          size="sm"
          className="ml-auto h-7 text-xs text-muted-foreground"
          onClick={() => setView(view === 'chart' ? 'table' : 'chart')}
          aria-pressed={view === 'table'}
        >
          {view === 'chart' ? <TableIcon /> : <ChartColumnIcon />}
          {view === 'chart' ? 'Table' : 'Chart'}
        </Button>
      </div>

      {view === 'table' ? (
        <div className="max-h-72 overflow-y-auto rounded-md border">
          <Table>
            <TableHeader className="sticky top-0 bg-card">
              <TableRow className="hover:bg-transparent">
                <TableHead>Time ({timezone})</TableHead>
                <TableHead className="text-right">Processed</TableHead>
                <TableHead className="text-right">Failed</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {[...series].reverse().map((point) => (
                <TableRow key={point.time}>
                  <TableCell className="tabular-nums">
                    {formatDate(point.time, range === '7d' ? 'Y-m-d H:i' : 'H:i', timezone)}
                  </TableCell>
                  <TableCell className="text-right tabular-nums">{formatNumber(point.processed)}</TableCell>
                  <TableCell className="text-right tabular-nums">{formatNumber(point.failed)}</TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </div>
      ) : (
        <div
          className="relative h-64"
          role="img"
          aria-label={`Jobs processed and failed over the last ${range}: ${totals.processed} processed, ${totals.failed} failed.`}
        >
          {empty && (
            <p className="absolute inset-0 z-10 flex items-center justify-center text-sm text-muted-foreground">
              No jobs finished in this period.
            </p>
          )}
          <ResponsiveContainer width="100%" height="100%">
            <BarChart data={series} margin={{ top: 4, right: 4, bottom: 0, left: -12 }} barCategoryGap={1}>
              <CartesianGrid vertical={false} stroke="var(--color-border)" strokeWidth={1} />
              <XAxis
                dataKey="time"
                tickFormatter={(value: string) => formatDate(value, tickFormat(range), timezone)}
                tickLine={false}
                axisLine={{ stroke: 'var(--color-border)' }}
                tick={{ fill: 'var(--color-muted-foreground)', fontSize: 11 }}
                minTickGap={32}
                interval="preserveStartEnd"
              />
              <YAxis
                allowDecimals={false}
                tickFormatter={compact}
                tickLine={false}
                axisLine={false}
                tick={{ fill: 'var(--color-muted-foreground)', fontSize: 11 }}
                width={48}
                domain={[0, (max: number) => Math.max(4, max)]}
              />
              <Tooltip
                cursor={{ fill: 'var(--color-muted)', opacity: 0.6 }}
                content={({ active, payload }) => (
                  <ChartTooltip
                    active={active}
                    point={payload?.[0]?.payload as SeriesPoint | undefined}
                    range={range}
                  />
                )}
                isAnimationActive={false}
              />
              <Bar
                dataKey="processed"
                stackId="jobs"
                fill={SERIES[0].color}
                maxBarSize={24}
                shape={ProcessedShape}
                isAnimationActive={false}
              />
              <Bar
                dataKey="failed"
                stackId="jobs"
                fill={SERIES[1].color}
                maxBarSize={24}
                shape={FailedShape}
                isAnimationActive={false}
              />
            </BarChart>
          </ResponsiveContainer>
        </div>
      )}
    </div>
  )
}
