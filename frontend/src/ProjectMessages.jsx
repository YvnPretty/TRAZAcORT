import { useEffect, useState } from 'react'
import { api } from './api'
import { roles } from './modules'

const stamp = value => {
  const date = new Date(value?.includes('T') ? value : value?.replace(' ', 'T') + 'Z')
  return Number.isNaN(date.getTime()) ? '' : date.toLocaleString('es-MX', { dateStyle: 'medium', timeStyle: 'short' })
}

export function ProjectMessages({ id, client, portal }) {
  const path = (portal ? '/portal/projects/' : '/projects/') + id + '/messages'
  const [messages, setMessages] = useState(null)
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [notice, setNotice] = useState('')
  const [attempt, setAttempt] = useState(0)
  useEffect(() => {
    let active = true
    api(path).then(rows => { if (active) { setMessages(rows); setError('') } })
      .catch(e => { if (active) setError(e.message) })
    return () => { active = false }
  }, [path, attempt])

  async function submit(e) {
    e.preventDefault()
    setBusy(true); setError(''); setNotice('')
    const form = e.currentTarget
    try {
      const row = await api(path, { method: 'POST', data: Object.fromEntries(new FormData(form)) })
      setMessages(current => [row, ...(current ?? [])].slice(0, 100))
      setNotice('Mensaje publicado en el proyecto.')
      form.reset()
    } catch (e) { setError(e.message) }
    finally { setBusy(false) }
  }

  return <div className="split">
    <section className="card tracking-card">
      <header className="card-head"><h2>Conversación</h2>
        <button className="button" disabled={busy} onClick={() => setAttempt(n => n + 1)}>Actualizar</button>
      </header>
      {error && <p className="alert" role="alert">{error}</p>}
      {messages === null ? !error && <p role="status">Cargando mensajes…</p>
        : !messages.length ? <p>Aún no hay mensajes en este proyecto.</p>
        : <ol className="tracking-stages project-thread">{messages.map(m =>
          <li key={m.id}><div><strong>{m.author}</strong> <span>· {roles[m.author_role] || 'Equipo'}</span>
            <p>{stamp(m.created_at)}{!client && (m.visibility === 'internal' ? ' · Solo equipo' : ' · Compartido con cliente')}</p>
            <div className="project-message-copy">{m.body}</div>
          </div></li>)}</ol>}
    </section>
    <section className="card tracking-card"><h2>{client ? 'Responder al equipo' : 'Publicar actualización'}</h2>
      <form className="form-grid" onSubmit={submit}>
        {!client && <label>Quién puede verlo<select name="visibility" defaultValue="internal">
          <option value="internal">Solo el equipo</option><option value="shared">Equipo y cliente</option>
        </select></label>}
        <label>Mensaje<textarea name="body" rows="4" maxLength={1200} required /></label>
        <button className="button primary" disabled={busy || messages === null}>{busy ? 'Publicando…' : 'Publicar mensaje'}</button>
        <p>Se publica en TrazaCost. No envía correos ni mensajes externos.</p>
        {notice && <p role="status">{notice}</p>}
      </form>
    </section>
  </div>
}
