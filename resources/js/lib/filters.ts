import type { Filters } from './types'
import type { Query } from './routes'

export const DEFAULT_PER_PAGE = 25

/**
 * Filters as URL query parameters, leaving out defaults so shared URLs stay
 * short. Mirrors JobFilters::toQuery() on the server.
 */
export function filtersToQuery(filters: Filters, defaultPerPage = DEFAULT_PER_PAGE): Query {
  return {
    status: filters.status.length > 0 ? filters.status : undefined,
    queue: filters.queue.length > 0 ? filters.queue : undefined,
    connection: filters.connection ?? undefined,
    job_class: filters.job_class ?? undefined,
    search: filters.search ?? undefined,
    tag: filters.tag ?? undefined,
    exception: filters.exception ?? undefined,
    date_field:
      (filters.from || filters.to) && filters.date_field !== 'queued_at' ? filters.date_field : undefined,
    from: filters.from ?? undefined,
    to: filters.to ?? undefined,
    runtime_gt: filters.runtime_gt ?? undefined,
    sort: filters.sort ?? undefined,
    direction: filters.sort ? filters.direction : undefined,
    per_page: filters.per_page !== defaultPerPage ? filters.per_page : undefined,
  }
}

/** Number of narrowing filters in effect (for the "Clear filters" badge). */
export function activeFilterCount(filters: Filters, ignoreStatus = false): number {
  return [
    !ignoreStatus && filters.status.length > 0,
    filters.queue.length > 0,
    filters.connection,
    filters.job_class,
    filters.search,
    filters.tag,
    filters.exception,
    filters.from,
    filters.to,
    filters.runtime_gt !== null,
  ].filter(Boolean).length
}

export function emptyFilters(base: Filters): Filters {
  return {
    ...base,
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
  }
}

export type FiltersPayload = Record<string, string | number | boolean | Array<string | number>>

/** The filters as a request body for "all matching" bulk actions. */
export function filtersPayload(filters: Filters): FiltersPayload {
  const payload: FiltersPayload = {}

  for (const [key, value] of Object.entries(filtersToQuery(filters, 0))) {
    if (
      value !== undefined &&
      value !== null &&
      key !== 'per_page' &&
      key !== 'sort' &&
      key !== 'direction'
    ) {
      payload[key] = value
    }
  }

  return payload
}
