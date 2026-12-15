import { useState } from 'react'
import { money } from './tracking'

import { paymentCurrencies } from './paymentCurrency'

const currencies = Object.keys(paymentCurrencies)
const scaled = (value, precision) => {
  const [whole, fraction = ''] = value.split('.')
  return BigInt(whole + fraction.padEnd(precision, '0'))
}

export function CurrencyCalculator() {
  const [from, setFrom] = useState('USD')
  const [to, setTo] = useState('MXN')
  const [result, setResult] = useState('')
  const select = (name, value, update) => <label>{name}<select value={value} onChange={e => {
    update(e.target.value); setResult('')
  }}>{currencies.map(c => <option key={c}>{c}</option>)}</select></label>
  const rate = (name, currency) => currency !== 'MXN' && <label>MXN por 1 {currency}
    <input name={name} required type="text" inputMode="decimal" pattern="[0-9]{1,3}(\.[0-9]{1,6})?" />
  </label>
  function convert(e) {
    e.preventDefault()
    const data = new FormData(e.currentTarget)
    const a = from === 'MXN' ? 1000000n : scaled(data.get('from_rate'), 6)
    const b = to === 'MXN' ? 1000000n : scaled(data.get('to_rate'), 6)
    if (a <= 0n || b <= 0n) return setResult('Usa un tipo de cambio mayor que cero.')
    const cents = scaled(data.get('amount'), 2)
    setResult(money((cents * a + b / 2n) / b, to))
  }
  return <details className="card tracking-card"><summary>Calculadora de divisas</summary>
    <p>Solo simulación. Introduce los tipos de cambio; no modifica el proyecto.</p>
    <form className="form-grid" onSubmit={convert} onInput={() => setResult('')}>
      {select('De', from, setFrom)}{select('A', to, setTo)}
      <label>Importe<input name="amount" inputMode="decimal" pattern="[0-9]{1,7}(\.[0-9]{1,2})?" required /></label>
      {rate('from_rate', from)}{rate('to_rate', to)}
      <button className="button" type="submit">Convertir</button>
      {result && <output aria-live="polite">{result}</output>}
    </form>
  </details>
}
