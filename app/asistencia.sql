-- SGPP / MariaDB de XAMPP. Importar después de ampliar_sgpp.sql.
-- Se mantienen registros_horas y los saldos anteriores sin inventar marcaciones.
USE sgpp;

CREATE TABLE IF NOT EXISTS asistencias (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    practica_id BIGINT UNSIGNED NOT NULL,
    fecha DATE NOT NULL,
    entrada TIME NULL,
    salida TIME NULL,
    incidencia ENUM('P','FI','FJ','E','S','AP','AC','O') NULL,
    actividad VARCHAR(255) NOT NULL DEFAULT '',
    estado ENUM('abierta','pendiente','observada','aprobada') NOT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    origen ENUM('reloj','manual') NOT NULL,
    observacion VARCHAR(1000) NULL,
    revisado_por INT UNSIGNED NULL,
    revisado_en DATETIME NULL,
    registro_id BIGINT UNSIGNED NULL UNIQUE,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_asistencia_dia (practica_id,fecha),
    CONSTRAINT fk_asistencia_practica FOREIGN KEY (practica_id) REFERENCES practicas(id),
    CONSTRAINT fk_asistencia_revisor FOREIGN KEY (revisado_por) REFERENCES usuarios(id),
    CONSTRAINT fk_asistencia_registro FOREIGN KEY (registro_id) REFERENCES registros_horas(id),
    CONSTRAINT ck_marcacion CHECK (
        (estado='abierta' AND entrada IS NOT NULL AND salida IS NULL AND incidencia IS NULL)
        OR (estado<>'abierta' AND incidencia IS NULL AND entrada IS NOT NULL AND salida IS NOT NULL AND salida>entrada)
        OR (estado<>'abierta' AND incidencia IS NOT NULL AND entrada IS NULL AND salida IS NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fichas_practica (
    practica_id BIGINT UNSIGNED PRIMARY KEY,
    datos TEXT NOT NULL,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_ficha_practica FOREIGN KEY (practica_id) REFERENCES practicas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS visitas_practica (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    practica_id BIGINT UNSIGNED NOT NULL,
    supervisor_id INT UNSIGNED NOT NULL,
    fecha DATE NOT NULL,
    actividad VARCHAR(500) NOT NULL,
    observacion VARCHAR(500) NULL,
    UNIQUE KEY uq_visita_dia (practica_id,fecha),
    CONSTRAINT fk_visita_practica FOREIGN KEY (practica_id) REFERENCES practicas(id),
    CONSTRAINT fk_visita_docente FOREIGN KEY (supervisor_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS evaluacion_empresa_pdf (
    practica_id BIGINT UNSIGNED PRIMARY KEY,
    contenido MEDIUMBLOB NOT NULL,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_pdf_empresa_practica FOREIGN KEY (practica_id) REFERENCES practicas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
