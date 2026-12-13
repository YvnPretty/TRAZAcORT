import { api } from './api'

export const kinds = { cost: 'Costo interno', invoice: 'Factura emitida', advance: 'Anticipo recibido', payment: 'Pago recibido', surcharge: 'Recargo al costo' }
export const stageNames = { planning: 'Pendiente', active: 'En curso', paused: 'En pausa', completed: 'Entregado', cancelled: 'Cancelado' }
const currencies = {}
export function money(cents, currency = 'MXN') {
  currencies[currency] ??= new Intl.NumberFormat('es-MX', { style: 'currency', currency, currencyDisplay: 'code' })
  if (typeof cents !== 'bigint') return currencies[currency].format(Number(cents) / 100)
  const decimal = String(cents % 100n).padStart(2, '0')
  return currencies[currency].formatToParts(cents / 100n)
    .map(part => part.type === 'fraction' ? decimal : part.value).join('')
}
export const today = () => new Intl.DateTimeFormat('sv-SE').format(new Date())
export const day = value => value ? new Intl.DateTimeFormat('es-MX', {
  dateStyle: 'medium', timeZone: 'UTC',
}).format(new Date(value)) : 'Por definir'
export const auditQuery = filters => new URLSearchParams(Object.entries(filters ?? {})
  .filter(([, value]) => value)).toString()
export const getAudit = (id, query = '') => api('/audit/projects/' + id + '?include_options=1' + (query ? '&' + query : ''))
export function downloadAudit(report) {
  const payload = { ...report }
  delete payload.filter_options
  const link = document.createElement('a')
  link.href = URL.createObjectURL(new Blob([JSON.stringify(payload, null, 2)], { type: 'application/json' }))
  link.download = 'TrazaCost-auditoria-' + report.project.id + '.json'
  link.click()
  setTimeout(() => URL.revokeObjectURL(link.href), 1000)
}
