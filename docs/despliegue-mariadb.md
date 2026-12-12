# TrazaCost en Render con MariaDB

Render conserva el mismo servicio web. La imagen admite PostgreSQL y MariaDB; el cambio de motor es explícito y no borra la base anterior. La demostración pública se migró a MariaDB Cloud. PostgreSQL se conservó sin modificar; no se usa para atender solicitudes normales.

## Preparación

1. Crea una base **MariaDB vacía y persistente**. Para usar un proveedor externo, habilita TLS y permite únicamente las redes de salida de tu servicio Render y, durante la migración, la de tu estación de trabajo. No hagas pública la base para todas las IP.
2. Antes de migrar una instalación, guarda una copia lógica de PostgreSQL y conserva su conexión para una eventual reversión. No regeneres el secreto de la aplicación: las conexiones de GitHub almacenadas están cifradas con la clave derivada de ese secreto.
3. Configura las credenciales **solo como variables privadas** en el entorno donde ejecutarás la transferencia: `TRAZACOST_SOURCE_PG_URL` (PostgreSQL), `TRAZACOST_MARIADB_URL` (MariaDB) y `MYSQL_ATTR_SSL_CA` (certificado CA de confianza o el almacén del sistema). Nunca agregues valores al repositorio ni pegues credenciales en registros de soporte.
4. Usa la imagen actualizada, con las extensiones PDO de los dos motores. Aplica el esquema Laravel únicamente al destino vacío. Una revisión de diagnóstico no escribe registros.

~~~bash
php artisan migrate --database=mariadb --force
php artisan trazacost:transfer-mariadb
~~~

## Copiar y activar

1. Pausa las escrituras durante el corte final. Con el destino vacío y verificado, ejecuta la copia y luego la comparación. La copia no sobrescribe un destino poblado ni modifica PostgreSQL.

   ~~~bash
   TRAZACOST_IMPORT_WRITE=yes php artisan trazacost:transfer-mariadb --copy
   php artisan trazacost:transfer-mariadb --verify
   ~~~

2. Agrega `TRAZACOST_MARIADB_URL` a las variables privadas del servicio web en Render. Si la CA no coincide con el almacén del sistema, configura `MYSQL_ATTR_SSL_CA`. Conserva `DB_URL` (PostgreSQL) como opción de reversión. El arranque comprueba que el motor sea **MariaDB** y que la conexión use TLS, antes de migrar o atender peticiones.
3. Confirma el inicio de sesión, los proyectos, el portal, los saldos y la auditoría. Los usuarios pueden necesitar volver a iniciar sesión, porque la transferencia no copia sesiones, cachés ni colas temporales.
4. Si la primera verificación posterior al corte falla, restaura la configuración de PostgreSQL sin sacar la base anterior del servicio. Si ya hubo escrituras nuevas en MariaDB, no reviertas sin reconciliar esos registros.

**Prueba aislada:** construye la imagen con `docker build -f Dockerfile.render -t trazacost:mariadb-check-20261212 .`. Después ejecuta `bash scripts/comprobar-transferencia-mariadb.sh` con las imágenes `postgres:17-alpine` y `mariadb:11.4` disponibles. Usa datos simulados y contenedores temporales sin publicar puertos. No usa tus bases existentes.

## Entorno de demostración y retiro

- La aplicación de Render usa `TRAZACOST_MARIADB_URL`, almacenada como variable privada. En MariaDB Cloud solo se permiten los rangos de salida del servicio de Render.
- El [nivel Serverless gratuito](https://mariadb.com/docs/mariadb-cloud/serverless#free-developer-tier) se pausa si agota su cuota mensual. Docker Compose es la alternativa para demostrar el proyecto sin depender de Internet.
- Antes de retirar la instancia de demostración, guarda una copia de MariaDB si hubo cambios, restaura o cambia la conexión de Render y comprueba el arranque. No borres MariaDB mientras la aplicación siga conectada a ella.
- Durante una migración desde Render, `TRAZACOST_CUTOVER=freeze` bloquea el tráfico salvo el chequeo de salud y prepara el esquema de un destino vacío. `copy` verifica y copia con el portal pausado. Quita el indicador después de verificar y conserva solo la variable de conexión a MariaDB. Usa los pasos manuales anteriores para otros entornos.

[Volver al README](../README.md)

