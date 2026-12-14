export function ManagerAssignment({ project, users, save, busy }) {
  const managers = users.filter(user => user.role === 'gestor' && user.active)
  return <section className="card tracking-card">
    <h2>Gestor del proyecto</h2>
    <p>Solo el gestor asignado podrá ver y operar este proyecto. El administrador conserva acceso.</p>
    {!managers.length && <p>Primero registra una cuenta activa con el perfil Gestor en Usuarios.</p>}
    <form className="form-grid" key={project.manager_id ?? 'none'} onSubmit={event => {
      event.preventDefault()
      const value = new FormData(event.currentTarget).get('manager_id')
      save('/manager', 'PUT', { manager_id: value ? Number(value) : null })
    }}>
      <label>Gestor<select name="manager_id" defaultValue={project.manager_id ?? ''}>
        <option value="">Sin asignar</option>
        {managers.map(user => <option key={user.id} value={user.id}>{user.name} · {user.email}</option>)}
        {project.manager_id && !managers.some(user => user.id === project.manager_id) &&
          <option value={project.manager_id} disabled>Gestor no disponible</option>}
      </select></label>
      <button className="button primary" disabled={busy}>Guardar asignación</button>
    </form>
  </section>
}
