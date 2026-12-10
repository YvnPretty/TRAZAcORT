# TrazaCost

**Sistema de gestión de proyectos de software**  
Instituto Tecnológico de Milpa Alta II · TecNM

TrazaCost propone reunir el avance de proyectos, presupuestos, horas, gastos, facturas, cobros y anticipos de una empresa de desarrollo de software. El objetivo es distinguir lo planeado, lo facturado, lo cobrado y el costo real, conservando el historial de los cambios.

## Vistas y alcance actual

| Vista | Qué se puede revisar |
| --- | --- |
| [Acceso](index.html) | Inicio de sesión local y entrada a la previsualización. |
| [Panel](vistas/panel.html) | Proyectos activos y registros recientes al iniciar sesión. |
| [Clientes](vistas/clientes.html) | Altas, consultas, edición, búsqueda y eliminación con la API local. |
| [Proyectos](vistas/proyectos.html) | Gestión de proyectos, seguimiento de avance e historial de presupuestos aprobados. |
| [Usuarios y permisos](vistas/usuarios.html) | Vista de diseño; la administración de cuentas y permisos aún no está conectada. |

Abre `index.html` directamente en el navegador y selecciona **Ver pantallas de diseño** para revisar la maqueta. Para guardar clientes, proyectos y presupuestos, inicia el servidor local descrito abajo.

## Iniciar sesión y gestionar registros

Requiere Node.js 22.13 o superior. Desde la carpeta del proyecto, en Bash:

```bash
read -rsp 'Contraseña local (mínimo 12 caracteres): ' TRAZA_CLAVE; printf '\n'
TRAZA_USUARIO=gestor@trazacost.test TRAZA_CLAVE="$TRAZA_CLAVE" node servidor/iniciar.cjs
unset TRAZA_CLAVE
```

Abre http://127.0.0.1:3000 e inicia sesión con el correo indicado y la contraseña que acabas de elegir. Los clientes, proyectos y presupuestos versionados se guardan en SQLite, en `datos/trazacost.sqlite`. Los presupuestos conservan su importe, moneda, motivo y versión; un proyecto con historial de presupuestos no se puede eliminar. No se publica la contraseña ni la base en GitHub. El servidor escucha solo en la computadora local; la vista de Vercel no guarda registros.

Pruebas: `node --test --test-reporter spec tests/*.test.cjs`.

## Estimador de presupuesto
Desde el panel, abre **Estimar presupuesto**. Captura horas y tarifa; los gastos y el recargo son opcionales.
El recargo se aplica a horas × tarifa + gastos. Ingresa un tope (opcional) para ver cuánto queda disponible o cuánto se excede. Después de calcular, puedes descargar el desglose en CSV. El cálculo se hace en el navegador y no se guarda en un servidor.
El estimador es independiente del presupuesto aprobado que se registra en Proyectos. Para la demo, abre **Ver un ejemplo de cálculo** y pulsa **Cargar y calcular ejemplo**.

Prueba del cálculo: `node --test tests/presupuesto.test.cjs`.

Para validar la pantalla antes de una entrega, usa la [guía de prueba del estimador](docs/pruebas-presupuesto.md).

## Estructura

```text
index.html          Diseño de acceso
vistas/             Panel y módulos iniciales
assets/css/         Estilos comunes y diseño adaptable
assets/js/          Sesión, clientes, proyectos, panel y estimador
servidor/           Sesión, API y persistencia local en SQLite
tests/              Pruebas del cálculo, la sesión y los registros
docs/               Equipo, alcance, vistas y ruta de implementación
```

## Documentación

- [Integrantes y responsabilidades](docs/integrantes.md)
- [Alcance y reglas de la propuesta](docs/alcance.md)
- [Mapa de vistas y criterios de revisión](docs/vistas.md)
- [Qué funciona hoy y qué falta implementar](docs/ruta-implementacion.md)

La arquitectura planteada en la propuesta es **React + Laravel + MariaDB + Docker Compose**. La primera conexión funcional usa Node.js y SQLite en local; la migración al esquema propuesto sigue pendiente.
La autenticación disponible usa una sola cuenta configurada por variables de entorno; la administración de usuarios y los permisos por perfil aún no están conectados.
