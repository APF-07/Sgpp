# SGPP · Instalación de la base de datos

Para actualizar una base que ya tenía el esquema completo anterior, importa [pago_certificado.sql](pago_certificado.sql). La carta es gratuita. El comprobante corresponde al certificado y se registra después de la aprobación del informe final por el supervisor.

Para una instalación completa, el archivo que se importa es [SGPP_completo.sql](SGPP_completo.sql). Está preparado para MariaDB 10.11 de XAMPP y utiliza la base `sgpp`. Para otro motor, incluido MySQL de Oracle, hay que adaptar la sintaxis de las ampliaciones.

## Importar en phpMyAdmin

1. Inicia Apache y MySQL en XAMPP. Abre [phpMyAdmin](http://localhost:8080/phpmyadmin/).
2. Si ya existe `sgpp`, selecciónala y usa **Exportar → SQL**. Conserva la copia con estructura y datos. Los cambios de estructura se confirman por etapas.
3. En **Importar**, selecciona `C:\xampp\htdocs\SGPP\app\SGPP_completo.sql`, deja la codificación UTF-8 y pulsa **Importar**. En una instalación vacía, inicia la importación desde el servidor. Se necesitan permisos para crear la base, tablas, índices, vistas y disparadores.
4. Revisa la consulta final. Con el esquema previsto verás 41 tablas, 5 vistas de SGPP, 78 claves foráneas, 10 criterios del Anexo 05 y 1 disparador de correo. Otros objetos propios pueden aumentar los totales. Si aparece un error rojo, conserva el primer error y la sentencia afectada. No borres la base.

El archivo conserva las cuentas existentes y no agrega usuarios de prueba. Para una instalación vacía, crea la primera cuenta desde la consola en la raíz del proyecto con `C:\xampp\php\php.exe app/setup.php jefe correo@undac.edu.pe "Nombre completo"`. Sustituye los datos de ejemplo. El programa pide la contraseña por separado.

## Qué queda preparado para conectar desde PHP

| Área | Tablas y vistas | Trabajo de la aplicación |
| --- | --- | --- |
| Evaluación | `evaluaciones`, `criterios_evaluacion`, `detalle_evaluacion`, `v_sgpp_notas` | Validar la rúbrica, publicar la nota y filtrar por el estudiante de la sesión. La nota final no presupone pesos. |
| Informe final | `adjuntos_informe_final`, `dictamenes`, `recepciones_informe` | Validar la versión final y el supervisor asignado, controlar vencimientos y registrar las entregas. |
| Plazas | `plazas`, `postulaciones_plaza`, `v_sgpp_ocupacion`, `v_sgpp_vacantes` | Para adjudicar, bloquear la plaza con `SELECT ... FOR UPDATE` dentro de una transacción y volver a comprobar convocatoria, mérito y cupos. |
| Prórroga | `ampliaciones` | Revisar la solicitud y aplicar la nueva fecha al aprobar. |
| Convalidación | `convalidaciones`, `periodos_laborales`, `documentos_convalidacion` | Comprobar egreso, documentos y periodos sin contar días duplicados. Calcular los plazos hábiles y vincular la práctica tras la opinión favorable. |
| Certificación | `constancias`, `certificados_verificables` | Generar el QR con un token aleatorio, firmar el PDF y guardar sus hashes SHA-256 en binario. Revocar la versión anterior al reemitir. |
| Paneles y trazabilidad | `v_sgpp_practicas`, `v_sgpp_asistencias`, `auditoria` | Filtrar por permisos y semestre, dibujar gráficos y registrar eventos sin secretos. |
| Correo | `notificaciones`, `correos_notificacion`, `sgpp_encolar_correo` | Los nuevos avisos institucionales quedan en cola. Antes de activar el envío, revisar los pendientes y configurar el remitente. |

Las vistas no identifican por sí solas al usuario de la sesión web. Cada consulta debe aplicar los permisos del rol. El SQL no configura Gmail ni realiza envíos, firmas digitales o cambios en las pantallas.
