# Hosting FTPS

## Configuración en GitHub

En Settings → Secrets and variables → Actions:

| Tipo | Nombre | Valor |
|---|---|---|
| Repository secret | FTPS_USERNAME | veterisoft@veterisoft.cl |
| Repository secret | FTPS_PASSWORD | Contraseña de esa cuenta FTP |

La cuenta FTP está restringida a la carpeta de Veterisoft. El workflow usa / como
destino dentro de esa cuenta; no hace falta configurar variables de ruta.

## Prueba de conexión

Actions → Hosting FTPS → Run workflow → main → comprobar.

Esta operación verifica autenticación, certificado TLS, carpeta y canal de datos
pasivo. No sube, modifica ni elimina archivos. El certificado debe ser válido para
ftp.kveo.cl; no se desactiva su validación.

## Subida de aplicación

La opción desplegar requiere un paquete preparado en dist/hosting.
Actualmente no existe: la aplicación todavía no está implementada.
El flujo se detiene antes de conectarse si no encuentra un paquete válido.
Cuando exista la aplicación, su proceso de construcción deberá generar ese directorio
antes del paso FTPS, incluyendo las dependencias de producción si son necesarias.

El paquete se copia a FTPS_REMOTE_DIR. Se sobrescriben archivos del mismo nombre,
sin eliminar archivos remotos. No se permite incluir archivos .env, datos de usuarios,
respaldos, claves SSH ni enlaces simbólicos. Las subidas no son atómicas: no ejecutar
contra una aplicación con tráfico sin un procedimiento de mantenimiento y recuperación.

Las credenciales de base de datos, Flow y correo se configuran fuera del repositorio.
Las migraciones y tareas cron se configuran por separado; FTPS solo transfiere archivos.
La estructura final debe mantener código privado, configuración y archivos clínicos
fuera de la raíz pública.

## Estado

Automatización preparada; conexión real pendiente de secretos y confirmación de ruta.
No se ha desplegado Veterisoft. Las ejecuciones son manuales, desde main.
