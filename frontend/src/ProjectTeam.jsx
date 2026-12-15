import { useEffect, useState } from 'react'
import { api } from './api'

export function ProjectTeam({ id, openUsers, refresh }) {
  const url = '/projects/' + id + '/team'
  const [team, setTeam] = useState(null)
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [choice, setChoice] = useState('')

  useEffect(() => {
    let current = true
    api(url).then(result => { if (current) setTeam(result) }).catch(e => { if (current) setError(e.message) })
    return () => { current = false }
  }, [url])

  async function change(id, remove) {
    setBusy(true); setError('')
    try {
      setTeam(await api(url + (remove ? '/' + id : ''), {
        method: remove ? 'DELETE' : 'POST', data: remove ? undefined : { user_id: id },
      }))
      setChoice('')
      await refresh()
    } catch (e) { setError(e.message) }
    finally { setBusy(false) }
  }

  const assigned = u => team.members.some(id => Number(id) === Number(u.id))
  const candidates = team?.candidates.filter(u => !assigned(u)) ?? []
  return <section className="card tracking-card">
    <p className="overline">ACCESO POR PROYECTO</p>
    <h2>Equipo del proyecto</h2>
    <p>Asigna programadores o usuarios al proyecto. Al iniciar sesión verán solo sus proyectos, podrán actualizar etapas, escribir mensajes y consultar el código vinculado. Solo podrán consultar su propio pago; no tendrán acceso a costos internos ni pagos de otros integrantes.</p>
    {openUsers && <button className="button" onClick={openUsers}>Ir a Usuarios para crear una cuenta</button>}
    {error && <p className="alert" role="alert">{error}</p>}
    {team && <>
      <form className="form-grid" onSubmit={e => { e.preventDefault(); change(choice, false) }}>
        <label>Integrante<select required value={choice} onChange={e => setChoice(e.target.value)}>
          <option value="">Seleccionar cuenta</option>
          {candidates.map(u => <option key={u.id} value={u.id}>{u.name} ({u.email})</option>)}
        </select></label>
        <button className="button primary" disabled={busy || !choice}>Agregar al equipo</button>
      </form>
      {!candidates.length && <p>No hay otras cuentas activas de Programador o Usuario para asignar.</p>}
      <h3>Integrantes con acceso</h3>
      {team.candidates.filter(assigned).length === 0 && <p>Todavía no hay integrantes asignados.</p>}
      <ul className="tracking-stages">{team.candidates.filter(assigned).map(u => <li key={u.id}>
        <div><strong>{u.name}</strong><p>{u.email}</p></div>
        <button className="button" type="button" disabled={busy} onClick={() => change(u.id, true)}>Quitar acceso</button>
      </li>)}</ul>
    </>}
  </section>
}
