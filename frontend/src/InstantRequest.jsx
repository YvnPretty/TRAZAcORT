import { Installments } from './Installments'
import { useState } from 'react'
import { api, referenceData } from './api'
import { ReferenceFields } from './References'
import { paymentCurrencies } from './paymentCurrency'
import { money } from './tracking'

const types = [['site', 'Sitio informativo'], ['portal', 'Portal de clientes'], ['internal', 'Sistema de gestión']]
const features = [['accounts', 'Cuentas y roles'], ['catalog', 'Catálogo y búsqueda'],
  ['orders', 'Pedidos o reservaciones'], ['reports', 'Reportes y exportación'],
  ['integrations', 'Integración con otro servicio']]

export function InstantRequest({ today, onAccepted, onCancel, problem }) {
  const [step, go] = useState(1)
  const [draft, setDraft] = useState(null)
  const [currency, setCurrency] = useState('')
  const [estimate, setEstimate] = useState(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const { quote } = estimate ?? {}
  async function submit(action, selected = currency) {
    if (busy || !draft || !selected) return
    setBusy(true)
    setError('')
    const data = new FormData()
    for (const [key, value] of draft.entries()) data.append(key, value)
    data.set('payment_currency', selected)
    const rawLinks = data.get('reference_links')
    data.delete('reference_links')
    for (const link of (rawLinks ?? '').split(/\r?\n/).map(x => x.trim()).filter(Boolean)) data.append('links[]', link)
    if (action === 'confirm') data.set('proof', estimate.proof)
    try {
      const result = await api('/requests/automatic/' + action, { method: 'POST', data })
      if (action === 'preview') setEstimate(result)
      else onAccepted(result.id)
    } catch (failure) {
      if ([401, 419].includes(failure.status)) problem(failure)
      setError(failure.message)
    } finally { setBusy(false) }
  }
  const back = () => { setEstimate(null); setError(''); setCurrency(''); go(1) }
  return <section className="card request-detail">
    {error && <p role="alert" className="alert">{error}</p>}
    <div hidden={step !== 1}>
      <form className="request-form" onSubmit={e => {
        e.preventDefault(); setDraft(referenceData(e.currentTarget)); setError(''); go(2)
      }}>
        <p className="overline">PASO 1 DE 2 · ALCANCE Y REFERENCIAS</p>
        <h2>Cuéntanos tu proyecto</h2>
        <label>Nombre del proyecto<input name="title" required maxLength={180} /></label>
        <label>¿Qué necesitas?<textarea name="brief" required maxLength={3650} rows={4} /></label>
        <label>Tipo de proyecto<select name="project_type" required defaultValue="">
          <option value="" disabled>Elige un tipo</option>
          {types.map(([id, label]) => <option key={id} value={id}>{label}</option>)}
        </select></label>
        <fieldset className="request-choices"><legend>Funciones adicionales (opcional)</legend>
          {features.map(([id, label]) => <label key={id}><input type="checkbox" name="features[]" value={id} />{label}</label>)}
        </fieldset>
        <label>Fecha deseada de entrega (opcional)<input type="date" name="desired_on" min={today} /></label>
        <ReferenceFields />
        <label>Otros enlaces de referencia (opcional)<textarea name="reference_links" rows={3} maxLength={700}
          placeholder="Hasta tres enlaces https://, uno por línea" /></label>
        <p>Las referencias se guardan si continúas. El cálculo usa el tipo y las funciones marcadas; no pone precio al contenido de los archivos.</p>
        <div className="request-actions"><button className="button primary">Continuar a moneda</button>
          <button type="button" className="button" onClick={onCancel}>Cancelar</button></div>
      </form>
    </div>
    {step === 2 && <div className="request-form">
      <p className="overline">PASO 2 DE 2 · MONEDA Y COTIZACIÓN</p>
      <h2>¿En qué moneda prefieres pagar?</h2>
      <form className="request-form" onSubmit={e => { e.preventDefault(); submit('preview') }}>
        <label>Moneda<select required value={currency} disabled={busy} onChange={e => {
          setCurrency(e.target.value); setEstimate(null); setError('')
          if (e.target.value) submit('preview', e.target.value)
        }}>
          <option value="" disabled>Selecciona una moneda</option>
          {Object.entries(paymentCurrencies).map(([id, label]) => <option key={id} value={id}>{label} ({id})</option>)}
        </select></label>
        {error && !quote && <button className="button" disabled={busy || !currency}>Reintentar cotización</button>}
      </form>
      {busy && <p role="status">Calculando tu cotización…</p>}
      {quote && <section className="request-quote" aria-live="polite">
        <p className="overline">COTIZACIÓN AUTOMÁTICA</p>
        <h3>{money(quote.amount_cents, quote.currency)}</h3>
        <Installments cents={quote.amount_cents} currency={quote.currency} />
        <p>{quote.project_type} · {quote.hours} horas estimadas.</p>
        {quote.features?.length > 0 && <p>{quote.features.join(' · ')}</p>}
        {quote.currency !== 'MXN' && <small>Referencia BCE del {quote.rate_on}: {quote.rate_units / 1000000} MXN por 1 {quote.currency}.</small>}
        <p>Entrega propuesta: {quote.delivery_on}. Importe antes de impuestos.</p>
        <details><summary>Ver entregables incluidos</summary><ul>{quote.work_catalog?.map(t =>
          <li key={t.title}>{t.title} · {t.hours} h previstas</li>)}</ul></details>
      </section>}
      <div className="request-actions">
        {quote && <><button type="button" className="button primary" disabled={busy} onClick={() => go(4)}>Continuar al pago</button>
          <button type="button" className="button" disabled={busy} onClick={() => { setEstimate(null); setDraft(null); setError(''); go(3) }}>No, gracias</button></>}
        <button type="button" className="button" disabled={busy} onClick={back}>Volver a las referencias</button>
      </div>
    </div>}
    {step === 4 && quote && <section className="request-quote">
      <p className="overline">REVISIÓN DEL PAGO</p>
      <h2>{money(quote.amount_cents, quote.currency)}</h2>
        <Installments cents={quote.amount_cents} currency={quote.currency} />
      <p>Al aceptar se registra el alcance cotizado, el precio y la fecha de entrega para asignar al equipo. Después podrás revisar el método de pago. Aceptar no genera un cargo.</p>
      <div className="request-actions">
        <button className="button primary" disabled={busy} onClick={() => submit('confirm')}>Aceptar cotización</button>
        <button className="button" disabled={busy} onClick={() => { setError(''); go(2); submit('preview') }}>Volver a la cotización</button>
      </div>
    </section>}
    {step === 3 && <><h2>Gracias por cotizar</h2><p>No se guardó la solicitud ni se hizo un cargo.</p>
      <button className="button" onClick={onCancel}>Volver a mis solicitudes</button></>}
  </section>
}
