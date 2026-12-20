import { Head, Link } from '@inertiajs/react'
import {
  ArrowLeftIcon,
  BracesIcon,
  BugIcon,
  FileWarningIcon,
  HistoryIcon,
  TagIcon,
  TerminalIcon,
} from 'lucide-react'
import { useState, type ReactNode } from 'react'
import { CopyButton } from '@/Components/CopyButton'
import { EmptyState } from '@/Components/EmptyState'
import { JobActions } from '@/Components/JobActions'
import { JobTimeline } from '@/Components/JobTimeline'
import { JsonViewer } from '@/Components/JsonViewer'
import { StackTrace } from '@/Components/StackTrace'
import { StatusBadge } from '@/Components/StatusBadge'
import { Timestamp } from '@/Components/Timestamp'
import { Button } from '@/Components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/Components/ui/tabs'
import { formatBytes, formatDuration } from '@/lib/format'
import { route } from '@/lib/routes'
import type { Job, JobDetail, JobShowProps, JobStatus, PayloadView } from '@/lib/types'
import { useLive } from '@/lib/use-live'
import { cn } from '@/lib/utils'

const FINAL: JobStatus[] = ['completed', 'failed']

function Detail({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className="grid grid-cols-[7.5rem_1fr] gap-2 py-2 text-sm">
      <dt className="text-muted-foreground">{label}</dt>
      <dd className="min-w-0 break-words">{children}</dd>
    </div>
  )
}

function PayloadPanel({ payload }: { payload: PayloadView }) {
  const [raw, setRaw] = useState(false)
  // The server sends the decoded tree only; the raw view is that tree as JSON.
  const rawText = payload.raw ?? (payload.state === 'stored' ? JSON.stringify(payload.data, null, 2) : '')

  if (payload.state === 'disabled') {
    return (
      <EmptyState
        icon={BracesIcon}
        title="Payload storage is off"
        description={
          <>
            Set <code className="font-mono">queue-pilot.store_payload</code> to true to keep job payloads.
          </>
        }
      />
    )
  }

  if (payload.state === 'missing') {
    return (
      <EmptyState
        icon={BracesIcon}
        title="No payload recorded"
        description="This job was tracked without its payload (for example, imported from failed_jobs without one)."
      />
    )
  }

  return (
    <div className="space-y-3">
      {payload.state === 'truncated' && (
        <p className="flex items-start gap-2 rounded-md border border-status-delayed/30 bg-status-delayed/10 px-3 py-2 text-sm">
          <FileWarningIcon className="mt-0.5 size-4 shrink-0 text-status-delayed" />
          The payload was larger than <code className="font-mono">max_payload_size</code> and was truncated,
          so it is shown as text. It can&apos;t be used to rerun the job.
        </p>
      )}
      {payload.state === 'stored' && (
        <div className="flex items-center justify-between">
          <p className="text-xs text-muted-foreground">
            Sensitive keys are masked. The job command is decoded without running any code.
          </p>
          <div className="flex items-center gap-1">
            {rawText && <CopyButton text={rawText} label="Copy payload" />}
            <Button variant="ghost" size="sm" onClick={() => setRaw(!raw)} aria-pressed={raw}>
              {raw ? 'Tree' : 'Raw'}
            </Button>
          </div>
        </div>
      )}
      {payload.state === 'stored' && !raw ? (
        <div className="rounded-md border bg-muted/30 p-3">
          <JsonViewer data={payload.data} defaultOpenDepth={3} />
        </div>
      ) : (
        <pre className="max-h-[32rem] overflow-auto rounded-md border bg-muted/30 p-3 font-mono text-xs break-all whitespace-pre-wrap">
          {rawText}
        </pre>
      )}
    </div>
  )
}

function ExceptionPanel({ job }: { job: JobDetail }) {
  if (!job.exception_message && !job.exception_trace) {
    return (
      <EmptyState icon={BugIcon} title="No exception" description="This job hasn't thrown an exception." />
    )
  }

  return (
    <div className="space-y-4">
      <div className="rounded-md border border-destructive/25 bg-destructive/5 p-4">
        {job.exception_class && <p className="font-mono text-xs text-destructive">{job.exception_class}</p>}
        <p className="mt-1 text-sm font-medium break-words whitespace-pre-wrap">{job.exception_message}</p>
      </div>
      {job.exception_trace && (
        <StackTrace
          trace={job.exception_trace}
          exceptionClass={job.exception_class}
          message={job.exception_message}
        />
      )}
    </div>
  )
}

function RetryHistory({ chain, current }: { chain: Job[]; current: string }) {
  if (chain.length <= 1) {
    return (
      <EmptyState
        icon={HistoryIcon}
        title="No retries"
        description="Retried and rerun copies of this job will be listed here."
      />
    )
  }

  return (
    <ol className="divide-y rounded-md border">
      {chain.map((job, index) => {
        const isCurrent = job.uuid === current

        return (
          <li
            key={job.uuid}
            className={cn(
              'flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3',
              isCurrent && 'bg-accent/50',
            )}
          >
            <span className="w-14 text-xs text-muted-foreground">
              {index === 0 ? 'Original' : `Retry ${index}`}
            </span>
            <StatusBadge status={job.status} />
            {isCurrent ? (
              <span className="font-mono text-xs">
                {job.uuid} <span className="font-sans text-muted-foreground">(this job)</span>
              </span>
            ) : (
              <Link
                href={route('jobs.show', { uuid: job.uuid })}
                className="font-mono text-xs hover:text-primary hover:underline"
              >
                {job.uuid}
              </Link>
            )}
            <span className="ml-auto text-xs text-muted-foreground">
              <Timestamp value={job.queued_at} />
            </span>
          </li>
        )
      })}
    </ol>
  )
}

export default function JobShow({ job, retryChain, commands, actions, queues }: JobShowProps) {
  const final = FINAL.includes(job.status)
  useLive(['job', 'retryChain', 'actions', 'native_failed_record', 'commands'], !final)

  const hasException = Boolean(job.exception_message || job.exception_trace)
  const defaultTab = job.status === 'failed' && hasException ? 'exception' : 'payload'
  // Actions redirect to another job with state preserved: start that job on its own default tab.
  const [selected, setSelected] = useState({ uuid: job.uuid, tab: defaultTab })
  const tab = selected.uuid === job.uuid ? selected.tab : defaultTab
  const setTab = (value: string) => setSelected({ uuid: job.uuid, tab: value })

  return (
    <>
      <Head title={job.short_name} />

      <Link
        href={route('jobs.index')}
        className="mb-4 inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
      >
        <ArrowLeftIcon className="size-4" /> Jobs
      </Link>

      <div className="mb-6 flex flex-col gap-2">
        <div className="flex flex-wrap items-center gap-3">
          <h1 className="text-xl font-semibold tracking-tight break-all">{job.short_name}</h1>
          <StatusBadge status={job.status} />
          <div className="ml-auto">
            <JobActions job={job} actions={actions} queues={queues} />
          </div>
        </div>
        <p className="font-mono text-xs break-all text-muted-foreground">
          {job.display_name !== job.job_class ? `${job.display_name} · ${job.job_class}` : job.job_class}
        </p>
        <p className="flex items-center gap-1 font-mono text-xs text-muted-foreground">
          {job.uuid}
          <CopyButton text={job.uuid} label="Copy UUID" className="size-6" />
        </p>
      </div>

      <div className="grid gap-6 lg:grid-cols-[1fr_20rem]">
        <div className="min-w-0 space-y-6">
          {job.status === 'failed' && job.exception_message && tab !== 'exception' && (
            <div role="status" className="rounded-xl border border-destructive/25 bg-destructive/5 px-5 py-4">
              <p className="text-xs font-medium text-destructive">{job.exception_class ?? 'Exception'}</p>
              <p className="mt-1 line-clamp-3 text-sm break-words">{job.exception_message}</p>
            </div>
          )}

          <Card>
            <CardContent>
              <Tabs value={tab} onValueChange={setTab}>
                <TabsList className="max-w-full overflow-x-auto">
                  <TabsTrigger value="payload">
                    <BracesIcon /> Payload
                  </TabsTrigger>
                  <TabsTrigger value="exception">
                    <BugIcon /> Exception
                    {hasException && <span className="size-1.5 rounded-full bg-status-failed" />}
                  </TabsTrigger>
                  <TabsTrigger value="retries">
                    <HistoryIcon /> Retries
                    {retryChain.length > 1 && (
                      <span className="text-xs text-muted-foreground tabular-nums">
                        {retryChain.length - 1}
                      </span>
                    )}
                  </TabsTrigger>
                  <TabsTrigger value="tags">
                    <TagIcon /> Tags
                    {job.tags.length > 0 && (
                      <span className="text-xs text-muted-foreground tabular-nums">{job.tags.length}</span>
                    )}
                  </TabsTrigger>
                </TabsList>
                <TabsContent value="payload">
                  <PayloadPanel payload={job.payload} />
                </TabsContent>
                <TabsContent value="exception">
                  <ExceptionPanel job={job} />
                </TabsContent>
                <TabsContent value="retries">
                  <RetryHistory chain={retryChain} current={job.uuid} />
                </TabsContent>
                <TabsContent value="tags">
                  {job.tags.length === 0 ? (
                    <EmptyState
                      icon={TagIcon}
                      title="No tags"
                      description="Add a tags() method to the job to tag it."
                    />
                  ) : (
                    <div className="flex flex-wrap gap-2">
                      {job.tags.map((tag) => (
                        <Link
                          key={tag}
                          href={route('jobs.index', { tag })}
                          className="rounded-md border bg-muted/40 px-2 py-1 font-mono text-xs hover:border-primary/50 hover:text-primary"
                        >
                          {tag}
                        </Link>
                      ))}
                    </div>
                  )}
                </TabsContent>
              </Tabs>
            </CardContent>
          </Card>
        </div>

        <aside className="space-y-6">
          <Card>
            <CardHeader>
              <CardTitle>Timeline</CardTitle>
            </CardHeader>
            <CardContent>
              <JobTimeline job={job} />
            </CardContent>
          </Card>

          <Card>
            <CardHeader>
              <CardTitle>Details</CardTitle>
            </CardHeader>
            <CardContent className="pt-2">
              <dl className="divide-y">
                <Detail label="Queue">
                  <Link
                    href={route('jobs.index', { queue: [job.queue], connection: job.connection })}
                    className="hover:text-primary hover:underline"
                  >
                    {job.queue}
                  </Link>
                  <span className="text-muted-foreground"> on {job.connection}</span>
                </Detail>
                <Detail label="Attempts">
                  {job.attempts}
                  {job.max_tries ? <span className="text-muted-foreground"> of {job.max_tries}</span> : null}
                </Detail>
                <Detail label="Wait">{formatDuration(job.wait_ms)}</Detail>
                <Detail label="Runtime">{formatDuration(job.runtime_ms)}</Detail>
                <Detail label="Peak memory">{formatBytes(job.memory_peak)}</Detail>
                <Detail label="Worker">
                  {job.worker_host ?? '—'}
                  {job.worker_pid ? (
                    <span className="text-muted-foreground"> (pid {job.worker_pid})</span>
                  ) : null}
                </Detail>
                {job.retried_from_uuid && (
                  <Detail label="Retry of">
                    <Link
                      href={route('jobs.show', { uuid: job.retried_from_uuid })}
                      className="font-mono text-xs break-all hover:text-primary hover:underline"
                    >
                      {job.retried_from_uuid}
                    </Link>
                  </Detail>
                )}
                <Detail label="Last update">
                  <Timestamp value={job.updated_at} />
                </Detail>
              </dl>
            </CardContent>
          </Card>

          {commands.length > 0 && (
            <Card>
              <CardHeader>
                <CardTitle className="flex items-center gap-2">
                  <TerminalIcon className="size-4 text-muted-foreground" /> From the command line
                </CardTitle>
              </CardHeader>
              <CardContent className="space-y-2">
                {commands.map((command) => (
                  <div
                    key={command}
                    className="flex items-center gap-1 rounded-md border bg-muted/30 py-1 pr-1 pl-3"
                  >
                    <code className="min-w-0 flex-1 truncate font-mono text-xs" title={command}>
                      {command}
                    </code>
                    <CopyButton text={command} label="Copy command" />
                  </div>
                ))}
              </CardContent>
            </Card>
          )}
        </aside>
      </div>
    </>
  )
}
