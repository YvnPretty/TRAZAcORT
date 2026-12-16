import { useEffect, useState } from 'react'
import { api } from './api'
import { day, money } from './tracking'

const labels = { pending: 'Pendiente', open: 'Pendiente', paid: 'Confirmado', succeeded: 'Confirmado',
  expired: 'Vencido', failed: 'Fallido', refunded: 'Reembolsado', disputed: 'En disputa',
  matched: 'Conciliado', reconciled: 'Conciliado con Stripe', mismatch: 'Diferencia', unreconciled: 'Por conciliar',
  creating: 'Preparando pago', pending_settlement: 'Pendiente de comisión y neto', review: 'Requiere revisión' }

export function GatewayPayments({ endpoint, quoteId, internal = false, reconcile = false, allowPay = false }) {
  const [data, setData] = useState(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [attempt, setAttempt] = useState(0)
  useEffect(() => {
    let current = true
    api(endpoint).then(value => { if (current) setData(value) })
      .catch(e => { if (current && e.status !== 404) setError(e.message) })
    return () => { current = false }
  }, [endpoint, attempt])

  async function run(path, fields, checkout = false) {
    if (busy) return
    setError('')
    setBusy(true)
    try {
      const target = checkout && data?.request_id ? '/requests/' + data.request_id + '/payments' : endpoint + path
      const result = await api(target, { method: 'POST', data: fields })
      if (!checkout) { setData(result); return }
      const url = new URL(result.url)
      if (url.origin !== 'https://checkout.stripe.com') throw new Error('El enlace de pago no es válido.')
      window.location.assign(url.href)
    } catch (e) { setError(e.message) } finally { setBusy(false) }
  }

  if (!data?.currency && !error) return null
  const valid = data?.mode === 'test' || data?.mode === 'live'

  return <section className="card tracking-card">
    <div className="card-head"><h2>{internal ? 'Cobros en línea y conciliación' : 'Cobros en línea'}</h2>
      <span className="tag">{data?.mode === 'test' ? 'Modo de prueba' : valid ? 'Modo real' : 'No disponible'}</span>
    </div>
    {data?.mode === 'test' && <p>Los movimientos de prueba no cuentan como cobros reales.</p>}
    {data?.mode === 'disabled' && <p>La pasarela todavía no está habilitada.</p>}
    {error && <p role="alert" className="alert">{error}</p>}
    {data?.currency && <p>Saldo por cobrar: <strong>{money(data.remaining_cents, data.currency)}</strong></p>}
    <button className="button" type="button" disabled={busy} onClick={() => { setError(''); setAttempt(n => n + 1) }}>Actualizar cobros</button>
    {allowPay && data?.can_checkout && valid && data.remaining_cents > 0 && <form className="form-grid" onSubmit={e => {
      e.preventDefault()
      const amount = new FormData(e.currentTarget).get('amount')
      run('', { quote_id: quoteId ?? data.quote_id, ...(amount ? { amount } : {}) }, true)
    }}>
      <label>Abono en {data.currency} (opcional)
        <input type="number" name="amount" min={data.currency === 'MXN' ? 10 : 0.5} max={data.remaining_cents / 100} step="0.01" inputMode="decimal"
          placeholder="Vacío para pagar el saldo completo" />
      </label>
      <p>Stripe recibirá los datos de tu tarjeta. El cobro se verá aquí cuando se confirme.</p>
      <button className="button primary" type="submit" disabled={busy}>{data.mode === 'test' ? 'Abrir pago de prueba' : 'Pagar con Stripe'}</button>
    </form>}
    {data?.payments?.length > 0 && <ul className="payment-rows">{data.payments.map(p => <li key={p.id}>
      <strong>{money(p.amount_cents, p.currency)}</strong> · {p.disputed ? 'En disputa' : Number(p.refunded_cents) > 0 ? 'Con reembolso' : labels[p.status] ?? 'En revisión'}
      {Number(p.tax_cents) > 0 && <p>Impuestos del cobro: {money(p.tax_cents, p.currency)}</p>}
      {p.mode === 'test' && ' · Prueba'}
      {Number(p.refunded_cents) > 0 && <p>Reembolsado: {money(p.refunded_cents, p.currency)}</p>}
      {internal && <>
        <p>{labels[p.reconciliation_status] ?? 'Por conciliar'}{p.reference ? ' · ' + p.reference : ''}</p>
        {p.settlement_currency && <p>
          {p.gross_settlement_cents != null && <>Bruto: {money(p.gross_settlement_cents, p.settlement_currency)} · </>}
          {p.fee_cents != null && <>Comisión: {money(p.fee_cents, p.settlement_currency)} · </>}
          {p.net_cents != null && <>Neto: {money(p.net_cents, p.settlement_currency)}</>}
        </p>}
        {p.available_on && <p>Disponible en Stripe: {day(p.available_on)}.</p>}
        {p.payout_id && <p>Liquidación {p.payout_id} · {p.payout_status === 'paid' ? 'Enviada según Stripe' : p.payout_status === 'failed' ? 'Fallida' : 'Pendiente'}
          {p.payout_arrival_on && ' · Fecha estimada: ' + day(p.payout_arrival_on)}. Contrasta con el estado de cuenta.</p>}
        {reconcile && valid && p.reference && <button type="button" className="button" disabled={busy}
          onClick={() => run('/' + p.id + '/reconcile', {})}>Conciliar con Stripe</button>}
      </>}
    </li>)}</ul>}
  </section>
}
