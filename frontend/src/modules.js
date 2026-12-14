export const statuses = { planning: 'Planeación', active: 'Activo', paused: 'Pausado', completed: 'Completado', cancelled: 'Cancelado' }
export const roles = { administrador: 'Administrador', gestor: 'Gestor', colaborador: 'Programador', cliente: 'Cliente', auditor: 'Auditor', usuario: 'Usuario' }
const activeText = (record) => record.active ? 'Activo' : 'Inactivo'

export const modules = {
  customers: {
    title: 'Clientes', record: 'cliente', key: 'customers', editable: true,
    headers: ['Cliente', 'Contacto', 'Estado'],
    cells: (r) => [r.name, r.contact_name || r.email || r.phone, activeText(r)],
    fields: [
      ['name', 'Nombre o razón social', 'text', true], ['contact_name', 'Persona de contacto'],
      ['email', 'Correo', 'email'], ['phone', 'Teléfono obligatorio', 'tel', true], ['active', 'Cliente activo', 'checkbox'],
    ],
    initial: { active: true },
  },
  projects: {
    title: 'Proyectos', record: 'proyecto', key: 'projects', editable: true,
    headers: ['Proyecto', 'Cliente', 'Responsable', 'Estado'],
    cells: (r) => [r.name, r.customer?.name, r.responsible, statuses[r.status]],
    fields: [
      ['name', 'Nombre', 'text', true], ['customer_id', 'Cliente', 'customer', true],
      ['responsible', 'Responsable'], ['technologies', 'Tecnologías'],
      ['start_date', 'Fecha de inicio', 'date'], ['delivery_date', 'Fecha de entrega', 'date'],
      ['status', 'Estado', 'status', true],
    ],
    initial: { status: 'planning' },
  },
  calendar: {
    title: 'Calendario', record: 'entrega', key: 'calendar', editable: false,
  },
  users: {
    title: 'Usuarios', record: 'usuario', key: 'users',
    headers: ['Nombre', 'Correo', 'Perfil', 'Estado'],
    cells: (r) => [r.name, r.email, roles[r.role], activeText(r)],
    fields: [
      ['name', 'Nombre', 'text', true], ['email', 'Correo', 'email', true],
      ['password', 'Contraseña', 'password', true], ['role', 'Perfil', 'role', true],
    ],
    initial: { role: 'gestor' },
  },
}
