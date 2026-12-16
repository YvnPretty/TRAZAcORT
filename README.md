# TrazaCost

Sistema de gestión de proyectos de software. Reúne el avance de las entregas, los costos, la facturación, los cobros y el historial de cambios en una misma ficha.

**Tecnológico Nacional de México · Instituto Tecnológico de Milpa Alta II**

[Ver demostración en Render (MariaDB)](https://trazacost-ogkt.onrender.com/) · [Reglas de negocio](docs/reglas-de-negocio.md) · [Casos de uso](docs/casos-de-uso.md)

## Entrega conforme a la consigna

**TrazaCost usa React, Laravel y MariaDB.** Puedes reproducir la entrega con Docker Compose o abrir la demostración pública en Render, que usa MariaDB Cloud por TLS.

| Requisito | Versión de entrega |
| --- | --- |
| Dockerización y documentación en GitHub | [Docker Compose](docker-compose.yml) y este README |
| Backend en Laravel | [Aplicación Laravel](backend/) |
| Frontend en React, Angular o Vue | [React](frontend/) |
| Base de datos MongoDB o MariaDB | MariaDB en Docker Compose y MariaDB Cloud en Render |

## Qué hace el sistema

- **Seguimiento:** organiza proyectos por cliente y registra etapas, fechas de entrega y horas previstas y reales. En **Proyectos → Abrir ficha → Horas**, Administración y Gestión aprueban horas o solicitan correcciones. Al actualizar una instalación existente, ejecuta `php artisan migrate` en el backend antes de usar esta versión.
- **Costos y cobros:** separa costos internos, facturación, anticipos y pagos. Calcula saldos y conserva el tipo de cambio de cada operación en otra moneda.
- **Presupuestos:** guarda y compara versiones de costos y recargos con sus importes y tipos de cambio originales. No altera los cobros.
- **Colaboración:** permite asignar integrantes por proyecto, publicar notas internas o compartir mensajes con el cliente.
- **Código:** muestra commits y archivos de un repositorio público de GitHub. El equipo puede elegir el repositorio desde su cuenta conectada; los cambios de código se siguen subiendo a GitHub.
- **Auditoría:** conserva el historial por proyecto y permite descargarlo en PDF, CSV o JSON.

## Perfiles

| Perfil | Qué puede hacer |
| --- | --- |
| Administrador | Crear cuentas, asignar programadores y usuarios a proyectos y usar las funciones de gestión. |
| Gestor | Gestionar clientes, proyectos, entregas y movimientos financieros; aprobar repositorios propuestos. |
| Programador | Las cuentas existentes con perfil Colaborador conservan sus permisos y se muestran como Programador. Puede actualizar etapas, participar en el chat grupal y consultar o proponer repositorios en sus proyectos asignados; no accede a finanzas. |
| Usuario | Las cuentas públicas nuevas usan este perfil. Un administrador puede asignarlas a proyectos; tienen la vista del equipo, el chat grupal y acceso solo a sus proyectos asignados, sin acceso a finanzas. |
| Cliente | Consultar sus entregas, facturas y cobros, y responder mensajes compartidos. Ve el código solo cuando se habilita para su proyecto. |
| Auditor | Consultar y exportar el historial de proyectos sin modificar registros. |

## Probar el flujo

1. Entra con la cuenta y el perfil que te haya asignado el administrador.
2. Como gestor, abre **Proyectos → Abrir ficha**. Desde ahí puedes registrar una etapa, consultar **Costos y cobros** o publicar una actualización.
3. Como cliente, entra a **Mis proyectos** y abre tu ficha para consultar entregas, facturas, pagos y mensajes.
4. Para revisar quién hizo un cambio y cuándo, abre **Ver auditoría** en la ficha o entra con el perfil Auditor. Descarga PDF, CSV o JSON.
5. En **Presupuestos**, guarda una versión antes y después de modificar costos o recargos para comparar ambos totales.

La instancia de Render contiene un proyecto de demostración de Café Nube. Sus facturas y pagos son simulados.

## Ejecutar localmente

Requisitos: Docker Engine y Docker Compose v2. Desde la raíz del repositorio:

~~~bash
bash iniciar-docker.sh
docker compose exec backend php artisan trazacost:admin 'tu-correo@ejemplo.com'
~~~

El segundo comando es para crear la primera cuenta de administrador; la contraseña se solicita en la terminal. Abre **http://127.0.0.1:18990/**. Si Docker requiere permisos elevados en tu equipo, ejecuta el comando de Compose con `sudo`.

| Componente | Tecnología |
| --- | --- |
| Interfaz | React y Vite; Nginx en Docker local |
| API | Laravel y PHP |
| Base de datos | MariaDB en Docker local; MariaDB Cloud en Render |
| Despliegue | Docker Compose local; Docker y HTTPS en Render |

El entorno local guarda los registros en el volumen `mariadb_data`. No uses `docker compose down -v` si quieres conservarlos. El `.env` se mantiene fuera de Git.

## Despliegue y pruebas

- [Guía para desplegar en Render con MariaDB](docs/despliegue-mariadb.md). La demo usa una base persistente por TLS. El esquema de Render conserva PostgreSQL como opción de recuperación; para una instalación nueva configura tu propia conexión MariaDB.
- [Configuración de Render](render.yaml) y [Dockerfile de producción](Dockerfile.render). El arranque ejecuta las migraciones; la primera cuenta se genera solo si todavía no hay usuarios. Los secretos se configuran en el servicio, no en Git.
- Para instalar **Conectar GitHub** en otra instancia, registra una aplicación OAuth y configura `TRAZACOST_GITHUB_CLIENT_ID` y `TRAZACOST_GITHUB_CLIENT_SECRET`. La URL de retorno es `https://<tu-dominio>/api/github/callback`. No se requieren permisos de escritura ni acceso a repositorios privados.
- Pruebas: ejecuta `npm ci`, `npm run lint` y `npm run build` en `frontend/`. En `backend/`, con dependencias instaladas y una clave de aplicación de pruebas, ejecuta `php artisan test`. Usa SQLite en memoria con PDO SQLite; nunca apuntes la suite a los datos de producción.

## Documentación

- [Reglas de negocio](docs/reglas-de-negocio.md)
- [Casos de uso](docs/casos-de-uso.md)
- [Prueba de roles de punta a punta](docs/prueba-de-roles.md)
- [Versiones del presupuesto](docs/versiones-presupuesto.md)
- [Alcance funcional](docs/alcance.md)
- [Ruta de implementación](docs/ruta-implementacion.md)
- [Integrantes y responsabilidades](docs/integrantes.md)

El código en `index.html`, `vistas/` y `servidor/` corresponde a una edición anterior. Su [estimador de presupuesto](docs/pruebas-presupuesto.md) no alimenta el sistema actual de Laravel.

### Pagos privados por integrante

En la ficha de un proyecto operativo, asigna al programador en **Equipo**. En
**Pagos del equipo**, Administración registra un solo monto acordado por
integrante en MXN. El programador entra a la misma ficha y consulta **Mi pago**:
solo recibe su propio monto y el estado pendiente o pagado. Clientes, gestores
y auditores no tienen acceso a este apartado. Para privacidad, los importes
no se incluyen en los reportes de auditoría del proyecto.

Registrar como pagado confirma un pago externo, no inicia una transferencia,
ni genera facturas, movimientos o costos de mano de obra adicionales. El monto
pagado queda bloqueado para evitar sobrescribirlo. No se capturan datos bancarios.

Lo disponible se actualiza al consultar la ficha: monto acordado × cobros
confirmados acumulados (anticipos y pagos en su equivalente MXN) ÷ precio
contratado en MXN. Se redondea hacia abajo en centavos y nunca rebasa el
monto acordado. Sin precio positivo no se libera saldo. No se cuentan facturas
emitidas, movimientos anulados ni proyectos de prueba. Anular un cobro recalcula
lo disponible sin cambiar el estado de un pago al programador ya registrado.

### Reparto de trabajo en solicitudes formales

1. El cliente acepta la cotización formal. Administración selecciona al gestor
   responsable en **Solicitudes**.
2. El gestor registra las tareas y su fecha, especialidad y horas previstas;
   indica quién está disponible, sus especialidades y la tarifa acordada en
   MXN por hora. El sistema reparte de mayor a menor duración y elige, entre
   quienes cubren la especialidad, a la persona con menos horas asignadas.
3. El servidor suma las horas por persona, multiplica por su tarifa y convierte
   a MXN, USD o EUR con el tipo de cambio guardado en la cotización aceptada.
   Verifica que la suma no exceda el precio acordado. No inventa tarifas.
4. Cada integrante consulta sus propias tareas, fechas e importe en **Mis tareas y mi pago** al entrar.
   Al abrir el proyecto, también ve las tareas y el monto en **Seguimiento**.
   La bitácora registra responsables y etapas sin exponer los montos privados.
5. Los cobros confirmados liberan el saldo proporcional sobre la cotización
   original. El saldo mostrado no es una transferencia ni confirma que los
   fondos se hayan pagado al integrante. El flujo simulado se mantiene separado.

El cálculo se hace sobre horas planeadas; el registro de horas reales no
recalcula el monto acordado. Los importes de proyectos anteriores se conservan.

### Cotización automática del portal

El cliente elige tipo de proyecto, funciones, fecha y moneda. El sistema guarda el
precio y los entregables de la versión que aceptó. Los importes usan el tarifario
interno del cotizador (no son salarios comprobados) y, en USD/EUR, una referencia
publicada por el BCE con fecha. Si no hay referencia reciente, no se ofrece un
precio extranjero; MXN sigue disponible. La aceptación no procesa ningún cargo.

Administración asigna al gestor. El gestor solo selecciona integrantes y las
especialidades que cubren. El servidor reutiliza tareas, horas y tarifas de la
cotización para calcular un monto previsto confidencial por persona; no hay que
volver a escribir el alcance o el precio. Las solicitudes antiguas se conservan.

### Stripe Checkout y conciliación

La pasarela queda **deshabilitada por defecto**. En Render, configura secretos
desde Environment, no en GitHub ni por chat:

- TRAZACOST_STRIPE_MODE: primero test; cambiar a live solo después de validar.
- TRAZACOST_STRIPE_KEY: clave de API del modo elegido.
- TRAZACOST_STRIPE_WEBHOOK_SECRET: secreto de firma del destino de ese modo.
- TRAZACOST_STRIPE_RETURN_URL: origen del sitio, por ejemplo
  https://trazacost-ogkt.onrender.com (sin ruta).
- TRAZACOST_STRIPE_AUTOMATIC_TAX: live requiere true y Stripe Tax configurado por
  el titular. La cotización va antes de impuestos y Stripe muestra los aplicables
  antes de que el comprador confirme. Verificar la configuración fiscal y del
  negocio con el titular antes de activar. Stripe Tax puede tener cargos propios.

Configura el destino de webhook en
https://trazacost-ogkt.onrender.com/api/webhooks/stripe para estos eventos de la cuenta:
invoice.paid, checkout.session.completed, checkout.session.async_payment_succeeded,
checkout.session.async_payment_failed, checkout.session.expired, charge.updated,
charge.refunded, charge.dispute.created, charge.dispute.closed,
charge.dispute.funds_withdrawn, charge.dispute.funds_reinstated,
payout.reconciliation_completed, payout.paid, payout.failed, payout.canceled.
Consulta la [guía de Checkout](https://docs.stripe.com/checkout/fulfillment.md?ui=full-page)
y la [guía de conciliación de liquidaciones](https://docs.stripe.com/payouts/reconciliation).

Para probar las tres mensualidades configura el modo `test` con
`TRAZACOST_STRIPE_AUTOMATIC_TAX=false`. La cuenta de prueba necesita permisos
para Checkout, productos y calendarios de suscripción. El cliente autoriza la
primera cuota en Checkout y las dos siguientes se programan al confirmar el
primer pago. El plan termina al completar esos dos meses. El primer pago
absorbe la diferencia de un centavo cuando la división no es exacta.
Comprueba `invoice.paid` y el saldo en la solicitud. Ante un rechazo posterior,
revisa las facturas pendientes y los reintentos en el panel de Stripe.
La demostración con tarjeta ficticia disponible sin claves solo cambia la pantalla.

Sobre cotizaciones automáticas aceptadas, el cliente puede abonar o pagar su
saldo en la moneda cotizada. Si se confirma antes de que el gestor inicie el
proyecto, queda en la solicitud y pasa al historial al iniciarlo. El retorno
desde la pasarela no confirma el pago: se verifica la firma y se vuelve a
consultar Stripe. Las pruebas no generan movimientos ni saldo para el equipo;
los cobros reales confirmados sí, descontando impuestos y ajustes verificados.
Los importes individuales siguen siendo privados y TrazaCost no paga al equipo.

En la ficha, **Costos y cobros → Cobros en línea y conciliación** muestra bruto,
comisión, neto y moneda del saldo en Stripe. Si Stripe proporciona el desglose
de un depósito automático, aparece su lote, estado y fecha estimada. Sigue
siendo necesario contrastarlo con el estado de cuenta; no se consultan bancos
ni se inician depósitos. Auditoría puede consultar sin conciliar. Las disputas
y los reembolsos parciales con impuestos se marcan para revisión antes de
liberar saldo; se resuelven en Stripe, no mediante la anulación manual de un
movimiento. Un monto de prueba reconcilia solo el entorno de prueba.

Antes de activar live: realiza una prueba con el sandbox de la cuenta del
titular, comprueba un evento firmado y conciliado y revisa el neto de un lote.
Nunca envíes dinero real para validar una instalación de test.
