import { act, render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, expect, it, vi } from 'vitest'
import { setRoutes } from '@/lib/routes'
import type { Filters } from '@/lib/types'
import type { Selection } from '@/lib/use-selection'
import { config } from '@/test/page'

const submit = vi.fn()
vi.mock('@/lib/use-action', () => ({ useAction: () => ({ submit, processing: false, form: {} }) }))

const { BulkActionBar } = await import('./BulkActionBar')

const filters: Filters = {
  status: [],
  queue: ['high'],
  connection: null,
  job_class: null,
  search: null,
  tag: null,
  exception: null,
  date_field: 'queued_at',
  from: null,
  to: null,
  runtime_gt: null,
  sort: 'runtime',
  direction: 'asc',
  per_page: 50,
}

function selection(overrides: Partial<Selection> = {}): Selection {
  return {
    selected: new Set(['a', 'b']),
    allMatching: false,
    count: 2,
    isSelected: () => true,
    toggle: vi.fn(),
    pageState: 'indeterminate',
    togglePage: vi.fn(),
    selectAllMatching: vi.fn(),
    clear: vi.fn(),
    ...overrides,
  }
}

beforeEach(() => {
  setRoutes(config.routes)
  submit.mockReset()
})

it('renders nothing without a selection', () => {
  const { container } = render(
    <BulkActionBar selection={selection({ count: 0 })} filters={filters} total={5} pageCount={5} />,
  )

  expect(container).toBeEmptyDOMElement()
})

it('retries the selected jobs after confirming', async () => {
  const user = userEvent.setup()
  render(<BulkActionBar selection={selection()} filters={filters} total={80} pageCount={25} />)

  expect(screen.getByText('2 jobs selected')).toBeInTheDocument()
  // Only a fully ticked page offers "select all matching".
  expect(screen.queryByText(/Select all 80/)).not.toBeInTheDocument()

  await user.click(screen.getByRole('button', { name: /Retry failed/ }))
  await user.click(screen.getByRole('button', { name: 'Retry' }))

  expect(submit).toHaveBeenCalledWith(
    'post',
    '/queue-pilot/jobs/bulk',
    expect.objectContaining({
      data: { action: 'retry', uuids: ['a', 'b'], all: false, filters: {} },
    }),
  )
})

it('sends the filters, not the ids, for "all matching"', async () => {
  const user = userEvent.setup()
  render(
    <BulkActionBar
      selection={selection({ allMatching: true, count: 80, pageState: true })}
      filters={filters}
      total={80}
      pageCount={25}
      variant="failed"
    />,
  )

  expect(screen.getByText('All 80 jobs matching these filters')).toBeInTheDocument()

  await user.click(screen.getByRole('button', { name: /Delete/ }))
  await user.click(screen.getByRole('button', { name: 'Delete' }))

  const options = submit.mock.calls[0]?.[2] as { data: Record<string, unknown>; onSuccess: () => void }
  // Sorting and page size don't narrow the selection; the failed page pins the status.
  expect(options.data).toEqual({
    action: 'delete',
    uuids: [],
    all: true,
    filters: { queue: ['high'], status: ['failed'] },
  })
})

it('offers to select every matching job once the page is ticked', async () => {
  const selectAllMatching = vi.fn()
  render(
    <BulkActionBar
      selection={selection({ count: 25, pageState: true, selectAllMatching })}
      filters={filters}
      total={80}
      pageCount={25}
    />,
  )

  await act(async () => screen.getByRole('button', { name: 'Select all 80 matching jobs' }).click())
  expect(selectAllMatching).toHaveBeenCalled()
})
