import { day, money } from './tracking'

export function BudgetItems({ rows, label = "Partidas guardadas de la versión base" }) {
  return <details className="tracking-event budget-items"><summary>{label} ({rows.length})</summary>
    <ul className="tracking-stages">{rows.map(row => <li key={row.id}><div><strong>{row.concept}</strong>
      <p>{day(row.occurred_on)} · {money(row.original_cents, row.currency)}
        {row.currency !== 'MXN' && (' · 1 ' + row.currency + ' = ' + row.rate_units / 1000000 + ' MXN')}
        {row.percent_units != null && (' · ' + row.percent_units / 100 + '% de ' + money(row.base_cents))}</p></div>
      <strong>{money(row.mxn_cents)}</strong></li>)}</ul>
    {!rows.length && <p>Sin costos ni recargos vigentes en esta versión.</p>}
  </details>
}
