-- SGPP | XAMPP y MariaDB. Importar después de notificaciones.sql.
-- Solo se encolan avisos nuevos. Las fechas de esta cola se guardan en UTC.
USE sgpp;

CREATE TABLE IF NOT EXISTS correos_notificacion (
    notificacion_id BIGINT UNSIGNED PRIMARY KEY,
    correo VARCHAR(254) NOT NULL,
    estado ENUM('pendiente','enviando','enviado','fallido','omitido') NOT NULL DEFAULT 'pendiente',
    intentos TINYINT UNSIGNED NOT NULL DEFAULT 0,
    disponible_en DATETIME NOT NULL,
    enviado_en DATETIME NULL,
    detalle VARCHAR(180) NULL,
    CONSTRAINT fk_correo_notificacion FOREIGN KEY (notificacion_id)
        REFERENCES notificaciones(id) ON DELETE CASCADE,
    INDEX ix_correos_disponibles (estado,disponible_en,notificacion_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Un registro por destinatario dentro de la misma transacción que la campana.
CREATE TRIGGER IF NOT EXISTS sgpp_encolar_correo
AFTER INSERT ON notificaciones FOR EACH ROW
INSERT INTO correos_notificacion (notificacion_id,correo,disponible_en)
SELECT NEW.id,LOWER(TRIM(u.correo)),UTC_TIMESTAMP()
FROM usuarios u
WHERE u.id=NEW.destinatario_id AND u.activo=1
  AND u.rol IN ('director','jefe','supervisor','estudiante')
  AND LOWER(TRIM(u.correo)) LIKE '%@undac.edu.pe';

-- Consulta de control, sin mostrar mensajes ni direcciones.
SELECT estado,COUNT(*) AS cantidad FROM correos_notificacion GROUP BY estado;
