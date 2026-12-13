# Prueba de roles de punta a punta

La prueba se ejecuta en un Docker Compose separado, con cuentas desechables y una base MariaDB vacía. No modifica el portal público ni requiere los datos de la presentación.

| Perfil | Comprobación |
| --- | --- |
| Administrador | Crea clientes y cuentas; asigna programadores y usuarios al proyecto. |
| Gestor | Crea dos proyectos para clientes distintos y registra costo, factura y pago. No puede administrar cuentas. |
| Programador | Solo ve su proyecto asignado; registra una etapa y participa en el chat grupal sin acceso a costos. |
| Usuario | Solo ve los proyectos asignados; registra una etapa y participa en el chat grupal sin acceso a costos. |
| Cliente | Solo ve su proyecto y sus cobros; no ve el costo ni las horas internas y no puede editar etapas. |
| Auditor | Consulta quién registró el pago, el importe y la moneda. No registra movimientos. |

**Importes:** factura de 3,500 MXN y pago de 100 USD a 18 MXN/USD. El cliente ve **1,700 MXN pendientes**. El costo interno no altera ese saldo.

## Reproducir

1. Levanta una copia independiente en el puerto local **18994**, con otro nombre de proyecto de Docker Compose y un volumen vacío.
2. En esa copia, inicializa al administrador con `php artisan trazacost:bootstrap`. Usa una contraseña de prueba de 20 caracteres o más en `INITIAL_ADMIN_PASSWORD`.
3. Ejecuta `python3 scripts/probar-roles.py` con `QA_ADMIN_PASSWORD` y `QA_ROLE_PASSWORD` en el entorno. El script solo acepta tráfico al puerto local de pruebas y exige una base sin clientes ni proyectos.
4. Si repites la prueba, crea otro volumen de QA vacío. No elimines el volumen de una instalación en uso.
