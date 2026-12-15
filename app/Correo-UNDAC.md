# Correo institucional de SGPP

El sistema utiliza una sola cuenta autorizada de Gmail institucional para enviar los avisos de los cuatro roles. La cuenta de destino se obtiene de Usuarios. Solo se aceptan direcciones activas de @undac.edu.pe. Cada mensaje tiene un solo destinatario.

## Activación en XAMPP

1. Comprueba que ya importaste [notificaciones.sql](notificaciones.sql). Si ya funciona la campana con enlaces, continúa con el siguiente paso.
2. En phpMyAdmin abre la base **sgpp** e importa [notificaciones_correo.sql](notificaciones_correo.sql). Esto crea la cola y el disparador para avisos nuevos. No se envía de nuevo el historial de la campana.
3. Accede a Google con la cuenta remitente autorizada por la universidad. Activa la verificación en dos pasos y genera una [contraseña de aplicación](https://myaccount.google.com/apppasswords) llamada SGPP. Si la opción no aparece, consulta al administrador de Google Workspace de la UNDAC. [Ayuda de Google](https://support.google.com/accounts/answer/185833?hl=es).
4. Abre la carpeta `C:\xampp\htdocs\SGPP\app` en el Explorador y ejecuta **Configurar Gmail.cmd** con la misma cuenta de Windows que inicia Apache. Ingresa el correo remitente y la clave de aplicación. La entrada está oculta. El asistente comprueba la conexión a Gmail sin enviar un mensaje de prueba. Si la autenticación falla, no reemplaza los datos existentes.
5. Recarga el panel de SGPP. Al abrir un panel y cada 30 segundos mientras esté visible, el sistema procesa hasta cuatro mensajes pendientes. Los avisos que quedaron en cola desde la importación se procesarán al activar el remitente.

El asistente guarda la clave en texto legible en `C:\xampp\sgpp-privado\gmail.json`, fuera del directorio web, con permisos restringidos a tu usuario y SYSTEM. No compartas ese archivo ni la clave. Para cambiar de cuenta o renovar la clave, vuelve a ejecutar el asistente. Si dejas de usarla, revócala en Google.

El iniciador prefiere PowerShell 7 si está disponible. Si tu equipo restringe los scripts, consulta al administrador de la máquina. Como alternativa, el servidor admite las variables de entorno **SGPP_SMTP_USER** y **SGPP_SMTP_PASSWORD** definidas de forma privada para el proceso de Apache y para el ejecutor de la cola. Reinicia Apache si cambias sus variables de entorno.

## Seguimiento

Consulta el estado en phpMyAdmin con esta consulta. Las fechas de la cola están en UTC.

```sql
USE sgpp;
SELECT notificacion_id, estado, intentos, disponible_en, enviado_en, detalle
FROM correos_notificacion
ORDER BY notificacion_id DESC LIMIT 25;
```

- **Pendiente** espera el primer envío o el próximo intento.
- **Enviando** indica una reserva de hasta diez minutos si el proceso se interrumpe.
- **Enviado** indica aceptación por SMTP. Comprueba la bandeja y el correo no deseado para confirmar la entrega.
- **Omitido** protege al destinatario si la cuenta se desactiva o cambia de correo antes del envío.
- **Fallido** agotó cinco intentos. Los reintentos se habilitan tras 1, 5, 15 y 60 minutos. Comprueba las credenciales y el acceso a smtp.gmail.com por STARTTLS en el puerto 587.

Con los paneles cerrados los mensajes quedan en cola. Para procesarlos de forma independiente, ejecuta el siguiente comando en PowerShell o usa el Programador de tareas de Windows con la misma cuenta que configuró Gmail. Cada ejecución procesa hasta 25 mensajes. MySQL debe estar iniciado.

```powershell
& 'C:\xampp\php\php.exe' 'C:\xampp\htdocs\SGPP\app\enviar_correos.php'
```

Si el servicio se publica en un dominio HTTPS, configura **SGPP_BASE_URL** con su URL para incluir enlaces a los trámites. En XAMPP local el mensaje indica dónde consultar el aviso.

La recuperación de contraseña usa el mismo remitente de Gmail. Requiere la tabla de [recuperacion.sql](recuperacion.sql). Envía el enlace inmediatamente, sin guardarlo en la campana ni en la cola. El enlace solo se puede usar una vez y vence a los 30 minutos. Si no se define **SGPP_BASE_URL**, se abre en http://localhost:8080/SGPP, desde la computadora donde corre XAMPP.

## Componentes locales

PHPMailer 7.5.0 se incluye con su [licencia](PHPMailer/LICENSE). El paquete de certificados [Mozilla distribuido por curl](https://curl.se/docs/caextract.html) está en cacert.pem. Mantén actualizados ambos componentes.
