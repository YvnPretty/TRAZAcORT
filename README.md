# TrazaCost

Sistema de gestión de proyectos de software desarrollado con React, Laravel, MariaDB y Docker Compose.

## Arquitectura

<<<<<<< HEAD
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
=======
- `frontend/`: interfaz React creada con Vite.
- `backend/`: API REST desarrollada con Laravel.
- MariaDB: persistencia de clientes, proyectos y usuarios.
- Docker Compose: orquestación de los tres servicios.

## Funcionalidad disponible

- Alta y eliminación de clientes.
- Alta y eliminación de proyectos.
- Alta y eliminación de usuarios con perfiles.
- Panel con indicadores calculados a partir de los registros.
- Validaciones y mensajes de error desde Laravel.
>>>>>>> 40ac839 (Agregacion de Laravel y React)

La autenticación completa, los presupuestos, horas, gastos, facturas y reportes quedan para las fases siguientes descritas en `docs/alcance.md`.

<<<<<<< HEAD
```text
index.html          Diseño de acceso
vistas/             Panel y módulos iniciales
assets/css/         Estilos comunes y diseño adaptable
assets/js/          Sesión, clientes, proyectos, panel y estimador
servidor/           Sesión, API y persistencia local en SQLite
tests/              Pruebas del cálculo, la sesión y los registros
docs/               Equipo, alcance, vistas y ruta de implementación
=======
## Ejecutar con Docker

La primera vez, prepara la configuración local de Laravel y genera una clave:

```bash
cp backend/.env.example backend/.env
docker compose run --rm backend php artisan key:generate
>>>>>>> 40ac839 (Agregacion de Laravel y React)
```

Después inicia los servicios:

```bash
docker compose up --build
```

Servicios:

- Aplicación React: http://localhost:5173
- API Laravel: http://localhost:8000/api
- Estado de API: http://localhost:8000/api/health
- MariaDB: localhost:3306

Al iniciar, el contenedor del backend ejecuta las migraciones automáticamente. Las dependencias de Composer se conservan en un volumen de Docker para que el montaje del código no las oculte.

> **Estado del proyecto:** esta entrega es una base funcional para desarrollo local. La API aún no tiene autenticación ni aplica permisos por perfil; no la expongas a Internet ni la uses con datos reales.

## Ejecutar sin Docker

Backend:

```bash
cd backend
composer install
php artisan migrate
php artisan serve
```

Frontend:

```bash
cd frontend
npm install
npm run dev
```

Copia `backend/.env.example` a `backend/.env` y configura las credenciales de MariaDB. La dirección pública del API puede configurarse con `frontend/.env.example`.

## Documentación

- [Integrantes y responsabilidades](docs/integrantes.md)
- [Alcance y reglas de la propuesta](docs/alcance.md)
- [Mapa de vistas y criterios de revisión](docs/vistas.md)
<<<<<<< HEAD
- [Qué funciona hoy y qué falta implementar](docs/ruta-implementacion.md)

La arquitectura planteada en la propuesta es **React + Laravel + MariaDB + Docker Compose**. La primera conexión funcional usa Node.js y SQLite en local; la migración al esquema propuesto sigue pendiente.
La autenticación disponible usa una sola cuenta configurada por variables de entorno; la administración de usuarios y los permisos por perfil aún no están conectados.
=======
>>>>>>> 40ac839 (Agregacion de Laravel y React)
