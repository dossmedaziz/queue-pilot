import { useCallback, useMemo, useState } from 'react'

export interface Selection {
  /** UUIDs ticked on the current page. */
  selected: Set<string>
  /** "Every job matching the filters", not just the ticked ones. */
  allMatching: boolean
  count: number
  isSelected: (uuid: string) => boolean
  toggle: (uuid: string) => void
  /** Header checkbox state for the current page. */
  pageState: boolean | 'indeterminate'
  togglePage: () => void
  selectAllMatching: () => void
  clear: () => void
}

/**
 * Row selection for a paginated list. It resets whenever `resetKey` changes
 * (new filters or page), so an action never hits rows the user can't see.
 */
export function useSelection(pageUuids: string[], total: number, resetKey: string): Selection {
  const [state, setState] = useState<{ key: string; selected: Set<string>; allMatching: boolean }>({
    key: resetKey,
    selected: new Set(),
    allMatching: false,
  })

  // Derived reset: no effect needed, no stale frame with the old selection.
  const current =
    state.key === resetKey ? state : { key: resetKey, selected: new Set<string>(), allMatching: false }
  if (current !== state) setState(current)

  const { selected, allMatching } = current

  const update = useCallback(
    (next: Set<string>, all = false) => setState({ key: resetKey, selected: next, allMatching: all }),
    [resetKey],
  )

  const onPage = pageUuids.filter((uuid) => selected.has(uuid)).length

  return useMemo<Selection>(
    () => ({
      selected,
      allMatching,
      count: allMatching ? total : selected.size,
      isSelected: (uuid) => allMatching || selected.has(uuid),
      toggle: (uuid) => {
        const next = new Set(allMatching ? pageUuids : selected)
        if (next.has(uuid)) next.delete(uuid)
        else next.add(uuid)
        update(next)
      },
      pageState:
        allMatching || (onPage > 0 && onPage === pageUuids.length)
          ? true
          : onPage > 0
            ? 'indeterminate'
            : false,
      togglePage: () => update(onPage === pageUuids.length && !allMatching ? new Set() : new Set(pageUuids)),
      selectAllMatching: () => update(new Set(pageUuids), true),
      clear: () => update(new Set()),
    }),
    [selected, allMatching, total, pageUuids, onPage, update],
  )
}
