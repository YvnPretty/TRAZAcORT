import { useEffect, useMemo, useState } from 'react'
import { api } from './api'
import { Icon } from './Brand'
import { statuses } from './modules'
import { stageNames, today } from './tracking'
import './DeliveryCalendar.css'

const monthFormat = new Intl.DateTimeFormat('es-MX', { month: 'long', year: 'numeric', timeZone: 'UTC' })

function monthStart(value) {
  return new Date(Date.UTC(value.getUTCFullYear(), value.getUTCMonth(), 1))
}

function dateKey(date) {
  return date.toISOString().slice(0, 10)
}

export function DeliveryCalendar({ openProject }) {
  const [month, setMonth] = useState(() => monthStart(new Date()))
  const [entries, setEntries] = useState([])
  const [responsibles, setResponsibles] = useState([])
  const [responsible, setResponsible] = useState('all')
  const [status, setStatus] = useState('all')
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(true)

  useEffect(() => {
    let active = true
    api('/calendar').then(data => {
      if (!active) return
      setEntries(data.entries)
      setResponsibles(data.responsibles)
    }).catch(caught => {
      if (active) setError(caught.message)
    }).finally(() => {
      if (active) setLoading(false)
    })
    return () => { active = false }
  }, [])

  const filtered = useMemo(() => entries.filter(entry =>
    (responsible === 'all' || entry.responsible === responsible)
    && (status === 'all' || entry.status === status)
  ), [entries, responsible, status])

  const days = useMemo(() => {
    const start = new Date(month)
    start.setUTCDate(start.getUTCDate() - ((start.getUTCDay() + 6) % 7))
    return Array.from({ length: 42 }, (_, index) => {
      const date = new Date(start)
      date.setUTCDate(start.getUTCDate() + index)
      return date
    })
  }, [month])

  const byDay = useMemo(() => {
    const grouped = new Map()
    filtered.forEach(entry => {
      const list = grouped.get(entry.date) || []
      list.push(entry)
      grouped.set(entry.date, list)
    })
    return grouped
  }, [filtered])

  function moveMonth(delta) {
    setMonth(monthStart(new Date(Date.UTC(month.getUTCFullYear(), month.getUTCMonth() + delta, 1))))
  }

  const monthEntries = filtered.filter(entry => entry.date.slice(0, 7) === dateKey(month).slice(0, 7))

  return <div className="calendar-page">
    <div className="intro module-intro">
      <span className="tile-icon"><Icon name="calendar" /></span>
      <div><p className="overline">OPERACIÓN / ENTREGAS</p><h1>Calendario</h1></div>
    </div>
    <section className="card calendar-card">
      <header className="calendar-toolbar">
        <div className="calendar-navigation">
          <button className="button" type="button" onClick={() => moveMonth(-1)} aria-label="Mes anterior">‹</button>
          <h2>{monthFormat.format(month)}</h2>
          <button className="button" type="button" onClick={() => moveMonth(1)} aria-label="Mes siguiente">›</button>
          <button className="button" type="button" onClick={() => setMonth(monthStart(new Date()))}>Hoy</button>
        </div>
        <div className="calendar-filters">
          <label>Responsable
            <select value={responsible} onChange={event => setResponsible(event.target.value)}>
              <option value="all">Todos</option>
              {responsibles.map(value => <option key={value}>{value}</option>)}
            </select>
          </label>
          <label>Estado
            <select value={status} onChange={event => setStatus(event.target.value)}>
              <option value="all">Todos</option>
              {Object.entries(statuses).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
              {Object.entries(stageNames).filter(([value]) => !statuses[value]).map(([value, label]) =>
                <option key={value} value={value}>{label}</option>)}
            </select>
          </label>
        </div>
      </header>
      {error ? <p className="alert" role="alert">{error}</p> : loading ? <p role="status">Cargando entregas…</p> : <>
        <div className="calendar-summary">
          <strong>{monthEntries.length}</strong>
          <span>entregas previstas este mes</span>
        </div>
        <div className="calendar-grid" role="grid" aria-label={`Calendario de ${monthFormat.format(month)}`}>
          {['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'].map(label =>
            <div className="calendar-weekday" role="columnheader" key={label}>{label}</div>)}
          {days.map(date => {
            const key = dateKey(date)
            const dayEntries = byDay.get(key) || []
            const inMonth = date.getUTCMonth() === month.getUTCMonth()
            return <div className={'calendar-day' + (inMonth ? '' : ' outside') + (key === today() ? ' today' : '')}
              role="gridcell" key={key}>
              <span className="calendar-day-number">{date.getUTCDate()}</span>
              <div className="calendar-events">
                {dayEntries.slice(0, 3).map(entry => {
                  const completed = entry.status === 'completed'
                  const overdue = entry.date < today() && !completed && entry.status !== 'cancelled'
                  return <button type="button" key={entry.id}
                    className={'calendar-event ' + entry.type + (overdue ? ' overdue' : '')}
                    onClick={() => openProject(entry.project_id)}
                    title={`${entry.project_name} · ${entry.responsible}`}>
                    <span>{entry.title}</span>
                    <small>{entry.responsible}</small>
                  </button>
                })}
                {dayEntries.length > 3 && <span className="calendar-more">+{dayEntries.length - 3} más</span>}
              </div>
            </div>
          })}
        </div>
      </>}
    </section>
  </div>
}
