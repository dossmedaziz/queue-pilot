import { beforeEach, describe, expect, it } from 'vitest'
import { config } from '@/test/page'
import { buildQuery, isCurrentRoute, route, setRoutes } from './routes'

beforeEach(() => setRoutes(config.routes))

describe('route', () => {
  it('builds URLs from the server route map', () => {
    expect(route('dashboard')).toBe('/queue-pilot')
    expect(route('jobs.show', { uuid: 'a b/c' })).toBe('/queue-pilot/jobs/a%20b%2Fc')
  })

  it('appends a Laravel-style query string', () => {
    expect(
      route('jobs.index', { status: ['failed', 'released'], search: 'x&y', page: 2, empty: '', none: null }),
    ).toBe('/queue-pilot/jobs?status[]=failed&status[]=released&search=x%26y&page=2')
    expect(route('jobs.show', { uuid: 'u' }, { tab: 'payload' })).toBe('/queue-pilot/jobs/u?tab=payload')
  })

  it('follows a custom path or domain from the server', () => {
    setRoutes({
      ...config.routes,
      dashboard: 'https://ops.example.com/queues',
      'jobs.show': 'https://ops.example.com/queues/jobs/{uuid}',
    })

    expect(route('dashboard')).toBe('https://ops.example.com/queues')
    expect(route('jobs.show', { uuid: '1' })).toBe('https://ops.example.com/queues/jobs/1')
  })

  it('throws for unknown routes and missing parameters', () => {
    setRoutes({})
    expect(() => route('dashboard')).toThrow('Unknown route')

    setRoutes(config.routes)
    // @ts-expect-error -- the uuid parameter is required
    expect(() => route('jobs.show', {})).toThrow('Missing parameter "uuid"')
  })
})

it('encodes booleans and skips empty values', () => {
  expect(buildQuery({ a: true, b: false, c: undefined, d: [] })).toBe('a=1&b=0')
})

describe('isCurrentRoute', () => {
  it('matches a section and its children', () => {
    expect(isCurrentRoute('jobs.index', '/queue-pilot/jobs?status[]=failed')).toBe(true)
    expect(isCurrentRoute('jobs.index', '/queue-pilot/jobs/123')).toBe(true)
    expect(isCurrentRoute('jobs.index', '/queue-pilot/jobsx')).toBe(false)
    expect(isCurrentRoute('failed.index', '/queue-pilot/jobs')).toBe(false)
  })

  it('matches the dashboard only exactly', () => {
    expect(isCurrentRoute('dashboard', '/queue-pilot', true)).toBe(true)
    expect(isCurrentRoute('dashboard', '/queue-pilot/', true)).toBe(true)
    expect(isCurrentRoute('dashboard', '/queue-pilot/jobs', true)).toBe(false)
  })

  it('ignores the origin of absolute route templates', () => {
    setRoutes({ ...config.routes, 'jobs.index': 'https://ops.example.com/queue-pilot/jobs' })
    expect(isCurrentRoute('jobs.index', '/queue-pilot/jobs')).toBe(true)
  })
})
