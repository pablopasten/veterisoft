# Veterisoft: acuerdos funcionales

PHP 8.3, MySQL 8.0.45. Una sede es una clínica independiente, sin sucursales.
Cada cuenta del equipo pertenece a una sola clínica. Un profesional puede repetir
su correo en otra clínica pero utiliza cuentas y credenciales separadas.
Todo registro clínico, archivo, agenda, stock y cuenta financiera se aísla por clínica.

## Pacientes y equipo

La búsqueda parte por RUT del tutor y lista todas sus mascotas en esa clínica.
La mascota tiene un ID interno permanente; nombre y RUT no son una clave única obligatoria.
Roles con cupos separados: administrador, médico, secretaria/asistente, técnico y laboratorista.
Médico: especialidades, días, tramos horarios, turnos nocturnos y bloqueos.
No cancelar citas existentes al cambiar horarios; avisar de conflictos.

## Funciones incluidas

- Ficha longitudinal con consultas, antecedentes, alergias, peso, vacunas, recetas y adjuntos.
- Agenda común para reservas del tutor y de recepción, con bloqueo de superposiciones.
- Hospitalización en TODOS los planes: cama/canil, ingreso, evolución, turnos, indicaciones,
  administraciones, controles, exámenes, egreso e indicaciones para el hogar.
- Cuenta por hospitalización: cargos, consumos, estadía, abonos y saldo. El alta médica
  detiene nuevos cargos y consumos, aunque queden pagos pendientes. No se reabre al pagar.
- Inventario: productos, unidades base, lotes, caducidad, ingresos, consumo y ajustes auditados.
  Una indicación médica no consume stock; la administración o uso registrado sí.
- Laboratorio interno solo en plan superior. Solicitud, muestra recibida/en proceso,
  resultado cargado/publicado, rechazo/cancelación y versiones. Resultados pueden llegar tras el alta.
- Adjuntos de laboratorios externos disponibles en todos los planes.
- Portal por veterisoft.cl/nombreclinica y logo propio; recetas, resultados y resúmenes publicados.
  Acceso propuesto seguro por RUT + código de correo (RUT solo no verifica identidad).
- Contratación autogestionada desde landing, alta por pago Flow verificado desde servidor,
  administrador crea usuarios con claves temporales hasheadas y cambio obligatorio.
- Tres días exactos (72 h) de gracia desde vencimiento; después suspender todas las funciones
  de la clínica, incluidas reservas y portal. Admin conserva pago; solicitudes legales se tramitan.
  Suspensión nunca elimina datos. Reactivación por confirmación verificada e idempotente de pago.

## Planes propuestos; precios pendientes de aprobación comercial

| Plan | Médicos | Asistentes | Técnicos | Laboratoristas | Laboratorio interno |
|---|---:|---:|---:|---:|---|
| Clínica | 3 | 1 | 1 | 0 | No |
| Plus | 6 | 2 | 3 | 0 | No |
| Integral | 12 | 4 | 6 | 2 | Sí |

Todos incluyen hospitalización, inventario, agenda, portal y personalización.
Precios iniciales propuestos: 19.990 / 34.990 / 59.990 CLP + IVA; no habilitar cobros
reales hasta confirmarlos. Límites de almacenamiento iniciales configurables.

## Seguridad y datos

Laravel CSRF/sesiones, limitación de intentos, hash de contraseñas, datos identificatorios
del tutor cifrados con clave fuera del repo y huella HMAC por clínica para búsqueda de RUT.
Referencias compuestas a nivel SQL impiden asociaciones cruzadas. Archivos privados y
acceso autenticado. Auditoría sin copiar secretos ni datos clínicos en logs técnicos.
Respaldos cifrados, restauración, contratos responsable/encargado, privacidad, conservación
y gestión de incidentes deben quedar implementados y revisados antes de abrir producción.

## Reglas propuestas que requieren revisión del propietario

Estadía por fracciones de 24 h redondeadas hacia arriba, mínimo un día; tarifa de cada cama.
Renovación mensual manual por Flow inicialmente; automático requiere suscripciones Flow.
Publicación de laboratorio revisada por médico. No borrar correcciones, agregar anotaciones.
SMS/WhatsApp, integración con analizadores, boleta electrónica y migración de VB6 quedan
fuera hasta solicitud expresa. Flow cobra suscripción SaaS, no la cuenta clínica del paciente.

## Instalación

Dominio veterisoft.cl; repo pablopasten/veterisoft. Hosting con SSH y cron.
FTPS s480.v2nets.com:21, cuenta restringida al sitio. Secretos FTP_USERNAME/FTP_PASSWORD.
Base productiva y correo SMTP pendientes de configuración; API Flow pendiente de credenciales.
