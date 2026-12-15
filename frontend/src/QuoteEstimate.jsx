import { useEffect, useState } from 'react'
import { api } from './api'
import { money } from './tracking'
import { paymentCurrencies } from './paymentCurrency'
import './QuoteEstimate.css'

const blank = () => ({ role: '', hours: '', rate: '' })
const example = [
  ['Analista de negocio', 40, 250], ['Desarrollo frontend', 100, 300],
  ['Desarrollo backend', 120, 350], ['Diseño UX/UI', 40, 250],
  ['QA', 40, 250], ['Gestión del proyecto', 30, 300],
].map(([role, hours, rate]) => ({ role, hours: String(hours), rate: String(rate) }))
const exampleTerms = { currency: 'MXN', complexity: 'medium', overhead: '10', margin: '25' }
const initialTerms = { currency: 'MXN', complexity: 'low', overhead: '0', margin: '0' }
const whole = (value, min, max) => /^\d+$/.test(value) && Number(value) >= min && Number(value) <= max

export function QuoteEstimate() {
  const [lines, setLines] = useState(() => [blank()])
  const [terms, setTerms] = useState(initialTerms)
  const [sample, setSample] = useState(false)
  const [response, setResponse] = useState(null)
  const [attempt, setAttempt] = useState(0)
  const key = JSON.stringify({ lines, ...terms })
  const valid = lines.every(x => x.role.trim() && whole(x.hours, 1, 10000) &&
    /^\d{1,6}(?:\.\d{1,2})?$/.test(x.rate) && Number(x.rate) > 0 && Number(x.rate) <= 100000) &&
    whole(terms.overhead, 0, 100) && whole(terms.margin, 0, 95)
  const result = valid && response?.key === key && response?.attempt === attempt ? response : null

  useEffect(() => {
    if (!valid) return
    let current = true
    const timer = setTimeout(async () => {
      try {
        const value = await api('/quote-estimate', { method: 'POST', data: JSON.parse(key) })
        if (current) setResponse({ key, attempt, value })
      } catch (error) { if (current) setResponse({ key, attempt, error: error.message }) }
    }, 380)
    return () => { current = false; clearTimeout(timer) }
  }, [valid, key, attempt])

  function changeCurrency(currency) {
    if (currency === terms.currency) return
    setLines(rows => rows.map(row => ({ ...row, rate: '' })))
    setSample(false)
    term('currency', currency)
  }

  const update = (i, field, value) => setLines(rows => rows.map((row, j) => i === j ? { ...row, [field]: value } : row))
  const term = (name, value) => setTerms(previous => ({ ...previous, [name]: value }))
  const value = result?.value
  return <div className="tracking">
    <header className="card tracking-card">
      <p className="overline">VALUACIÓN COMERCIAL · {terms.currency}</p>
      <h1>Cotizador automático</h1>
      <p>Captura horas y tarifas por rol. La estimación no crea facturas, cobros ni cotizaciones enviadas al cliente.</p>
      <div className="tracking-actions">
        <button className="button" onClick={() => { setLines(example); setTerms(exampleTerms); setSample(true) }}>Cargar ejemplo del profesor</button>
        <button className="button" onClick={() => { setLines([blank()]); setTerms(initialTerms); setSample(false); setResponse(null) }}>Limpiar</button>
      </div>
      {sample && <p role="status">Ejemplo ilustrativo. Sustituye las horas y tarifas por sus cifras antes de presentarlo como valuación del equipo.</p>}
    </header>
    <section className="card tracking-card estimate-form">
      <h2>Mano de obra</h2>
      <label>Moneda del cálculo<select value={terms.currency} onChange={e => changeCurrency(e.target.value)}>
        {Object.entries(paymentCurrencies).map(([code, name]) => <option key={code} value={code}>{name} ({code})</option>)}
      </select></label>
      <p>Todas las tarifas deben estar en la moneda seleccionada. Cambiarla limpia las tarifas; no las convierte.</p>
      {lines.map((line, i) => <fieldset className="estimate-line" key={i}>
        <legend>Partida {i + 1}</legend>
        <label>Rol<input maxLength={80} value={line.role} onChange={e => update(i, 'role', e.target.value)} /></label>
        <label>Horas<input type="number" min={1} max={10000} step={1} value={line.hours} onChange={e => update(i, 'hours', e.target.value)} /></label>
        <label>Tarifa por hora ({terms.currency})<input type="number" min="0.01" max={100000} step="0.01" value={line.rate} onChange={e => update(i, 'rate', e.target.value)} /></label>
        <button className="button" aria-label={'Quitar partida ' + (i + 1)} disabled={lines.length === 1} onClick={() => setLines(rows => rows.filter((_, j) => j !== i))}>Quitar</button>
      </fieldset>)}
      <button className="button" disabled={lines.length >= 20} onClick={() => setLines(rows => [...rows, blank()])}>Agregar partida</button>
      <h2>Ajustes de precio</h2>
      <div className="estimate-terms">
        <label>Complejidad<select value={terms.complexity} onChange={e => term('complexity', e.target.value)}>
          <option value="low">Baja · sin ajuste</option><option value="medium">Media · +15%</option><option value="high">Alta · +30%</option>
        </select></label>
        <label>Costos indirectos (%)<input type="number" min={0} max={100} step={1} value={terms.overhead} onChange={e => term('overhead', e.target.value)} /></label>
        <label>Margen sobre precio (%)<input type="number" min={0} max={95} step={1} value={terms.margin} onChange={e => term('margin', e.target.value)} /></label>
      </div>
    </section>
    <section className="card tracking-card" aria-live="polite">
      <h2>Resultado antes de impuestos</h2>
      {!valid ? <p>Completa cada rol con horas enteras, tarifa positiva y porcentajes válidos.</p> : !result ? <p>Calculando…</p> :
        result.error ? <><p role="alert">{result.error}</p><button className="button" onClick={() => setAttempt(n => n + 1)}>Reintentar</button></> :
          <dl className="estimate-results">
            {value.lines.map((x, i) => <div key={i}><dt>{x.role} · {x.hours} h</dt><dd>{money(x.cost_cents, value.currency)}</dd></div>)}
            {[
              ['Costo directo', value.direct_cents], ['Costo ajustado por complejidad', value.adjusted_cents],
              ['Costos indirectos', value.overhead_cents], ['Costo total estimado', value.cost_cents],
              ['Utilidad proyectada', value.profit_cents], ['Precio comercial (' + value.currency + ')', value.price_cents],
            ].map(([label, amount]) => <div key={label}><dt>{label}</dt><dd>{money(amount, value.currency)}</dd></div>)}
          </dl>}
      <p>Precio = costo total ÷ (1 − margen). Con 25% de margen se divide entre 0.75; no se suma 25% al costo.</p>
    </section>
  </div>
}
