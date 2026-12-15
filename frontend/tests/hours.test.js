import assert from 'node:assert/strict'
import test from 'node:test'
import { hoursState, hoursSummary } from '../src/hours.js'

test('suma cada hora una sola vez sin contar etapas canceladas ni confundir cero con falta de captura', () => {
  const stages = [
    { actual_hours: 8, hours_decision: 'approved' }, { actual_hours: 12, hours_decision: 'returned' },
    { actual_hours: 6 }, { actual_hours: 0 }, { actual_hours: null },
    { status: 'cancelled', actual_hours: 33, hours_decision: 'approved' },
  ]
  assert.equal(hoursState(stages[3]), 'pending')
  assert.equal(hoursState(stages[4]), 'missing')
  assert.deepEqual(hoursSummary(stages), { recorded: 26, approved: 8, returned: 12, pending: 6, missing: 1 })
})
