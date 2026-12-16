import { useState } from 'react'
import { api } from './api'
import { money } from './tracking'

import { trialStatus } from './trialStatus'

export function TrialCheckout({ item, quote, role, data, refresh, openProject, onStart }) {
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [teamChanged, setTeamChanged] = useState(false)
  const paid = item.instant_payment === 'simulated'
  async function save(step, fields = {}) {
    if (busy) return
    setBusy(true)
    setError('')
    const suffix = step === 'pay' ? '/simulate-payment' : '/trial-team/' + step
    try {
      const result = await api('/requests/' + item.id + suffix, {
        method: 'POST', data: { revision: item.revision, ...fields },
      })
      if (result.project_id) onStart?.()
      refresh()
    } catch (failure) {
      setError(failure.message)
    } finally { setBusy(false) }
  }

  return <section className="request-quote">
    <h3>{trialStatus(item, role)}</h3>
    <p>{role === 'cliente'
      ? (paid ? 'Confirmaste que quieres continuar. No se procesó ningún cobro.' : 'Revisa el total. No se hará ningún cargo ni se solicitará una tarjeta.')
      : 'Es una prueba: no se cobra ni se solicita una tarjeta.'}</p>
    {quote && !paid && <p>{role === 'cliente' ? 'Total estimado:' : 'Total de prueba:'} <strong>{money(quote.amount_cents, quote.currency)}</strong>.</p>}
    {error && <p role="alert" className="alert">{error}</p>}
    {role === 'cliente' && !paid && <button className="button primary" disabled={busy} onClick={() => save('pay')}>Confirmar y continuar</button>}
    {role === 'cliente' && paid && !item.project_id && <p>El proyecto se podrá abrir cuando el gestor inicie el trabajo.</p>}
    {role === 'administrador' && paid && !item.project_id && <form className="request-form" onSubmit={e => {
      e.preventDefault(); save('manager', {manager_id: new FormData(e.currentTarget).get('manager_id')})
    }}>
      <label>Gestor responsable<select required name="manager_id" defaultValue={item.manager_id ?? ''} disabled={busy}>
        <option value="" disabled>Selecciona un gestor activo</option>
        {data.managers.map(manager => <option key={manager.id} value={manager.id}>{manager.name}</option>)}
      </select></label>
      {!data.managers.length && <p>Primero da de alta un usuario con perfil Gestor.</p>}
      <button className="button primary" disabled={busy || !data.managers.length}>Asignar gestor</button>
    </form>}
    {role === 'gestor' && paid && item.manager_assigned && !item.project_id && <>
      <form className="request-form" onChange={() => setTeamChanged(true)} onSubmit={e => {
        e.preventDefault(); save('team', {team: new FormData(e.currentTarget).getAll('team')})
      }}>
        <fieldset className="request-choices" disabled={busy}><legend>Integrantes del equipo</legend>
          {data.candidates.map(member => <label key={member.id}>
            <input type="checkbox" name="team" value={member.id} defaultChecked={item.team.includes(member.id)} />
            {member.name}
          </label>)}
        </fieldset>
        {!data.candidates.length && <p>No hay colaboradores activos para asignar.</p>}
        <button className="button primary" disabled={busy || !data.candidates.length}>Guardar equipo</button>
      </form>
      {item.status === 'assigned' && <button className="button" disabled={busy || teamChanged} onClick={() => save('start')}>Iniciar proyecto de prueba</button>}
    </>}
    {item.project_id && <button className="button primary" onClick={() => openProject(item.project_id)}>Abrir proyecto</button>}
  </section>
}
