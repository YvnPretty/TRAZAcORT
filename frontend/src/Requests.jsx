import { GatewayPayments } from './GatewayPayments'
import { useEffect, useState } from 'react'
import { api } from './api'
import { day, money } from './tracking'
import { calculateQuoteCurrency, paymentCurrencies } from './paymentCurrency'
import { References } from './References'
import { InstantRequest } from './InstantRequest'
import { TrialCheckout } from './TrialCheckout'
import { AutoDeliveryPlan } from './AutoDeliveryPlan'
import { trialStatus } from './trialStatus'
import './Requests.css'

const labels = {
  submitted: 'Por revisar', reviewing: 'En preparación', draft: 'Borrador',
  sent: 'Por decidir', changes: 'Cambios solicitados', accepted: 'Aceptada',
  assigned: 'Equipo asignado', started: 'En curso',
}
const phases = ['Solicitud', 'Revisión', 'Cotización', 'Decisión', 'Equipo', 'Inicio']
const progress = { submitted: 0, reviewing: 1, draft: 2, sent: 3, changes: 2, accepted: 3, assigned: 4, started: 5 }

export function Requests({ role, creating, openProject, onStart, problem, paymentReturn }) {
  const client = role === 'cliente'
  const staff = ['colaborador', 'usuario'].includes(role)
  const [data, setData] = useState(null)
  const [selected, select] = useState(creating ? 'new' : paymentReturn?.id ?? null)
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(true)
  const [reload, setReload] = useState(0)
  const item = data?.requests.find(r => r.id === selected) ?? data?.requests[0]

  useEffect(() => {
    let active = true
    api('/requests').then(result => {
      if (active) setData(result)
    }).catch(e => {
      if (active) setError(e.message)
    }).finally(() => { if (active) setBusy(false) })
    return () => { active = false }
  }, [reload])

  function refresh() {
    setError('')
    setBusy(true)
    setReload(n => n + 1)
  }

  async function save(step, fields) {
    if (busy) return
    setBusy(true)
    setError('')
    try {
      const result = await api(step ? '/requests/' + item.id + '/' + step : '/requests', {
        method: 'POST', data: step ? { ...fields, revision: item.revision } : fields,
      })
      select(result.id)
      if (result.project_id) onStart?.()
      refresh()
    } catch (e) {
      if ([401, 419].includes(e.status)) problem(e)
      setError(e.message)
      setBusy(false)
    }
  }

  return <section className="requests">
    <header className="request-actions">
      <div><p className="overline">TRAZACOST · {staff ? 'DESARROLLO' : client ? 'CLIENTE' : 'GESTIÓN'}</p>
        <h1>{staff ? 'Cotizaciones' : client ? 'Mis solicitudes' : 'Solicitudes'}</h1></div>
      <button className="button" disabled={busy} onClick={refresh}>Actualizar</button>
      {client && selected !== 'new' && <button className="button primary" disabled={busy} onClick={() => { select('new'); setError('') }}>Solicitar proyecto</button>}
    </header>
    {paymentReturn && item?.id === paymentReturn.id && <p role="status">{paymentReturn.cancelled
      ? 'Volviste sin confirmar el pago. Puedes revisar su estado antes de volver a intentar.'
      : 'Volviste de Stripe. El cobro solo se registra cuando Stripe lo confirma.'}</p>}
    {error && <p role="alert" className="alert">{error}</p>}
    {selected === 'new' ?
      <InstantRequest today={data?.today} problem={problem} onCancel={() => { select(null); setError('') }}
        onAccepted={id => { select(id); refresh() }} /> : !data ? busy ? <p role="status">Cargando solicitudes…</p> :
        <button className="button" onClick={refresh}>Reintentar carga</button> : !item ? <div className="card empty">
        <h2>{staff ? 'Sin cotizaciones asignadas' : 'Sin solicitudes'}</h2>
        <p>{client ? 'Solicita tu primer proyecto para recibir una propuesta.' : staff ? 'Aquí aparecerán los encargos del gestor.' : 'Las solicitudes de los clientes aparecerán aquí.'}</p>
      </div> : <div className="request-layout">
        <nav aria-label="Lista de solicitudes">
          {data.requests.map(r => <button key={r.id} disabled={busy} aria-current={item.id === r.id} onClick={() => { select(r.id); setError('') }}>
            <small>#{r.id} · {r.customer}</small><strong>{r.title}</strong><span>{r.instant_payment ? trialStatus(r, role) : labels[r.status]}</span>
          </button>)}
        </nav>
        <RequestDetail key={item.id + '-' + item.revision} {...{ item, data, role, client, staff, save, busy, openProject, refresh, onStart }} />
      </div>}
  </section>
}

function Quote({ quote }) {
  return <section className="request-quote">
    <div className="request-actions"><strong>Versión {quote.version} · {labels[quote.status]}</strong><b>{money(quote.amount_cents, quote.currency)}</b></div>
    {quote.rate_on && <small> Tipo de cambio de referencia: BCE, {day(quote.rate_on)}.</small>}
    {quote.currency !== 'MXN' && quote.mxn_cents != null &&
      <small>Equivalente al cotizar: {money(quote.mxn_cents)} · {quote.rate_units / 1000000} MXN por 1 {quote.currency}</small>}
    <p>{quote.scope}</p>
    <small>Entrega propuesta · {day(quote.delivery_on)}</small>
    {quote.feedback && <p className="request-feedback"><strong>El cliente solicita cambios</strong><br />{quote.feedback}</p>}
  </section>
}

function RequestDetail({ item, data, role, client, staff, save, busy, openProject, refresh, onStart }) {
  const [decision, decide] = useState('')
  const { status, quotes, team } = item
  const [quote, ...previous] = quotes ?? []
  const manager = !client && !staff
  const expired = quote && quote.delivery_on < data.today && ['draft', 'sent', 'accepted', 'assigned'].includes(status)
  const preparing = ['reviewing', 'changes'].includes(status)
  const submit = step => e => {
    e.preventDefault()
    const form = new FormData(e.currentTarget)
    const fields = Object.fromEntries(form)
    if (step === 'respond') Object.assign(fields, { quote_id: quote.id, decision })
    save(step, fields)
  }
  return <article className="card request-detail">
    <div className="request-actions"><p className="overline">#{item.id} · {item.customer}</p>
      <span className={'badge ' + (progress[status] >= 4 || status === 'accepted' ? 'badge-active' : '')}>{labels[status]}</span></div>
    <h2>{item.title}</h2>
    <ol>{phases.map((phase, i) => <li key={phase} className={progress[status] >= i ? 'reached' : ''}>{phase}</li>)}</ol>
    <p>{item.brief}</p>
    <small>Moneda de pago solicitada · {paymentCurrencies[item.payment_currency]} ({item.payment_currency})</small>
    {item.desired_on && <small>Entrega deseada · {day(item.desired_on)}</small>}
    {manager && item.estimator && <small>Cotiza · {item.estimator}</small>}
    {(!staff || status !== "started") && <References path={`/requests/${item.id}/references`} client={client} />}
    {quote && <Quote quote={quote} />}
    {previous.length > 0 && <details><summary>Versiones anteriores ({previous.length})</summary>{previous.map(q => <Quote key={q.id} quote={q} />)}</details>}
    {item.instant_payment ? <TrialCheckout {...{item, quote, role, data, refresh, openProject, onStart}} /> : <fieldset disabled={busy}>
      {expired && <p>La fecha de entrega ya pasó. Se necesita una nueva propuesta.</p>}
      {expired && item.quoted_work?.length > 0 && <p>El cliente debe generar y aceptar una nueva cotización desde Solicitar proyecto.</p>}
      {expired && manager && !item.quoted_work?.length && <button className="button" onClick={() => save('renew', {})}>Solicitar nueva cotización</button>}
      {manager && (status === 'submitted' || preparing) && <form className="request-form" onSubmit={submit('review')}>
        <label>{preparing ? 'Cambiar responsable de la cotización' : '¿Quién preparará la cotización?'}
          <select required name="estimator_id" defaultValue=""><option value="" disabled>Selecciona un integrante</option>
            {data.candidates.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}</select></label>
        <button className="button primary" disabled={!data.candidates.length}>{preparing ? 'Reasignar cotización' : 'Encargar cotización'}</button>
      </form>}
      {staff && preparing && <QuoteDraft item={item} quote={quote} today={data.today} submit={submit('quote')} />}
      {manager && status === 'draft' && !expired && <button className="button primary" onClick={() => save('publish', {})}>Enviar al cliente</button>}
      {client && status === 'sent' && (!decision ? <div className="request-actions">
        {!expired && <button className="button primary" onClick={() => decide('accepted')}>Aceptar cotización</button>}
        <button className="button" onClick={() => decide('changes')}>Solicitar cambios</button>
      </div> : <form className="request-form" onSubmit={submit('respond')}>
        {decision === 'changes' ? <label>¿Qué quieres cambiar?<textarea required name="feedback" maxLength="2000" /></label> :
          <p>Confirmas el alcance de la versión {quote.version} por {money(quote.amount_cents, quote.currency)} con entrega el {day(quote.delivery_on)}.</p>}
        <div className="request-actions"><button className="button primary">{decision === 'changes' ? 'Enviar cambios' : 'Confirmar aceptación'}</button>
          <button type="button" className="button" onClick={() => decide('')}>Cancelar</button></div>
      </form>)}
      {quote && !staff && ['accepted', 'assigned', 'started'].includes(status) &&
        <GatewayPayments key={item.id} endpoint={'/requests/' + item.id + '/payments'} quoteId={quote.id} internal={!client} allowPay={client && !expired} />}
      {status === 'accepted' && <p>{item.delivery_manager_id || (client && item.delivery_manager_assigned) ? 'El gestor prepara el trabajo del equipo.' : 'Administración debe asignar al gestor responsable.'}</p>}
      {status === 'assigned' && <p>Equipo asignado{manager && ' · ' + data.candidates.filter(c => team.includes(c.id)).map(c => c.name).join(', ')}. Falta iniciar el proyecto.</p>}
      {role === 'administrador' && ['accepted', 'assigned'].includes(status) && !expired &&
        <form className="request-form" onSubmit={submit('deliver-manager')}>
          <label>Gestor responsable<select required name="manager_id" defaultValue={item.delivery_manager_id ?? ''}>
            <option value="">Selecciona un gestor activo</option>
            {data.managers.map(g => <option key={g.id} value={g.id}>{g.name}</option>)}
          </select></label>
          <button className="button primary" disabled={!data.managers.length}>Asignar gestor</button>
        </form>}
      {role === 'gestor' && item.delivery_manager_id && ['accepted', 'assigned'].includes(status) && !expired &&
        <AutoDeliveryPlan people={data.candidates} item={item} today={data.today} delivery={quote.delivery_on}
          save={fields => save('assign', fields)} />}
      {role === 'gestor' && item.delivery_tasks.length > 0 && status === 'assigned' && !expired &&
        <button className="button primary" onClick={() => save('start', {})}>Iniciar proyecto con estas tareas</button>}
      {item.project_id && <button className="button primary" onClick={() => openProject(item.project_id)}>Abrir proyecto</button>}
      {client && status === 'submitted' && <p>Solicitud enviada. Un gestor revisará tu propuesta.</p>}
      {client && preparing && <p>El equipo está preparando tu cotización en {item.payment_currency}. El precio aparecerá aquí cuando la envíe.</p>}
      {!client && status === 'sent' && <p>En espera de la respuesta del cliente.</p>}
      {staff && status === 'draft' && <p>El gestor revisará tu cotización antes de enviarla al cliente.</p>}
    </fieldset>}
  </article>
}

function QuoteDraft({ item, quote, today, submit }) {
  const prior = quote?.base_mxn_cents ?? quote?.mxn_cents ?? quote?.amount_cents
  const [base, setBase] = useState(prior == null ? '' : String(prior / 100))
  const [rate, setRate] = useState(quote?.rate_units ? String(quote.rate_units / 1000000) : '')
  const currency = item.payment_currency
  const amount = calculateQuoteCurrency(base, rate, currency)

  return <form className="request-form" onSubmit={submit}>
    <label>Alcance y entregables<textarea required maxLength="4000" name="scope" defaultValue={quote?.scope} /></label>
    <div className="request-pair">
      <label>Precio base (MXN)<input required name="base_amount_mxn" inputMode="decimal"
        pattern="[0-9]{1,10}([.][0-9]{1,2})?"
        value={base} onChange={e => setBase(e.target.value)} /></label>
      <label>Entrega propuesta<input required type="date" name="delivery_on" min={today}
        defaultValue={quote?.delivery_on || item.desired_on || ''} /></label>
    </div>
    {currency !== 'MXN' && <label>Tipo de cambio (MXN por 1 {currency})
      <input name="exchange_rate" required inputMode="decimal" pattern="[0-9]{1,3}([.][0-9]{1,6})?"
        value={rate} onChange={e => setRate(e.target.value)} />
      <small>Captura el tipo de cambio acordado. Se guarda con esta versión.</small>
    </label>}
    <output aria-live="polite">{amount === null ? 'Captura un precio base y, si aplica, un tipo de cambio válido.' :
      <>Total calculado para el cliente: <strong>{money(amount, currency)}</strong></>}</output>
    <button className="button primary" disabled={amount === null}>Enviar a revisión</button>
  </form>
}
