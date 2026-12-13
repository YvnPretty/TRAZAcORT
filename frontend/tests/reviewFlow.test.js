import assert from 'node:assert/strict'
import test from 'node:test'
import { filterPortalProjects, deliveryHint } from '../src/portalFilters.js'
import { recentAuditDates } from '../src/auditDates.js'

const projects = [
  { id: 1, name: 'José', status: 'active', delivery_date: '2026-12-18' },
  { id: 2, name: 'Árbol', status: 'planning', delivery_date: '2026-12-17' },
  { id: 3, name: 'Zapato', status: 'active', delivery_date: null },
]
test('matches accent-insensitive search without ignoring status', () => {
  assert.deepEqual(filterPortalProjects(projects, 'active', 'all', '2026-12-16', 'jose').map(x => x.id), [1])
  assert.deepEqual(filterPortalProjects(projects, 'planning', 'all', '2026-12-16', 'jose'), [])
})
test('orders dated projects first and never mutates the input', () => {
  assert.deepEqual(filterPortalProjects(projects, 'all', 'all', '2026-12-16', '', 'delivery').map(x => x.id), [2, 1, 3])
  assert.deepEqual(projects.map(x => x.id), [1, 2, 3])
})
test('delivery hints do not mark a completed project as overdue', () => {
  assert.equal(deliveryHint(projects[0], '2026-12-18').text, 'Entrega hoy')
  assert.equal(deliveryHint(projects[0], '2026-12-19').text, '1 día de atraso')
  assert.equal(deliveryHint({ ...projects[0], status: 'completed' }, '2026-12-19'), null)
})
test('audit presets cover exactly seven dates including UTC today', () => {
  assert.deepEqual(recentAuditDates(7, new Date('2027-01-03T01:00:00Z')), { from: '2026-12-28', to: '2027-01-03' })
})
