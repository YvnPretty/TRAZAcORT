# Ruta de implementación de TrazaCost

**Disponible hoy:** navegación entre cinco vistas y un estimador en el navegador con desglose, comparación contra un tope y descarga CSV. En local se puede iniciar sesión con una cuenta configurada y dar de alta clientes en SQLite. Vercel solo muestra las vistas y el estimador. La descarga no equivale a aprobar un presupuesto.

| Orden | Qué falta | Cómo verificar que quedó |
| --- | --- | --- |
| 1. Acceso y permisos | Migrar la sesión local a Laravel y agregar múltiples usuarios persistentes y permisos de administrador, gestor, colaborador, cliente y auditor. | Un usuario sin permiso no puede consultar o modificar un proyecto ajeno, incluso llamando directamente a la API. |
| 2. Clientes y proyectos | Completar edición y baja de clientes, dar de alta proyectos y conectar ambos módulos a MariaDB. | Crear un cliente, asignarle un proyecto, editarlo y volver a verlo tras cerrar y abrir la sesión. |
| 3. Presupuesto y costo real | Guardar versiones del presupuesto; registrar horas y gastos y aprobarlos desde el servidor. | Una revisión no sobrescribe la versión previa; solo los movimientos aprobados suman al costo real. |
| 4. Facturación y cobros | Separar lo aprobado, facturado, cobrado y los anticipos; registrar tasas de conversión. | Aplicar un anticipo reduce el pendiente sin duplicar ingresos. Cada conversión conserva moneda, tasa, fecha y fuente. |
| 5. Cierre y trazabilidad | Historial de cambios, anulación con motivo y reportes. | Se puede auditar quién cambió un registro y bloquear el cierre si aún quedan pendientes. |

La primera entrega funcional debería cubrir de punta a punta **iniciar sesión → crear cliente → crear proyecto → consultarlos tras recargar**. No hace falta completar todos los módulos para demostrar que el frontend, la API y la base se comunican.

[Volver al proyecto](../README.md)
