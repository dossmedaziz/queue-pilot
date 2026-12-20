import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'
import { parseTrace, StackTrace, throwLocation } from './StackTrace'

const trace = `RuntimeException: Boom in /app/app/Jobs/Charge.php:30
Stack trace:
#0 /app/vendor/laravel/framework/src/Illuminate/Container/BoundMethod.php(36): App\\Jobs\\Charge->handle()
#1 /app/app/Services/Billing.php(12): App\\Jobs\\Charge->run()
#2 [internal function]: Closure->__invoke()
#3 {main}`

describe('parseTrace', () => {
  it('splits header and frames and flags vendor frames', () => {
    const { header, frames } = parseTrace(trace)

    expect(header).toEqual(['RuntimeException: Boom in /app/app/Jobs/Charge.php:30'])
    expect(frames.map((frame) => [frame.index, frame.vendor])).toEqual([
      ['0', true],
      ['1', false],
      ['2', true],
      ['3', true],
    ])
  })
})

describe('throwLocation', () => {
  it('reduces a header that repeats the exception to its location', () => {
    expect(throwLocation(['RuntimeException: Boom in /a.php:3'], 'RuntimeException', 'Boom')).toBe('/a.php:3')
  })

  it('keeps headers it cannot match', () => {
    expect(throwLocation(['Something else'], 'RuntimeException', 'Boom')).toBe('Something else')
    expect(throwLocation([], null, null)).toBeNull()
  })
})

describe('<StackTrace>', () => {
  it('hides vendor frames until asked', async () => {
    render(<StackTrace trace={trace} exceptionClass="RuntimeException" message="Boom" />)

    expect(screen.getByText('/app/app/Jobs/Charge.php:30')).toBeInTheDocument()
    expect(screen.getAllByRole('listitem')).toHaveLength(1)

    await userEvent.click(screen.getByRole('button', { name: 'Show vendor frames' }))
    expect(screen.getAllByRole('listitem')).toHaveLength(4)
  })

  it('shows vendor frames when there are no application frames', () => {
    render(<StackTrace trace={'E: x\n#0 /app/vendor/a.php(1): f()\n#1 {main}'} />)

    expect(screen.getAllByRole('listitem')).toHaveLength(2)
    expect(screen.queryByRole('button')).not.toBeInTheDocument()
  })
})
