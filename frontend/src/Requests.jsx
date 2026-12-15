import { useEffect, useState } from 'react'
import { api, referenceData } from './api'
import { day, money } from './tracking'
import { calculateQuoteCurrency, paymentCurrencies } from './paymentCurrency'
import { ReferenceFields, References } from './References'
import './Requests.css'

const labels = {
  submitted: 'Por revisar', reviewing: 'En preparación', draft: 'Borrador',
  sent: 'Por decidir', changes: 'Cambios solicitados', accepted: 'Aceptada',
  assigned: 'Equipo asignado', started: 'En curso',
}
const phases = ['Solicitud', 'Revisión', 'Cotización', 'Decisión', 'Equipo', 'Inicio']
const progress = { submitted: 0, reviewing: 1, draft: 2, sent: 3, changes: 2, accepted: 3, assigned: 4, started: 5 }

export function Requests({ role, creating, openProject, onStart, problem }) {
  const client = role === 'cliente'
  const staff = ['colaborador', 'usuario'].includes(role)
  const [data, setData] = useState(null)
  const [selected, select] = useState(creating ? 'new' : null)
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
    {error && <p role="alert" className="alert">{error}</p>}
    {!data ? busy && <p role="status">Cargando solicitudes…</p> : selected === 'new' ?
      <form className="card request-form" onSubmit={e => { e.preventDefault(); save('', referenceData(e.currentTarget)) }}>
        <h2>Nuevo proyecto</h2>
        <label>Nombre del proyecto<input required name="title" maxLength="180" placeholder="Ej. Tienda en línea" /></label>
        <label>¿Qué necesitas?<textarea name="brief" required maxLength="4000" rows="5" placeholder="Describe quién lo usará, el objetivo y las funciones principales." /></label>
        <label>Entrega deseada (opcional)<input type="date" name="desired_on" min={data.today} /></label>
        <label>¿En qué moneda prefieres pagar?
          <select required name="payment_currency" defaultValue="" aria-describedby="payment-currency-help">
            <option value="" disabled>Selecciona una moneda</option>
            {Object.entries(paymentCurrencies).map(([code, name]) => <option key={code} value={code}>{name} ({code})</option>)}
          </select>
        </label>
        <p id="payment-currency-help">El importe se calculará en esta moneda cuando el equipo prepare la cotización. No se hará ningún cobro.</p>
        <ReferenceFields />
        <p>Un gestor revisará tu solicitud. Podrás consultar la cotización y pedir cambios aquí.</p>
        <div className="request-actions"><button disabled={busy} className="button primary">Enviar solicitud</button>
          <button disabled={busy} type="button" className="button" onClick={() => { select(null); setError('') }}>Cancelar</button></div>
      </form> : !item ? <div className="card empty">
        <h2>{staff ? 'Sin cotizaciones asignadas' : 'Sin solicitudes'}</h2>
        <p>{client ? 'Solicita tu primer proyecto para recibir una propuesta.' : staff ? 'Aquí aparecerán los encargos del gestor.' : 'Las solicitudes de los clientes aparecerán aquí.'}</p>
      </div> : <div className="request-layout">
        <nav aria-label="Lista de solicitudes">
          {data.requests.map(r => <button key={r.id} disabled={busy} aria-current={item.id === r.id} onClick={() => { select(r.id); setError('') }}>
            <small>#{r.id} · {r.customer}</small><strong>{r.title}</strong><span>{labels[r.status]}</span>
          </button>)}
        </nav>
        <RequestDetail key={item.id + '-' + item.revision} {...{ item, data, role, client, staff, save, busy, openProject }} />
      </div>}
  </section>
}

function Quote({ quote }) {
  return <section className="request-quote">
    <div className="request-actions"><strong>Versión {quote.version} · {labels[quote.status]}</strong><b>{money(quote.amount_cents, quote.currency)}</b></div>
    {quote.currency !== 'MXN' && quote.mxn_cents != null &&
      <small>Equivalente al cotizar: {money(quote.mxn_cents)} · {quote.rate_units / 1000000} MXN por 1 {quote.currency}</small>}
    <p>{quote.scope}</p>
    <small>Entrega propuesta · {day(quote.delivery_on)}</small>
    {quote.feedback && <p className="request-feedback"><strong>El cliente solicita cambios</strong><br />{quote.feedback}</p>}
  </section>
}

function RequestDetail({ item, data, role, client, staff, save, busy, openProject }) {
  const [teamChanged, setTeamChanged] = useState(false)
  const [decision, decide] = useState('')
  const { status, quotes, team } = item
  const [quote, ...previous] = quotes
  const manager = !client && !staff
  const expired = quote && quote.delivery_on < data.today && ['draft', 'sent', 'accepted', 'assigned'].includes(status)
  const preparing = ['reviewing', 'changes'].includes(status)
  const submit = step => e => {
    e.preventDefault()
    const form = new FormData(e.currentTarget)
    const fields = Object.fromEntries(form)
    if (step === 'assign') fields.team = form.getAll('team')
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
    <fieldset disabled={busy}>
      {expired && <p>La fecha de entrega ya pasó. Se necesita una nueva propuesta.</p>}
      {expired && manager && <button className="button" onClick={() => save('renew', {})}>Solicitar nueva cotización</button>}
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
      {status === 'accepted' && <p>Administración debe asignar el equipo de desarrollo.</p>}
      {status === 'assigned' && <p>Equipo asignado{manager && ' · ' + data.candidates.filter(c => team.includes(c.id)).map(c => c.name).join(', ')}. Falta iniciar el proyecto.</p>}
      {role === 'administrador' && ['accepted', 'assigned'].includes(status) && !expired &&
        <form className="request-form" onChange={() => setTeamChanged(true)} onSubmit={submit('assign')}>
          <div className="request-choices">{data.candidates.map(c => <label key={c.id}>
            <input type="checkbox" name="team" value={c.id} defaultChecked={team.includes(c.id)} />{c.name}</label>)}</div>
          <button className="button">{status === 'assigned' ? 'Actualizar equipo' : 'Asignar equipo'}</button>
        </form>}
      {teamChanged && status === 'assigned' && <p>Guarda los cambios del equipo antes de iniciar.</p>}
      {manager && status === 'assigned' && !expired && <button disabled={teamChanged} className="button primary" onClick={() => save('start', {})}>Iniciar proyecto</button>}
      {item.project_id && <button className="button primary" onClick={() => openProject(item.project_id)}>Abrir proyecto</button>}
      {client && status === 'submitted' && <p>Solicitud enviada. Un gestor revisará tu propuesta.</p>}
      {client && preparing && <p>El equipo está preparando tu cotización en {item.payment_currency}. El precio aparecerá aquí cuando la envíe.</p>}
      {!client && status === 'sent' && <p>En espera de la respuesta del cliente.</p>}
      {staff && status === 'draft' && <p>El gestor revisará tu cotización antes de enviarla al cliente.</p>}
    </fieldset>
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
