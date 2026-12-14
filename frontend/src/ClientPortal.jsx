import { useEffect, useState } from 'react'
import { api } from './api'
import { Brand, Icon } from './Brand'
import { statuses } from './modules'
import { ProjectIntake } from './ProjectIntake'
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
  const [showRequests, setShowRequests] = useState(false)
  const [projects, setProjects] = useState(null)
  const [selected, setSelected] = useState(collaborator ? returning?.id ?? null : null)
  const [error, setError] = useState(null)
  const [attempt, setAttempt] = useState(0)
  const [status, setStatus] = useState(() => readPortalPreference(session.id, 'status'))
  const [due, setDue] = useState(() => readPortalPreference(session.id, 'due'))
  const [search, setSearch] = useState('')
  const [order, setOrder] = useState(() => readPortalPreference(session.id, 'order'))
  const visible = projects ? filterPortalProjects(projects, status, due, undefined, search, order) : []

  useEffect(() => { writePortalPreferences(session.id, { status, due, order }) }, [session.id, status, due, order])

  useEffect(() => {
    let current = true
    api('/portal/projects').then((response) => {
      if (current) setProjects(response.projects)
    }).catch((error) => {
      if (current) setError(error)
    })
    return () => { current = false }
  }, [attempt])

  return <div className="client-portal">
    <header className="topline portal-top">
      <Brand />
      <button className="button" onClick={signOut}>Cerrar sesión <Icon name="logout" /></button>
    </header>
    <main className="content portal-content">
      {!collaborator && !selected && <nav className="tracking-actions" aria-label="Portal del cliente">
        <button className={'button ' + (!showRequests ? 'primary' : '')} aria-pressed={!showRequests} onClick={() => setShowRequests(false)}>Mis proyectos</button>
        <button className={'button ' + (showRequests ? 'primary' : '')} aria-pressed={showRequests} onClick={() => setShowRequests(true)}>Solicitudes y cotizaciones</button>
      </nav>}
      {showRequests && !collaborator ? <ProjectIntake onChange={() => setAttempt(n => n + 1)} /> : selected ? <ProjectSheet key={selected} id={selected} client={!collaborator} collaborator={collaborator} memberRole={session.role} returned={collaborator && selected === returning?.id ? returning.status : undefined} close={() => setSelected(null)} problem={problem} /> : <>
      <section className="portal-intro card">
        <p className="overline">{userSpace ? 'ESPACIO DEL USUARIO' : collaborator ? 'ESPACIO DEL EQUIPO' : 'PORTAL DEL CLIENTE'}</p>
        <h1>Mis proyectos</h1>
        <p>Hola, {session.name}. {collaborator ? 'Aquí están los proyectos a los que te asignaron.' : 'Revisa avances, entregas, pagos y código compartido de tus proyectos.'}</p>
      </section>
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
        : projects.length === 0 ? <section className="card empty">
          <span className="tile-icon"><Icon name="projects" /></span>
          <h2>Aún no tienes proyectos asignados</h2>
          <p>Contacta al equipo de TrazaCost si esperabas ver un proyecto aquí.</p>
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
          </article>)}
        </section>}
      </>}
    </main>
  </div>
}
