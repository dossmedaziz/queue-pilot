import { expect, it } from 'vitest'
import { activeFilterCount, emptyFilters, filtersToQuery } from './filters'
import type { Filters } from './types'

const defaults: Filters = {
  status: [],
  queue: [],
  connection: null,
  job_class: null,
  search: null,
  tag: null,
  exception: null,
  date_field: 'queued_at',
  from: null,
  to: null,
  runtime_gt: null,
  sort: null,
  direction: 'desc',
  per_page: 25,
}

it('leaves defaults out of the query', () => {
  expect(Object.values(filtersToQuery(defaults, 25)).filter((value) => value !== undefined)).toEqual([])
})

it('serialises every active filter', () => {
  const query = filtersToQuery(
    {
      ...defaults,
      status: ['failed'],
      queue: ['high'],
      search: 'x',
      runtime_gt: 0,
      from: '2026-12-01',
      date_field: 'finished_at',
      sort: 'runtime',
      direction: 'asc',
      per_page: 100,
    },
    25,
  )

  expect(query).toMatchObject({
    status: ['failed'],
    queue: ['high'],
    search: 'x',
    runtime_gt: 0,
    from: '2026-12-01',
    date_field: 'finished_at',
    sort: 'runtime',
    direction: 'asc',
    per_page: 100,
  })
})

it('only sends the date field and direction when they matter', () => {
  expect(filtersToQuery({ ...defaults, date_field: 'finished_at', direction: 'asc' }, 25)).toMatchObject({
    date_field: undefined,
    direction: undefined,
  })
})

it('omits per_page when it equals the server default', () => {
  expect(filtersToQuery({ ...defaults, per_page: 50 }, 50).per_page).toBeUndefined()
  expect(filtersToQuery({ ...defaults, per_page: 25 }, 50).per_page).toBe(25)
})

it('counts and clears narrowing filters but keeps sorting', () => {
  const filters: Filters = {
    ...defaults,
    status: ['failed'],
    tag: 't',
    runtime_gt: 0,
    sort: 'attempts',
    per_page: 50,
  }

  expect(activeFilterCount(filters)).toBe(3)
  expect(activeFilterCount(filters, true)).toBe(2)
  expect(emptyFilters(filters)).toEqual({ ...defaults, sort: 'attempts', per_page: 50 })
})
