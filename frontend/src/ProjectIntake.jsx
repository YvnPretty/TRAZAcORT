import { useCallback, useEffect, useState } from 'react'
import { api } from './api'
import { mxn } from './intakeMoney'
import { NewIntake, QuoteDecision, QuoteForm } from './IntakeForms'
import './ProjectIntake.css'

const status = { pending: 'En revisión', quoted: 'Cotización enviada', revision: 'Ajustes solicitados', accepted: 'Aceptada' }

export function ProjectIntake({ admin = false, onChange, onProject }) {
  const root = admin ? '/admin/project-requests' : '/project-requests'
  const [page, setPage] = useState(1)
  const [data, setData] = useState(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [formKey, setFormKey] = useState(0)
  const load = useCallback(async () => setData(await api(root + '?page=' + page)), [root, page])
  useEffect(() => {
    let current = true
    api(root + '?page=' + page).then(result => { if (current) setData(result) })
      .catch(e => { if (current) setError(e.message) })
    return () => { current = false }
  }, [root, page])

  async function submit(path, payload, success) {
    setBusy(true); setError(''); setNotice('')
    try {
      await api(root + path, { method: 'POST', data: payload })
      setNotice(success)
      setFormKey(n => n + 1)
      if (!path && page !== 1) setPage(1)
      else await load()
      await onChange?.()
    } catch (e) {
      setError(e.message)
      if (e.status === 409) await load().catch(() => {})
    } finally { setBusy(false) }
  }

  return <section className="intake tracking" aria-label="Solicitudes y cotizaciones">
    <div className="card tracking-card">
      <p className="overline">ANTES DE INICIAR EL PROYECTO</p>
      <h1>{admin ? 'Solicitudes de clientes' : 'Solicitudes y cotizaciones'}</h1>
      <ol className="intake-steps"><li>El cliente envía su idea</li><li>Administración revisa y cotiza</li>
        <li>El cliente acepta o pide ajustes</li><li>El gestor asignado arma el equipo</li></ol>
    </div>
    {error && <p role="alert" className="alert">{error}</p>}
    {notice && <p role="status">{notice}</p>}
    {!admin && <div className="card tracking-card"><h2>Cuéntanos tu proyecto</h2><NewIntake key={formKey} {...{ submit, busy }} /></div>}
    {data?.data.length === 0 && <p>Aún no hay solicitudes.</p>}
    {data?.data.map(row => <article key={row.id} className="card tracking-card intake-record">
      <p className="overline">{status[row.status]}{row.customer_name ? ' · ' + row.customer_name : ''}</p>
      <h2>{row.title}</h2><p>{row.description}</p>
      {row.desired_delivery && <p>Fecha deseada: {row.desired_delivery}</p>}
      {row.budget_cents != null && <p>Presupuesto aproximado del cliente: {mxn(row.budget_cents)} MXN</p>}
      {row.revision_notes && <p>Comentarios de revisión: {row.revision_notes}</p>}
      {row.quote_version > 0 && <div className="intake-quote">
        <h3>Cotización v{row.quote_version} · {mxn(row.quote_cents)} MXN</h3>
        <p>{row.scope}</p><p>Anticipo acordado: {mxn(row.advance_cents)} MXN</p><p>{row.payment_terms}</p>
      </div>}
      {admin && ['pending', 'revision'].includes(row.status) && <QuoteForm key={row.quote_version} {...{ row, submit, busy }} />}
      {!admin && row.status === 'quoted' && <QuoteDecision key={row.quote_version} {...{ row, submit, busy }} />}
      {admin && row.project_id && <button className="button primary" onClick={() => onProject(row.project_id)}>Abrir proyecto y asignar gestor</button>}
    </article>)}
    {data?.last_page > 1 && <nav className="tracking-actions" aria-label="Páginas de solicitudes">
      <button className="button" disabled={page <= 1 || busy} onClick={() => setPage(n => n - 1)}>Anterior</button>
      <span>Página {page} de {data.last_page}</span>
      <button className="button" disabled={page >= data.last_page || busy} onClick={() => setPage(n => n + 1)}>Siguiente</button>
    </nav>}
  </section>
}
