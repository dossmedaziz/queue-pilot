import { act, renderHook } from '@testing-library/react'
import { expect, it } from 'vitest'
import { useSelection } from './use-selection'

const page = ['a', 'b', 'c']

function setup(total = 10, key = 'k1') {
  return renderHook(({ uuids, total, key }) => useSelection(uuids, total, key), {
    initialProps: { uuids: page, total, key },
  })
}

it('toggles single rows and reflects them in the page checkbox', () => {
  const { result } = setup()

  expect(result.current.pageState).toBe(false)
  act(() => result.current.toggle('a'))
  expect(result.current.count).toBe(1)
  expect(result.current.isSelected('a')).toBe(true)
  expect(result.current.pageState).toBe('indeterminate')

  act(() => result.current.toggle('a'))
  expect(result.current.count).toBe(0)
})

it('selects and clears the whole page', () => {
  const { result } = setup()

  act(() => result.current.togglePage())
  expect(result.current.count).toBe(3)
  expect(result.current.pageState).toBe(true)

  act(() => result.current.togglePage())
  expect(result.current.count).toBe(0)
})

it('can select every matching job, and unticking a row falls back to the page', () => {
  const { result } = setup(42)

  act(() => result.current.selectAllMatching())
  expect(result.current.allMatching).toBe(true)
  expect(result.current.count).toBe(42)
  expect(result.current.isSelected('zzz')).toBe(true)

  act(() => result.current.toggle('b'))
  expect(result.current.allMatching).toBe(false)
  expect([...result.current.selected]).toEqual(['a', 'c'])
})

it('resets when the filters or page change', () => {
  const { result, rerender } = setup()

  act(() => result.current.togglePage())
  rerender({ uuids: ['d', 'e'], total: 10, key: 'k2' })

  expect(result.current.count).toBe(0)
  expect(result.current.pageState).toBe(false)
})
