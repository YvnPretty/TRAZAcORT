import { currentTheme, subscribeTheme } from './theme'
import { ThemeSwitch } from './ThemeSwitch'
import { ReferenceUpload } from './ReferenceUpload'
import { Requests } from './Requests'
import { CollaboratorWork } from './CollaboratorWork'
import { useEffect, useState, useSyncExternalStore } from 'react'
import { api } from './api'
import { Brand, Icon } from './Brand'
import { statuses } from './modules'
import { ProjectSheet } from './ProjectSheet'
import { DeliveryHint } from './DeliveryHint'
import { PortalFilters } from './PortalFilters'
import { filterPortalProjects } from './portalFilters'
import { readPortalPreference, writePortalPreferences } from './portalPreferences'
import './ClientPortal.css'

const date = (value) => value ? new Intl.DateTimeFormat('es-MX', {
  dateStyle: 'medium', timeZone: 'UTC',
}).format(new Date(value)) : 'Por definir'

export function ClientPortal({ session, signOut, message, problem, returning }) {
  const collaborator = ['colaborador', 'usuario'].includes(session.role)
  const userSpace = session.role === 'usuario'
  const light = useSyncExternalStore(subscribeTheme, currentTheme) === 'light'
  const [upload, setUpload] = useState(null)
  const [paymentReturn] = useState(() => {
    if (collaborator) return null
    const query = new URLSearchParams(window.location.search)
    const id = Number(query.get('solicitud'))
    const outcome = query.get('cobro')
    return Number.isSafeInteger(id) && id > 0 && ['verificar', 'cancelado'].includes(outcome)
      ? { id, cancelled: outcome === 'cancelado' } : null
  })
  const [inbox, setInbox] = useState(paymentReturn ? 'payment-return' : null)
  const [projects, setProjects] = useState(null)
  const [work, setWork] = useState(null)
  const [selected, setSelected] = useState(collaborator ? returning?.id ?? null : null)
  const [error, setError] = useState(null)
  const [attempt, setAttempt] = useState(0)
  const [status, setStatus] = useState(() => readPortalPreference(session.id, 'status'))
  const [due, setDue] = useState(() => readPortalPreference(session.id, 'due'))
  const [search, setSearch] = useState('')
  const [order, setOrder] = useState(() => readPortalPreference(session.id, 'order'))
  const refresh = () => { setError(null); setProjects(null); setWork(null); setAttempt(n => n + 1) }
  const visible = projects ? filterPortalProjects(projects, status, due, undefined, search, order) : []

  useEffect(() => { writePortalPreferences(session.id, { status, due, order }) }, [session.id, status, due, order])

  useEffect(() => {
    let current = true
    api('/portal/projects').then((response) => {
      if (current) { setProjects(response.projects); setWork(response.work ?? null) }
    }).catch((error) => {
      if (current) setError(error)
    })
    return () => { current = false }
  }, [attempt])

  return <div className={collaborator ? 'client-portal' : light ? 'client-portal glass' : 'client-portal glass midnight'}>
    <header className="topline portal-top">
      <Brand />
      <div className="theme-tools"><ThemeSwitch /><button className="button" onClick={signOut}>Cerrar sesión <Icon name="logout" /></button></div>
    </header>
    <main className="content portal-content">
      {!collaborator && upload !== null ? <ReferenceUpload projects={projects || []} initial={upload}
        back={() => setUpload(null)} create={() => { setUpload(null); setInbox('new') }} />
        : selected ? <ProjectSheet key={selected} id={selected} client={!collaborator} collaborator={collaborator} memberRole={session.role} returned={collaborator && selected === returning?.id ? returning.status : undefined} close={() => { setSelected(null); refresh() }} problem={problem} /> : inbox ? <>
        <div><button className="button" onClick={() => { setInbox(null); setAttempt(n => n + 1) }}>← Mis proyectos</button></div>
        <Requests role={session.role} creating={inbox === 'new'} problem={problem}
          paymentReturn={inbox === 'payment-return' ? paymentReturn : null}
          openProject={id => { setInbox(null); setSelected(id); setAttempt(n => n + 1) }} />
      </> : <>
      <section className="portal-intro card">
        <p className="overline">{userSpace ? 'ESPACIO DEL USUARIO' : collaborator ? 'ESPACIO DEL EQUIPO' : 'PORTAL DEL CLIENTE'}</p>
        {!collaborator && <div aria-hidden="true" className="crystal-folder"><i /><b /><span><Icon name="arrow" /></span></div>}
        <h1>Mis proyectos</h1>
        <p>Hola, {session.name}. {collaborator ? 'Aquí están los proyectos a los que te asignaron.' : 'Revisa avances, entregas, pagos y código compartido de tus proyectos.'}</p>
        <div className="request-actions portal-requests">
          {!collaborator && <button className="button primary" onClick={() => setInbox('new')}>Solicitar proyecto</button>}
          <button className="button" onClick={() => setInbox('list')}>{collaborator ? 'Cotizaciones' : 'Mis solicitudes'}</button>
        </div>
      </section>
      {collaborator && <CollaboratorWork work={work} loading={!projects && !error} failed={!!error} openProject={setSelected} refresh={refresh} />}
      {!collaborator && <section className="card portal-share">
        <span className="share-icon"><Icon name="upload" /></span>
        <div><h2>Archivos y referencias</h2>
          <p>Comparte un PDF, una presentación, imágenes o un enlace de GitHub con tu equipo.</p></div>
        <button className="button primary" onClick={() => setUpload('')}>Subir archivos o vincular GitHub</button>
      </section>}
      {projects?.length > 0 && <PortalFilters {...{ status, setStatus, due, setDue, search, setSearch, order, setOrder }}
        count={visible.length} total={projects.length} />}
      {message && <p role="alert" className="alert">{message}</p>}
      {error ? <section className="card portal-empty">
        <p role="alert">No se pudieron cargar tus proyectos.</p>
        <button className="button" onClick={() => {
          if ([401, 419].includes(error.status)) return problem(error)
          setError(null); setAttempt(attempt + 1)
        }}>Volver a intentar</button>
      </section> : projects === null ? <p role="status">Cargando tus proyectos…</p>
        : projects.length === 0 && collaborator ? null
        : projects.length === 0 ? <section className="card empty">
          <span className="tile-icon"><Icon name="projects" /></span>
          <h2>Aún no tienes proyectos asignados</h2>
          <p>{collaborator ? 'Contacta al equipo de TrazaCost si esperabas ver un proyecto aquí.' : 'Puedes adjuntar archivos al solicitar un proyecto o añadirlos a una solicitud en revisión.'}</p>
        </section> : visible.length === 0 ? <section className="card empty">
          <h2>No hay proyectos con esos filtros</h2>
          <p>Prueba otro estado o rango de fechas.</p>
        </section> : <section className="portal-grid" aria-label="Proyectos asignados">
          {visible.map((p) => <article key={p.id} className="card portal-project">
            <span className={'badge badge-' + p.status}>{statuses[p.status] || 'Sin estado'}</span>
            <h2>{p.name}</h2>
            <dl><div><dt>Inicio</dt><dd>{date(p.start_date)}</dd></div>
              <div><dt>Entrega</dt><dd>{date(p.delivery_date)}</dd></div></dl>
            <DeliveryHint project={p} />
            <button className="button primary" onClick={() => setSelected(p.id)}>{collaborator ? 'Abrir proyecto' : 'Ver seguimiento y pagos'}</button>
            {!collaborator && <button className="button" onClick={() => setUpload('/projects/' + p.id)}><Icon name="upload" />Subir referencias</button>}
          </article>)}
        </section>}
      </>}
    </main>
  </div>
}
