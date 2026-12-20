import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { expect, it } from 'vitest'
import { JsonViewer } from './JsonViewer'

const data = {
  uuid: 'abc',
  data: {
    command: {
      __class: 'App\\Jobs\\Charge',
      invoiceId: 7,
      secret: '********',
      options: { retry: true, notes: null },
    },
  },
}

it('renders scalars, class names and masked values', () => {
  render(<JsonViewer data={data} defaultOpenDepth={3} />)

  expect(screen.getByText('"abc"')).toBeInTheDocument()
  expect(screen.getByText('App\\Jobs\\Charge')).toBeInTheDocument()
  expect(screen.getByText('7')).toBeInTheDocument()
  expect(screen.getByTitle('Masked (sensitive key)')).toHaveTextContent('********')
  // __class is shown as the summary, not repeated as a member.
  expect(screen.queryByText('__class')).not.toBeInTheDocument()
})

it('collapses deeper levels until expanded', async () => {
  render(<JsonViewer data={data} defaultOpenDepth={3} />)

  expect(screen.queryByText('true')).not.toBeInTheDocument()
  await userEvent.click(screen.getByRole('button', { name: /options/ }))
  expect(screen.getByText('true')).toBeInTheDocument()
  expect(screen.getByText('null')).toBeInTheDocument()
})
