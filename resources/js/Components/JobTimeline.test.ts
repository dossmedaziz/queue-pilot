import { expect, it } from 'vitest'
import type { JobDetail } from '@/lib/types'
import { timelineSteps } from './JobTimeline'

const base: JobDetail = {
  uuid: 'u',
  display_name: 'App\\Jobs\\A',
  job_class: 'App\\Jobs\\A',
  short_name: 'A',
  connection: 'redis',
  queue: 'default',
  status: 'queued',
  attempts: 0,
  max_tries: null,
  tags: [],
  exception_class: null,
  exception_message: null,
  queued_at: '2026-12-16T10:00:00.000Z',
  available_at: '2026-12-16T10:00:00.000Z',
  started_at: null,
  finished_at: null,
  failed_at: null,
  runtime_ms: null,
  wait_ms: null,
  worker_host: null,
  retried_from_uuid: null,
  retried: false,
  exception_trace: null,
  memory_peak: null,
  worker_pid: null,
  created_at: null,
  updated_at: null,
  payload: { state: 'missing', data: null, raw: null },
}

const keys = (job: JobDetail) => timelineSteps(job).map((step) => step.key)

it('shows a queued job waiting for a worker', () => {
  expect(keys(base)).toEqual(['queued', 'waiting'])
})

it('shows the delay of a delayed job', () => {
  const steps = timelineSteps({ ...base, status: 'delayed', available_at: '2026-12-16T10:05:00.000Z' })

  expect(steps.map((step) => step.key)).toEqual(['queued', 'available', 'waiting'])
  expect(steps[1]?.detail).toBe('after a 5m 00s delay')
})

it('describes a completed job', () => {
  const steps = timelineSteps({
    ...base,
    status: 'completed',
    attempts: 1,
    started_at: '2026-12-16T10:00:02.000Z',
    finished_at: '2026-12-16T10:00:03.500Z',
    runtime_ms: 1500,
    wait_ms: 2000,
    worker_host: 'web-1',
  })

  expect(steps.map((step) => step.key)).toEqual(['queued', 'started', 'completed'])
  expect(steps[1]?.detail).toBe('waited 2.00 s · on web-1')
  expect(steps[2]?.detail).toBe('ran for 1.50 s')
})

it('describes failed, released and running jobs', () => {
  expect(
    keys({ ...base, status: 'failed', attempts: 3, started_at: base.queued_at, failed_at: base.queued_at }),
  ).toEqual(['queued', 'started', 'failed'])
  expect(
    timelineSteps({ ...base, status: 'processing', attempts: 2, started_at: base.queued_at })[1]?.label,
  ).toBe('Attempt 2 started')
  expect(
    keys({
      ...base,
      status: 'released',
      attempts: 1,
      started_at: base.queued_at,
      finished_at: base.queued_at,
    }),
  ).toEqual(['queued', 'started', 'released', 'retry'])
})
