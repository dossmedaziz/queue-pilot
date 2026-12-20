/*
 * Types mirroring the PHP side (Http/Resources, controllers and the shared
 * props of HandleInertiaRequests). Keep them in sync when changing either.
 */

export const JOB_STATUSES = ['queued', 'delayed', 'processing', 'completed', 'failed', 'released'] as const
export type JobStatus = (typeof JOB_STATUSES)[number]

export type SortKey = 'queued_at' | 'runtime' | 'attempts' | 'status' | 'finished_at'
export type SortDirection = 'asc' | 'desc'
export type DateField = 'queued_at' | 'finished_at'

/** Dossmedaziz\QueuePilot\Http\Resources\JobResource */
export interface Job {
  uuid: string
  display_name: string
  job_class: string
  short_name: string
  connection: string
  queue: string
  status: JobStatus
  attempts: number
  max_tries: number | null
  tags: string[]
  exception_class: string | null
  exception_message: string | null
  queued_at: string | null
  available_at: string | null
  started_at: string | null
  finished_at: string | null
  failed_at: string | null
  runtime_ms: number | null
  wait_ms: number | null
  worker_host: string | null
  retried_from_uuid: string | null
  /** A newer copy of this job exists. */
  retried: boolean
}

/** Dossmedaziz\QueuePilot\Support\PayloadPresenter */
export interface PayloadView {
  state: 'stored' | 'truncated' | 'disabled' | 'missing'
  data: unknown
  raw: string | null
}

/** Dossmedaziz\QueuePilot\Http\Resources\JobDetailResource */
export interface JobDetail extends Job {
  exception_trace: string | null
  memory_peak: number | null
  worker_pid: number | null
  created_at: string | null
  updated_at: string | null
  payload: PayloadView
}

/** Dossmedaziz\QueuePilot\Http\Resources\Paginated */
export interface Paginated<T> {
  data: T[]
  meta: {
    current_page: number
    last_page: number
    per_page: number
    total: number
    from: number | null
    to: number | null
  }
  links: { prev: string | null; next: string | null }
}

/** Dossmedaziz\QueuePilot\Repositories\JobFilters::toArray() */
export interface Filters {
  status: JobStatus[]
  queue: string[]
  connection: string | null
  job_class: string | null
  search: string | null
  tag: string | null
  exception: string | null
  date_field: DateField
  from: string | null
  to: string | null
  runtime_gt: number | null
  sort: SortKey | null
  direction: SortDirection
  per_page: number
}

export interface ListOptions {
  statuses: JobStatus[]
  queues: string[]
  connections: string[]
  per_page: number[]
  default_per_page: number
  sortable: SortKey[]
}

export interface Flash {
  type: 'success' | 'error' | 'info'
  message: string
}

/** HandleInertiaRequests::share() → queuePilot */
export interface QueuePilotConfig {
  appName: string
  environment: string
  basePath: string
  routes: Record<string, string>
  pollInterval: number
  canManage: boolean
  storePayload: boolean
  dateFormat: string
  timezone: string
  assets: { published: boolean; current: boolean }
}

export interface SharedProps {
  queuePilot: QueuePilotConfig
  flash: Flash | null
  errors: Record<string, string>
  [key: string]: unknown
}

/** StatsRepository::overview() */
export interface OverviewStats {
  queued: number
  processing: number
  completed: number
  failed: number
  throughput_per_minute: number
  avg_runtime_ms: number | null
  failure_rate: number | null
}

export interface SeriesPoint {
  time: string
  processed: number
  failed: number
}

export type ChartRange = '1h' | '24h' | '7d'

/** StatsRepository::queues() */
export interface QueueStats {
  connection: string
  queue: string
  driver: string | null
  pending: number | null
  delayed: number | null
  reserved: number | null
  live: boolean
  processing: number
  failed: number
  avg_wait_ms: number | null
  avg_runtime_ms: number | null
  error: string | null
}

export interface QueueRow extends QueueStats {
  paused: boolean | null
  clearable: boolean
  inspectable: boolean
}

/** Dossmedaziz\QueuePilot\Inspectors\PendingJob */
export interface PendingJob {
  uuid: string | null
  display_name: string
  job_class: string
  attempts: number
  available_at: string | null
  queued_at: string | null
  reserved: boolean
}

/** StatsRepository::failureGroups() */
export interface FailureGroup {
  exception_class: string | null
  exception_message: string | null
  count: number
  last_failed_at: string | null
}

/* Page props ------------------------------------------------------------ */

export interface DashboardProps {
  range: ChartRange
  ranges: ChartRange[]
  stats: OverviewStats
  series: SeriesPoint[]
  queues?: QueueStats[]
}

export interface JobsIndexProps {
  filters: Filters
  jobs?: Paginated<Job>
  options: ListOptions
}

export interface FailedIndexProps extends JobsIndexProps {
  groups?: FailureGroup[]
}

export interface JobShowProps {
  job: JobDetail
  retryChain: Job[]
  queues: string[]
  /** What the current user can do; a *_disabled_reason explains an impossible action. */
  actions: {
    retry: boolean
    retry_disabled_reason: string | null
    rerun: boolean
    rerun_disabled_reason: string | null
    delete: boolean
  }
  native_failed_record: boolean
  commands: string[]
}

export interface QueuesIndexProps {
  queues: QueueRow[]
  capabilities: { pause: boolean; manage: boolean }
  inspected: { connection: string; queue: string; jobs: PendingJob[] } | null
}
