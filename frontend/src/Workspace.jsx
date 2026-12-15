import { ThemeSwitch } from './ThemeSwitch'
import { useState } from 'react'
import { modules } from './modules'
import { Field } from './Field'
import { Brand, Icon } from './Brand'
import { Dashboard } from './Dashboard'
import { Onboarding } from './Onboarding'
import { DeliveryCalendar } from './DeliveryCalendar'


export function Workspace({ section, setSection, records, message, ready, signOut, session, openProject, refresh, children }) {
  const menu = Object.values(modules).filter((m) => m.key !== 'users' || session.role === 'administrador')
  if (session.role === 'administrador') menu.splice(1, 0, { key: 'estimate', title: 'Cotizador' })
  return <div className="app-shell">
    <aside className="rail">
      <Brand onClick={() => setSection('panel')} />
      <nav aria-label="Módulos"><p className="rail-label">ESPACIO DE TRABAJO</p>
        {[{ key: 'panel', title: 'Panel' }, { key: 'requests', title: 'Solicitudes' }, ...menu].map(({ key, title }) =>
          <button key={key} className={section === key ? 'active' : ''} aria-current={section === key ? 'page' : undefined} onClick={() => setSection(key)}><Icon name={key} />{title}</button>)}
      </nav><div className="rail-footer"><span className="live" /> TrazaCost Workspace</div>
    </aside>
    <main className="main">
      <header className="topline"><div className="crumb">ESPACIO DE TRABAJO <span>/</span> <b>{section === 'requests' ? 'Solicitudes' : menu.find(m => m.key === section)?.title || 'Panel'}</b></div>
        <div className="profile"><span className="avatar">{session.name.charAt(0).toUpperCase()}</span><b>{session.name}</b>
          <ThemeSwitch /><button className="button" onClick={signOut}>Cerrar sesión <Icon name="logout" /></button></div>
      </header>
      <div className="content">
        {message && <div className="alert" role="alert">{message}</div>}
        {section === 'panel' && ready && records.projects.length === 0 &&
          <Onboarding userId={session.id} customers={records.customers} refresh={refresh} openProject={openProject} />}
        {!ready ? <p role="status">Registros aún no disponibles.</p> : section === 'panel' ? <Dashboard records={records} setSection={setSection} openProject={openProject}>
          <Records config={modules.projects} records={records.projects.slice(0, 5)} />
        </Dashboard> : section === 'calendar' ? <DeliveryCalendar openProject={openProject} /> : children}
      </div>
    </main>
  </div>
}
function Records({ config, records, edit, open }) {
  if (!records.length) return <div className="empty"><span className="tile-icon"><Icon name={config.key} /></span><strong>Aún no hay registros.</strong><p>Los registros guardados aparecerán aquí.</p></div>
  return <div className="table-wrap"><table>
    <thead><tr>{config.headers.map((h) => <th scope="col" key={h}>{h}</th>)}{(edit || open) && <th scope="col">Acciones</th>}</tr></thead>
    <tbody>{records.map((r) => <tr key={r.id}>
      {config.cells(r).map((cell, i) => <td key={config.headers[i]}>{i === config.headers.length - 1
        ? <span className={'badge badge-' + (r.status || (r.active ? 'active' : 'paused'))}>{cell || '—'}</span>
        : cell || '—'}</td>)}
      {(edit || open) && <td><div className="tracking-actions">
        {open && <button className="button primary" onClick={() => open(r.id)} aria-label={'Abrir ficha de ' + r.name}>Abrir ficha</button>}
        {edit && <button className="button" onClick={() => edit(r)} aria-label={'Editar ' + r.name}>Editar</button>}
      </div></td>}
    </tr>)}</tbody>
  </table></div>
}

export function Forms({ config, records, save, open }) {
  const [selected, select] = useState(null)
  const [busy, setBusy] = useState(false)
  const [version, setVersion] = useState(0)
  const [notice, setNotice] = useState('')
  const [userRole, setUserRole] = useState(config.initial.role)
  async function submit(event) {
    event.preventDefault()
    const data = Object.fromEntries(new FormData(event.currentTarget))
    if (config.key === 'customers') data.active = data.active === 'on'
    setBusy(true); setNotice('')
    try {
      if (await save(config.key, data, selected?.id)) {
        setNotice('Cambios guardados.'); select(null); setVersion((n) => n + 1)
        setUserRole(config.initial.role)
      }
    } finally { setBusy(false) }
  }
  return <><div className="intro module-intro"><span className="tile-icon"><Icon name={config.key} /></span>
    <div><p className="overline">OPERACIÓN / {config.title.toUpperCase()}</p><h1>{config.title}</h1></div></div><div className="split">
    <section className="card main-card"><header className="card-head"><h2>Registros</h2><span className="tag">{records[config.key].length} en total</span></header><Records config={config} records={records[config.key]} open={open}
      edit={config.editable ? (r) => { if (!busy) { select(r); setNotice(''); setVersion((n) => n + 1) } } : null} /></section>
    <section className="card form-card"><p className="overline">{selected ? 'ACTUALIZACIÓN' : 'ALTA DE REGISTRO'}</p><h2>{selected ? 'Editar' : 'Registrar'} {config.record}</h2>
      {config.key === 'projects' && !selected && !records.customers.some((r) => r.active) && <p>Primero registra o activa un cliente.</p>}
      <form className="form-grid" key={version} onSubmit={submit}>
        {config.fields.map((field) => <Field key={field[0]} field={field} record={selected} defaults={config.initial} customers={records.customers} onChange={field[0] === 'role' ? setUserRole : undefined} />)}
        {config.key === 'users' && userRole === 'cliente' && <Field field={['customer_id', 'Cliente asociado', 'customer']} defaults={{}} customers={records.customers} />}
        <button className="button primary" disabled={busy}>{busy ? 'Guardando…' : 'Guardar'}</button>
        {selected && <button className="button" type="button" disabled={busy} onClick={() => { select(null); setVersion((n) => n + 1) }}>Cancelar edición</button>}
      </form>
      {notice && <p role="status">{notice}</p>}
    </section>
  </div></>
}
