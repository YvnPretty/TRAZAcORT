import { useState } from 'react'

const PAGE_SIZE = 20

export function AuditEventList({ events, labels }) {
  const [page, setPage] = useState(1)
  const total = Math.ceil(events.length / PAGE_SIZE)
  const start = (page - 1) * PAGE_SIZE
  return <>
    {events.slice(start, start + PAGE_SIZE).map(e => <details key={e.id} className="tracking-event">
      <summary>{labels[e.action] || e.action} · {e.actor} · {e.created_at} UTC</summary>
      {e.before && <><strong>Antes</strong><pre>{JSON.stringify(e.before, null, 2)}</pre></>}
      <strong>Después</strong><pre>{JSON.stringify(e.after, null, 2)}</pre>
    </details>)}
    {total > 1 && <nav className="tracking-actions" aria-label="Páginas de auditoría">
      <button type="button" className="button" disabled={page === 1} onClick={() => setPage(page - 1)}>Anterior</button>
      <span role="status">Página {page} de {total}</span>
      <button type="button" className="button" disabled={page === total} onClick={() => setPage(page + 1)}>Siguiente</button>
    </nav>}
  </>
}
