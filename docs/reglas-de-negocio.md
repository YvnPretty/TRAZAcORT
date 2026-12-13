# Reglas de negocio

**TrazaCost · Sistema de gestión de proyectos de software**

Este documento describe el comportamiento de la aplicación vigente. Los requisitos de la propuesta que aún no están integrados se indican al final.

## Acceso y proyectos

| ID | Regla |
| --- | --- |
| RN-01 | El acceso requiere una cuenta activa. El administrador registra usuarios y asigna el perfil. Los permisos se comprueban en el servidor, no solo en la interfaz. |
| RN-02 | Administrador y Gestor gestionan la cartera. El registro público permite elegir Programador o Cliente; solo Administrador da de alta cuentas de Usuario y asigna o retira Programadores y Usuarios. Programadores y Usuarios trabajan únicamente en los proyectos a los que están asignados y no acceden a finanzas. Las cuentas existentes de Colaborador conservan sus permisos y se muestran como Programador. |
| RN-03 | Cada proyecto se vincula a un cliente. Para una asignación nueva o un cambio de cliente, el cliente de destino debe estar activo. Desactivar un cliente conserva sus proyectos, pero impide que el portal muestre los proyectos de ese cliente. |
| RN-04 | El cliente solo puede consultar proyectos asociados a su cuenta. Puede consultar etapas, facturas, anticipos y pagos, pero no costos internos, horas internas, notas internas ni auditoría. |
| RN-05 | Cuando hay fecha de inicio y fecha de entrega del proyecto, la segunda no puede ser anterior a la primera. Cada etapa puede registrar una fecha prevista y horas previstas y reales. Una etapa marcada como entregada requiere fecha real. |
| RN-06 | El indicador de avance es **etapas entregadas de etapas no canceladas**. No representa porcentaje de horas, presupuesto gastado ni porcentaje estimado del trabajo. |

## Costos, facturación y pagos

| ID | Regla |
| --- | --- |
| RN-07 | Solo Administrador y Gestor registran o anulan movimientos. Cada registro tiene un tipo: costo, recargo, factura, anticipo o pago. Facturar no significa cobrar. |
| RN-08 | El costo total es la suma de los costos base y los recargos vigentes. Un recargo conserva su porcentaje, motivo y base al registrarse. No se suma automáticamente a la facturación ni se recalcula si después cambian los costos. |
| RN-09 | El total cobrado suma anticipos y pagos vigentes. El saldo pendiente es **facturado menos cobrado**, con un mínimo de cero. Si lo cobrado supera lo facturado, la diferencia se muestra como crédito a favor. Un anticipo no se vuelve a capturar como pago. |
| RN-10 | El resumen se calcula en MXN. Para un movimiento en USD, EUR, CAD o GBP se conserva la moneda, el importe original, la fecha del movimiento y el tipo de cambio manual en MXN por unidad. Se redondea al centavo. La calculadora de divisas no registra movimientos. |
| RN-11 | Los movimientos no se eliminan. Se pueden anular con motivo; dejan de participar en los totales y su registro queda en auditoría. Si un recargo ya no corresponde, debe anularse o sustituirse de forma explícita. |

**Ejemplo:** si se facturan $30,000 MXN y se registran $10,000 de anticipo y $7,500 de pago, lo cobrado es $17,500 y el saldo pendiente es $12,500. Los costos internos no intervienen en ese cálculo.

## Mensajes, código y auditoría

| ID | Regla |
| --- | --- |
| RN-12 | Cada proyecto tiene un chat grupal. Programadores y Usuarios asignados pueden leer y publicar mensajes internos o compartidos solo en sus proyectos; el cliente solo lee mensajes compartidos de los suyos y sus respuestas quedan visibles para el equipo. No se envían correos ni mensajes externos. |
| RN-13 | La ficha muestra una rama de un repositorio público de GitHub. Un colaborador asignado puede proponer un repositorio desde su cuenta conectada. Administrador o Gestor deciden si lo vinculan; la propuesta no reemplaza el vínculo existente por sí sola. |
| RN-14 | El código es de solo lectura. El cliente puede verlo solo si se comparte expresamente en su proyecto. Vincular GitHub no concede permiso para subir cambios a un repositorio. |
| RN-15 | La auditoría registra autor, fecha y operación en cambios de proyecto, etapas y movimientos, así como en asignaciones, mensajes y vínculos de repositorio. Las ediciones contempladas conservan los valores anteriores y nuevos. Los mensajes se registran como evento sin copiar su contenido al reporte. Administrador, Gestor y Auditor pueden exportar PDF, CSV o JSON. El Auditor solo consulta. |

## Versiones de presupuesto

| ID | Regla |
| --- | --- |
| RN-16 | Administrador y Gestor pueden guardar una versión numerada del presupuesto interno. Se conserva autor, fecha, nota opcional y el importe de costos y recargos vigentes al momento de guardar. |
| RN-17 | Las versiones no se editan ni se recalculan. Un cambio posterior se guarda como una versión nueva; comparar versiones no modifica la facturación ni el saldo del proyecto. |

## Límites de la versión

La aplicación **registra** facturación y cobros; no emite CFDI ni procesa pagos. La aprobación formal de horas y gastos no forma parte del flujo desplegado. Guardar una versión del presupuesto no equivale a aprobarla.

[Volver al README](../README.md) · [Ver casos de uso](casos-de-uso.md)
