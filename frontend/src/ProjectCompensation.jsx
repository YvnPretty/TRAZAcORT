import { useEffect, useState } from 'react'
import { api } from './api'
import { money } from './tracking'

export function ProjectCompensation({ id, own }) {
  const url = own ? '/portal/projects/' + id + '/my-pay' : '/projects/' + id + '/team-pay'
  const [data, setData] = useState(null)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [confirm, setConfirm] = useState(null)
  const [busy, setBusy] = useState(false)
  const [attempt, setAttempt] = useState(0)

  useEffect(() => {
    let current = true
    api(url).then(r => { if (current) setData(r) }).catch(e => { if (current) setError(e.message) })
    return () => { current = false }
  }, [url, attempt])

  async function save(worker, action, amount) {
    setBusy(true); setError(''); setNotice('')
    try {
      setData(await api(url + '/' + worker.id, {
        method: 'PUT', data: { action, amount, revision: worker.revision ?? 0 },
      }))
      setConfirm(null)
      setNotice(action === 'paid' ? 'Pago registrado.' : 'Monto acordado guardado.')
    } catch (e) { setError(e.message) }
    finally { setBusy(false) }
  }

  const agreed = w => money(w.agreed_cents ?? w.amount_cents, w.currency ?? 'MXN')
  const available = w => money(w.available_agreed_cents ?? w.available_cents, w.currency ?? 'MXN')
  const unreleased = w => money(w.unreleased_agreed_cents ?? w.unreleased_cents, w.currency ?? 'MXN')

  return <section className="card tracking-card">
    <div className="card-head"><h2>{own ? 'Mi pago' : 'Pagos del equipo'}</h2><span className="tag">Privado</span></div>
    <p className="tracking-muted">{own ? 'El monto disponible aumenta conforme se registran cobros confirmados del cliente.'
      : 'Define un monto por integrante. Lo disponible se calcula sobre el precio contratado y los cobros registrados. TrazaCost no transfiere dinero.'}</p>
    {error && <><p className="alert" role="alert">{error}</p>
      <button className="button" onClick={() => { setConfirm(null); setError(''); setData(null); setAttempt(v => v + 1) }}>Actualizar</button></>}
    {notice && <p role="status">{notice}</p>}
    {!data && !error && <p role="status">Cargando…</p>}
    {data?.payment?.awaiting_contract_price && <p>El cálculo empieza cuando se registra el precio contratado.</p>}
    {data && own && (data.payment ? <dl className="tracking-totals">
      <div><dt>{data.payment.estimated ? 'Monto previsto' : 'Monto acordado'}</dt><dd>{agreed(data.payment)}</dd></div>
      {!data.payment.paid_at && <>
        <div><dt>Disponible para pago</dt><dd>{available(data.payment)}</dd></div>
        <div><dt>Por liberar</dt><dd>{unreleased(data.payment)}</dd></div>
      </>}
      <div><dt>Estado</dt><dd>{data.payment.paid_at ? 'Pagado' : 'Pendiente de pago'}</dd></div>
    </dl> : <p>Todavía no hay un monto acordado.</p>)}
    {data && !own && (data.workers.length ? data.workers.map(w => <div className="tracking-card" key={w.id + '-' + w.revision}>
      <h3>{w.name}</h3>
      <p>{w.amount_cents == null ? 'Sin monto acordado' : agreed(w) + (w.paid_at ? ' · Pagado' : ' · Pendiente de pago')}</p>
      {w.amount_cents != null && !w.paid_at && <p className="tracking-muted">{w.awaiting_contract_price
        ? 'Falta guardar el precio contratado en Rentabilidad.'
        : 'Disponible: ' + available(w) + ' · Por liberar: ' + unreleased(w)}</p>}
      {!w.paid_at && <form className="form-grid rate-form" onSubmit={e => {
        e.preventDefault()
        setConfirm(null)
        save(w, 'agree', new FormData(e.currentTarget).get('amount'))
      }}>
        <label>Monto acordado para {w.name} (MXN)<input type="number" name="amount" min=".01" max="99999999.99"
          step=".01" required defaultValue={w.amount_cents == null ? '' : (w.amount_cents / 100).toFixed(2)} /></label>
        <button className="button primary" disabled={busy}>Guardar monto</button>
        {w.amount_cents != null && confirm !== w.id && <button className="button" type="button" disabled={busy} onClick={() => setConfirm(w.id)}>Marcar como pagado</button>}
        {confirm === w.id && <div>
          <p>¿Confirmas que ya pagaste {money(w.amount_cents)} a {w.name}?</p>
          <button className="button primary" type="button" disabled={busy} onClick={() => save(w, 'paid')}>Confirmar pago</button>{' '}
          <button className="button" type="button" disabled={busy} onClick={() => setConfirm(null)}>Cancelar</button>
        </div>}
      </form>}
    </div>) : <p>Asigna integrantes en Equipo para registrar sus montos.</p>)}
  </section>
}
