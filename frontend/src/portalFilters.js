const normalize = value => String(value ?? "").normalize("NFD").replace(/\p{Diacritic}/gu, "").toLowerCase().trim()

const DAY = 86400000
const timeZone = 'America/Mexico_City'
const dayFormat = new Intl.DateTimeFormat('en-CA', {
  timeZone, year: 'numeric', month: '2-digit', day: '2-digit',
})

export function localProjectDay(now = new Date()) {
  const values = Object.fromEntries(dayFormat.formatToParts(now).map(({ type, value }) => [type, value]))
  return [values.year, values.month, values.day].join('-')
}

export function filterPortalProjects(projects, status, due, today = localProjectDay(), search = "", order = "default") {
  const base = Date.parse(today + 'T00:00:00Z')
  return projects.filter(project => {
    if (search && !normalize(project.name).includes(normalize(search))) return false
    if (status !== 'all' && project.status !== status) return false
    if (due === 'all') return true
    const date = String(project.delivery_date || '').slice(0, 10)
    if (due === 'undated') return !date
    if (!date || ['completed', 'cancelled'].includes(project.status)) return false
    const days = (Date.parse(date + 'T00:00:00Z') - base) / DAY
    if (due === 'overdue') return days < 0
    const limit = due === 'next7' ? 7 : due === 'next30' ? 30 : -1
    return days >= 0 && days <= limit
  }).sort((a, b) => {
    if (order === 'name') return String(a.name).localeCompare(String(b.name), 'es-MX')
    if (order !== 'delivery' && !['next7', 'next30', 'overdue'].includes(due)) return 0
    return String(a.delivery_date || '9999').localeCompare(String(b.delivery_date || '9999'))
  })
}

export function deliveryHint(project, today = localProjectDay()) {
  if (!project.delivery_date || ['completed', 'cancelled'].includes(project.status)) return null
  const date = String(project.delivery_date).slice(0, 10)
  const distance = (Date.parse(date + 'T00:00:00Z') - Date.parse(today + 'T00:00:00Z')) / DAY
  if (!Number.isFinite(distance)) return null
  if (distance === 0) return { text: 'Entrega hoy', tone: 'soon' }
  if (distance < 0) {
    const days = -distance
    return { text: days === 1 ? '1 día de atraso' : days + ' días de atraso', tone: 'late' }
  }
  if (distance <= 7) return { text: distance === 1 ? 'Entrega mañana' : 'Entrega en ' + distance + ' días', tone: 'soon' }
  return null
}
