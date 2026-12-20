import { TriangleAlertIcon } from 'lucide-react'
import { useQueuePilot } from '@/lib/use-queue-pilot'
import { CopyButton } from './CopyButton'

const COMMAND = 'php artisan queue-pilot:publish'

/** Like Horizon's: the published assets don't match the installed package version. */
export function AssetsBanner() {
  const { assets } = useQueuePilot()

  if (assets.current) return null

  return (
    <div
      role="alert"
      className="flex flex-wrap items-center gap-x-3 gap-y-1 border-b border-status-delayed/30 bg-status-delayed/10 px-6 py-2 text-sm"
    >
      <TriangleAlertIcon className="size-4 text-status-delayed" />
      <span>QueuePilot&apos;s published assets are out of date. Run</span>
      <code className="flex items-center gap-1 rounded bg-card px-1.5 py-0.5 font-mono text-xs">
        {COMMAND}
        <CopyButton text={COMMAND} className="size-5" />
      </code>
      <span>and add it to your deploy or composer.json post-update scripts.</span>
    </div>
  )
}
