import { useEffect, useState } from 'react'
import { api } from './api'
import { Access } from './Access'
import { ClientPortal } from './ClientPortal'
import { Forms, Workspace } from './Workspace'
import { modules } from './modules'
import './App.css'

export default function App() {
  const [session, setSession] = useState(undefined)
  const [section, setSection] = useState('panel')
  const [records, setRecords] = useState({ customers: [], projects: [], users: [] })
  const [message, setMessage] = useState('')
  const [ready, setReady] = useState(false)

  async function readSession() {
    try { setSession((await api('/session')).user) }
    catch (error) { setSession(null); setMessage(error.message) }
  }
  useEffect(() => {
    let disposed = false
    api('/session').then(({ user }) => { if (!disposed) setSession(user) }).catch((error) => {
      if (!disposed) { setSession(null); setMessage(error.message) }
    })
    return () => { disposed = true }
  }, [])

  async function refresh(user) {
    setRecords(await loadRecords(user))
    setReady(true)
  }

  async function problem(error) {
    if (error.status === 401 || error.status === 419) {
      setReady(false)
      await readSession()
    }
    setMessage(error.message)
  }

  const allowed = session && ['administrador', 'gestor'].includes(session.role)
  useEffect(() => {
    let disposed = false
    if (allowed) loadRecords(session).then((result) => {
      if (!disposed) { setRecords(result); setReady(true) }
    }).catch((error) => { if (!disposed) setMessage(error.message) })
    return () => { disposed = true }
  }, [allowed, session])

  async function authenticate(credentials) {
    const result = await api('/session', { method: 'POST', data: credentials })
    setSection('panel')
    setMessage('')
    setSession(result.user)
  }

  async function signOut() {
    try {
      await api('/session', { method: 'DELETE' })
      setSession(null)
      setReady(false)
      setRecords({ customers: [], projects: [], users: [] })
      setMessage('')
    } catch (error) { await problem(error) }
  }

  async function save(resource, data, id) {
    setMessage('')
    try {
      await api('/' + resource + (id ? '/' + id : ''), {
        method: id ? 'PATCH' : 'POST', data,
      })
    } catch (error) { await problem(error); return false }
    try { await refresh(session) }
    catch { setMessage('El cambio sí se guardó. Recarga para actualizar los registros.') }
    return true
  }

  if (session === undefined) return <main className="access" role="status">Verificando sesión…</main>
  if (!session) return <Access authenticate={authenticate} recover={readSession} notice={message} />
  if (session.role === 'cliente') return <ClientPortal key={session.id} {...{ session, signOut, message, problem }} />
  if (!allowed) return <main className="access"><section className="card">
    <h1>Acceso limitado</h1><p>Este perfil aún no tiene un módulo habilitado.</p>
    <button className="button primary" onClick={signOut}>Cerrar sesión</button>
    {message && <p role="alert">{message}</p>}
  </section></main>

  return <Workspace {...{ section, setSection, records, message, ready, signOut, session }}>
    {section !== 'panel' && <Forms key={section} config={modules[section]} records={records} save={save} />}
  </Workspace>
}

async function loadRecords(user) {
  const [customers, projects, users] = await Promise.all([
    api('/customers'), api('/projects'), user.role === 'administrador' ? api('/users') : [],
  ])
  return { customers, projects, users }
}
