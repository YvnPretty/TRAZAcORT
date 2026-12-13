import { statuses } from './modules'

export function PortalFilters({ status, setStatus, due, setDue, search, setSearch, count, total }) {
  const dirty = Boolean(search) || status !== 'all' || due !== 'all'
  return <section className="card portal-filters" aria-label="Filtros de Mis proyectos">
    <label>Buscar proyecto
      <input type="search" value={search} placeholder="Nombre del proyecto" onChange={e => setSearch(e.target.value)} />
    </label>
    <label>Estado
      <select value={status} onChange={event => setStatus(event.target.value)}>
        <option value="all">Todos los estados</option>
        {Object.entries(statuses).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
      </select>
    </label>
    <label>Próxima entrega
      <select value={due} onChange={event => setDue(event.target.value)}>
        <option value="all">Todas las fechas</option>
        <option value="next7">En los próximos 7 días</option>
        <option value="next30">En los próximos 30 días</option>
        <option value="overdue">Vencidas</option>
        <option value="undated">Sin fecha</option>
      </select>
    </label>
    <button type="button" className="button" disabled={!dirty} onClick={() => {
      setStatus('all')
      setDue('all')
      setSearch('')
    }}>Limpiar filtros</button>
    <p role="status" className="portal-filter-count">{count} de {total} proyectos</p>
  </section>
}
