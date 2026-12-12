# TrazaCost en Render con MariaDB

Render conserva el mismo servicio web. La imagen admite PostgreSQL y MariaDB; el cambio de motor es explícito y no borra la base anterior. La demo anterior seguirá en PostgreSQL hasta completar y verificar la copia antes de activar MariaDB.

## Preparación

1. Crea una base **MariaDB vacía y persistente**. Para usar un proveedor externo, habilita TLS y permite únicamente las redes de salida de tu servicio Render y, durante la migración, la de tu estación de trabajo. No hagas pública la base para todas las IP.
2. Guarda una copia lógica del PostgreSQL de origen y conserva su conexión para una eventual reversión. No regeneres el secreto de la aplicación: las conexiones de GitHub almacenadas están cifradas con la clave derivada de ese secreto.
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

[Volver al README](../README.md)

