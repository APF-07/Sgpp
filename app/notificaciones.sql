-- SGPP / XAMPP (MariaDB). Requiere el esquema de ampliar_sgpp.sql.
-- Ampliación sin borrar avisos ni modificar usuarios, informes o prácticas.
USE sgpp;

CREATE TABLE IF NOT EXISTS notificaciones (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    destinatario_id INT UNSIGNED NOT NULL,
    informe_id BIGINT UNSIGNED NULL,
    asunto VARCHAR(160) NOT NULL,
    mensaje TEXT NOT NULL,
    enviada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    leida_en DATETIME NULL,
    CONSTRAINT fk_notificacion_destinatario FOREIGN KEY (destinatario_id) REFERENCES usuarios(id),
    CONSTRAINT fk_notificacion_informe FOREIGN KEY (informe_id) REFERENCES informes(id),
    INDEX ix_notificacion_bandeja (destinatario_id,leida_en,enviada_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE notificaciones
    ADD COLUMN IF NOT EXISTS destino VARCHAR(160) NULL,
    ADD INDEX IF NOT EXISTS ix_notificacion_historial (destinatario_id,id);

-- Incorporar a la campana los expedientes ya remitidos a Dirección, una vez por cuenta.
INSERT INTO notificaciones (destinatario_id,informe_id,asunto,mensaje,enviada_en,destino)
SELECT d.id,a.informe_id,'Expediente recibido',
       CONCAT(u.nombre,' · Informe final remitido por Jefatura.'),a.aprobado_en,
       CONCAT('./?expediente=',a.informe_id,'#expediente-',a.informe_id)
FROM avisos_informe_final a
JOIN informes i ON i.id=a.informe_id
JOIN usuarios u ON u.id=a.estudiante_id
JOIN usuarios d ON d.rol='director' AND d.activo=1
WHERE NOT EXISTS (
    SELECT 1 FROM notificaciones n WHERE n.destinatario_id=d.id AND n.informe_id=a.informe_id
        AND n.asunto='Expediente recibido'
);
