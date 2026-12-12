import { useEffect, useState } from 'react'
import { api } from './api'
import { Brand } from './Brand'
import { getAudit } from './tracking'
import { AuditDownloads } from './AuditDownloads'
import './Tracking.css'

const actions = { 'project.created': 'Proyecto creado', 'project.updated': 'Proyecto editado',
  'milestone.created': 'Etapa creada', 'milestone.updated': 'Etapa editada', 'movement.created': 'Movimiento registrado', 'movement.voided': 'Movimiento anulado', 'message.created': 'Mensaje publicado', 'repository.linked': 'Acceso a código actualizado', 'team.assigned': 'Colaborador asignado', 'team.removed': 'Acceso de colaborador retirado', 'repository.proposed': 'Repositorio propuesto', 'budget.version_saved': 'Versión de presupuesto guardada' }

export function AuditView({ initial, close, signOut }) {
  const [projects, setProjects] = useState(initial ? [initial] : [])
  const [id, setId] = useState(initial?.id || '')
  const [report, setReport] = useState(null)
  const [error, setError] = useState('')
  useEffect(() => {
    let current = true
    if (!initial) api('/audit/projects').then(data => { if (current) setProjects(data) })
      .catch(e => { if (current) setError(e.message) })
    return () => { current = false }
  }, [initial])
  useEffect(() => {
    let current = true
    if (id) getAudit(id).then(data => { if (current) setReport(data) })
      .catch(e => { if (current) setError(e.message) })
    return () => { current = false }
  }, [id])
  const selected = report && String(report.project.id) === String(id) ? report : null
  return <><header className="topline portal-top"><Brand />
    <button className="button" onClick={close || signOut}>{close ? 'Volver a la ficha' : 'Cerrar sesión'}</button>
  </header><main className="content tracking">
    <section className="card tracking-card"><p className="overline">TRAZABILIDAD · SOLO CONSULTA</p><h1>Auditoría de proyectos</h1>
      {initial ? <p>{initial.name}</p> : <label>Proyecto <select value={id} onChange={e => { setError(''); setId(e.target.value) }}>
        <option value="">Selecciona un proyecto</option>
        {projects.map(p => <option key={p.id} value={p.id}>{p.name}</option>)}
      </select></label>}
      {selected && <AuditDownloads key={selected.project.id} report={selected} />}
    </section>
    {error && <p className="alert" role="alert">{error}</p>}
    {id && !selected && !error && <p role="status">Cargando historial…</p>}
    {selected && <section className="card tracking-card"><h2>Historial de cambios</h2>
      {!selected.events.length && <p>No hay eventos registrados desde que se habilitó la auditoría.</p>}
      {selected.events.map(e => <details key={e.id} className="tracking-event">
        <summary>{actions[e.action] || e.action} · {e.actor} · {e.created_at}</summary>
        {e.before && <><strong>Antes</strong><pre>{JSON.stringify(e.before, null, 2)}</pre></>}
        <strong>Después</strong><pre>{JSON.stringify(e.after, null, 2)}</pre>
      </details>)}</section>}
  </main></>
}
