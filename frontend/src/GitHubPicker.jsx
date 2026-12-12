import { useEffect, useState } from 'react'
import { api } from './api'

const labels = { connected: 'Cuenta conectada. Selecciona un repositorio.', cancelled: 'No se autorizó GitHub.',
  in_use: 'Esa cuenta de GitHub ya está conectada a otro usuario de TrazaCost.', failed: 'No se pudo conectar GitHub. Inténtalo otra vez.' }

export function GitHubPicker({ id, collaborator, onLinked, returned }) {
  const [status, setStatus] = useState(null)
  const [page, setPage] = useState(1)
  const [selected, setSelected] = useState('')
  const [working, setWorking] = useState(false)
  const [notice, setNotice] = useState(labels[returned] || '')
  const [error, setError] = useState('')
  const [attempt, setAttempt] = useState(0)

  useEffect(() => {
    let alive = true
    api('/github/repositories?page=' + page).then(value => { if (alive) setStatus(value) })
      .catch(e => { if (alive) setError(e.message) })
    return () => { alive = false }
  }, [page, attempt])

  async function begin() {
    setWorking(true); setError('')
    try {
      const { url } = await api('/github/connect', { method: 'POST', data: { project_id: id } })
      window.location.assign(url)
    } catch (e) { setError(e.message); setWorking(false) }
  }

  async function disconnect() {
    setWorking(true); setError('')
    try {
      await api('/github/connection', { method: 'DELETE' })
      setSelected(''); setPage(1); setAttempt(n => n + 1)
      setNotice('Cuenta desvinculada de TrazaCost. El repositorio del proyecto no cambió.')
    } catch (e) { setError(e.message) }
    finally { setWorking(false) }
  }

  async function save(e) {
    e.preventDefault()
    setWorking(true); setError('')
    try {
      const base = (collaborator ? '/portal/projects/' : '/projects/') + id
      const result = await api(base + '/repository/pick', { method: 'POST', data: { repository_id: selected } })
      if (result.proposed) setNotice('Repositorio propuesto. Tu gestor puede aprobarlo desde la ficha.')
      else { setNotice('Repositorio vinculado.'); await onLinked(result.link) }
    } catch (e) { setError(e.message) }
    finally { setWorking(false) }
  }

  return <section className="card tracking-card">
    <h3>Elegir desde mi cuenta de GitHub</h3>
    <p>Autoriza GitHub una vez y elige un repositorio público. TrazaCost no puede hacer push por ti.</p>
    {notice && <p role="status">{notice}</p>}
    {error && <p role="alert" className="alert">{error}</p>}
    {status && !status.ready && <p>El administrador aún no ha habilitado la conexión de GitHub en este despliegue.</p>}
    {status?.ready && !status.login && <button className="button primary" onClick={begin} disabled={working}>Conectar GitHub</button>}
    {status?.login && <>
      <p>Cuenta conectada: <strong>@{status.login}</strong></p>
      <button className="button" onClick={disconnect} disabled={working}>Desvincular GitHub</button>
      {status.repos.length > 0 ? <form className="form-grid" onSubmit={save}>
        <label>Repositorio de GitHub<select value={selected} required onChange={e => setSelected(e.target.value)}>
          <option value="">Selecciona un repositorio</option>
          {status.repos.map(r => <option key={r.id} value={r.id}>{r.name} · {r.branch}</option>)}
        </select></label>
        {!collaborator && <p>Si cambias el repositorio del proyecto, el código nuevo queda oculto al cliente hasta que lo compartas.</p>}
        <button className="button primary" disabled={!selected || working}>{collaborator ? 'Proponer repositorio' : 'Usar repositorio'}</button>
      </form> : <p>No hay repositorios públicos que puedas seleccionar en esta página.</p>}
      {(page > 1 || status.more) && <div className="tracking-actions">
        <button className="button" disabled={page === 1 || working} onClick={() => { setSelected(''); setPage(n => n - 1) }}>Anterior</button>
        <button className="button" disabled={!status.more || working} onClick={() => { setSelected(''); setPage(n => n + 1) }}>Siguiente</button>
      </div>}
    </>}
  </section>
}
