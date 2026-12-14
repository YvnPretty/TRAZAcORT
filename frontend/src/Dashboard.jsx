import { Icon, TraceArt } from './Brand'
import { DashboardTracking } from './DashboardTracking'

export function Dashboard({ records, setSection, openProject, children, admin }) {
  const active = records.projects.filter((r) => r.status === 'active').length
  const clients = records.customers.filter((r) => r.active).length
  const closed = records.projects.filter((r) => r.status === 'completed').length
  const total = records.projects.length
  const metrics = [
    ['projects', 'Proyectos activos', active, total + ' en cartera'],
    ...(admin ? [['customers', 'Clientes activos', clients, records.customers.length + ' en el directorio']] : []),
    ['panel', 'Proyectos completados', closed, 'Del total registrado'],
  ]
  return <>
    <section className="hero">
      <TraceArt />
      <div className="hero-content">
        <p className="overline"><span className="live" /> OPERACIÓN / TRAZACOST</p>
        <h1>Tu cartera,<br />en foco.</h1>
        <p>Revisa el avance de tus proyectos y quién está detrás de cada entrega.</p>
        <button className="button primary" onClick={() => setSection('projects')}>Ver proyectos <Icon name="arrow" /></button>
      </div>
      <div className="hero-index"><span>PROYECTOS EN CARTERA</span><strong>{String(total).padStart(2, '0')}</strong></div>
    </section>
    <div className="metrics">
      {metrics.map(([icon, title, value, detail], index) => <section className="metric" key={title}>
        <div className="metric-top"><span className={'tile-icon tone-' + index}><Icon name={icon} /></span><span>0{index + 1}</span></div>
        <strong>{value}</strong><h2>{title}</h2><p>{detail}</p>
      </section>)}
    </div>
    <DashboardTracking openProject={openProject} />
    <section className="card main-card">
      <header className="card-head"><div><p className="overline">CARTERA</p><h2>Proyectos recientes</h2></div>
        <button className="button" onClick={() => setSection('projects')}>Ver todos <Icon name="arrow" /></button>
      </header>{children}
    </section>
  </>
}
