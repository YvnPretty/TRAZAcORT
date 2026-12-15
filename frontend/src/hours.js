export const reviewLabels = { pending: 'Por revisar', approved: 'Aprobadas', returned: 'Por corregir', missing: 'Sin captura' }

export function hoursState(stage) {
  return stage.actual_hours == null ? 'missing' : stage.hours_decision ?? 'pending'
}

export function hoursSummary(stages) {
  const totals = { recorded: 0, approved: 0, pending: 0, returned: 0, missing: 0 }
  for (const stage of stages) {
    if (stage.status === 'cancelled') continue
    const state = hoursState(stage)
    totals.recorded += stage.actual_hours ?? 0
    totals[state] += state === 'missing' ? 1 : stage.actual_hours
  }
  return totals
}
