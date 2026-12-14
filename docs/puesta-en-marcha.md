# Puesta en marcha y límites de la instalación

## Accesos

El operador entra a /admin/ingresar con PLATFORM_EMAIL y PLATFORM_PASSWORD.
El operador puede configurar planes y dar de alta una clínica administrativa
con motivo y período explícitos para pruebas o acuerdos documentados.
Esta acción no acredita un pago Flow ni entrega acceso a la ficha de otras clínicas.

Cada clínica ingresa a /su-nombre/equipo. El administrador asigna usuarios y roles,
horarios médicos, servicios y camas. Los cupos de cada rol se cuentan por separado.
Las claves temporales se cambian en el primer ingreso y solo se guardan sus hashes.

## Correo pendiente por decisión del propietario

Hasta configurar y probar SMTP no se envían códigos a tutores ni notificaciones.
El portal indica esa condición; no se permite entrar solo con RUT como sustituto.
Se requieren MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD y MAIL_FROM_ADDRESS.
Para el puerto 465 se utiliza TLS implícito; para 587, SMTP con negociación TLS.
Validar SPF/DKIM y límites de envío con el proveedor antes de recibir clientes.

## Cobros pendientes

Flow está implementado con firma HMAC y verificación servidor a servidor,
moneda/monto/orden y aplicación idempotente del pago. El retorno del navegador
no activa la cuenta. Las pruebas usan respuestas simuladas, no acreditan un
pago real de sandbox ni producción.

Antes de cobrar: aprobar tarifas y límites, crear credenciales Flow sandbox,
probar una transacción real de prueba y su callback HTTPS, comprobar estados
pendiente/rechazado y confirmar activación. Luego configurar producción y
habilitar CHECKOUT_ENABLED de forma expresa.
La renovación inicial es manual mensual o anual, no cargo recurrente automático.

## Cron

Una tarea cada minuto debe ejecutar PHP 8.3 CLI con _app/artisan schedule:run.
El instalador informa la ruta física detectada; confirmar que el ejecutable es CLI.
La suspensión por deuda se verifica en cada petición y no depende de cron.
El correo encolado y los recordatorios sí requieren cron.

## Respaldos y datos personales: pendiente antes de operación comercial

- Configurar respaldos cifrados de MySQL, _app/storage/app/private y APP_KEY.
- Conservar una copia independiente del hosting, con acceso restringido y rotación.
- Probar restauración en un entorno separado y comprobar documentos y datos cifrados.
- Nunca regenerar APP_KEY con datos existentes. Una nueva clave vuelve ilegibles los campos cifrados.
- Definir plazos de conservación y tratamiento de bajas definitivas: suspensión no elimina registros.
- Completar responsable, encargado, proveedores/ubicación, transferencias, condiciones
  contractuales, aviso de privacidad, atención de derechos y protocolo de incidentes.
- La exportación administrativa en JSON ayuda a tramitar solicitudes, pero no sustituye
  una revisión jurídica ni una respuesta fundada al titular.

Estos puntos son trabajo operativo y legal pendiente. La instalación y sus pruebas
no certifican cumplimiento integral ni autorizan por sí solas la operación comercial.
