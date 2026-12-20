import { ROUTE_PARAMS, type RouteName } from './routes.generated'

export type { RouteName }

type ParamNames<N extends RouteName> = (typeof ROUTE_PARAMS)[N][number]

/** Route parameters, required exactly when the route has placeholders. */
export type RouteParams<N extends RouteName> = [ParamNames<N>] extends [never]
  ? []
  : [params: Record<ParamNames<N>, string | number>]

/** Routes without URI parameters (usable as route(name) with a union name). */
export type ParameterlessRoute = { [N in RouteName]: RouteParams<N> extends [] ? N : never }[RouteName]

export type QueryValue = string | number | boolean | null | undefined | Array<string | number>
export type Query = Record<string, QueryValue>

let routeMap: Record<string, string> = {}

/**
 * Called with the "queuePilot.routes" shared prop (URI templates generated
 * on the server, so a custom path/domain just works).
 */
export function setRoutes(routes: Record<string, string>): void {
  routeMap = routes
}

/**
 * Build a URL for a named QueuePilot route, e.g. route('jobs.show', { uuid }).
 * A typed alternative to Ziggy that needs nothing from the host app.
 */
export function route<N extends RouteName>(name: N, ...args: [...RouteParams<N>, query?: Query]): string {
  const template = routeMap[name]

  if (template === undefined) {
    throw new Error(`[QueuePilot] Unknown route "${name}".`)
  }

  const names = ROUTE_PARAMS[name] as readonly string[]
  const params = (names.length > 0 ? args[0] : undefined) as Record<string, string | number> | undefined
  const query = (names.length > 0 ? args[1] : args[0]) as Query | undefined

  const path = template.replace(/\{(\w+)\??\}/g, (_, key: string) => {
    const value = params?.[key]

    if (value === undefined) {
      throw new Error(`[QueuePilot] Missing parameter "${key}" for route "${name}".`)
    }

    return encodeURIComponent(String(value))
  })

  const search = buildQuery(query ?? {})

  return search === '' ? path : `${path}?${search}`
}

export function hasRoute(name: string): name is RouteName {
  return name in routeMap
}

/** Laravel-style query string (arrays as key[]=a&key[]=b), skipping empty values. */
export function buildQuery(query: Query): string {
  const parts: string[] = []

  for (const [key, value] of Object.entries(query)) {
    if (value === undefined || value === null || value === '') continue

    if (Array.isArray(value)) {
      for (const item of value) {
        parts.push(`${encodeURIComponent(key)}[]=${encodeURIComponent(String(item))}`)
      }
      continue
    }

    const normalized = typeof value === 'boolean' ? (value ? '1' : '0') : String(value)
    parts.push(`${encodeURIComponent(key)}=${encodeURIComponent(normalized)}`)
  }

  return parts.join('&')
}

/** Is the current URL on (or, unless exact, under) the given route? */
export function isCurrentRoute(name: RouteName, currentUrl: string, exact = false): boolean {
  const template = routeMap[name]
  if (template === undefined) return false

  const normalize = (url: string) =>
    (url.split('?')[0] ?? '').replace(/^https?:\/\/[^/]+/, '').replace(/\/+$/, '')
  const base = normalize(template.replace(/\{.*$/, ''))
  const path = normalize(currentUrl)

  return exact ? path === base : path === base || path.startsWith(`${base}/`)
}
