import { useEffect, useState } from 'react'
import { api } from './api'
import { money } from './tracking'
import './Tracking.css'

export function DashboardTracking({ openProject }) {
  const [rows, setRows] = useState(null)
  const [error, setError] = useState('')
  useEffect(() => {
    let active = true
    api('/project-overview').then(data => { if (active) setRows(data) })
      .catch(e => { if (active) setError(e.message) })
    return () => { active = false }
  }, [])
  return <section className="card tracking-card">
    <p className="overline">PANEL DE OPERACIÓN</p><h2>Entregas y cobros por proyecto</h2>
    {error ? <p role="alert">{error}</p> : rows === null ? <p role="status">Cargando seguimiento…</p>
      : !rows.length ? <p>Aún no hay proyectos para mostrar.</p>
      : <div className="table-wrap"><table><thead><tr>
        <th>Proyecto</th><th>Etapas entregadas</th><th>Costo</th><th>Facturado</th><th>Cobrado</th><th>Pendiente</th><th>Último mensaje</th>
      </tr></thead><tbody>{rows.map(row => <tr key={row.id}>
        <td><button className="button" onClick={() => openProject(row.id)}>{row.name}</button></td>
        <td>{row.completed} de {row.stages}</td><td>{money(row.cost)}</td><td>{money(row.invoiced)}</td>
        <td>{money(row.collected)}</td><td>{money(row.balance)}</td>
        <td>{row.latest?.author || 'Sin mensajes'}</td>
      </tr>)}</tbody></table></div>}
  </section>
}
