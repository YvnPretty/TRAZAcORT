# Reglas de negocio

**TrazaCost · Sistema de gestión de proyectos de software**

Este documento describe el comportamiento de la aplicación vigente. Los requisitos de la propuesta que aún no están integrados se indican al final.

## Acceso y proyectos

| ID | Regla |
| --- | --- |
| RN-01 | El acceso requiere una cuenta activa. El registro público permite elegir Cliente o Colaborador. Cada cliente nuevo recibe una ficha propia. El colaborador accede a los proyectos que le asigne el administrador. Los demás perfiles requieren alta administrativa. Los permisos se comprueban en el servidor, no solo en la interfaz. |
| RN-02 | Administrador y Gestor gestionan la cartera. Solo el Administrador da de alta cuentas y asigna o retira Programadores y Usuarios. Ambos perfiles trabajan únicamente en los proyectos a los que están asignados y no acceden a finanzas. Las cuentas existentes de Colaborador conservan sus permisos y se muestran como Programador; las altas públicas nuevas usan el perfil Usuario. |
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
| RN-10 | El resumen se calcula en MXN. Para un movimiento en USD o EUR se conserva la moneda, el importe original, la fecha del movimiento y el tipo de cambio manual en MXN por unidad. Se redondea al centavo. La calculadora de divisas no registra movimientos. |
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

## Revisión interna de horas

**RN-18.** Cada etapa con horas reales capturadas aparece en **Horas** para el equipo asignado. Cero horas es una captura válida. La ficha excluye las etapas canceladas y distingue las etapas sin captura. Los totales reflejan el proyecto completo aunque se filtre la lista.

**RN-19.** El Administrador o Gestor puede aprobar las horas o solicitar una corrección con motivo. El equipo corrige desde Seguimiento. Cambiar el título, las horas previstas o las reales, o cancelar la etapa, invalida la revisión. Cambiar solo la fecha conserva la decisión. La auditoría guarda cada decisión y su invalidación. Una ficha desactualizada debe recargarse antes de guardar.

**RN-20.** El cliente no recibe las horas ni los comentarios de revisión. La aprobación registra costos internos por integrante. La facturación y los cobros siguen siendo independientes.

**RN-21.** En Rentabilidad, Administración y Gestión fijan el precio contratado, el presupuesto máximo de costos y las tarifas del equipo por proyecto en MXN. El margen proyectado divide el precio menos los costos vigentes entre el precio. Sin precio positivo, el margen queda sin calcular. Un costo superior al presupuesto activa una alerta. Las versiones de presupuesto siguen siendo cortes históricos independientes.

**RN-22.** Cada integrante registra sus propias horas y el gestor puede distribuir el total. Al guardar una captura se conserva su tarifa. Una captura sin tarifa debe volver a guardarse después de configurarla. Si se modifica la cantidad de horas de una persona se aplica su tarifa vigente a esa nueva captura. Las horas sin cambios conservan su valor.

**RN-23.** Una aprobación requiere que el desglose cubra todas las horas con tarifa. Se genera un movimiento de costo por integrante. Solo Gestión o Administración pueden invalidar etapas ya costeadas. La invalidación anula los movimientos derivados y deja evidencia de la operación. Los recargos anteriores conservan su base original. Los costos manuales pueden clasificarse por tecnología. El equipo y el cliente no reciben las tarifas.

**RN-24.** El chat mantiene separados el canal interno y el compartido. Los clientes solo acceden al segundo. Cada canal muestra hasta 100 mensajes y se actualiza cada 15 segundos mientras está abierto.

## Solicitudes y cotizaciones

**RN-25.** El cliente solicita un proyecto desde su cuenta activa. Un gestor o administrador revisa la solicitud y elige a un integrante activo para preparar la cotización. Este encargo solo permite cotizar.

**RN-26.** Gestión o Administración publica la propuesta. Solo la cuenta solicitante puede aceptar la versión vigente o pedir cambios con un comentario. Cada nueva propuesta conserva el historial de alcance, precio en MXN y entrega. Si la fecha pasa, se requiere otra propuesta y otra aceptación.

**RN-27.** Tras la aceptación, Administración asigna uno o más integrantes activos. Gestión o Administración inicia el proyecto en una sola operación que registra precio, entrega, integrantes y evidencia de aceptación. El presupuesto interno, la facturación y los cobros se gestionan por separado.

## Límites de la versión

La aplicación **registra** facturación y cobros; no emite CFDI ni procesa pagos. La aprobación de gastos queda pendiente. Guardar una versión del presupuesto no equivale a aprobarla.

[Volver al README](../README.md) · [Ver casos de uso](casos-de-uso.md)

### Moneda de pago solicitada

Antes de cotizar, el cliente elige MXN, USD o EUR. El cotizador asignado captura el precio base en pesos. Para USD o EUR, el sistema divide el precio base entre el tipo de cambio acordado en MXN por unidad y redondea al centavo. Cada versión conserva la base interna, el importe original, la tasa y su equivalente en pesos. El cliente solo ve el precio de su cotización una vez que se la envían. El proyecto usa el equivalente MXN para los reportes internos. Las cotizaciones anteriores al cambio conservan su importe en MXN. Enviar o aceptar la cotización no genera cargos.

### Cotización inmediata para el cliente

El cliente ya autenticado describe su alcance, adjunta referencias opcionales y elige una moneda; el servidor calcula la estimación en ese momento. Las tarifas y tasas actuales son ilustrativas. No se interpreta ni envía a terceros el contenido de los archivos. El cliente puede rechazar sin guardar la solicitud, o continuar y registrar un ensayo. Solo continuar persiste la solicitud y sus referencias. El pago simulado se marca como tal, no crea cobros, facturas ni proyectos reales; el flujo histórico de las cotizaciones existentes no cambia.

Con un pago simulado, Administración puede asignar un gestor activo. Solo ese gestor puede guardar el equipo e iniciar el proyecto de prueba. Sin pago simulado, sin gestor asignado o sin equipo activo el inicio se rechaza. El proyecto conserva referencias y una etapa de planeación; solo el cliente solicitante, el gestor, los colaboradores asignados y Administración tienen acceso operativo. Se etiqueta como prueba, no crea cobros, no admite movimientos financieros y queda fuera de los totales del tablero.
