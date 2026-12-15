import { useEffect, useRef, useState } from 'react'
import { api } from './api'
import { roles } from './modules'
import { Icon } from './Brand'

const stamp = value => {
  const date = new Date(value?.includes('T') ? value : value?.replace(' ', 'T') + 'Z')
  return Number.isNaN(date.getTime()) ? '' : date.toLocaleString('es-MX', { dateStyle: 'medium', timeStyle: 'short' })
}

export function ProjectMessages({ id, client, portal }) {
  const path = (portal ? '/portal/projects/' : '/projects/') + id + '/messages'
  const [channel, setChannel] = useState(client ? 'shared' : 'internal')
  const [drafts, setDrafts] = useState({ internal: '', shared: '' })
  const [messages, setMessages] = useState({})
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [attempt, setAttempt] = useState(0)
  const thread = useRef(null)
  const scroll = useRef(true)
  const rows = messages[channel]
  const shared = channel === 'shared'
  useEffect(() => {
    let active = true
    let timer
    async function load() {
      try {
        const data = await api(path + '?channel=' + channel)
        if (!active) return
        setMessages(current => {
          const list = current[channel] || []
          if (list.length && list.at(-1).id > (data[0]?.id ?? 0)) return current
          return { ...current, [channel]: [...data].reverse() }
        })
        setError('')
      } catch (e) { if (active) setError(e.message) }
      finally { if (active) timer = setTimeout(load, 15000) }
    }
    load()
    return () => { active = false; clearTimeout(timer) }
  }, [path, channel, attempt])

  useEffect(() => {
    if (scroll.current && thread.current) thread.current.scrollTop = thread.current.scrollHeight
  }, [rows, channel])

  function switchChannel(value) {
    scroll.current = true
    setError(''); setChannel(value)
  }

  async function submit(e) {
    e.preventDefault()
    const body = drafts[channel].trim()
    if (!body || busy) return
    setBusy(true); setError('')
    try {
      const row = await api(path, { method: 'POST', data: { body, visibility: channel } })
      scroll.current = true
      setMessages(current => ({ ...current, [channel]: [...current[channel].filter(m => m.id !== row.id), row].slice(-100) }))
      setDrafts(current => ({ ...current, [channel]: '' }))
    } catch (e) { setError(e.message) }
    finally { setBusy(false) }
  }

  return <section className="card conversation" aria-label="Chat del proyecto">
    <div className="chat-bar">
      <h2><Icon name="chat" /> Conversación</h2>
      {!client && <div className="channel-switch">
        <button aria-pressed={!shared} disabled={busy} onClick={() => switchChannel('internal')}>Solo equipo</button>
        <button aria-pressed={shared} disabled={busy} onClick={() => switchChannel('shared')}>Con cliente</button>
      </div>}
      <button className="button" disabled={busy} onClick={() => setAttempt(n => n + 1)}>Actualizar</button>
    </div>
    <p className={'channel-hint' + (shared ? ' shared' : '')}>
      <Icon name={shared ? 'customers' : 'users'} />{shared ? 'Visible para el cliente y el equipo de desarrollo.' : 'Canal interno · Solo el equipo del proyecto puede leerlo.'}
    </p>
    {error && <p className="alert" role="alert">{error}</p>}
    <div className="chat-thread" ref={thread} role="log" aria-label="Mensajes" onScroll={e => {
      const el = e.currentTarget
      scroll.current = el.scrollHeight - el.scrollTop - el.clientHeight < 50
    }}>
      {!rows ? !error && <p role="status">Cargando mensajes…</p>
        : !rows.length ? <div className="chat-empty"><Icon name="chat" /><strong>Inicia la conversación</strong>
          <p>{shared ? 'Comparte una entrega o resuelve una duda.' : 'Coordina tareas y comparte avances con el equipo.'}</p></div>
        : rows.map(m => <article key={m.id}>
          <span className="chat-avatar" aria-hidden="true">{m.author.trim().slice(0, 1).toUpperCase()}</span>
          <div><header><strong>{m.author}</strong>{roles[m.author_role] !== m.author && <span>{roles[m.author_role] || 'Equipo'}</span>}<time>{stamp(m.created_at)}</time></header>
            <p dir="auto">{m.body}</p></div>
        </article>)}
    </div>
    <form className="composer" onSubmit={submit}>
      <textarea aria-label="Mensaje" placeholder={shared ? 'Escribe al cliente y al equipo…' : 'Escribe al equipo…'} rows="2"
        maxLength={1200} required disabled={busy} value={drafts[channel]} onChange={e => setDrafts({ ...drafts, [channel]: e.target.value })} />
      <div><small>{drafts[channel].length} / 1200</small>
        <button className="button primary" disabled={busy || !rows || !drafts[channel].trim()}>{busy ? 'Enviando…' : shared ? 'Enviar al canal compartido' : 'Enviar al equipo'} <Icon name="arrow" /></button>
      </div>
    </form>
  </section>
}
