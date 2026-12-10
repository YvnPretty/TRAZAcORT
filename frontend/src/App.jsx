import { useEffect, useState } from 'react'
import './App.css'

const API_URL = import.meta.env.VITE_API_URL || 'http://localhost:8000/api'

async function api(path, options = {}) {
  const response = await fetch(`${API_URL}${path}`, {
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', ...options.headers },
    ...options,
  })

  if (!response.ok) {
    const body = await response.json().catch(() => ({}))
    throw new Error(body.message || 'No fue posible completar la operación')
  }

  return response.status === 204 ? null : response.json()
}

const emptyCustomer = { name: '', contact_name: '', email: '', phone: '', active: true }
const emptyProject = { name: '', customer_id: '', responsible: '', technologies: '', start_date: '', delivery_date: '', status: 'planning' }
const emptyUser = { name: '', email: '', password: '', role: 'gestor', active: true }

function App() {
  const [section, setSection] = useState('panel')
  const [customers, setCustomers] = useState([])
  const [projects, setProjects] = useState([])
  const [users, setUsers] = useState([])
  const [customerForm, setCustomerForm] = useState(emptyCustomer)
  const [projectForm, setProjectForm] = useState(emptyProject)
  const [userForm, setUserForm] = useState(emptyUser)
  const [message, setMessage] = useState('')

  const load = async () => {
    try {
      const [customerData, projectData, userData] = await Promise.all([
        api('/customers'),
        api('/projects'),
        api('/users'),
      ])
      setCustomers(customerData)
      setProjects(projectData)
      setUsers(userData)
      setMessage('')
    } catch (error) {
      setMessage(error.message)
    }
  }

  useEffect(() => { load() }, [])

  const saveCustomer = async (event) => {
    event.preventDefault()
    try {
      await api('/customers', { method: 'POST', body: JSON.stringify(customerForm) })
      setCustomerForm(emptyCustomer)
      await load()
    } catch (error) { setMessage(error.message) }
  }

  const saveProject = async (event) => {
    event.preventDefault()
    try {
      await api('/projects', { method: 'POST', body: JSON.stringify(projectForm) })
      setProjectForm(emptyProject)
      await load()
    } catch (error) { setMessage(error.message) }
  }

  const saveUser = async (event) => {
    event.preventDefault()
    try {
      await api('/users', { method: 'POST', body: JSON.stringify(userForm) })
      setUserForm(emptyUser)
      await load()
    } catch (error) { setMessage(error.message) }
  }

  const remove = async (type, id) => {
    try {
      await api(`/${type}/${id}`, { method: 'DELETE' })
      await load()
    } catch (error) { setMessage(error.message) }
  }

  return (
    <div className="app-shell">
      <aside className="rail">
        <button className="brand" type="button" onClick={() => setSection('panel')}><span className="mark">↗</span><span>Traza<span className="brand-accent">Cost</span></span></button>
        <nav aria-label="Módulos">
          <p className="rail-label">ESPACIO DE TRABAJO</p>
          {[['panel', '▦', 'Panel'], ['clientes', '♙', 'Clientes'], ['proyectos', '▱', 'Proyectos'], ['usuarios', '⚙', 'Usuarios']].map(([key, icon, label]) =>
            <button key={key} type="button" className={section === key ? 'active' : ''} onClick={() => setSection(key)}><span>{icon}</span>{label}</button>
          )}
        </nav>
      </aside>

      <main className="main">
        <header className="topline"><span>Espacio de trabajo <b>/ {section}</b></span><span className="status">{message ? 'Sin conexión' : 'Conectado'}</span></header>
        <div className="content">
          {message && <div className="alert" role="alert">{message}</div>}

          {section === 'panel' && <>
            <div className="intro"><p className="overline">RESUMEN</p><h1>Panel</h1><p>Información registrada en TrazaCost.</p></div>
            <div className="metrics">
              <Metric label="Proyectos activos" value={projects.filter((item) => item.status === 'active').length} />
              <Metric label="Clientes" value={customers.length} />
              <Metric label="Usuarios" value={users.length} />
            </div>
            <section className="card"><div className="card-head"><h2>Proyectos recientes</h2><span className="tag">{projects.length} registros</span></div>
              <Table headers={['Proyecto', 'Cliente', 'Responsable', 'Estado']} rows={projects.map((item) => [item.name, item.customer?.name || '—', item.responsible || '—', item.status])} />
            </section>
          </>}

          {section === 'clientes' && <Module title="Clientes" overline="DIRECTORIO" left={
            <section className="card"><div className="card-head"><h2>Directorio</h2><span className="tag">{customers.length} registros</span></div>
              <Table headers={['Nombre', 'Contacto', 'Estado']} rows={customers.map((item) => [item.name, item.email || item.phone || '—', item.active ? 'Activo' : 'Inactivo'])} actions={customers.map((item) => ({ id: item.id }))} onDelete={(id) => remove('customers', id)} />
            </section>
          } right={
            <section className="card"><div className="card-head"><h2>Nuevo cliente</h2></div>
              <form className="form-grid" onSubmit={saveCustomer}>
                <label>Nombre o razón social<input required value={customerForm.name} onChange={(e) => setCustomerForm({ ...customerForm, name: e.target.value })} /></label>
                <label>Persona de contacto<input value={customerForm.contact_name} onChange={(e) => setCustomerForm({ ...customerForm, contact_name: e.target.value })} /></label>
                <label>Correo<input type="email" value={customerForm.email} onChange={(e) => setCustomerForm({ ...customerForm, email: e.target.value })} /></label>
                <label>Teléfono<input value={customerForm.phone} onChange={(e) => setCustomerForm({ ...customerForm, phone: e.target.value })} /></label>
                <button className="button primary" type="submit">Guardar</button>
              </form>
            </section>
          } />}

          {section === 'proyectos' && <Module title="Proyectos" overline="OPERACIÓN" left={
            <section className="card"><div className="card-head"><h2>Cartera</h2><span className="tag">{projects.length} registros</span></div>
              <Table headers={['Proyecto', 'Cliente', 'Responsable', 'Estado']} rows={projects.map((item) => [item.name, item.customer?.name || '—', item.responsible || '—', item.status])} actions={projects.map((item) => ({ id: item.id }))} onDelete={(id) => remove('projects', id)} />
            </section>
          } right={
            <section className="card"><div className="card-head"><h2>Nuevo proyecto</h2></div>
              <form className="form-grid" onSubmit={saveProject}>
                <label>Nombre<input required value={projectForm.name} onChange={(e) => setProjectForm({ ...projectForm, name: e.target.value })} /></label>
                <label>Cliente<select required value={projectForm.customer_id} onChange={(e) => setProjectForm({ ...projectForm, customer_id: e.target.value })}><option value="">Seleccionar</option>{customers.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label>
                <label>Responsable<input value={projectForm.responsible} onChange={(e) => setProjectForm({ ...projectForm, responsible: e.target.value })} /></label>
                <label>Tecnologías<input value={projectForm.technologies} onChange={(e) => setProjectForm({ ...projectForm, technologies: e.target.value })} /></label>
                <div className="dates"><label>Inicio<input type="date" value={projectForm.start_date} onChange={(e) => setProjectForm({ ...projectForm, start_date: e.target.value })} /></label><label>Entrega<input type="date" value={projectForm.delivery_date} onChange={(e) => setProjectForm({ ...projectForm, delivery_date: e.target.value })} /></label></div>
                <label>Estado<select value={projectForm.status} onChange={(e) => setProjectForm({ ...projectForm, status: e.target.value })}><option value="planning">Planeación</option><option value="active">Activo</option><option value="paused">Pausado</option><option value="completed">Completado</option><option value="cancelled">Cancelado</option></select></label>
                <button className="button primary" type="submit">Guardar</button>
              </form>
            </section>
          } />}

          {section === 'usuarios' && <Module title="Usuarios y permisos" overline="ACCESO" left={
            <section className="card"><div className="card-head"><h2>Cuentas</h2><span className="tag">{users.length} registros</span></div>
              <Table headers={['Nombre', 'Correo', 'Perfil', 'Estado']} rows={users.map((item) => [item.name, item.email, item.role, item.active ? 'Activo' : 'Inactivo'])} actions={users.map((item) => ({ id: item.id }))} onDelete={(id) => remove('users', id)} />
            </section>
          } right={
            <section className="card"><div className="card-head"><h2>Nueva cuenta</h2></div>
              <form className="form-grid" onSubmit={saveUser}>
                <label>Nombre<input required value={userForm.name} onChange={(e) => setUserForm({ ...userForm, name: e.target.value })} /></label>
                <label>Correo<input type="email" required value={userForm.email} onChange={(e) => setUserForm({ ...userForm, email: e.target.value })} /></label>
                <label>Contraseña<input type="password" required minLength="8" value={userForm.password} onChange={(e) => setUserForm({ ...userForm, password: e.target.value })} /></label>
                <label>Perfil<select value={userForm.role} onChange={(e) => setUserForm({ ...userForm, role: e.target.value })}><option value="administrador">Administrador</option><option value="gestor">Gestor</option><option value="colaborador">Colaborador</option><option value="cliente">Cliente</option><option value="auditor">Auditor</option></select></label>
                <button className="button primary" type="submit">Guardar</button>
              </form>
            </section>
          } />}
        </div>
      </main>
    </div>
  )
}

function Metric({ label, value }) {
  return <section className="metric"><p className="metric-number">REGISTRO</p><h2>{label}</h2><span className="metric-value">{value}</span></section>
}

function Module({ title, overline, left, right }) {
  return <><div className="intro"><p className="overline">{overline}</p><h1>{title}</h1></div><div className="split">{left}{right}</div></>
}

function Table({ headers, rows, actions, onDelete }) {
  if (!rows.length) return <div className="empty"><strong>Aún no hay registros</strong></div>
  return <div className="table-wrap"><table><thead><tr>{headers.map((header) => <th key={header}>{header}</th>)}{actions && <th>Acciones</th>}</tr></thead><tbody>{rows.map((row, rowIndex) => <tr key={rowIndex}>{row.map((cell, cellIndex) => <td key={cellIndex}>{cell}</td>)}{actions && <td><button className="delete-button" type="button" onClick={() => onDelete(actions[rowIndex].id)}>Eliminar</button></td>}</tr>)}</tbody></table></div>
}

export default App
