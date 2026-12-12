# Ruta de implementación

| Estado | Entregable | Criterio de aceptación |
| --- | --- | --- |
| Implementado | Acceso, administrador y gestor | Una cuenta activa inicia sesión; el servidor rechaza accesos sin sesión o perfil válido. |
| Implementado | Alta y edición de clientes y proyectos | Registrar, vincular, editar y conservar los registros tras recargar. Las fechas incoherentes se rechazan. |
| Prioridad siguiente | Presupuestos versionados | Guardar el presupuesto en un proyecto y conservar cada revisión aprobada sin sobrescribirla. |
| Pendiente | Seguimiento de horas y gastos | Solo lo aprobado afecta el costo real. |
| Pendiente | Facturas, cobros, anticipos y conversiones | Facturado y cobrado se reportan por separado. Aplicar un anticipo no duplica el ingreso. |
| Pendiente | Permisos por proyecto, historial y cierre | Cada usuario solo consulta lo autorizado; los cambios importantes conservan autor y fecha. |
| Pendiente | Despliegue persistente | React, Laravel y MariaDB operan tras un reinicio con el mismo historial. |

El estimador HTML anterior calcula y exporta CSV; no registra presupuestos en MariaDB. El siguiente paso es conectar el cálculo al proyecto, no abrir un segundo sistema.
