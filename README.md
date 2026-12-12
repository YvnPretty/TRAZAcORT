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
