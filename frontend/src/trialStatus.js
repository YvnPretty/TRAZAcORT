export function trialStatus(item, role) {
  if (item.instant_payment !== 'simulated') return role === 'cliente' ? 'Revisión del pago' : 'Pago de prueba pendiente'
  if (item.project_id) return 'Proyecto de prueba en curso'
  if (item.status === 'assigned') return 'Equipo asignado'
  if (item.manager_assigned) return 'Gestor asignado'
  return role === 'cliente' ? 'Solicitud en preparación' : 'Pago simulado · falta asignar gestor'
}
