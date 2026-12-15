import { useState } from 'react'
import { hoursState, hoursSummary, reviewLabels } from './hours'
import { day, money } from './tracking'
import './HoursReview.css'

function ReviewActions({ stage, busy, save, edit }) {
  const [decision, choose] = useState('')
  async function submit(event) {
    event.preventDefault()
    const reason = new FormData(event.currentTarget).get('reason')?.trim()
    await save('/milestones/' + stage.id + '/review', 'POST', { revision: stage.revision, decision, reason })
  }
  const missing = stage.actual_hours > 0 && (!stage.labor.length || stage.labor.some(w => !w.hourly_cents))
  if (!decision) return <div className="tracking-actions">
    {missing ? <><span>Falta distribuir horas o configurar tarifas en Rentabilidad.</span>
      <button className="button" disabled={busy} onClick={() => edit(stage)}>Editar etapa</button></>
      : <button className="button primary" disabled={busy} onClick={() => choose('approved')}>Aprobar horas</button>}
    <button className="button" disabled={busy} onClick={() => choose('returned')}>Pedir corrección</button>
  </div>
  return <form onSubmit={submit} className="hours-confirm">
    {decision === 'returned' ? <label>¿Qué debe corregir el equipo?
      <textarea name="reason" rows="2" maxLength={500} required /></label>
      : <strong>¿Aprobar {stage.actual_hours} h de {stage.title}?</strong>}
    <div className="tracking-actions">
      <button className="button primary" disabled={busy}>{busy ? 'Guardando…' : decision === 'approved' ? 'Confirmar aprobación' : 'Enviar corrección'}</button>
      <button className="button" disabled={busy} type="button" onClick={() => choose('')}>Cancelar</button>
    </div>
  </form>
}

export function HoursReview({ stages, canReview, edit, save, busy }) {
  const [filter, setFilter] = useState('all')
  const totals = hoursSummary(stages)
  const active = stages.filter(s => s.status !== 'cancelled')
  const visible = active.filter(s => filter === 'all' || hoursState(s) === filter)
  const percentage = totals.recorded ? Math.floor(100 * totals.approved / totals.recorded) : 0
  return <section className="card tracking-card hours">
    <div className="hours-header"><div><p className="overline">CONTROL INTERNO</p><h2>Horas por etapa</h2></div>
      <label>Mostrar <select value={filter} onChange={e => setFilter(e.target.value)}>
        <option value="all">Todas las etapas</option>
        {Object.entries(reviewLabels).map(([key, label]) => <option key={key} value={key}>{label} ({active.filter(s => hoursState(s) === key).length})</option>)}
      </select></label>
    </div>
    <dl className="tracking-totals">{['recorded', 'approved', 'pending', 'returned'].map(key =>
      <div key={key}><dt>{reviewLabels[key] || 'Registradas'}</dt><dd>{totals[key].toLocaleString('es-MX')} h</dd></div>)}</dl>
    {totals.recorded > 0 && <div className="hours-progress"><progress aria-label="Horas aprobadas" max={totals.recorded} value={totals.approved} />{percentage}% aprobado</div>}
    <p className="tracking-muted">Se excluyen las etapas canceladas. La aprobación registra mano de obra interna sin facturar al cliente.</p>
    {!visible.length && <p role="status">{!active.length ? 'Agrega una etapa en Seguimiento para empezar.' : 'No hay etapas con este filtro.'}</p>}
    {visible.map(stage => {
      const state = hoursState(stage)
      const delta = stage.actual_hours != null && stage.planned_hours != null ? stage.actual_hours - stage.planned_hours : null
      return <article key={stage.id + '-' + stage.revision}>
        <div className="hours-header"><h3>{stage.title}</h3><span className={'hours-badge ' + state}>{reviewLabels[state]}</span></div>
        <p>{stage.planned_hours ?? '—'} h previstas · <strong>{stage.actual_hours ?? '—'} h reales</strong>
          {delta != null && <span className={delta > 0 ? 'hours-over' : ''}> · {delta === 0 ? 'Según lo previsto' : Math.abs(delta) + ' h ' + (delta > 0 ? 'por encima' : 'por debajo')}</span>}</p>
        {stage.labor.map(w => <div className="cost-line" key={w.id}><span>{w.name} · {w.hours} h</span>
          {canReview && <b>{w.hourly_cents ? money(w.hourly_cents * w.hours) : 'Sin tarifa'}</b>}</div>)}
        {stage.reviewer && <p className="tracking-muted">Revisión de {stage.reviewer} · {day(stage.reviewed_at.slice(0, 10))}</p>}
        {stage.review_reason && <blockquote>{stage.review_reason}</blockquote>}
        {canReview && state === 'pending' ? <ReviewActions {...{ stage, busy, save, edit }} /> :
          state !== 'approved' && <button className="button" disabled={busy} onClick={() => edit(stage)}>{state === 'returned' ? 'Corregir etapa' : 'Editar etapa'}</button>}
      </article>
    })}
  </section>
}
