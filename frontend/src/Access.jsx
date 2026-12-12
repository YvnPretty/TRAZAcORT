import { useState } from 'react'
import { Brand, TraceArt } from './Brand'

export function Access({ authenticate, recover, notice }) {
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [visible, setVisible] = useState(false)

  async function enter(event) {
    event.preventDefault()
    setError('')
    setBusy(true)
    try { await authenticate(Object.fromEntries(new FormData(event.currentTarget))) }
    catch (failure) {
      if (failure.status === 419) await recover()
      setError(failure.message)
    } finally { setBusy(false) }
  }

  return <main className="access access-split">
    <section className="access-story">
      <Brand /><TraceArt />
      <div className="story-copy"><p className="overline"><span className="live" /> GESTIÓN DE PROYECTOS</p>
        <h1>Del primer acuerdo a la última entrega.</h1>
        <p>Organiza clientes, responsables y proyectos de software en un solo lugar.</p>
      </div>
      <span className="story-foot">TRAZACOST / ESPACIO DE TRABAJO</span>
    </section>
    <section className="card access-card">
      <div className="mobile-brand"><Brand /></div>
      <p className="overline">ACCESO AL EQUIPO</p>
      <h2>Bienvenido a TrazaCost</h2><p>Usa tu cuenta para abrir el panel.</p>
      <form className="form-grid" onSubmit={enter}>
        <label>Correo<input name="email" type="email" required autoComplete="username" /></label>
        <div className="password-field"><label>Contraseña<input name="password" type={visible ? 'text' : 'password'} required autoComplete="current-password" /></label><button className="reveal" type="button" aria-pressed={visible} onClick={() => setVisible((v) => !v)}>{visible ? 'Ocultar' : 'Ver'}</button></div>
        <button className="button primary" disabled={busy}>{busy ? 'Verificando…' : 'Iniciar sesión'}</button>
      </form>
      {(error || notice) && <p className="alert" role="alert">{error || notice}</p>}
    </section>
  </main>
}
