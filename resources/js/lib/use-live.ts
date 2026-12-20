import { usePoll } from '@inertiajs/react'
import { useCallback, useEffect, useState } from 'react'
import { useQueuePilot } from './use-queue-pilot'

const STORAGE_KEY = 'queue-pilot:live'

function storedLive(): boolean {
  try {
    return window.localStorage.getItem(STORAGE_KEY) !== 'off'
  } catch {
    return true
  }
}

/**
 * Poll the given props every `pollInterval` ms while "live" is on. The
 * choice is remembered across pages; polling pauses in background tabs.
 */
export function useLive(only: string[], enabled = true): { live: boolean; setLive: (live: boolean) => void } {
  const { pollInterval } = useQueuePilot()
  const [live, setLiveState] = useState(storedLive)
  const key = only.join(',')

  const { start, stop } = usePoll(
    pollInterval,
    { only, async: true, showProgress: false },
    { autoStart: false, background: 'pause' },
  )

  useEffect(() => {
    if (live && enabled) start()
    else stop()

    return stop
    // eslint-disable-next-line react-hooks/exhaustive-deps -- restart only when the inputs change
  }, [live, enabled, key])

  const setLive = useCallback((value: boolean) => {
    try {
      window.localStorage.setItem(STORAGE_KEY, value ? 'on' : 'off')
    } catch {
      // ignore
    }
    setLiveState(value)
  }, [])

  return { live, setLive }
}
