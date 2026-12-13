import { useEffect, useState } from 'react'
import { api } from './api'
import { money } from './tracking'
import { BudgetItems } from './BudgetItems'
import { BudgetCopySummary } from './BudgetCopySummary'
import { BudgetCsvDownload } from './BudgetCsvDownload'
import './BudgetVersions.css'

const fields = [['cost', 'Costos base'], ['surcharges', 'Recargos'], ['total_cost', 'Costo total']]
const versionName = row => 'V' + row.number + ' · ' + row.label
const dateTime = value => new Intl.DateTimeFormat('es-MX', {
  dateStyle: 'medium', timeStyle: 'short', timeZone: 'America/Mexico_City',
}).format(new Date(value.endsWith('Z') ? value : value.replace(' ', 'T') + 'Z'))

export function BudgetVersions({ id, totals, problem }) {
  const endpoint = '/projects/' + id + '/budget-versions'
  const [versions, setVersions] = useState(null)
  const [selected, setSelected] = useState('')
  const [compare, setCompare] = useState('current')
  const [detail, setDetail] = useState(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [targetDetail, setTargetDetail] = useState(null)
  const [targetError, setTargetError] = useState(null)
  useEffect(() => {
    if (compare === 'current') return
    let active = true
    api(endpoint + '/' + compare).then(row => { if (active) setTargetDetail(row) })
      .catch(e => { if (active) setTargetError({ id: compare, message: e.message }) })
    return () => { active = false }
  }, [compare, endpoint])
  const [detailError, setDetailError] = useState('')
  const [saved, setSaved] = useState('')
  const baseline = versions?.find(row => String(row.id) === selected)
  const other = versions?.find(row => String(row.id) === compare)
  const target = compare === 'current' ? totals : other?.totals
  useEffect(() => {
    let current = true
    api(endpoint).then(rows => {
      if (current) { setVersions(rows); setSelected(rows.length ? String(rows[0].id) : '') }
    }).catch(e => { if (current) setError(e.message) })
    return () => { current = false }
  }, [endpoint])
  useEffect(() => {
    if (!selected) return
    let current = true
    api(endpoint + '/' + selected).then(row => {
      if (current) { setDetail(row); setDetailError('') }
    }).catch(e => { if (current) setDetailError(e.message) })
    return () => { current = false }
  }, [endpoint, selected])

  async function save(e) {
    e.preventDefault()
    const form = e.currentTarget
    const data = Object.fromEntries(new FormData(form))
    setBusy(true); setError(''); setSaved('')
    try {
      const row = await api(endpoint, { method: 'POST', data })
      setVersions(all => [row, ...all]); setSelected(String(row.id)); setCompare('current')
      setDetail(row); setSaved('Se guardó la versión ' + row.number + '.'); form.reset()
    } catch (e) {
      setError(e.message)
      if ([401, 419].includes(e.status)) await problem(e)
    } finally { setBusy(false) }
  }

  const shown = String(detail?.id) === selected ? detail : null
  return <section className="card tracking-card budget-card">
    <p className="overline">CONTROL INTERNO · PRESUPUESTO</p>
    <h2>Versiones del presupuesto</h2>
    <p>Guarda los costos y recargos vigentes sin modificar los movimientos. No incluye facturas ni pagos.</p>
    <form className="form-grid" onSubmit={save}>
      <label>Nombre de la versión<input name="label" placeholder="Ej. Presupuesto aprobado" required maxLength={100} /></label>
      <label>Nota (opcional)<input name="note" placeholder="Ej. Se ajustó el costo de licencias" maxLength={300} /></label>
      <button className="button primary" disabled={busy || !versions}>{busy ? 'Guardando…' : 'Guardar versión actual'}</button>
    </form>
    {saved && <p role="status">{saved}</p>}
    {error && <p className="alert" role="alert">{error}</p>}
    {!versions && !error && <p role="status">Cargando versiones…</p>}
    {versions?.length === 0 && <p>Todavía no hay versiones guardadas.</p>}
    {baseline && <>
      <div className="form-grid budget-selectors">
        <label>Versión base<select value={selected} onChange={e => {
          setSelected(e.target.value); setDetailError('')
          if (compare === e.target.value) setCompare('current')
        }}>{versions.map(row => <option key={row.id} value={row.id}>{versionName(row)}</option>)}</select></label>
        <label>Comparar con<select value={compare} onChange={e => setCompare(e.target.value)}>
          <option value="current">Presupuesto actual</option>
          {versions.filter(row => String(row.id) !== selected)
            .map(row => <option key={row.id} value={row.id}>{versionName(row)}</option>)}
        </select></label>
        {other && <button className="button" type="button" onClick={() => {
          setSelected(compare); setCompare(selected); setDetailError('')
        }}>Intercambiar las versiones</button>}
      </div>
      <p className="tracking-muted">Versión {baseline.number} guardada por {baseline.actor} · {dateTime(baseline.created_at)}</p>
      {other && <p className="tracking-muted">Comparada con V{other.number} · {other.label} · por {other.actor}
        {' · '}{dateTime(other.created_at)}</p>}
      {shown?.note && <p>{shown.note}</p>}
      {target && <div className="table-wrap"><table><caption>Comparación de totales en pesos mexicanos</caption>
        <thead><tr><th>Concepto</th><th>Versión base</th><th>Comparación</th><th>Variación</th></tr></thead>
        <tbody>{fields.map(([key, label]) => {
          const delta = target[key] - baseline.totals[key]
          return <tr key={key}><th scope="row">{label}</th><td>{money(baseline.totals[key])}</td>
            <td>{money(target[key])}</td><td>{delta === 0 ? 'Sin cambio' : <>
              {delta > 0 ? 'Aumento: ' : 'Reducción: '}{money(Math.abs(delta))}
            </>}</td></tr>
        })}</tbody>
      </table></div>}
      {target && <BudgetCopySummary key={selected + ':' + compare} base={baseline} target={target}
        targetLabel={other ? versionName(other) : 'Presupuesto actual'} />}
      {target && <BudgetCsvDownload endpoint={endpoint + '/' + selected + '/comparison.csv'} compare={compare} />}
      {detailError ? <p className="alert" role="alert">{detailError}</p>
        : shown ? <BudgetItems rows={shown.items} /> : <p role="status">Cargando partidas de la versión…</p>}
      {other && (String(targetDetail?.id) === compare
        ? <BudgetItems rows={targetDetail.items} label={'Partidas de V' + other.number} />
        : targetError?.id === compare ? <p role="alert">{targetError.message}</p>
          : <p role="status">Cargando partidas de la comparación…</p>)}
    </>}
  </section>
}

