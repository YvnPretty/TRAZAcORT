import { useState } from 'react'
import { recentAuditDates } from './auditDates'

const EMPTY = { from: '', to: '', actor: '', action: '' }

export function AuditFilters({ options, loading, apply, clear, pending }) {
  const [fields, setFields] = useState(EMPTY)
  const bind = name => ({
    value: fields[name],
    onChange: event => {
      setFields(previous => ({ ...previous, [name]: event.target.value }))
      pending(true)
    },
  })

  function reset() {
    setFields(EMPTY)
    clear()
  }

  return <form className="audit-filters" onSubmit={event => { event.preventDefault(); apply(fields) }}>
    <fieldset disabled={loading}>
      <legend>Filtrar historial</legend>
      <p className="tracking-muted">La fecha es la del registro del evento en UTC; se incluyen los dos días seleccionados.</p>
      <div className="tracking-actions" aria-label="Rangos rápidos de auditoría">
        {[7, 30].map(days => <button className="button" type="button" key={days}
          onClick={() => {
            setFields(previous => ({ ...previous, ...recentAuditDates(days) }))
            pending(true)
          }}>
          Últimos {days} días
        </button>)}
      </div>
      <div className="audit-filter-grid">
        <label>Desde (UTC)<input type="date" min="1000-01-01" max={fields.to || '9999-12-30'}
          {...bind('from')} /></label>
        <label>Hasta (UTC)<input type="date" min={fields.from || '1000-01-01'} max="9999-12-30"
          {...bind('to')} /></label>
        <label>Responsable<select {...bind('actor')}><option value="">Todos</option>
          {(options?.actors ?? []).map(actor => <option key={actor}>{actor}</option>)}
        </select></label>
        <label>Tipo de evento<select {...bind('action')}><option value="">Todos</option>
          {(options?.actions ?? []).map(({ value, label }) => <option key={value} value={value}>{label}</option>)}
        </select></label>
      </div>
      <div className="tracking-actions">
        <button className="button primary" type="submit">Aplicar filtros</button>
        <button className="button" type="button" onClick={reset}>Limpiar filtros</button>
      </div>
    </fieldset>
  </form>
}
