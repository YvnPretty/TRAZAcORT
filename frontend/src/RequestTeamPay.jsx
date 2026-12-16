import { useState } from 'react'
import { money } from './tracking'

const decimals = v => v == null ? '' : String(v / 100)
const estimate = (h, r) => {
  const hours = Math.round(Number(h) * 100)
  const rate = Math.round(Number(r) * 100)
  return Number.isFinite(hours * rate) && hours > 0 && rate > 0 ? Math.floor((hours * rate + 50) / 100) : null
}

export function RequestTeamPay({ candidates, team, prior, busy, onSave, onChange }) {
  const [chosen, setChosen] = useState(() => new Set(team.map(Number)))
  const [rows, setRows] = useState(() => Object.fromEntries(prior.map(r => [r.user_id, {
    hours: decimals(r.hours_hundredths), rate: decimals(r.hourly_cents),
  }])))
  const set = (id, k, v) => setRows(prev => ({ ...prev, [id]: { ...prev[id], [k]: v } }))
  return <form className="request-form" onChange={onChange} onSubmit={e => {
    e.preventDefault()
    const members = candidates.filter(c => chosen.has(c.id))
    onSave({ team: members.map(c => c.id), pay_plan: members.map(c => ({
      user_id: c.id, hours: rows[c.id]?.hours, rate: rows[c.id]?.rate,
    })) })
  }}>
    <h3>Equipo y monto previsto por persona</h3>
    <p>Confidencial. TrazaCost multiplica las horas planeadas por la tarifa en MXN.
      Cada persona verá solo su monto previsto, sin liberar dinero hasta registrar un cobro.</p>
    {candidates.map(c => {
      const picked = chosen.has(c.id)
      const { hours = '', rate = '' } = rows[c.id] ?? {}
      const cents = estimate(hours, rate)
      return <fieldset className="request-form" key={c.id}>
        <label><input type="checkbox" checked={picked} onChange={e => {
          const next = new Set(chosen)
          if (e.target.checked) next.add(c.id)
          else next.delete(c.id)
          setChosen(next)
        }} /> {c.name}</label>
        {picked && <><div className="request-pair">
          <label>Horas planeadas<input required type="number" min=".01" max="9999.99" step=".01"
            value={hours} onChange={e => set(c.id, 'hours', e.target.value)} /></label>
          <label>Tarifa por hora (MXN)<input required type="number" min=".01" max="99999.99" step=".01"
            value={rate} onChange={e => set(c.id, 'rate', e.target.value)} /></label>
        </div><output>{cents === null ? 'Escribe horas y tarifa.' : <>Monto previsto: <strong>{money(cents)}</strong></>}</output></>}
      </fieldset>
    })}
    <button className="button primary" disabled={busy || !candidates.some(c => chosen.has(c.id))}>
      Guardar equipo y pagos previstos
    </button>
  </form>
}
