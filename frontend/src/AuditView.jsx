import { GatewayPayments } from './GatewayPayments'
import { ThemeSwitch } from './ThemeSwitch'
import { useEffect, useState } from 'react'
import { api } from './api'
import { Brand } from './Brand'
import { auditQuery, getAudit, money } from './tracking'
import { AuditDownloads } from './AuditDownloads'
import { AuditEventList } from './AuditEventList'
import { AuditFilters } from './AuditFilters'
import './Tracking.css'

export function AuditView({ initial, close, signOut }) {
  const [projects, setProjects] = useState(initial ? [initial] : [])
  const [id, setId] = useState(initial?.id || '')
  const [filters, setFilters] = useState({})
  const [draft, setDraft] = useState(false)
  const [request, setRequest] = useState(0)
  const [result, setResult] = useState(null)
  const [error, setError] = useState('')
  const query = auditQuery(filters)
  const key = [id, query, request].join('|')
  useEffect(() => {
    let current = true
    if (!initial) api('/audit/projects').then(data => { if (current) setProjects(data) })
      .catch(e => { if (current) setError(e.message) })
    return () => { current = false }
  }, [initial])
  useEffect(() => {
    let current = true
    if (id) getAudit(id, query).then(data => { if (current) setResult({ key, data }) })
      .catch(e => { if (current) setError(e.message) })
    return () => { current = false }
  }, [id, key, query])

  const selected = result?.key === key ? result.data : null
  const options = String(result?.data.project.id) === String(id) ? result.data.filter_options : null
  const loading = Boolean(id && !selected && !error)
  const labels = Object.fromEntries((options?.actions ?? []).map(option => [option.value, option.label]))
  function apply(values) {
    setError('')
    setDraft(false)
    setFilters(values)
    setRequest(previous => previous + 1)
  }
  function switchProject(value) {
    setId(value)
    apply({})
  }

  return <><header className="topline portal-top"><Brand />
    <div className="theme-tools"><ThemeSwitch /><button className="button" onClick={close || signOut}>{close ? 'Volver a la ficha' : 'Cerrar sesión'}</button></div>
  </header><main className="content tracking">
    <section className="card tracking-card"><p className="overline">TRAZABILIDAD · SOLO CONSULTA</p><h1>Auditoría de proyectos</h1>
      {initial ? <p>{initial.name}</p> : <label>Proyecto <select value={id} onChange={e => switchProject(e.target.value)}>
        <option value="">Selecciona un proyecto</option>
        {projects.map(p => <option key={p.id} value={p.id}>{p.name}</option>)}
      </select></label>}
      {id && <AuditFilters key={id} options={options} loading={loading} apply={apply} pending={setDraft} clear={() => apply({})} />}
      {draft && <p role="status">Aplica los filtros nuevos antes de descargar.</p>}
      {selected && !draft && <AuditDownloads key={key} report={selected} query={query} />}
    </section>
    {error && <p className="alert" role="alert">{error}</p>}
    {loading && <p role="status">Cargando historial…</p>}
    {selected && <GatewayPayments key={'stripe-' + id} endpoint={'/projects/' + id + '/gateway-payments'} internal />}
    {selected && <section className="card tracking-card"><h2>Historial de cambios</h2>
      <p role="status" className="tracking-muted">{selected.events.length} {selected.events.length === 1 ? 'evento' : 'eventos'}
        {query ? ' con los filtros aplicados' : ' en total'}.</p>
      {query && <p className="tracking-muted">Saldo actual del proyecto (sin filtrar): <strong>
        {money(selected.current_project_balance_mxn_cents)}
      </strong></p>}
      {!selected.events.length && <p>{query ? 'No hay eventos que coincidan. Cambia o limpia los filtros.' :
        'No hay eventos registrados desde que se habilitó la auditoría.'}</p>}
      <AuditEventList key={key} events={selected.events} labels={labels} /></section>}
  </main></>
}
