# TrazaCost

**Sistema de gestión de proyectos de software**  
Instituto Tecnológico de Milpa Alta II · TecNM

TrazaCost propone reunir el avance de proyectos, presupuestos, horas, gastos, facturas, cobros y anticipos de una empresa de desarrollo de software. El objetivo es distinguir lo planeado, lo facturado, lo cobrado y el costo real, conservando el historial de los cambios.

## Primera entrega: diseño HTML y CSS

| Vista | Qué se puede revisar |
| --- | --- |
| [Acceso](index.html) | Diseño del inicio de sesión y entrada a la previsualización. |
| [Panel](vistas/panel.html) | Indicadores sin cifras y tabla inicial de proyectos. |
| [Clientes](vistas/clientes.html) | Directorio vacío y ficha de contacto. |
| [Proyectos](vistas/proyectos.html) | Cartera vacía y ficha de planificación. |
| [Usuarios y permisos](vistas/usuarios.html) | Listado vacío y diseño de asignación de perfiles. |

Abre `index.html` directamente en el navegador y selecciona **Ver pantallas de diseño**. No necesitas instalar dependencias ni correr un servidor. Los enlaces navegan entre archivos; el acceso y las acciones de guardado están deshabilitados. No hay ejemplos precargados, autenticación activa, cálculo, API ni base de datos en este corte.

## Estimador de presupuesto
Desde el panel, abre **Estimar presupuesto**. Captura horas y tarifa; los gastos y el recargo son opcionales.
El recargo se aplica a horas × tarifa + gastos. Ingresa un tope (opcional) para ver cuánto queda disponible o cuánto se excede. Después de calcular, puedes descargar el desglose en CSV. El cálculo se hace en el navegador y no se guarda en un servidor.
No es un presupuesto aprobado ni habilita el registro de proyectos.

Prueba del cálculo: `node --test tests/presupuesto.test.cjs`.

Para validar la pantalla antes de una entrega, usa la [guía de prueba del estimador](docs/pruebas-presupuesto.md).

## Estructura

```text
index.html          Diseño de acceso
vistas/             Panel y módulos iniciales
assets/css/         Estilos comunes y diseño adaptable
docs/               Equipo, alcance y mapa de vistas
```

## Documentación

- [Integrantes y responsabilidades](docs/integrantes.md)
- [Alcance y reglas de la propuesta](docs/alcance.md)
- [Mapa de vistas y criterios de revisión](docs/vistas.md)

La arquitectura planteada en la propuesta es **React + Laravel + MariaDB + Docker Compose**. Los archivos actuales son maquetas HTML/CSS y no instalan esa arquitectura.
