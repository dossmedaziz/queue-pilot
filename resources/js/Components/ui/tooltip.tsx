import { Tooltip as Primitive } from 'radix-ui'
import type { ComponentProps, ReactNode } from 'react'
import { cn } from '@/lib/utils'

export const TooltipProvider = Primitive.Provider

export function TooltipContent({
  className,
  sideOffset = 4,
  ...props
}: ComponentProps<typeof Primitive.Content>) {
  return (
    <Primitive.Portal>
      <Primitive.Content
        sideOffset={sideOffset}
        className={cn(
          'z-50 max-w-sm rounded-md bg-foreground px-2.5 py-1.5 text-xs text-balance text-background shadow-md',
          className,
        )}
        {...props}
      />
    </Primitive.Portal>
  )
}

/** Shorthand: <Tooltip content="…"><button/></Tooltip>. */
export function Tooltip({
  content,
  children,
  side,
}: {
  content: ReactNode
  children: ReactNode
  side?: ComponentProps<typeof Primitive.Content>['side']
}) {
  if (content === null || content === undefined || content === '') return <>{children}</>

  return (
    <Primitive.Root>
      <Primitive.Trigger asChild>{children}</Primitive.Trigger>
      <TooltipContent side={side}>{content}</TooltipContent>
    </Primitive.Root>
  )
}
