# Veterisoft

SaaS veterinario en PHP 8.3 / Laravel 13 y MySQL 8.0. Una clínica por cuenta,
usuarios clínicos independientes, fichas, agenda, hospitalización, inventario,
laboratorio y portal del tutor. El alcance acordado está en [docs/alcance.md](docs/alcance.md).

## Desarrollo

```sh
composer install
cp .env.example .env
php artisan key:generate
# Configurar una base MySQL exclusiva en .env
php artisan migrate --seed
php artisan serve
```

Para desarrollo HTTP local, establecer SESSION_SECURE_COOKIE=false; en producción siempre true.
No versionar credenciales, APP_KEY, archivos clínicos, respaldos ni datos productivos.
Las dependencias están fijadas en composer.lock; las actualizaciones se revisan con pruebas.

## Pruebas

```sh
composer test
```

GitHub Actions ejecuta pruebas con PHP 8.3, SQLite y MySQL 8.0. Incluye aislamiento
de datos y claves foráneas compuestas, permisos, cuotas, stock transaccional,
cuenta cerrada al alta, pagos posteriores, turnos nocturnos y confirmación Flow idempotente.

## Hosting

La raíz web contiene únicamente la entrada pública, assets y reglas de Apache.
El código, dependencias, configuración y documentos quedan en _app, denegado por
Apache. El instalador verifica HTTPS y un HTTP 403 en esa carpeta antes de subir secretos.
El directorio FTP debe estar restringido al sitio veterisoft.cl.

Workflow **Instalar Veterisoft**: prueba la aplicación, prepara dependencias de
producción, sube un ZIP y ejecuta un instalador HTTPS temporal autenticado con
token aleatorio de un solo despliegue. El instalador y el ZIP se retiran al terminar.
No borra registros ni archivos de usuarios. Las migraciones son aditivas.

Secretos: FTP_USERNAME, FTP_PASSWORD, DB_HOST, DB_DATABASE, DB_USERNAME, DB_PASSWORD.
Administración general: PLATFORM_EMAIL y PLATFORM_PASSWORD (se transforma a hash en el runner).
Correo: MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD, MAIL_FROM_ADDRESS.
Flow: FLOW_API_KEY y FLOW_SECRET_KEY. Inicialmente sandbox y CHECKOUT_ENABLED=false.

APP_KEY se genera en la primera instalación y se conserva en las siguientes.
Respaldarla fuera del sitio junto con los respaldos de datos: sin esa clave no se
pueden descifrar los registros. Nunca regenerarla en una instalación con datos.

## Puesta en operación

- Operador: /admin/ingresar; administración de clínicas y planes sin entrar en fichas médicas.
- Equipo: /nombreclinica/equipo; portal de tutores: /nombreclinica.
- Cron cada minuto: ejecutar el artisan schedule:run de _app usando PHP 8.3 CLI.
  Confirmar la ruta física y el binario PHP en el hosting antes de configurar cron.
- Configurar SMTP y comprobar recepción antes de utilizar códigos de tutores y recordatorios.
- Confirmar precios, impuestos, términos, contrato de tratamiento, conservación,
  proveedores, respuesta a incidentes y respaldos/restauración antes de habilitar contratación.
- Configurar y probar Flow sandbox antes de cambiar FLOW_API_URL a producción y
  habilitar CHECKOUT_ENABLED. El retorno del navegador nunca acredita un pago.

## Estado

Desarrollo en curso. Consultar Actions para los resultados exactos de cada commit.
No se afirma cumplimiento legal integral ni aptitud comercial solo por pasar pruebas.
