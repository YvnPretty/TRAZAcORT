import { useState } from 'react'
import { day, money } from './tracking'

const labels = {
  'hours.approved': 'Aprobación', 'hours.returned': 'Corrección solicitada', 'hours.reset': 'Revisión pendiente',
  'team.rate': 'Cambio de tarifa', 'milestone.created': 'Alta', 'milestone.updated': 'Actualización',
}

export function WorkLedger({ ledger }) {
  const [worker, setWorker] = useState('')
  if (!ledger) return null
  const names = new Map([...ledger.rows, ...ledger.history].map(r => [String(r.worker), r.name]))
  const chosen = r => !worker || String(r.worker) === worker
  const rows = ledger.rows.filter(chosen)
  const sum = list => list.reduce((n, r) => n + Number(r.hours), 0)
  return <section className="card tracking-card">
    <h2>Bitácora de horas</h2>
    {names.size > 1 && <label>Integrante<select value={worker} onChange={e => setWorker(e.target.value)}>
      <option value="">Todo el equipo</option>
      {[...names].map(([id, name]) => <option key={id} value={id}>{name}</option>)}
    </select></label>}
    <p><strong>{sum(rows)} h registradas</strong> · {sum(rows.filter(r => r.state === 'approved'))} h aprobadas</p>
    {ledger.rate > 0 && <p>Tarifa actual · {money(ledger.rate)} por hora</p>}
    {rows.map(r => <p key={r.stage + '-' + r.worker}><strong>{r.name}</strong> · {r.title} · {r.hours} h
      {r.rate > 0 && <> × {money(r.rate)} = {money(r.amount)} estimados</>}</p>)}
    <details><summary>Historial de cambios</summary>
      <ul>{ledger.history.filter(chosen).map(h => <li key={h.id + '-' + h.worker}>
        <strong>{labels[h.action]} · {h.name}</strong> · {h.title}
        {h.action !== 'team.rate' && <> · {h.from} → {h.hours} h</>}
        {h.rate > 0 && <> · {money(h.rate)}/h</>}
        {h.note && <p>{h.note}</p>}
        <div><small>{h.worked_on && <>Trabajo del {day(h.worked_on)} · </>}Registró {h.actor} · {h.at}</small></div>
      </li>)}</ul>
    </details>
  </section>
}
