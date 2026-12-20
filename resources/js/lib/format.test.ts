import { describe, expect, it } from 'vitest'
import { classBasename, formatBytes, formatDate, formatDuration, formatPercent, relativeTime } from './format'

describe('formatDuration', () => {
  it.each([
    [null, '—'],
    [0, '0 ms'],
    [999.4, '999 ms'],
    [1234, '1.23 s'],
    [12_345, '12.3 s'],
    [65_000, '1m 05s'],
    [3_725_000, '1h 02m'],
  ])('%s → %s', (input, expected) => {
    expect(formatDuration(input)).toBe(expected)
  })
})

describe('formatBytes', () => {
  it('scales units', () => {
    expect(formatBytes(512)).toBe('512 B')
    expect(formatBytes(1536)).toBe('1.5 KB')
    expect(formatBytes(34 * 1024 * 1024)).toBe('34.0 MB')
    expect(formatBytes(null)).toBe('—')
  })
})

describe('formatDate', () => {
  const iso = '2026-12-15T23:30:05.042Z'

  it('formats PHP date tokens in the given timezone', () => {
    expect(formatDate(iso, 'Y-m-d H:i:s', 'UTC')).toBe('2026-12-15 23:30:05')
    expect(formatDate(iso, 'Y-m-d H:i:s', 'Europe/Paris')).toBe('2026-12-16 00:30:05')
    expect(formatDate(iso, 'D, M j g:i A', 'America/New_York')).toBe('Tue, Dec 15 6:30 PM')
    expect(formatDate(iso, 'H:i:s.v', 'UTC')).toBe('23:30:05.042')
  })

  it('supports backslash escapes, as PHP does', () => {
    expect(formatDate(iso, 'Y-m-d\\TH:i', 'UTC')).toBe('2026-12-15T23:30')
  })

  it('falls back to UTC for an unknown timezone and handles empty values', () => {
    expect(formatDate(iso, 'H:i', 'Not/AZone')).toBe('23:30')
    expect(formatDate(null)).toBe('—')
    expect(formatDate('garbage')).toBe('—')
  })
})

describe('relativeTime', () => {
  const now = new Date('2026-12-16T12:00:00Z')

  it('describes past and future times', () => {
    expect(relativeTime('2026-12-16T11:59:58Z', now)).toBe('just now')
    expect(relativeTime('2026-12-16T11:57:00Z', now)).toBe('3 minutes ago')
    expect(relativeTime('2026-12-16T14:00:00Z', now)).toBe('in 2 hours')
    expect(relativeTime(null, now)).toBe('—')
  })
})

it('formats percentages and class names', () => {
  expect(formatPercent(33.3333)).toBe('33.3%')
  expect(formatPercent(1.2345)).toBe('1.23%')
  expect(formatPercent(null)).toBe('—')
  expect(classBasename('App\\Jobs\\SendInvoice')).toBe('SendInvoice')
})
