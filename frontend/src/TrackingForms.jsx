import { paymentCurrencies } from './paymentCurrency'
import { useState } from 'react'
import { kinds, stageNames, today } from './tracking'

export function MovementForm({ save, busy, technologies }) {
  const [kind, changeKind] = useState('cost')
  const [currency, changeCurrency] = useState('MXN')
  const submit = async e => {
    e.preventDefault()
    const form = e.currentTarget
    if (await save('/movements', 'POST', Object.fromEntries(new FormData(form)))) {
      form.reset(); changeKind('cost'); changeCurrency('MXN')
    }
  }
  return <form className="form-grid" onSubmit={submit}>
    <label>Tipo<select name="kind" value={kind} onChange={e => changeKind(e.target.value)}>
      {Object.entries(kinds).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
    </select></label>
    <label>Concepto o referencia<input name="concept" maxLength={180} required /></label>
    {kind === 'cost' && <label>Tecnología o servicio (opcional)
      <input list="project-technologies" name="technology" maxLength={80} placeholder="Ej. alojamiento o licencia" />
      <datalist id="project-technologies">{technologies?.split(/[,;]/).map((t,i) => <option key={i} value={t.trim()} />)}</datalist>
    </label>}
    <label>Fecha del movimiento<input name="occurred_on" type="date" max={today()} defaultValue={today()} required /></label>
    {kind === 'surcharge' ? <><label>Porcentaje (%)<input name="percent" type="number" step=".01" min=".01" max="100" required /></label>
      <p>Se aplica a los costos base acumulados al registrar el recargo. No se suma a la facturación.</p></>
      : <><label>Moneda<select name="currency" value={currency} onChange={e => changeCurrency(e.target.value)}>
        {Object.keys(paymentCurrencies).map(code => <option key={code}>{code}</option>)}
      </select></label>
      <label>Importe original<input name="amount" type="number" step=".01" min=".01" max="9999999.99" required /></label>
      {currency !== 'MXN' && <label>Tipo de cambio: MXN por 1 {currency}
        <input name="exchange_rate" type="number" step=".000001" min=".000001" max="999.999999" required />
      </label>}</>}
    <button className="button primary" disabled={busy}>{busy ? 'Guardando…' : 'Registrar movimiento'}</button>
  </form>
}

export function MilestoneForm({ milestone, save, busy, cancel, workers = [], member, canAssign = false }) {
  const prior = milestone?.labor ?? []
  const people = new Map([...workers, ...prior].map(w => [w.id, w.name]))
  if (member) people.set(member, 'Mis horas')
  const [hours, setHours] = useState(() => Object.fromEntries(prior.map(w => [w.id, w.hours])))
  const sum = Object.values(hours).reduce((n, v) => n + Number(v), 0)
  const [capture, setCapture] = useState(Boolean(prior.length || member || (workers.length && milestone?.actual_hours == null)))

  const [status, changeStatus] = useState(milestone?.status || 'planning')
  async function submit(e) {
    e.preventDefault()
    const data = Object.fromEntries(new FormData(e.currentTarget))
    if (capture) {
      if (milestone?.actual_hours > 0 && !prior.length && !Object.values(hours).some(v => v !== '')) return
      data.workers = Object.entries(hours).filter(([, h]) => Number(h) > 0).map(([id, h]) => ({ id: Number(id), hours: Number(h) }))
      data.actual_hours = sum || (Object.values(hours).some(v => v !== '') ? 0 : null)
    }
    if (await save('/milestones' + (milestone ? '/' + milestone.id : ''), milestone ? 'PATCH' : 'POST', data)) cancel()
  }
  return <form className="form-grid" onSubmit={submit}>
    {milestone && <input type="hidden" name="revision" value={milestone.revision} />}
    {milestone?.hours_decision === 'approved' && <p>Modificar el título o las horas invalidará la aprobación.</p>}
    {milestone?.review_reason && <p>Corrección solicitada · {milestone.review_reason}</p>}
    <label>Nombre de la etapa<input name="title" maxLength={120} defaultValue={milestone?.title} required /></label>
    <label>Estado de la etapa<select name="status" value={status} onChange={e => changeStatus(e.target.value)}>
      {Object.entries(stageNames).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
    </select></label>
    {canAssign && <label>Responsable de la etapa<select name="assignee_id" defaultValue={milestone?.assignee_id ?? ''}>
      <option value="">Sin asignar</option>
      {workers.map(person => <option key={person.id} value={person.id}>{person.name}</option>)}
    </select></label>}
    <label>Entrega prevista<input name="due_on" type="date" defaultValue={milestone?.due_on} /></label>
    {status === 'completed' && <label>Fecha real de entrega<input name="completed_on" type="date" max={today()} defaultValue={milestone?.completed_on || today()} required /></label>}
    <label>Horas previstas<input name="planned_hours" type="number" min="0" max="100000" defaultValue={milestone?.planned_hours} /></label>
    {!capture && <label>Horas reales<input name="actual_hours" type="number" min="0" max="100000" defaultValue={milestone?.actual_hours} /></label>}
    {!capture && people.size > 0 && <button type="button" className="button" onClick={() => setCapture(true)}>Distribuir horas por integrante</button>}
    {capture && <fieldset className="hour-split"><legend>Horas reales por integrante</legend>
      {[...people].map(([id, name]) => <label key={id}>{name}
        <input type="number" value={hours[id] ?? ''} min="0" max="100000" disabled={!!member && id !== member}
          onChange={e => setHours({ ...hours, [id]: e.target.value })} /></label>)}
      <strong>{sum} h en total{milestone?.actual_hours != null && ' · Antes ' + milestone.actual_hours + ' h'}</strong>
    </fieldset>}
    {capture && <>
      <p>Registra el total acumulado de horas de esta etapa. La bitácora conservará los cambios.</p>
      <label>Fecha de trabajo<input type="date" name="worked_on" max={today()} defaultValue={today()} /></label>
      <label>Actividad realizada<textarea name="work_note" rows="2" maxLength="300" placeholder="¿Qué hiciste durante estas horas?" /></label>
    </>}
    {capture && !prior.length && milestone?.actual_hours > 0 && <p>Distribuye las horas anteriores antes de guardar. Para retirarlas, escribe cero.</p>}
    <button className="button primary" disabled={busy || (capture && !prior.length && milestone?.actual_hours > 0 && !Object.values(hours).some(v => v !== ''))}>{busy ? 'Guardando…' : 'Guardar etapa'}</button>
    {milestone && <button className="button" type="button" disabled={busy} onClick={cancel}>Cancelar edición</button>}
  </form>
}

export function VoidForm({ row, save, busy, cancel }) {
  async function submit(e) {
    e.preventDefault()
    if (await save('/movements/' + row.id + '/void', 'POST', Object.fromEntries(new FormData(e.currentTarget)))) cancel()
  }

  return <form className="form-grid" onSubmit={submit}>
    <h2>Anular movimiento</h2><p>{row.concept}. Se excluye del saldo y queda en el historial.</p>
    <label>Motivo de la anulación<input name="reason" required maxLength={180} /></label>
    <button className="button primary" disabled={busy}>Confirmar anulación</button>
    <button className="button" type="button" disabled={busy} onClick={cancel}>Cancelar</button>
  </form>
}
