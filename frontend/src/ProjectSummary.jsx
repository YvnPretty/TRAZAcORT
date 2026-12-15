import { day, kinds, money, stageNames } from './tracking'
import './Tracking.css'

export function Totals({ totals, internal }) {
  const fields = [
    ...(internal ? [['cost', 'Costos base'], ['surcharges', 'Recargos'], ['total_cost', 'Costo total']] : []),
    ['invoiced', 'Facturado'], ['advances', 'Anticipos'], ['payments', 'Otros pagos'],
    ['collected', 'Total cobrado'], ['balance', 'Saldo pendiente'],
    ...(totals.credit > 0 ? [['credit', 'Crédito a favor']] : []),
  ]
  return <dl className="tracking-totals">{fields.map(([key, label]) => <div key={key}>
    <dt>{label}</dt><dd>{money(totals[key])}</dd></div>)}</dl>
}

export function MilestoneList({ milestones, edit }) {
  const open = milestones.filter(m => m.status !== 'cancelled')
  const completed = open.filter(m => m.status === 'completed').length
  const next = open.filter(m => m.status !== 'completed' && m.due_on)
    .sort((a, b) => a.due_on.localeCompare(b.due_on))[0]
  return <><p className="tracking-muted">{completed} de {open.length} etapas entregadas</p>
    {open.length > 0 && <progress max={open.length} value={completed} aria-label="Avance por etapas" />}
    {next && <p><strong>Próxima entrega:</strong> {next.title} · {day(next.due_on)}</p>}
    {milestones.length === 0 ? <p>Aún no hay etapas registradas.</p> : <ul className="tracking-stages">
      {milestones.map(m => <li key={m.id}><div><strong>{m.title}{m.assignee_name && <small> · {m.assignee_name}</small>}</strong>
        <p>{stageNames[m.status]} · Entrega prevista: {day(m.due_on)}</p>
        {m.completed_on && <p>Entregada el {day(m.completed_on)}</p>}
        {edit && <p>{m.planned_hours ?? '—'} h previstas · {m.actual_hours ?? '—'} h reales</p>}
      </div>{edit && <button type="button" className="button" onClick={() => edit(m)}>Editar etapa</button>}</li>)}
    </ul>}</>
}

export function Movements({ rows, internal, selectVoid }) {
  if (!rows.length) return <p>Todavía no hay movimientos registrados.</p>
  return <div className="table-wrap"><table><thead><tr>
    <th>Fecha y tipo</th>{internal && <th>Concepto</th>}<th>Importe original</th><th>Equivalente MXN</th>{internal && <th>Estado</th>}
  </tr></thead><tbody>{rows.map(r => <tr key={r.id}>
    <td>{day(r.occurred_on)}<br />{kinds[r.kind]}</td>
    {internal && <td>{r.concept}{r.technology && <small> · {r.technology}</small>}{r.percent_units != null && <><br />{r.percent_units / 100}% de {money(r.base_cents)}</>}</td>}
    <td>{money(r.original_cents, r.currency)}{r.currency !== 'MXN' && <><br />1 {r.currency} = {r.rate_units / 1000000} MXN</>}</td>
    <td>{money(r.mxn_cents)}</td>{internal && <td>{r.voided_at
      ? <span>Anulado: {r.void_reason}</span>
      : r.labor_stage_id ? <span>Mano de obra · Etapa #{r.labor_stage_id}</span>
      : <button type="button" className="button" onClick={() => selectVoid(r)} aria-label={'Anular: ' + r.concept}>Anular</button>}</td>}
  </tr>)}</tbody></table></div>
}
