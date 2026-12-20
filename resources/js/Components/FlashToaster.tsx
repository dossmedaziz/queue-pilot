import { usePage } from '@inertiajs/react'
import { useEffect } from 'react'
import { Toaster, toast } from 'sonner'
import type { Theme } from '@/lib/theme'

/** Shows the server's flash message (QueuePilot::flash()) as a toast. */
export function FlashToaster({ theme }: { theme: Theme }) {
  const flash = usePage().props.flash

  useEffect(() => {
    if (!flash) return

    const show = flash.type === 'error' ? toast.error : flash.type === 'info' ? toast.info : toast.success
    show(flash.message)
  }, [flash])

  return <Toaster theme={theme} position="bottom-right" richColors closeButton />
}
