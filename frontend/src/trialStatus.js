export function trialStatus(item) {
  if (item.instant_payment !== 'simulated') return 'Pago de prueba pendiente'
  if (item.project_id) return 'Proyecto de prueba en curso'
  if (item.status === 'assigned') return 'Equipo asignado'
  if (item.manager_assigned) return 'Gestor asignado'
  return 'Pago simulado · falta asignar gestor'
}
