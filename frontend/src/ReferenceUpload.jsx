import { useEffect, useState } from 'react'
import { api } from './api'
import { References } from './References'

export function ReferenceUpload({ projects, initial, back, create }) {
  const [selected, select] = useState(initial)
  const [requests, setRequests] = useState(null)
  const [error, setError] = useState('')
  useEffect(() => {
    let active = true
    api('/requests').then(data => {
      if (active) setRequests(data.requests.filter(r => !r.project_id))
    }).catch(e => {
      if (active) setError(e.message)
    })
    return () => { active = false }
  }, [])

  const targets = [
    ...projects.map(p => ({ path: '/projects/' + p.id, name: 'Proyecto · ' + p.name })),
    ...(requests || []).map(r => ({ path: '/requests/' + r.id, name: 'Solicitud #' + r.id + ' · ' + r.title })),
  ]
  const target = selected || (requests && targets.length === 1 ? targets[0].path : '')
  return <section className="portal-upload">
    <button className="button" onClick={back}>← Mis proyectos</button>
    <div className="card">
      <p className="overline">PORTAL DEL CLIENTE</p>
      <h1>Subir archivos o vincular GitHub</h1>
      {error && <p className="alert" role="alert">No se pudieron cargar las solicitudes. {error}</p>}
      {!requests && !error && !initial && <p role="status">Buscando tus proyectos y solicitudes…</p>}
      {targets.length > 0 && <label>Proyecto o solicitud
        <select value={target} onChange={e => select(e.target.value)}>
          <option disabled value="">Elige dónde guardar tus referencias</option>
          {targets.map(t => <option key={t.path} value={t.path}>{t.name}</option>)}
        </select>
      </label>}
      {target && <References key={target} path={target + '/references'} client expanded project={target.startsWith('/projects/')} />}
      {requests && !targets.length && <p>Primero crea una solicitud. En el mismo formulario puedes adjuntar tus archivos y el enlace del repositorio.</p>}
      <button className={'button' + (!targets.length ? ' primary' : '')} onClick={create}>Solicitar un proyecto con archivos</button>
    </div>
  </section>
}
