import { ThemeSwitch } from './ThemeSwitch'
import { useState } from 'react'
import { Brand, TraceArt } from './Brand'

export function Access({ authenticate, register, recover, notice }) {
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [visible, setVisible] = useState(false)
  const [creating, setCreating] = useState(false)

  async function enter(event) {
    event.preventDefault()
    setError('')
    setBusy(true)
    const credentials = Object.fromEntries(new FormData(event.currentTarget))
    try { await (creating ? register(credentials) : authenticate(credentials)) }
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
      <ThemeSwitch />
      <p className="overline">{creating ? 'REGISTRO' : 'ACCESO AL EQUIPO'}</p>
      <h2>{creating ? 'Crea tu cuenta' : 'Bienvenido a TrazaCost'}</h2>
      <p>{creating ? 'Elige cómo participarás en los proyectos.' : 'Usa tu cuenta para abrir el panel.'}</p>
      <form className="form-grid" onSubmit={enter}>
        {creating && <fieldset className="account-type" disabled={busy}>
          <legend>Tipo de cuenta</legend>
          <div>
            <label>
              <input type="radio" name="role" value="cliente" required />
              <strong>Cliente</strong>
              <span>Consulto entregas, facturas y pagos.</span>
            </label>
            <label>
              <input type="radio" name="role" value="colaborador" required />
              <strong>Colaborador</strong>
              <span>Desarrollo proyectos con mi equipo.</span>
            </label>
          </div>
        </fieldset>}
        {creating && <label>Nombre<input name="name" required autoComplete="name" /></label>}
        <label>Correo<input name="email" type="email" required autoComplete="email" /></label>
        <div className="password-field"><label>Contraseña<input name="password" type={visible ? 'text' : 'password'} required minLength={creating ? 8 : undefined} autoComplete={creating ? 'new-password' : 'current-password'} /></label><button className="reveal" type="button" aria-pressed={visible} onClick={() => setVisible((v) => !v)}>{visible ? 'Ocultar' : 'Ver'}</button></div>
        {creating && <label>Confirmar contraseña<input name="password_confirmation" type={visible ? 'text' : 'password'} required minLength={8} autoComplete="new-password" /></label>}
        <button className="button primary" disabled={busy}>{busy ? (creating ? 'Creando cuenta…' : 'Verificando…') : (creating ? 'Crear cuenta' : 'Iniciar sesión')}</button>
      </form>
      {(error || notice) && <p className="alert" role="alert">{error || notice}</p>}
      <p className="signup-action"><button className="signup-toggle" type="button" disabled={busy} onClick={() => { setCreating((value) => !value); setError('') }}>
        <span>{creating ? 'Ya tengo una cuenta' : 'Crear una cuenta'}</span><span aria-hidden="true">→</span>
      </button></p>
    </section>
  </main>
}
