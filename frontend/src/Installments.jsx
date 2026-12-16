import { money } from './tracking'

export function Installments({ cents, currency }) {
  const monthly = Math.round(cents / 3)
  return <div>
    <strong>Plan de prueba · 3 mensualidades en {currency}</strong>
    <ol className="installments">{['Al registrar la tarjeta', 'Un mes después', 'Dos meses después'].map((label, i) =>
      <li key={label}><small>{label}</small><strong>{money(i ? monthly : cents - monthly * 2, currency)}</strong></li>)}</ol>
    {cents % 3 !== 0 && <small>El primer pago incluye el ajuste de un centavo por redondeo.</small>}
  </div>
}
