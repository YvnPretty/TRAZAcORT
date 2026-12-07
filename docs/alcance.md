# Alcance funcional y técnico

**Fuente:** propuesta técnica y económica de TrazaCost del 25 de noviembre de 2026, páginas 2–7.

## Problema y objetivo

La información puede quedar repartida entre hojas de cálculo, correos y chats. TrazaCost busca centralizar proyectos de software para saber cuánto cuestan, cómo avanzan y qué se ha cobrado, con un historial de decisiones y cambios.

## Perfiles del sistema

| Perfil | Propósito previsto |
| --- | --- |
| Administrador | Gestionar cuentas y permisos. |
| Gestor | Registrar proyectos, presupuestos y movimientos. |
| Colaborador | Registrar trabajo y horas asignadas. |
| Cliente | Consultar únicamente sus proyectos autorizados. |
| Auditor | Revisar reportes e historial, sin modificar los registros. |

## Reglas clave para fases posteriores

1. Versionar los presupuestos aprobados en lugar de reemplazarlos.
2. Incluir en el costo real solo horas y gastos aprobados; conservar la base y el porcentaje de los recargos.
3. Distinguir presupuesto, importe acordado, facturado, cobrado y costo real. Aplicar un anticipo no crea un ingreso nuevo.
4. Conservar importe original, tasa, fecha y fuente en conversiones entre MXN, USD y EUR.
5. Verificar permisos en el servidor. Los movimientos confirmados se anulan con motivo; no se borran.
6. Antes de cerrar, revisar tareas, pagos y documentos pendientes.

La propuesta contempla exportar reportes PDF y CSV. No contempla CFDI, conexión bancaria, procesamiento de tarjetas ni nómina.

## Tecnologías y etapas

React para la interfaz, Laravel para permisos, validaciones y cálculo, MariaDB para persistencia, Docker Compose para el entorno y GitHub para el código. Esta entrega valida el **diseño** de acceso, panel, clientes, proyectos y permisos. Presupuestos, horas y gastos, facturas, cobros, conversiones, portal del cliente, auditoría y reportes se dejan para fases posteriores.

[Volver al proyecto](../README.md)
