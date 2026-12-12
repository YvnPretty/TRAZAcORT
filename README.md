# TrazaCost
Sistema de gestión de proyectos de software · TecNM, Instituto Tecnológico de Milpa Alta II.

TrazaCost separa el presupuesto, los costos reales y lo facturado y cobrado. Esta entrega funcional cubre el acceso, el directorio y la cartera de proyectos con **React, Laravel y MariaDB**.

**[Abrir TrazaCost en Render](https://trazacost-ogkt.onrender.com)**

[Desplegar otra instancia en Render](https://render.com/deploy?repo=https://github.com/YvnPretty/TRAZAcORT) · [Configuración del despliegue](render.yaml)

## Ejecutar con Docker
Requiere Docker Engine y Docker Compose v2. Desde la raíz:

```bash
bash iniciar-docker.sh
docker compose exec backend php artisan trazacost:admin 'tu-correo@ejemplo.com'
```

Si tu sesión usa Docker mediante sudo, antepón `sudo` al segundo comando. Solo necesitas ejecutarlo para crear tu primera cuenta. La contraseña se solicita por terminal y no se imprime. Abre **http://127.0.0.1:18990**.

- **frontend:** Nginx entrega React compilado y envía `/api` a Laravel en el mismo origen.
- **backend:** Laravel sobre PHP/Apache instala las dependencias durante la construcción y ejecuta las migraciones al arrancar.
- **mariadb:** guarda los registros en el volumen `mariadb_data`. No publica su puerto en el host.

El script genera llaves y contraseñas de base de datos en el `.env` local, ignorado por Git. Conserva ese archivo junto con tus respaldos. `docker compose stop` o `docker compose down` conservan los datos; no uses `down -v` si quieres mantenerlos. Cambia `TRAZACOST_PORT` para usar otro puerto local. El acceso es solo desde esta computadora.

## Qué puedes hacer
- Administrador: registrar cuentas e iniciar sesión.
- Administrador y gestor: registrar y editar clientes, crear un proyecto vinculado y actualizar sus datos y estado.
- Desactivar un cliente conserva sus proyectos; no se puede asignar uno nuevo a un cliente inactivo.
- El panel muestra cifras del servidor. Los perfiles colaborador, cliente y auditor aún no tienen módulos habilitados.

`index.html`, `vistas/` y `servidor/` contienen la edición anterior (HTML y un servidor local con SQLite). Se conservan como referencia y para el estimador; no son el acceso a la nueva aplicación. Un despliegue estático no aloja Laravel ni los datos. Para producción, sirve la compilación de React y proxifica `/api` hacia Laravel en el mismo origen HTTPS, con MariaDB persistente y secretos fuera de Git.

## Verificación y pendientes
- [Ruta de implementación](docs/ruta-implementacion.md)
- [Alcance y reglas](docs/alcance.md)
- [Integrantes](docs/integrantes.md)
- [Estimador de presupuesto anterior](docs/pruebas-presupuesto.md)

Para las pruebas de Laravel, PHP necesita PDO SQLite para la base en memoria o una **base MariaDB exclusiva de pruebas** configurada mediante variables de entorno. No ejecutes la suite sobre datos reales.

## Demo en Render
Esta rama sirve React y Laravel en un mismo origen y usa PostgreSQL. La base gratuita de la demo actual vence el 11 de enero de 2027. Para la primera sesión usa admin@trazacost.local y consulta INITIAL_ADMIN_PASSWORD en Environment del servicio. Render genera ambos secretos. La cuenta se crea solo si no hay usuarios. El servicio no importa datos de la computadora.

### Seguimiento, costos y auditoría

- En **Proyectos → Abrir ficha** el gestor registra etapas, fechas previstas/reales y horas previstas/reales. El progreso muestra etapas entregadas, sin contar las canceladas; no representa porcentaje de trabajo ni de presupuesto.
- En **Costos y cobros**, cada movimiento tiene un tipo: costo, recargo, factura, anticipo o pago. Costo total = costos base + recargos; total cobrado = anticipos + otros pagos. Saldo pendiente = facturado menos total cobrado (mínimo cero). Un exceso queda como crédito a favor. Los anticipos no se cuentan dos veces.
- El importe original y la tasa manual en MXN por unidad quedan guardados junto con la fecha del movimiento. Se redondea al centavo y el resumen se presenta en MXN. La calculadora también cruza divisas, pero no registra movimientos ni descarga tasas en vivo.
- Un recargo aplica al costo base vigente al registrarse. No aumenta automáticamente la facturación ni se recalcula con cambios posteriores. Para corregirlo, se anula con un motivo y se registra otro; el historial conserva ambos.
- **Cliente** consulta únicamente sus propios proyectos, entregas, facturas y cobros. No puede ver costos internos, horas internas, notas de movimientos ni el historial de auditoría. El rol **Auditor** consulta y descarga el historial por proyecto en JSON, sin permisos de edición.
- La auditoría registra altas y cambios de proyectos y etapas, y altas y anulaciones de movimientos, con responsable y fecha. No reconstruye cambios anteriores a la activación. No se emiten CFDI ni se procesan pagos.

### Comunicación y panel operativo

Cada ficha tiene **Mensajes**. El equipo elige entre nota interna (opción predeterminada) y mensaje compartido con el cliente. Un cliente solo puede escribir y leer mensajes compartidos de sus propios proyectos. No se mandan correos ni avisos externos. La auditoría registra el acto de publicar, sin duplicar el texto de la conversación.

El panel interno resume entregas, costos, facturación, cobros y saldo pendiente por proyecto, con acceso directo a su ficha. La simulación de Café Nube se identifica como demo y no representa un cargo real.

### Código y commits

En **Proyectos → Abrir ficha → Código**, el gestor vincula un repositorio público de GitHub y una rama. El equipo sigue usando su cuenta habitual de GitHub para hacer push. TrazaCost consulta los últimos 12 commits cuando se abre la pestaña o al pulsar **Actualizar commits** (caché de 75 segundos). Se muestra título, autor de Git, cuenta asociada cuando esté disponible, fecha y enlace con SHA. No se almacenan archivos fuente ni se modifican autores, permisos o ramas. El vínculo queda en auditoría. Está oculto al Cliente salvo que se habilite explícitamente en ese proyecto. No se admiten repositorios privados en esta integración.
**Ver código** abre el árbol del commit seleccionado en TrazaCost. Los archivos de texto UTF-8 se visualizan sin ejecutar su contenido, hasta 150 kB. Los binarios y rutas de claves o archivos de entorno quedan fuera de la vista previa.

### Acceso de clientes y colaboradores

- El administrador crea cuentas con perfil **Colaborador** en Usuarios y las asigna desde **Proyectos → Abrir ficha → Equipo**. Cada integrante inicia sesión en TrazaCost con su propia cuenta. Puede actualizar etapas y participar en mensajes de sus proyectos, pero no consultar ni editar finanzas. La asignación y el retiro quedan en auditoría.
- El cliente ve el avance, la próxima entrega y los archivos de GitHub solo si se marca **Mostrar código y commits al cliente asignado** en la ficha. El acceso se comprueba en el servidor en cada consulta. Cambiar esta opción no cambia los permisos del repositorio de GitHub.

El explorador prepara un índice por commit. Cambiar de carpeta no vuelve a consultar GitHub; los archivos de texto se descargan al abrirlos y se reutilizan mientras consultes la ficha. Una primera lectura aún puede esperar a GitHub si el commit no estaba en caché.

### Elegir repositorios desde GitHub

Crea una OAuth App de GitHub y configura en Render `TRAZACOST_GITHUB_CLIENT_ID` y `TRAZACOST_GITHUB_CLIENT_SECRET` como variables privadas. La URL de retorno es el dominio de TrazaCost más `/api/github/callback`. En Código, un usuario autorizado conecta su cuenta y elige un repositorio público. Los gestores pueden vincularlo directamente; los colaboradores lo proponen y el gestor decide si lo usa. No se solicitan permisos de escritura ni para repositorios privados.
