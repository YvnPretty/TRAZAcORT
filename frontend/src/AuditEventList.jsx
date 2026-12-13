import { useState } from 'react'

const PAGE_SIZE = 20

export function AuditEventList({ events, labels }) {
  const [page, setPage] = useState(1)
  const [copied, setCopied] = useState('')
  async function copyReference(id) {
    try {
      await navigator.clipboard.writeText('Evento #' + id)
      setCopied('Referencia #' + id + ' copiada.')
    } catch {
      setCopied('No se pudo copiar. La referencia es #' + id + '.')
    }
  }
  const total = Math.ceil(events.length / PAGE_SIZE)
  const start = (page - 1) * PAGE_SIZE
  return <>
    <p role="status" aria-live="polite">{copied}</p>
    {events.slice(start, start + PAGE_SIZE).map(e => <details key={e.id} className="tracking-event">
      <summary>{labels[e.action] || e.action} · {e.actor} · {e.created_at} UTC</summary>
      {e.before && <><strong>Antes</strong><pre>{JSON.stringify(e.before, null, 2)}</pre></>}
      <button type="button" className="button" onClick={() => copyReference(e.id)}>Copiar referencia #{e.id}</button>
      <strong>Después</strong><pre>{JSON.stringify(e.after, null, 2)}</pre>
    </details>)}
    {total > 1 && <nav className="tracking-actions" aria-label="Páginas de auditoría">
      <button type="button" className="button" disabled={page === 1} onClick={() => setPage(page - 1)}>Anterior</button>
      <span role="status">Página {page} de {total}</span>
      <button type="button" className="button" disabled={page === total} onClick={() => setPage(page + 1)}>Siguiente</button>
    </nav>}
  </>
}
