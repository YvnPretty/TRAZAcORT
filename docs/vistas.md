# Mapa de vistas iniciales

| Archivo | Elementos previstos | Estado actual |
| --- | --- | --- |
| `index.html` | Correo y contraseña; entrada a la previsualización. | Sin autenticación. |
| `vistas/panel.html` | Proyectos activos y registros recientes. | Consulta proyectos de la API cuando hay una sesión activa. |
| `vistas/clientes.html` | Directorio y ficha de nombre, contacto, correo y teléfono. | Alta, edición, búsqueda y eliminación mediante la API. No permite borrar clientes con proyectos asociados. |
| `vistas/proyectos.html` | Cartera, cliente, responsable, tecnologías, fechas y avance. | CRUD mediante la API; los proyectos con historial presupuestal no se pueden eliminar. |
| `vistas/proyectos.html` | Presupuestos aprobados por proyecto. | Guarda versiones con importe, moneda, fecha y motivo en SQLite. |
| `vistas/usuarios.html` | Cuentas y ficha de usuario con selector de perfil. | Vista de diseño; no administra cuentas ni aplica permisos. |

## Cómo revisar la maqueta

1. Abrir `index.html` y usar **Ver pantallas de diseño**.
2. Entrar a cada módulo por el menú. Confirmar que el enlace activo corresponde a la vista.
3. Para probar los registros, inicia el servidor local y autentícate; sin sesión las acciones quedan deshabilitadas.
4. Reducir el ancho a un teléfono: el menú y las tarjetas se reordenan; las tablas anchas se desplazan dentro de su panel.

La vista estática permite navegar y usar el estimador. Con el servidor local, clientes, proyectos y versiones de presupuesto persisten en SQLite. La administración de usuarios y los permisos por perfil siguen pendientes.

[Volver al proyecto](../README.md)
