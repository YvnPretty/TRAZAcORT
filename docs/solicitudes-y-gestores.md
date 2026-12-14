# De la solicitud al proyecto

| Paso | Quién lo hace | Dónde | Qué ocurre |
| --- | --- | --- | --- |
| 1. Enviar idea | Cliente | Portal → Solicitudes y cotizaciones | Describe el proyecto; fecha y presupuesto aproximado son opcionales. |
| 2. Revisar y cotizar | Administrador | Solicitudes | Envía alcance, importe en MXN, anticipo y condiciones de pago. |
| 3. Responder | Cliente | Solicitudes y cotizaciones | Pide ajustes o acepta la versión vigente. La aceptación abre un proyecto en Planeación y guarda el acuerdo. |
| 4. Delegar | Administrador | Proyecto → Equipo → Gestor del proyecto | Asigna una cuenta activa de Gestor. Puede reasignarla o retirarla. |
| 5. Formar el equipo | Gestor | Proyectos → Abrir ficha → Equipo | Agrega cuentas activas de Programador o Usuario. |
| 6. Ejecutar y registrar | Gestor y equipo | Seguimiento y Costos y cobros | El equipo trabaja en las etapas. El gestor registra facturas y cobros reales; el cliente consulta sus avances y pagos. |

## Reglas

- El portal presupone una cuenta de Cliente vinculada a un cliente activo. El administrador crea esa cuenta desde Usuarios; el formulario público sigue siendo solo para Programador y Usuario.
- El presupuesto orientativo del cliente, la cotización acordada y el dinero facturado o cobrado son datos distintos. La aplicación no cobra automáticamente.
- El Gestor solo ve proyectos que tengan su cuenta asignada: también se limita el tablero, los accesos directos y la auditoría. «Responsable» no da acceso. El directorio general y el alta de proyectos son tareas del administrador.
- Los proyectos existentes no se borran ni se asignan por coincidencia de nombres. Antes del corte, prepara el mapa de cuentas Gestor y proyectos existentes; tras la migración, el administrador debe aplicarlo desde Equipo. Mientras no se asignen, quedan accesibles para administración, no para un gestor. Las cuentas Cliente y las asignaciones de integrantes no cambian.
- La cotización aceptada no se vuelve a editar a través de la solicitud. El acuerdo, la aceptación y los cambios de gestor dejan evidencia de auditoría. Para registrar un anticipo, espera a que se reciba el dinero.
- Mantener la base productiva respaldada. No ejecutar las pruebas de Laravel sobre ella: usan RefreshDatabase.

## Ensayo

1. Con dos cuentas Cliente de organizaciones distintas, comprueba que solo aparezcan solicitudes propias.
2. Envía una solicitud, cotízala como administrador, pide ajustes desde Cliente y luego acepta la nueva versión. Comprueba que no se crearon facturas ni pagos.
3. Asigna un gestor desde Equipo; abre su sesión y comprueba que solo figure ese proyecto, incluidas auditoría y finanzas. Agrega un trabajador.
4. Verifica que el trabajador ve su proyecto sin costos y que el Cliente ve el acuerdo en Facturas y pagos.
