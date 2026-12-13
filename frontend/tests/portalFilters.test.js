import assert from 'node:assert/strict'
import test from 'node:test'
import { filterPortalProjects, localProjectDay } from '../src/portalFilters.js'

const today = '2026-12-16'
const rows = [
  { id: 1, status: 'active', delivery_date: '2026-12-23T00:00:00.000000Z' },
  { id: 2, status: 'active', delivery_date: '2026-12-15' },
  { id: 3, status: 'completed', delivery_date: '2026-12-15' },
  { id: 4, status: 'planning', delivery_date: null },
  { id: 5, status: 'active', delivery_date: '2026-12-16' },
  { id: 6, status: 'paused', delivery_date: '2027-01-15' },
  { id: 7, status: 'cancelled', delivery_date: '2026-12-17' },
]
const ids = (status, due) => filterPortalProjects(rows, status, due, today).map(item => item.id)

test('shows only loaded projects, combines status with delivery, and preserves original order by default', () => {
  assert.deepEqual(ids('all', 'all'), [1, 2, 3, 4, 5, 6, 7])
  assert.deepEqual(ids('active', 'next7'), [5, 1])
  assert.deepEqual(ids('all', 'next30'), [5, 1, 6])
  assert.deepEqual(ids('planning', 'undated'), [4])
  assert.deepEqual(ids('all', 'overdue'), [2])
  assert.deepEqual(ids('completed', 'overdue'), [])
})

test('dates near UTC midnight use Mexico City local day', () => {
  assert.equal(localProjectDay(new Date('2026-12-17T03:00:00Z')), '2026-12-16')
  assert.equal(localProjectDay(new Date('2026-12-17T09:00:00Z')), '2026-12-17')
})
