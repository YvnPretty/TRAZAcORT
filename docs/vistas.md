# Mapa de vistas iniciales

| Archivo | Elementos previstos | Estado actual |
| --- | --- | --- |
| `index.html` | Correo y contraseña; entrada a la previsualización. | Sin autenticación. |
| `vistas/panel.html` | Indicadores de proyectos activos, costo real y por cobrar; proyectos recientes. | Sin cifras ni registros. |
| `vistas/clientes.html` | Directorio y ficha de nombre, contacto, correo y teléfono. | Sin altas, ediciones ni búsquedas reales. |
| `vistas/proyectos.html` | Cartera; ficha de cliente, responsable, tecnologías y fechas. | Sin proyectos ni seguimiento de avance. |
| `vistas/usuarios.html` | Cuentas y ficha de usuario con selector de perfil. | Sin usuarios ni permisos aplicados. |

## Cómo revisar la maqueta

1. Abrir `index.html` y usar **Ver pantallas de diseño**.
2. Entrar a cada módulo por el menú. Confirmar que el enlace activo corresponde a la vista.
3. Revisar que los campos estén vacíos y que las acciones de acceso y guardado no se puedan ejecutar.
4. Reducir el ancho a un teléfono: el menú y las tarjetas se reordenan; las tablas anchas se desplazan dentro de su panel.

La única interacción es la navegación entre archivos. No se guardan formularios ni se simulan cálculos, sesión o permisos.

[Volver al proyecto](../README.md)
