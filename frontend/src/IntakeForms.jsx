import { useState } from 'react'

import { mxn } from './intakeMoney'

const cents = value => value === '' ? null : Math.round(Number(value) * 100)

export function NewIntake({ submit, busy }) {
  return <form className="form-grid" onSubmit={event => {
    event.preventDefault()
    const data = Object.fromEntries(new FormData(event.currentTarget))
    submit('', { ...data, desired_delivery: data.desired_delivery || null, budget_cents: cents(data.budget_cents) }, 'Solicitud enviada.')
  }}>
    <label>Nombre del proyecto<input name="title" required maxLength={160} /></label>
    <label>¿Qué necesitas?<textarea name="description" required maxLength={4000} rows={4} /></label>
    <label>Fecha deseada (opcional)<input name="desired_delivery" type="date" /></label>
    <label>Presupuesto aproximado en MXN (opcional)<input name="budget_cents" type="number" min="0" max="999999999.99" step="0.01" /></label>
    <button className="button primary" disabled={busy}>Enviar solicitud</button>
  </form>
}

export function QuoteForm({ row, submit, busy }) {
  return <form className="form-grid" onSubmit={event => {
    event.preventDefault()
    const data = Object.fromEntries(new FormData(event.currentTarget))
    submit('/' + row.id + '/quote', { ...data, quote_cents: cents(data.quote_cents), advance_cents: cents(data.advance_cents) }, 'Cotización enviada al portal.')
  }}>
    <label>Alcance y entregables<textarea name="scope" required maxLength={4000} defaultValue={row.scope || ''} /></label>
    <label>Total en MXN<input name="quote_cents" type="number" step="0.01" min="0.01" max="999999999.99" required defaultValue={row.quote_cents == null ? '' : row.quote_cents / 100} /></label>
    <label>Anticipo en MXN<input name="advance_cents" type="number" step="0.01" min="0" max="999999999.99" required defaultValue={(row.advance_cents ?? 0) / 100} /></label>
    <label>Calendario y condiciones de pago<textarea name="payment_terms" required maxLength={2000} defaultValue={row.payment_terms || ''} /></label>
    <button className="button primary" disabled={busy}>Enviar cotización</button>
  </form>
}

export function QuoteDecision({ row, submit, busy }) {
  const [confirming, setConfirming] = useState(false)
  const path = '/' + row.id + '/decision'
  const version = { quote_version: row.quote_version }
  return <div className="intake-actions">
    {confirming ? <div className="tracking-actions">
      <p>Al aceptar, se abre un proyecto. No se realizará ningún cobro.</p>
      <button className="button primary" disabled={busy} onClick={() => submit(path, { ...version, decision: 'accept' }, 'Cotización aceptada. El proyecto ya aparece en Mis proyectos.')}>Confirmar aceptación</button>
      <button className="button" disabled={busy} onClick={() => setConfirming(false)}>Cancelar</button>
    </div> : <button className="button primary" disabled={busy} onClick={() => setConfirming(true)}>Aceptar cotización</button>}
    <form className="form-grid" onSubmit={event => {
      event.preventDefault()
      submit(path, { ...version, decision: 'revise', notes: new FormData(event.currentTarget).get('notes') }, 'Solicitud de ajustes enviada.')
    }}>
      <label>¿Qué habría que cambiar?<textarea name="notes" required maxLength={2000} /></label>
      <button className="button" disabled={busy}>Pedir ajustes</button>
    </form>
  </div>
}

export function Agreement({ value }) {
  return <section className="card tracking-card intake-record">
    <p className="overline">COTIZACIÓN ACEPTADA · V{value.quote_version}</p>
    <h2>{mxn(value.quote_cents)} MXN acordados</h2>
    <p>Anticipo acordado: {mxn(value.advance_cents)} MXN. No equivale a pago recibido.</p>
    <p>{value.scope}</p><p>{value.payment_terms}</p>
  </section>
}
