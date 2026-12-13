# Casos de uso

**TrazaCost · Sistema de gestión de proyectos de software**

Cada caso describe qué hace el usuario, qué responde el sistema y cómo se comprueba el resultado.

## CU-01. Iniciar sesión

**Actores:** Administrador, Gestor, Programador, Usuario, Cliente y Auditor. **Regla:** [RN-01](reglas-de-negocio.md#acceso-y-proyectos).

1. La persona ingresa su correo y contraseña.
2. El sistema verifica las credenciales y el estado de la cuenta.
3. Abre el panel, el portal de proyectos o el módulo de auditoría, según el perfil.

**Alternativa:** una contraseña incorrecta o una cuenta inactiva no inicia sesión. **Resultado:** cada perfil accede solo a las funciones permitidas.

## CU-02. Dar de alta y asignar un integrante

**Actor:** Administrador. **Reglas:** RN-01 y RN-02.

1. La persona puede crear su cuenta y elegir el perfil **Programador** o **Cliente**. El Administrador también puede registrar cuentas de **Programador** o **Usuario**.
2. Abre un proyecto y agrega la cuenta en **Equipo**.
3. La persona inicia sesión con su propia cuenta y encuentra el proyecto en **Mis proyectos**.

**Alternativa:** si se retira la asignación, deja de poder abrir ese proyecto. **Resultado:** la asignación o el retiro queda en el historial.

## CU-03. Registrar y actualizar un proyecto

**Actores:** Gestor y Administrador. **Reglas:** RN-03 y RN-05.

1. Registra o selecciona un cliente activo.
2. Captura nombre, responsable, tecnologías, fechas y estado del proyecto.
3. Guarda y abre la ficha del proyecto.

**Alternativa:** no se guarda una fecha final anterior a la inicial ni una nueva asignación a un cliente inactivo. **Resultado:** el proyecto aparece asociado al cliente correcto.

## CU-04. Registrar el avance de una entrega

**Actores:** Gestor, Administrador, Programador y Usuario asignados. **Reglas:** RN-02, RN-05 y RN-06.

1. Abre **Seguimiento** y crea o actualiza una etapa.
2. Indica fecha prevista, horas y estado; si marca **Entregado**, registra la fecha real.
3. El cliente consulta el conteo de etapas entregadas y la próxima entrega fechada, sin ver las horas internas.

**Alternativa:** marcar una etapa como entregada sin fecha real no guarda el cambio. **Resultado:** el avance y el historial se actualizan.

## CU-05. Registrar una factura y un cobro

**Actores:** Gestor y Administrador. **Reglas:** RN-07, RN-09 y RN-10.

1. En **Costos y cobros**, registra una **Factura emitida** con concepto, fecha, importe y moneda.
2. Al confirmar un ingreso, registra **Anticipo recibido** o **Pago recibido** como movimiento separado.
3. El sistema actualiza lo facturado, lo cobrado y el saldo; el cliente consulta los importes en **Facturas y pagos**.

**Alternativa:** si la moneda no es MXN, se solicita un tipo de cambio válido. **Resultado:** cada importe conserva su origen y el saldo no confunde facturación con cobro.

## CU-06. Aplicar un recargo o corregir un movimiento

**Actores:** Gestor y Administrador. **Reglas:** RN-08, RN-10 y RN-11.

1. Para un recargo, indica porcentaje y motivo. El sistema calcula el importe con los costos base vigentes.
2. Para corregir un movimiento, elige **Anular** e indica el motivo.
3. El sistema lo excluye de los totales y conserva la operación en el historial.

**Alternativa:** sin base suficiente para generar un importe, no se registra el recargo. **Resultado:** el ajuste es rastreable y el registro original se conserva.

## CU-07. Consultar un proyecto y responder al equipo

**Actores:** Cliente, Programador o Usuario asignado. **Reglas:** RN-02, RN-04 y RN-12.

1. Abre un proyecto de **Mis proyectos** y entra a su chat grupal desde la ficha.
2. Programadores y Usuarios asignados pueden leer y publicar mensajes internos o compartidos.
3. El Cliente solo lee mensajes compartidos y sus respuestas quedan visibles para el equipo.

**Alternativa:** un proyecto ajeno y sus mensajes no se muestran; el Usuario y el Programador no acceden a finanzas. **Resultado:** la comunicación queda limitada al grupo del proyecto asignado.

## CU-08. Proponer o vincular un repositorio

**Actores:** Programador o Usuario asignado, Gestor y Administrador. **Reglas:** RN-13 y RN-14.

1. En **Código**, conecta tu cuenta de GitHub y selecciona un repositorio público disponible.
2. Si eres Programador o Usuario, envía la propuesta. El Gestor o Administrador revisa y decide si vincula ese repositorio.
3. Abre un commit y navega sus archivos. La subida de código se sigue haciendo en GitHub.

**Alternativa:** si no se aprueba la propuesta, el repositorio vigente no cambia. El cliente solo ve el código si se habilita para su proyecto. **Resultado:** se consulta una versión real sin modificar su autoría.

## CU-09. Consultar y exportar la auditoría

**Actores:** Auditor, Gestor y Administrador. **Regla:** RN-15.

1. Selecciona el proyecto en **Auditoría** o abre **Ver auditoría** desde su ficha.
2. Revisa autor, fecha, operación y datos anteriores o nuevos cuando corresponda.
3. Descarga el PDF para consulta, el CSV para una hoja de cálculo o el JSON para un análisis con otras herramientas.

**Alternativa:** un proyecto sin eventos muestra un historial vacío. El Auditor no puede editar los datos. **Resultado:** se obtiene un respaldo consultable de los eventos registrados.

## CU-10. Guardar y comparar versiones del presupuesto

**Actores:** Gestor y Administrador. **Reglas:** RN-16 y RN-17.

1. Abre la ficha del proyecto y entra a **Presupuestos**.
2. Guarda una versión con un nombre y, si hace falta, una nota del corte. El sistema conserva los costos, recargos y tipos de cambio de ese momento.
3. Al cambiar los costos, guarda otro corte y consulta ambas versiones con su diferencia.

**Resultado:** se puede explicar el aumento o disminución sin alterar el historial ni los cobros.

[Volver al README](../README.md) · [Ver reglas de negocio](reglas-de-negocio.md)
