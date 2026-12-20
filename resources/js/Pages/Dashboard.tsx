import { Deferred, Head, Link, router } from '@inertiajs/react'
import {
  ActivityIcon,
  CircleAlertIcon,
  CircleCheckIcon,
  ClockIcon,
  GaugeIcon,
  HourglassIcon,
  LoaderIcon,
  PercentIcon,
} from 'lucide-react'
import { useState } from 'react'
import { LiveToggle } from '@/Components/LiveToggle'
import { PageHeader } from '@/Components/PageHeader'
import { QueuesTable, QueuesTableSkeleton } from '@/Components/QueuesTable'
import { StatTile } from '@/Components/StatTile'
import { ThroughputChart } from '@/Components/ThroughputChart'
import { Button } from '@/Components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card'
import { Tabs, TabsList, TabsTrigger } from '@/Components/ui/tabs'
import { formatDuration, formatNumber, formatPercent } from '@/lib/format'
import { route } from '@/lib/routes'
import type { ChartRange, DashboardProps } from '@/lib/types'
import { useLive } from '@/lib/use-live'
import { useQueuePilot } from '@/lib/use-queue-pilot'

const RANGE_LABELS: Record<ChartRange, string> = {
  '1h': 'Last hour',
  '24h': 'Last 24 hours',
  '7d': 'Last 7 days',
}

export default function Dashboard({ range, ranges, stats, series, queues }: DashboardProps) {
  const { pollInterval } = useQueuePilot()
  const { live, setLive } = useLive(['stats', 'series', 'queues'])
  const [loading, setLoading] = useState(false)

  const changeRange = (next: string) => {
    router.get(
      route('dashboard', { range: next === '1h' ? undefined : next }),
      {},
      {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: ['range', 'series'],
        onStart: () => setLoading(true),
        onFinish: () => setLoading(false),
      },
    )
  }

  return (
    <>
      <Head title="Dashboard" />
      <PageHeader
        title="Dashboard"
        description="Queue health at a glance."
        actions={<LiveToggle live={live} onChange={setLive} seconds={Math.round(pollInterval / 1000)} />}
      />

      <section
        aria-label="Overview"
        className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-7"
      >
        <StatTile
          label="Waiting"
          icon={HourglassIcon}
          value={formatNumber(stats.queued)}
          hint="queued, delayed or released"
        />
        <StatTile
          label="Processing"
          icon={LoaderIcon}
          value={formatNumber(stats.processing)}
          hint="right now"
        />
        <StatTile
          label="Completed"
          icon={CircleCheckIcon}
          value={formatNumber(stats.completed)}
          hint="last 24 hours"
        />
        <StatTile
          label="Failed"
          icon={CircleAlertIcon}
          tone={stats.failed > 0 ? 'danger' : undefined}
          value={
            stats.failed > 0 ? (
              <Link href={route('failed.index')} className="hover:underline">
                {formatNumber(stats.failed)}
              </Link>
            ) : (
              '0'
            )
          }
          hint="last 24 hours"
        />
        <StatTile
          label="Failure rate"
          icon={PercentIcon}
          value={formatPercent(stats.failure_rate)}
          hint="last 24 hours"
        />
        <StatTile
          label="Throughput"
          icon={GaugeIcon}
          value={formatNumber(stats.throughput_per_minute, 2)}
          hint="jobs / minute, last hour"
        />
        <StatTile
          label="Avg runtime"
          icon={ClockIcon}
          value={formatDuration(stats.avg_runtime_ms)}
          hint="last 24 hours"
        />
      </section>

      <Card className="mt-6">
        <CardHeader>
          <div>
            <CardTitle>Throughput</CardTitle>
            <p className="text-xs text-muted-foreground">
              Jobs finished per {range === '7d' ? 'hour' : range === '24h' ? '30 minutes' : 'minute'}
            </p>
          </div>
          <Tabs value={range} onValueChange={changeRange} className="ml-auto">
            <TabsList aria-label="Chart range">
              {ranges.map((value) => (
                <TabsTrigger key={value} value={value} title={RANGE_LABELS[value]}>
                  {value}
                </TabsTrigger>
              ))}
            </TabsList>
          </Tabs>
        </CardHeader>
        <CardContent>
          <ThroughputChart series={series} range={range} loading={loading} />
        </CardContent>
      </Card>

      <Card className="mt-6 overflow-hidden">
        <CardHeader className="pb-3">
          <CardTitle className="flex items-center gap-2">
            <ActivityIcon className="size-4 text-muted-foreground" /> Queues
          </CardTitle>
          <Button variant="ghost" size="sm" className="ml-auto" asChild>
            <Link href={route('queues.index')}>Manage queues</Link>
          </Button>
        </CardHeader>
        <Deferred data="queues" fallback={<QueuesTableSkeleton />}>
          {queues && <QueuesTable queues={queues} />}
        </Deferred>
      </Card>
    </>
  )
}
