export function recentAuditDates(days, now = new Date()) {
  const end = now.toISOString().slice(0, 10)
  const start = new Date(end + 'T00:00:00Z')
  start.setUTCDate(start.getUTCDate() - (days - 1))
  return { from: start.toISOString().slice(0, 10), to: end }
}
