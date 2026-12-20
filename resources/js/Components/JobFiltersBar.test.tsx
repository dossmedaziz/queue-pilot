import { act, fireEvent, render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { setRoutes } from '@/lib/routes'
import type { Filters, ListOptions } from '@/lib/types'
import { config } from '@/test/page'
import { TooltipProvider } from './ui/tooltip'

vi.mock('@inertiajs/react', async (original) => (await import('@/test/page')).inertia(await original()))

const { JobFiltersBar } = await import('./JobFiltersBar')

const filters: Filters = {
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
  sort: null,
  direction: 'desc',
  per_page: 25,
}

const options: ListOptions = {
  statuses: ['queued', 'delayed', 'processing', 'completed', 'failed', 'released'],
  queues: ['default', 'high'],
  connections: ['database'],
  per_page: [25, 50, 100],
  default_per_page: 25,
  sortable: ['queued_at', 'runtime', 'attempts', 'status', 'finished_at'],
}

function renderBar(overrides: Partial<Filters> = {}, props: { hideStatus?: boolean } = {}) {
  const onChange = vi.fn()
  render(
    <TooltipProvider>
      <JobFiltersBar
        filters={{ ...filters, ...overrides }}
        options={options}
        onChange={onChange}
        {...props}
      />
    </TooltipProvider>,
  )
  return onChange
}

beforeEach(() => setRoutes(config.routes))
afterEach(() => vi.useRealTimers())

it('debounces search input', () => {
  vi.useFakeTimers()
  const onChange = renderBar()

  fireEvent.change(screen.getByRole('searchbox', { name: 'Search jobs' }), { target: { value: ' invoice ' } })
  expect(onChange).not.toHaveBeenCalled()

  act(() => vi.advanceTimersByTime(400))
  expect(onChange).toHaveBeenCalledExactlyOnceWith({ search: 'invoice' })
})

it('shows active filters as removable chips', async () => {
  const onChange = renderBar({ job_class: 'App\\Jobs\\Charge', tag: 'order:1', runtime_gt: 1500 })

  expect(screen.getByText('Charge', { selector: 'b' })).toBeInTheDocument()
  expect(screen.getByText(/Runtime > 1.50 s/)).toBeInTheDocument()

  await userEvent.click(screen.getAllByRole('button', { name: 'Remove filter' })[1]!)
  expect(onChange).toHaveBeenLastCalledWith({ tag: null })
})

it('clears every narrowing filter but keeps the locked status', async () => {
  const onChange = renderBar({ status: ['failed'], queue: ['high'], tag: 't' }, { hideStatus: true })

  expect(screen.queryByRole('button', { name: /^Status/ })).not.toBeInTheDocument()

  await userEvent.click(screen.getByRole('button', { name: 'Clear filters' }))
  expect(onChange).toHaveBeenLastCalledWith(
    expect.objectContaining({ status: ['failed'], queue: [], tag: null }),
  )
})

it('hides the connection filter when there is only one connection', () => {
  renderBar()
  expect(screen.queryByRole('button', { name: /Connection/ })).not.toBeInTheDocument()
})
