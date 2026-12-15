import { useEffect, useState } from 'react'
import { paymentCurrencies } from './paymentCurrency'
import { money } from './tracking'
import './AtlasPreview.css'

export function AtlasPreview() {
  const [sample, setSample] = useState(null)
  const [state, setState] = useState('loading')
  const [currency, choose] = useState('')
  const [chosen, confirm] = useState('')
  const [check, retry] = useState(0)

  useEffect(() => {
    const ctrl = new AbortController()
    fetch('/api/atlas-preview', { signal: ctrl.signal, cache: 'no-store' })
      .then(async res => {
        const body = await res.json()
        if (!res.ok || body.status !== 'connected') throw new Error()
        setSample(body.data)
        setState('ready')
      })
      .catch(() => { if (!ctrl.signal.aborted) setState('error') })
    return () => ctrl.abort()
  }, [check])

  return <main className="atlas-preview">
    <header>
      <p className="atlas-eyebrow">TRAZACOST / LABORATORIO</p>
      <h1>Una moneda, desde el primer acuerdo.</h1>
      <p>Prueba el paso de pago antes de pedir una cotización. Esta vista no registra solicitudes ni cobra.</p>
    </header>
    <div className="atlas-grid">
      <form className="atlas-card" onSubmit={e => { e.preventDefault(); confirm(currency) }}>
        <p className="atlas-eyebrow">01 · VISTA DEL CLIENTE</p>
        <h2>Solicitar proyecto</h2>
        <label htmlFor="atlas-currency">¿En qué moneda prefieres pagar?</label>
        <select id="atlas-currency" value={currency} required onChange={e => { choose(e.target.value); confirm('') }}>
          <option value="" disabled>Selecciona una moneda</option>
          {Object.entries(paymentCurrencies).map(([code, label]) => <option key={code} value={code}>{label} ({code})</option>)}
        </select>
        <button type="submit">Previsualizar solicitud</button>
        {chosen && <output aria-live="polite">La cotización se prepararía en {paymentCurrencies[chosen]} ({chosen}). No se envió nada.</output>}
      </form>
      <section className="atlas-card" aria-live="polite">
        <p className="atlas-eyebrow">02 · DATOS DE PRUEBA</p>
        <h2>Ejemplo guardado en Atlas</h2>
        {state === 'loading' && <p>Consultando MongoDB Atlas…</p>}
        {state === 'error' && <><p>No se pudo leer la cotización de prueba.</p><button onClick={() => { setState('loading'); retry(i => i + 1) }}>Reintentar</button></>}
        {state === 'ready' && <><p className="atlas-ok">Conexión verificada con Atlas</p><dl>
          <div><dt>Importe de la cotización ficticia</dt><dd>{money(sample.amount_cents, sample.currency)}</dd></div>
          <div><dt>Tipo de cambio de prueba</dt><dd>{sample.rate_units / 1000000} MXN por USD</dd></div>
          <div><dt>Equivalente para reportes</dt><dd>{money(sample.mxn_cents)}</dd></div>
        </dl></>}
      </section>
    </div>
    <footer>Entorno de demostración separado. No consulta cuentas, datos ni proyectos de producción.</footer>
  </main>
}
