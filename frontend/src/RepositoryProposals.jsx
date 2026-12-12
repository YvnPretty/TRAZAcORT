import { useEffect, useState } from 'react'
import { api } from './api'

export function RepositoryProposals({ endpoint, onLinked }) {
  const [rows, setRows] = useState([])
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  useEffect(() => {
    let mounted = true
    api(endpoint + '/proposals').then(items => { if (mounted) setRows(items) })
      .catch(e => { if (mounted) setError(e.message) })
    return () => { mounted = false }
  }, [endpoint])

  async function accept(id) {
    setBusy(true); setError('')
    try {
      const { link } = await api(endpoint + '/proposals/' + id, { method: 'POST' })
      setRows(current => current.filter(r => r.id !== id))
      await onLinked(link)
    } catch (e) { setError(e.message) }
    finally { setBusy(false) }
  }

  return (rows.length > 0 || error) && <section className="card tracking-card">
    <h3>Repositorios propuestos</h3>
    <p>Aprobar cambia el repositorio de la ficha y deja el código visible solo al equipo.</p>
    {error && <p role="alert" className="alert">{error}</p>}
    <ul className="tracking-stages">{rows.map(r => <li key={r.id}>
      <div><strong>{r.repository}</strong><p>{r.submitted_by} · Rama {r.branch}</p></div>
      <button className="button" disabled={busy} onClick={() => accept(r.id)}>Usar repositorio propuesto</button>
    </li>)}</ul>
  </section>
}
