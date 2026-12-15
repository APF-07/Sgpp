-- SGPP / XAMPP. Requiere usuarios y practicas del sistema.
-- Conserva los planes existentes. Se puede importar más de una vez.
USE sgpp;

CREATE TABLE IF NOT EXISTS planes_practica (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    practica_id BIGINT UNSIGNED NOT NULL UNIQUE,
    objetivos TEXT NOT NULL,
    actividades TEXT NOT NULL,
    archivo_ruta VARCHAR(255) NULL,
    registrado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_plan_practica FOREIGN KEY (practica_id) REFERENCES practicas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS versiones_plan (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    plan_id BIGINT UNSIGNED NOT NULL,
    version INT UNSIGNED NOT NULL,
    enviado_por INT UNSIGNED NOT NULL,
    objetivos TEXT NOT NULL,
    actividades TEXT NOT NULL,
    cronograma TEXT NOT NULL,
    pdf MEDIUMBLOB NULL,
    enviado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    estado ENUM('en_revision','observado','aprobado') NOT NULL DEFAULT 'en_revision',
    revisado_por INT UNSIGNED NULL,
    revisado_en DATETIME NULL,
    observacion TEXT NULL,
    UNIQUE KEY uq_plan_version (plan_id,version),
    CONSTRAINT fk_version_plan FOREIGN KEY (plan_id) REFERENCES planes_practica(id),
    CONSTRAINT fk_plan_autor FOREIGN KEY (enviado_por) REFERENCES usuarios(id),
    CONSTRAINT fk_plan_revisor FOREIGN KEY (revisado_por) REFERENCES usuarios(id),
    CONSTRAINT ck_plan_revision CHECK (
        (estado='en_revision' AND revisado_por IS NULL AND revisado_en IS NULL AND observacion IS NULL)
        OR (estado='observado' AND revisado_por IS NOT NULL AND revisado_en IS NOT NULL
            AND observacion IS NOT NULL AND CHAR_LENGTH(TRIM(observacion))>0)
        OR (estado='aprobado' AND revisado_por IS NOT NULL AND revisado_en IS NOT NULL AND observacion IS NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
