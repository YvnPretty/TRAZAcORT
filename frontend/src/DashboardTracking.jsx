import { useEffect, useState } from 'react'
import { api } from './api'
import { day, money } from './tracking'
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
  const active = rows?.filter(row => row.status === 'active').length ?? 0
  const overdue = rows?.filter(row => row.overdue).length ?? 0
  const invoiced = rows?.reduce((sum, row) => sum + row.invoiced, 0) ?? 0
  const collected = rows?.reduce((sum, row) => sum + row.collected, 0) ?? 0
  const pending = rows?.reduce((sum, row) => sum + row.balance, 0) ?? 0
  const stages = rows?.reduce((sum, row) => sum + row.stages, 0) ?? 0
  const completed = rows?.reduce((sum, row) => sum + row.completed, 0) ?? 0
  const progress = stages ? Math.round(completed / stages * 100) : 0
  const upcoming = rows?.filter(row => row.next_delivery)
    .sort((a, b) => a.next_delivery.due_on.localeCompare(b.next_delivery.due_on)) ?? []
  return <section className="card tracking-card">
    <p className="overline">PANEL DE OPERACIÓN</p><h2>Resumen operativo</h2>
    {error ? <p role="alert">{error}</p> : rows === null ? <p role="status">Cargando seguimiento…</p>
      : !rows.length ? <p>Aún no hay proyectos para mostrar.</p>
      : <>
        <div className="dashboard-kpis">
          <div><span>Activos</span><strong>{active}</strong><small>{rows.length} proyectos totales</small></div>
          <div className={overdue ? 'kpi-warning' : ''}><span>Vencidos</span><strong>{overdue}</strong><small>Requieren atención</small></div>
          <div><span>Facturado</span><strong>{money(invoiced)}</strong><small>{money(collected)} cobrado</small></div>
          <div><span>Saldo pendiente</span><strong>{money(pending)}</strong><small>{progress}% de avance</small></div>
        </div>
        <div className="dashboard-progress">
          <div><span>Avance general de la cartera</span><b>{completed} de {stages} entregas</b></div>
          <progress max={stages || 1} value={completed} aria-label="Avance general de la cartera" />
        </div>
        {upcoming.length > 0 && <div className="dashboard-deliveries">
          <h3>Próximas entregas</h3>
          <div>{upcoming.slice(0, 5).map(row => <button className="delivery-item" key={row.id} onClick={() => openProject(row.id)}>
            <span><strong>{row.next_delivery.title}</strong><small>{row.name}</small></span>
            <time>{day(row.next_delivery.due_on)}</time>
          </button>)}</div>
        </div>}
        <div className="table-wrap"><table><thead><tr>
          <th>Proyecto</th><th>Estado</th><th>Etapas</th><th>Costo</th><th>Utilidad proyectada</th><th>Facturado</th><th>Cobrado</th><th>Pendiente</th>
        </tr></thead><tbody>{rows.map(row => <tr key={row.id}>
          <td><button className="button" onClick={() => openProject(row.id)}>{row.name}</button></td>
          <td><span className={row.overdue ? 'badge badge-cancelled' : 'badge'}>{row.overdue ? 'Vencido' : row.status}</span></td>
          <td>{row.completed} de {row.stages}</td> <td>{money(row.cost)}{row.over_budget && <div className="loss">Sobrepresupuesto</div>}</td>
          <td className={row.profit < 0 ? 'loss' : ''}>{row.profit == null ? '—' : money(row.profit)}</td><td>{money(row.invoiced)}</td>
          <td>{money(row.collected)}</td><td>{money(row.balance)}</td>
        </tr>)}</tbody></table></div>
      </>}
  </section>
}
