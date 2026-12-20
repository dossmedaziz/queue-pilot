import { router } from '@inertiajs/react'
import { ChevronLeftIcon, ChevronRightIcon } from 'lucide-react'
import { formatNumber } from '@/lib/format'
import type { Paginated } from '@/lib/types'
import { Button } from './ui/button'

export function Pagination<T>({ page, only }: { page: Paginated<T>; only: string[] }) {
  const { meta, links } = page

  const go = (url: string | null) => {
    if (url) router.get(url, {}, { preserveState: true, preserveScroll: false, only })
  }

  if (meta.total === 0) return null

  return (
    <div className="flex flex-wrap items-center justify-between gap-3 border-t px-5 py-3 text-sm">
      <p className="text-muted-foreground tabular-nums">
        {formatNumber(meta.from)}–{formatNumber(meta.to)} of {formatNumber(meta.total)}
      </p>
      <div className="flex items-center gap-2">
        <span className="text-muted-foreground tabular-nums">
          Page {formatNumber(meta.current_page)} of {formatNumber(meta.last_page)}
        </span>
        <Button
          variant="outline"
          size="icon-sm"
          disabled={!links.prev}
          onClick={() => go(links.prev)}
          aria-label="Previous page"
        >
          <ChevronLeftIcon />
        </Button>
        <Button
          variant="outline"
          size="icon-sm"
          disabled={!links.next}
          onClick={() => go(links.next)}
          aria-label="Next page"
        >
          <ChevronRightIcon />
        </Button>
      </div>
    </div>
  )
}
