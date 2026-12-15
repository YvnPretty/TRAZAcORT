import { Requests } from './Requests'
import { useEffect, useState } from 'react'
import { api } from './api'
import { useSessionRevocation } from './useSessionRevocation'
import { QuoteEstimate } from './QuoteEstimate'
import { Access } from './Access'
import { ClientPortal } from './ClientPortal'
import { ProjectSheet } from './ProjectSheet'
import { AuditView } from './AuditView'
import { Forms, Workspace } from './Workspace'
import { modules } from './modules'
import './App.css'
function githubReturn() {
  const qs = new URLSearchParams(window.location.search)
  const id = Number(qs.get('github_project'))
  return qs.has('github') && Number.isSafeInteger(id) && id > 0 ? { id, status: qs.get('github') } : null
}
export default function App() {
  const [returning] = useState(githubReturn)
  const [session, setSession] = useState(undefined)
  const [section, setSection] = useState(returning ? 'projects' : 'panel')
  const [records, setRecords] = useState({ customers: [], projects: [], users: [] })
  const [message, setMessage] = useState('')
  const [ready, setReady] = useState(false)
  const [project, setProject] = useState(returning?.id ?? null)
  const [auditing, setAudit] = useState(null)
  const navigate = value => { setProject(null); setSection(value) }
  useEffect(() => {
    if (returning) window.history.replaceState(null, '', window.location.pathname)
  }, [returning])
  useSessionRevocation(session, notice => {
    setSession(null)
    setReady(false)
    setRecords({ customers: [], projects: [], users: [] })
    setProject(null)
    setAudit(null)
    setMessage(notice)
  })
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
    navigate('panel')
    setAudit(null)
    setMessage('')
    setSession(result.user)
  }
  async function register(credentials) {
    const result = await api('/register', { method: 'POST', data: credentials })
    navigate('panel')
    setAudit(null)
    setMessage('')
    setSession(result.user)
  }
  async function signOut() {
    try {
      await api('/session', { method: 'DELETE' })
      setSession(null)
      navigate('panel')
      setAudit(null)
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
  if (!session) return <Access authenticate={authenticate} register={register} recover={readSession} notice={message} />
  if (['cliente', 'colaborador', 'usuario'].includes(session.role)) return <ClientPortal key={session.id} {...{ session, signOut, message, problem, returning }} />
  if (session.role === 'auditor' || (allowed && auditing)) return <AuditView initial={auditing} signOut={signOut} close={auditing ? () => setAudit(null) : undefined} />
  if (!allowed) return <main className="access"><section className="card">
    <h1>Acceso limitado</h1><p>Este perfil aún no tiene un módulo habilitado.</p>
    <button className="button primary" onClick={signOut}>Cerrar sesión</button>
    {message && <p role="alert">{message}</p>}
  </section></main>

  return <Workspace {...{ section, records, message, ready, signOut, session }} setSection={navigate} refresh={() => refresh(session)}
    openProject={id => { setSection('projects'); setProject(id) }}>
    {section === 'projects' && project ? <ProjectSheet key={project} id={project} close={() => setProject(null)} problem={problem} audit={setAudit} returned={project === returning?.id ? returning.status : undefined}
      openUsers={session.role === 'administrador' ? () => navigate('users') : undefined} />
      : section === 'estimate' && session.role === 'administrador' ? <QuoteEstimate />
      : section === 'requests' ? <Requests role={session.role} problem={problem} onStart={() => refresh(session).catch(problem)}
          openProject={id => { setSection('projects'); setProject(id) }} />
      : section !== 'panel' && section !== 'calendar' && section !== 'estimate' && <Forms key={section} config={modules[section]} records={records} save={save}
        open={section === 'projects' ? setProject : undefined} />}
  </Workspace>
}
async function loadRecords(user) {
  const [customers, projects, users] = await Promise.all([
    api('/customers'), api('/projects'), user.role === 'administrador' ? api('/users') : [],
  ])
  return { customers, projects, users }
}
