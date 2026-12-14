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
      <p className="overline">ACCESO AL EQUIPO</p>
      <h2>{creating ? 'Crea tu cuenta' : 'Bienvenido a TrazaCost'}</h2>
      <p>{creating ? 'Elige cómo vas a colaborar. El administrador te asignará a tus proyectos.' : 'Entra con el correo y la contraseña de tu cuenta. Tu perfil se reconoce automáticamente.'}</p>
      <form className="form-grid" onSubmit={enter}>
        {creating && <label>Nombre<input name="name" required autoComplete="name" /></label>}
        <label>Correo<input name="email" type="email" required autoComplete="email" /></label>
        <div className="password-field"><label>Contraseña<input name="password" type={visible ? 'text' : 'password'} required minLength={creating ? 8 : undefined} autoComplete={creating ? 'new-password' : 'current-password'} /></label><button className="reveal" type="button" aria-pressed={visible} onClick={() => setVisible((v) => !v)}>{visible ? 'Ocultar' : 'Ver'}</button></div>
        {creating && <label>Confirmar contraseña<input name="password_confirmation" type={visible ? 'text' : 'password'} required minLength={8} autoComplete="new-password" /></label>}
        {creating && <label>Perfil<select name="role" required defaultValue="" aria-describedby="profile-help">
          <option value="" disabled>Selecciona tu perfil</option>
          <option value="colaborador">Programador</option>
          <option value="usuario">Usuario</option>
        </select></label>}
        {creating && <p id="profile-help">Si eres cliente, pide acceso a tu gestor. Si ya te dieron una cuenta, inicia sesión.</p>}
        <button className="button primary" disabled={busy}>{busy ? (creating ? 'Creando cuenta…' : 'Verificando…') : (creating ? 'Crear cuenta' : 'Iniciar sesión')}</button>
      </form>
      {(error || notice) && <p className="alert" role="alert">{error || notice}</p>}
      <p className="signup-action"><button className="signup-toggle" type="button" disabled={busy} onClick={() => { setCreating((value) => !value); setVisible(false); setError('') }}>
        <span>{creating ? 'Ya tengo una cuenta' : 'Crear una cuenta'}</span><span aria-hidden="true">→</span>
      </button></p>
    </section>
  </main>
}
