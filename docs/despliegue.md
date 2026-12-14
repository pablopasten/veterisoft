# Despliegue de Veterisoft

Instalación inicial completada y comprobada en https://veterisoft.cl el 14 de diciembre de 2026 (UTC).

- **Instalar Veterisoft** prueba PHP, construye dependencias de producción y despliega el paquete por FTPS + instalador HTTPS temporal. Mantiene APP_KEY y los archivos de usuarios.
- **Hosting FTPS** solo comprueba conexión, certificado, autenticación y canal de datos; no despliega archivos.
- **Verificar sitio publicado** comprueba landing, planes, ausencia de desbordamiento en escritorio/móvil, protección HTTP 403 de _app/.env e inicio/cierre de sesión del operador. No captura pantallas privadas ni credenciales.

Servidor FTPS: s480.v2nets.com:21. Raíz de la cuenta: /, restringida al sitio.
Secretos FTP_USERNAME y FTP_PASSWORD; no se necesita variable de ruta.

La aplicación y los datos privados están en _app, denegado por Apache. El instalador verifica la protección por HTTPS antes de enviar configuración y se elimina al terminar.

Cron detectado:

```sh
/opt/cpanel/ea-php83/root/usr/bin/php /home/kveocl/veterisoft.cl/_app/artisan schedule:run
```

Configurar cada minuto en cPanel. No se ha configurado automáticamente esa tarea.

Correo pendiente por decisión del propietario; Flow y contratación real deshabilitados. Ver [puesta en marcha](puesta-en-marcha.md) para configuración SMTP, Flow, respaldos y revisión legal pendiente antes de operación comercial.
