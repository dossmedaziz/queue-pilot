import type { FormDataType } from '@inertiajs/core'
import { useForm } from '@inertiajs/react'
import { useCallback } from 'react'
import { toast } from 'sonner'

type Method = 'post' | 'delete'

interface SubmitOptions<T> {
  /** Data to send instead of the form's own (e.g. the current selection). */
  data?: T
  onSuccess?: () => void
}

/**
 * A mutating request made with useForm: keeps the scroll position, exposes
 * `processing`, and shows validation errors as a toast (success and refusal
 * messages arrive as flash messages from the server).
 */
export function useAction<T extends FormDataType<T>>(initial: T) {
  const form = useForm<T>(initial)

  const submit = useCallback(
    (method: Method, url: string, options: SubmitOptions<T> = {}) => {
      form.transform((data) => options.data ?? data)
      form[method](url, {
        preserveScroll: true,
        onSuccess: () => options.onSuccess?.(),
        onError: (errors) => {
          const first = Object.values(errors)[0]
          toast.error(typeof first === 'string' ? first : 'The request was not valid.')
        },
      })
    },
    [form],
  )

  return { form, submit, processing: form.processing }
}
