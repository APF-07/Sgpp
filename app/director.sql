CREATE TABLE IF NOT EXISTS avisos_informe_final (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    informe_id BIGINT UNSIGNED NOT NULL UNIQUE,
    estudiante_id INT UNSIGNED NOT NULL,
    jefe_id INT UNSIGNED NOT NULL,
    aprobado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (estudiante_id) REFERENCES usuarios (id),
    FOREIGN KEY (jefe_id) REFERENCES usuarios (id),
    INDEX (aprobado_en, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS practicas (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    estudiante_id INT UNSIGNED NOT NULL,
    supervisor_id INT UNSIGNED NULL,
    semestre VARCHAR(16) NOT NULL,
    empresa VARCHAR(180) NULL,
    fecha_inicio DATE NULL,
    fecha_fin DATE NULL,
    horas_registradas DECIMAL(7,2) UNSIGNED NOT NULL DEFAULT 0,
    horas_requeridas DECIMAL(7,2) UNSIGNED NULL,
    estado ENUM('sin_asignar', 'en_practicas', 'en_revision', 'aprobado') NOT NULL DEFAULT 'sin_asignar',
    informe_final_id BIGINT UNSIGNED NULL UNIQUE,
    revision_desde DATE NULL,
    FOREIGN KEY (estudiante_id) REFERENCES usuarios (id),
    FOREIGN KEY (supervisor_id) REFERENCES usuarios (id),
    INDEX (semestre, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
