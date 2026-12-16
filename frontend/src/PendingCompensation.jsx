import { useEffect, useState } from 'react'
import { api } from './api'
import { money } from './tracking'

export function PendingCompensation() {
  const [rows, setRows] = useState([])
  const [error, setError] = useState('')
  const [retry, setRetry] = useState(0)
  useEffect(() => {
    let active = true
    api('/portal/pending-compensations').then(r => {
      if (active) { setRows(r.payments); setError('') }
    }).catch(e => { if (active) setError(e.message) })
    return () => { active = false }
  }, [retry])
  if (!rows.length && !error) return null
  return <section className="card tracking-card">
    <h2>Mis pagos previstos</h2>
    <p>Importes privados de proyectos asignados que todavía no inician. No equivalen a un pago ni a saldo disponible.</p>
    {error ? <><p className="alert" role="alert">No se pudieron cargar los pagos previstos.</p>
      <button className="button" onClick={() => setRetry(n => n + 1)}>Reintentar</button></> :
      <ul>{rows.map(r => <li key={r.id}><strong>{r.title}</strong>: {money(r.amount_cents)}
        {' (' + (r.hours_hundredths / 100) + ' h × ' + money(r.hourly_cents) + '/h)'}</li>)}</ul>}
  </section>
}
