import { useState } from 'react'
import { kinds, stageNames, today } from './tracking'

export function MovementForm({ save, busy }) {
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
    <label>Fecha del movimiento<input name="occurred_on" type="date" max={today()} defaultValue={today()} required /></label>
    {kind === 'surcharge' ? <><label>Porcentaje (%)<input name="percent" type="number" step=".01" min=".01" max="100" required /></label>
      <p>Se aplica a los costos base acumulados al registrar el recargo. No se suma a la facturación.</p></>
      : <><label>Moneda<select name="currency" value={currency} onChange={e => changeCurrency(e.target.value)}>
        {['MXN', 'USD', 'EUR', 'CAD', 'GBP'].map(code => <option key={code}>{code}</option>)}
      </select></label>
      <label>Importe original<input name="amount" type="number" step=".01" min=".01" max="9999999.99" required /></label>
      {currency !== 'MXN' && <label>Tipo de cambio: MXN por 1 {currency}
        <input name="exchange_rate" type="number" step=".000001" min=".000001" max="999.999999" required />
      </label>}</>}
    <button className="button primary" disabled={busy}>{busy ? 'Guardando…' : 'Registrar movimiento'}</button>
  </form>
}

export function MilestoneForm({ milestone, save, busy, cancel }) {
  const [status, changeStatus] = useState(milestone?.status || 'planning')
  async function submit(e) {
    e.preventDefault()
    const data = Object.fromEntries(new FormData(e.currentTarget))
    if (await save('/milestones' + (milestone ? '/' + milestone.id : ''), milestone ? 'PATCH' : 'POST', data)) cancel()
  }
  return <form className="form-grid" onSubmit={submit}>
    <label>Nombre de la etapa<input name="title" maxLength={120} defaultValue={milestone?.title} required /></label>
    <label>Estado de la etapa<select name="status" value={status} onChange={e => changeStatus(e.target.value)}>
      {Object.entries(stageNames).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
    </select></label>
    <label>Entrega prevista<input name="due_on" type="date" defaultValue={milestone?.due_on} /></label>
    {status === 'completed' && <label>Fecha real de entrega<input name="completed_on" type="date" max={today()} defaultValue={milestone?.completed_on || today()} required /></label>}
    <label>Horas previstas<input name="planned_hours" type="number" min="0" max="100000" defaultValue={milestone?.planned_hours} /></label>
    <label>Horas reales<input name="actual_hours" type="number" min="0" max="100000" defaultValue={milestone?.actual_hours} /></label>
    <button className="button primary" disabled={busy}>{busy ? 'Guardando…' : 'Guardar etapa'}</button>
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
