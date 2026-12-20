import { router } from '@inertiajs/react'
import { useCallback, useState } from 'react'
import { filtersToQuery } from './filters'
import { route, type RouteName } from './routes'
import type { Filters, SortDirection, SortKey } from './types'

type ListRoute = Extract<RouteName, 'jobs.index' | 'failed.index'>

/**
 * Filter state lives in the URL: every change is a GET visit that keeps the
 * component state and scroll position and only reloads the listed props.
 */
export function useFilters(filters: Filters, routeName: ListRoute, only: string[], defaultPerPage: number) {
  const [loading, setLoading] = useState(false)
  const onlyKey = only.join(',')

  const apply = useCallback(
    (changes: Partial<Filters>) => {
      const next: Filters = { ...filters, ...changes }

      router.get(
        route(routeName, filtersToQuery(next, defaultPerPage)),
        {},
        {
          preserveState: true,
          preserveScroll: true,
          replace: true,
          only: [...onlyKey.split(','), 'filters'],
          onStart: () => setLoading(true),
          onFinish: () => setLoading(false),
        },
      )
    },
    [filters, routeName, onlyKey, defaultPerPage],
  )

  const sort = useCallback(
    (column: SortKey, direction: SortDirection) => apply({ sort: column, direction }),
    [apply],
  )

  return { apply, sort, loading }
}
