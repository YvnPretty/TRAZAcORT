# Alcance funcional y técnico

TrazaCost centraliza la gestión de proyectos de software, su avance, los costos registrados, la facturación, los cobros y la auditoría. La propuesta técnica y económica del 25 de noviembre de 2026 es el punto de partida; este documento distingue la propuesta de la versión vigente.

## Implementado

- Acceso por perfil, alta de clientes y proyectos, asignación de Programadores y Usuarios y portal del cliente.
- Seguimiento de etapas con fechas, horas previstas y reales, y consulta de próxima entrega.
- Costos, recargos, facturas, anticipos, pagos, anulación y conversión de divisas con tipo de cambio manual.
- Chat grupal interno y compartido por proyecto, repositorio público con commits y vista de código, y auditoría por proyecto con exportación PDF, CSV y JSON.
- Entorno local con Docker Compose y MariaDB; despliegue en Render con PostgreSQL.

## Previsto en la propuesta, no integrado al flujo vigente

- Aprobación formal del presupuesto y separación entre importe acordado y costo real. El historial de costos y recargos ya admite versiones.
- Aprobación de horas y gastos antes de afectar el costo; consulta de la fuente del tipo de cambio como dato dedicado.
- Revisión obligatoria de pendientes y documentación al cerrar un proyecto.
- Otros reportes de negocio, además de la auditoría por proyecto ya exportable. El estimador HTML anterior no integra sus resultados al sistema actual.

TrazaCost no emite CFDI, no se conecta a bancos, no procesa pagos y no administra nómina.

[Volver al README](../README.md) · [Reglas de negocio](reglas-de-negocio.md)
