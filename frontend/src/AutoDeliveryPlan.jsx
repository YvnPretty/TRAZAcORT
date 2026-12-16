import { useState } from 'react'

const areas = ['análisis', 'diseño', 'frontend', 'backend', 'pruebas', 'despliegue']
let sequence = 0
const task = () => ({ key: ++sequence, title: '', area: '', hours: '', due_on: '' })

export function AutoDeliveryPlan({ people, item, today, delivery, save }) {
  const quoted = item.quoted_work ?? []
  const [workers, setWorkers] = useState({})
  const [tasks, setTasks] = useState(() => item.delivery_tasks.length
    ? item.delivery_tasks.map(row => ({ ...task(), ...row })) : [task()])
  const [editing, setEditing] = useState(!item.delivery_tasks.length)
  const [error, setError] = useState('')
  const updateTask = (key, change) => setTasks(rows => rows.map(r => r.key === key ? { ...r, ...change } : r))
  const updateWorker = (id, change) => setWorkers(rows => ({ ...rows, [id]: { ...rows[id], ...change } }))
  const submit = e => {
    e.preventDefault()
    const available = Object.entries(workers).filter(([, r]) => r.active)
      .map(([id, r]) => ({ id: Number(id), rate: r.rate, areas: r.areas ?? [] }))
    if (!available.length || available.some(r => !r.areas.length)) {
      setError('Selecciona personal disponible y marca sus especialidades.')
      return
    }
    if ((quoted.length ? quoted : tasks).some(t => !available.some(w => w.areas.includes(t.area)))) {
      setError('Cada tarea necesita al menos una persona que cubra su especialidad.')
      return
    }
    setError('')
    save(quoted.length ? { workers: available } : { workers: available, tasks: tasks.map(({ title, area, hours, due_on }) => ({ title, area, hours, due_on })) })
  }

  return <section className="request-quote">
    <h3>Reparto automático de trabajo</h3>
    <p>{quoted.length ? 'Selecciona quién está disponible y sus especialidades. Se usarán las tareas y horas que aceptó el cliente.' : 'Indica el trabajo y quién está disponible.'} TrazaCost prioriza a quien tiene menos horas asignadas en esa especialidad.</p>
    {!!item.delivery_tasks.length && <ul>{item.delivery_tasks.map((t, i) => <li key={i}>
      <strong>{t.title}</strong> · {people.find(p => p.id === t.assignee_id)?.name ?? 'Integrante anterior'} · {t.hours} h · {t.due_on}
    </li>)}</ul>}
    {!editing ? <button type="button" className="button" onClick={() => setEditing(true)}>{quoted.length ? 'Replanificar equipo' : 'Replanificar equipo y tareas'}</button> :
      <form className="request-form" onSubmit={submit}>
        <div className="request-choices"><strong>Personas disponibles</strong>
          {!people.length && <p>No hay colaboradores activos.</p>}
          {people.map(p => {
            const w = workers[p.id] ?? {}
            return <div key={p.id}>
              <label><input type="checkbox" checked={!!w.active} onChange={e => updateWorker(p.id, { active: e.target.checked })} /> {p.name}</label>
              {w.active && <>
                {!quoted.length && <label>Tarifa acordada de {p.name} (MXN por hora)
                  <input required type="number" min=".01" max="99999.99" step=".01" value={w.rate ?? ''}
                    onChange={e => updateWorker(p.id, { rate: e.target.value })} />
                </label>}
                <div className="request-choices" role="group" aria-label={'Especialidades de ' + p.name}>
                  {areas.map(area => <label key={area}>
                    <input type="checkbox" checked={w.areas?.includes(area) ?? false} onChange={e => updateWorker(p.id, {
                      areas: e.target.checked ? [...(w.areas ?? []), area] : w.areas.filter(a => a !== area),
                    })} /> {area}
                  </label>)}
                </div>
              </>}
            </div>
          })}
        </div>
        {!!quoted.length && <ul>{quoted.map(t => <li key={t.title}>{t.title} · {t.area} · {t.hours} h</li>)}</ul>}
        {!quoted.length && <p>Usa solo tarifas acordadas. El monto individual se calcula en {item.payment_currency} al tipo de cambio de la cotización aceptada.</p>}
        {!quoted.length && tasks.map((t, i) => <div key={t.key} className="request-quote">
          <label>Tarea {i + 1}<input required maxLength={120} value={t.title} onChange={e => updateTask(t.key, { title: e.target.value })} /></label>
          <label>Especialidad<select required value={t.area} onChange={e => updateTask(t.key, { area: e.target.value })}>
            <option value="">Selecciona</option>{areas.map(a => <option key={a}>{a}</option>)}
          </select></label>
          <div className="request-pair">
            <label>Horas planeadas<input required type="number" min="1" max="2000" value={t.hours} onChange={e => updateTask(t.key, { hours: e.target.value })} /></label>
            <label>Fecha de entrega<input required type="date" min={today} max={delivery} value={t.due_on} onChange={e => updateTask(t.key, { due_on: e.target.value })} /></label>
          </div>
          {tasks.length > 1 && <button type="button" className="button" onClick={() => setTasks(rows => rows.filter(r => r.key !== t.key))}>Quitar tarea {i + 1}</button>}
        </div>)}
        {error && <p role="alert" className="alert">{error}</p>}
        <div className="request-actions">
          {!quoted.length && <button className="button" type="button" disabled={tasks.length >= 60} onClick={() => setTasks(rows => [...rows, task()])}>Agregar tarea</button>}
          <button className="button primary" disabled={!people.length}>Repartir y guardar tareas</button>
          {!!item.delivery_tasks.length && <button className="button" type="button" onClick={() => setEditing(false)}>Cancelar edición</button>}
        </div>
      </form>}
  </section>
}
