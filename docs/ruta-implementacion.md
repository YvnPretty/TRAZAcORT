# Ruta de implementación

La tabla distingue funciones incorporadas de requisitos que siguen pendientes. Los criterios sirven para repetir la revisión en el entorno de entrega.

| Estado | Entregable | Criterio de aceptación |
| --- | --- | --- |
| Implementado | Acceso y permisos | Una cuenta activa entra con su perfil; una cuenta sin permiso no puede abrir el recurso. |
| Implementado | Clientes, proyectos y equipos | Un proyecto queda asociado a su cliente y un colaborador solo entra a proyectos asignados. |
| Implementado | Seguimiento | Al registrar una entrega, el avance y la fecha se actualizan en la ficha. |
| Implementado | Costos, facturas y pagos | Anticipos y pagos se suman una vez; la facturación es independiente; una anulación se excluye del saldo. |
| Implementado | Divisas y recargos | El sistema conserva importe y tipo de cambio original, y registra porcentaje y base del recargo. |
| Implementado | Portal y mensajes | El cliente consulta solo sus proyectos y no puede ver notas internas o costos. |
| Implementado | Código de GitHub | Un integrante conectado elige un repositorio público; el gestor valida propuestas y controla si se comparte el código con el cliente. |
| Implementado | Auditoría y despliegue | El historial se exporta por proyecto en PDF, CSV y JSON; el entorno desplegado persiste en MariaDB. |
| Implementado | Presupuestos versionados | Conserva cortes inmutables y permite comparar sus costos y recargos. La aprobación formal queda pendiente. |
| Pendiente | Aprobación y cierre | Aprobar horas y gastos según el flujo previsto; comprobar pendientes antes de cerrar. |
| Implementado | Exportación de auditoría | Descarga PDF, CSV o JSON desde el reporte de un proyecto. |

[Ver el alcance](alcance.md) · [Volver al README](../README.md)
