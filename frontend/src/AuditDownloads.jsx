import { useState } from 'react'
import { downloadAudit } from './tracking'
import './AuditDownloads.css'

export function AuditDownloads({ report, query = '' }) {
  const [status, setStatus] = useState('')
  const [error, setError] = useState('')
  const id = report.project.id

  async function save(format) {
    setError('')
    if (format === 'json') return downloadAudit(report)
    setStatus(format)
    try {
      const response = await fetch('/api/audit/projects/' + id + '/export/' + format + (query ? '?' + query : ''), {
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
        cache: 'no-store',
      })
      if (!response.ok) {
        const message = response.status === 401 || response.status === 403
          ? 'Tu sesión ya no tiene acceso a este reporte. Vuelve a iniciar sesión.'
          : response.status === 429 ? 'Espera un momento antes de volver a exportar.'
            : 'No se pudo generar el reporte. Intenta de nuevo.'
        throw new Error(message)
      }
      const url = URL.createObjectURL(await response.blob())
      const link = document.createElement('a')
      link.href = url
      link.download = 'TrazaCost-auditoria-' + id + '.' + format
      link.click()
      setTimeout(() => URL.revokeObjectURL(url), 1000)
    } catch (e) {
      setError(e.message === 'Failed to fetch' ? 'No hay conexión con TrazaCost.' : e.message)
    } finally {
      setStatus('')
    }
  }

  return <div className="audit-downloads">
    <div><strong>Exportar auditoría</strong><p>{query ? 'Los archivos respetan los filtros aplicados. El saldo corresponde al proyecto completo.' :
      'PDF para presentar, CSV para analizar y JSON para conservar el detalle técnico.'}</p></div>
    <div className="tracking-actions" aria-label="Formatos de exportación">
      {['pdf', 'csv', 'json'].map(format => <button type="button" key={format}
        className={format === 'pdf' ? 'button primary' : 'button'} disabled={Boolean(status)}
        onClick={() => save(format)}>{status === format ? 'Generando…' : 'Descargar ' + format.toUpperCase()}</button>)}
    </div>
    {status && <p role="status">Preparando reporte {status.toUpperCase()}…</p>}
    {error && <p className="alert" role="alert">{error}</p>}
  </div>
}
