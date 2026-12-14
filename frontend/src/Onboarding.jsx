import { useState } from 'react'
import { api } from './api'
import { Icon } from './Brand'
import { today } from './tracking'
import './Onboarding.css'

const steps = [
  { title: 'Primer cliente', description: 'Registra la empresa o persona con la que comenzarás a trabajar.' },
  { title: 'Primer proyecto', description: 'Crea el proyecto y define su responsable y fechas.' },
  { title: 'Primera entrega', description: 'Añade una etapa inicial para organizar el seguimiento.' },
]

export function Onboarding({ userId, customers, refresh, openProject }) {
  const storageKey = `trazacost:onboarding:${userId}`
  const [visible, setVisible] = useState(() => localStorage.getItem(storageKey) !== 'dismissed')
  const [step, setStep] = useState(() => customers.length > 0 ? 1 : 0)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [customer, setCustomer] = useState(() => customers.find((record) => record.active) || null)
  const [project, setProject] = useState(null)

  function dismiss() {
    localStorage.setItem(storageKey, 'dismissed')
    setVisible(false)
  }

  async function submitCustomer(event) {
    event.preventDefault()
    setBusy(true)
    setError('')
    try {
      const data = Object.fromEntries(new FormData(event.currentTarget))
      data.active = true
      const created = await api('/customers', { method: 'POST', data })
      setCustomer(created)
      setStep(1)
    } catch (caught) {
      setError(caught.message)
    } finally {
      setBusy(false)
    }
  }

  async function submitProject(event) {
    event.preventDefault()
    setBusy(true)
    setError('')
    try {
      const data = Object.fromEntries(new FormData(event.currentTarget))
      data.customer_id = customer.id
      data.status = 'planning'
      const created = await api('/projects', { method: 'POST', data })
      setProject(created)
      setStep(2)
    } catch (caught) {
      setError(caught.message)
    } finally {
      setBusy(false)
    }
  }

  async function submitMilestone(event) {
    event.preventDefault()
    setBusy(true)
    setError('')
    try {
      const data = Object.fromEntries(new FormData(event.currentTarget))
      data.status = 'planning'
      await api(`/projects/${project.id}/milestones`, { method: 'POST', data })
      localStorage.setItem(storageKey, 'completed')
      setVisible(false)
      await refresh()
      openProject(project.id)
    } catch (caught) {
      setError(caught.message)
    } finally {
      setBusy(false)
    }
  }

  if (!visible) return null

  return <div className="onboarding-backdrop" role="presentation">
    <section className="onboarding" role="dialog" aria-modal="true" aria-labelledby="onboarding-title">
      <header className="onboarding-head">
        <div>
          <p className="overline">CONFIGURACIÓN INICIAL</p>
          <h2 id="onboarding-title">Empecemos tu primer flujo</h2>
        </div>
        <button className="onboarding-close" type="button" onClick={dismiss} aria-label="Cerrar asistente">×</button>
      </header>
      <ol className="onboarding-progress" aria-label="Progreso">
        {steps.map((item, index) => <li key={item.title} className={index === step ? 'current' : index < step ? 'done' : ''}>
          <span>{index < step ? '✓' : index + 1}</span>
          <b>{item.title}</b>
        </li>)}
      </ol>
      <div className="onboarding-body">
        <div className="onboarding-copy">
          <span className="tile-icon"><Icon name={step === 0 ? 'customers' : step === 1 ? 'projects' : 'panel'} /></span>
          <h3>{steps[step].title}</h3>
          <p>{steps[step].description}</p>
        </div>
        {error && <p className="alert" role="alert">{error}</p>}
        {step === 0 && <form className="form-grid" onSubmit={submitCustomer}>
          <label>Nombre o razón social<input name="name" maxLength={255} required /></label>
          <label>Persona de contacto<input name="contact_name" maxLength={255} /></label>
          <label>Correo electrónico<input name="email" type="email" maxLength={255} /></label>
          <label>Teléfono<input name="phone" type="tel" maxLength={30} required /></label>
          <button className="button primary" disabled={busy}>{busy ? 'Guardando…' : 'Crear cliente'}</button>
        </form>}
        {step === 1 && <form className="form-grid" onSubmit={submitProject}>
          <label>Nombre del proyecto<input name="name" maxLength={255} required /></label>
          <label>Responsable<input name="responsible" maxLength={255} /></label>
          <label>Tecnologías<input name="technologies" maxLength={255} /></label>
          <label>Fecha de inicio<input name="start_date" type="date" defaultValue={today()} /></label>
          <label>Fecha de entrega<input name="delivery_date" type="date" /></label>
          <button className="button primary" disabled={busy}>{busy ? 'Guardando…' : 'Crear proyecto'}</button>
        </form>}
        {step === 2 && <form className="form-grid" onSubmit={submitMilestone}>
          <label>Nombre de la entrega<input name="title" maxLength={120} required /></label>
          <label>Entrega prevista<input name="due_on" type="date" /></label>
          <label>Horas previstas<input name="planned_hours" type="number" min="0" max="100000" /></label>
          <button className="button primary" disabled={busy}>{busy ? 'Guardando…' : 'Completar configuración'}</button>
        </form>}
      </div>
      <footer className="onboarding-footer">
        <button className="button" type="button" onClick={dismiss}>Hacerlo más tarde</button>
        <span>Paso {step + 1} de 3</span>
      </footer>
    </section>
  </div>
}
