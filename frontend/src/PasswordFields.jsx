import { useState } from 'react'
import { passwordError, confirmationError } from './password'

export function PasswordFields({ login = false, confirm = false }) {
  const [visible, setVisible] = useState(false)
  const [errors, setErrors] = useState({})
  function validate(event) {
    const { password, password_confirmation: repeat } = event.target.form.elements
    const error = login ? (password.value.trim() ? '' : 'Escribe tu contraseña.') : passwordError(password.value)
    const mismatch = repeat ? confirmationError(repeat.value, password.value) : ''
    password.setCustomValidity(error)
    repeat?.setCustomValidity(mismatch)
    setErrors(old => ({
      password: event.target === password || password.value || old.password ? error : '',
      repeat: repeat && (event.target === repeat || repeat.value || old.repeat) ? mismatch : '',
    }))
  }
  const handlers = { onInput: validate, onInvalid: validate, onBlur: validate }
  const type = visible ? 'text' : 'password'
  return <>
    <div>
      <div className="password-field">
        <label>Contraseña<input name="password" type={type} required {...handlers}
          aria-invalid={!!errors.password} aria-describedby="password-help"
          autoComplete={login ? 'current-password' : 'new-password'} /></label>
        <button className="reveal" type="button" aria-pressed={visible}
          onClick={() => setVisible(v => !v)}>{visible ? 'Ocultar' : 'Ver'}</button>
      </div>
      <small id="password-help" aria-live="polite" className={errors.password ? 'password-error' : ''}>
        {errors.password || (!login && 'Mínimo 8 caracteres y máximo 72 bytes.')}
      </small>
    </div>
    {confirm && <div>
      <label>Confirmar contraseña<input name="password_confirmation" type={type} required {...handlers}
        aria-invalid={!!errors.repeat} aria-describedby="password-match" autoComplete="new-password" /></label>
      <small id="password-match" aria-live="polite" className="password-error">{errors.repeat}</small>
    </div>}
  </>
}
