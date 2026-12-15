USE sgpp;

CREATE TABLE IF NOT EXISTS perfiles_estudiante (
    usuario_id INT UNSIGNED PRIMARY KEY,
    codigo VARCHAR(24) NULL UNIQUE,
    telefono VARCHAR(24) NULL,
    semestre_academico VARCHAR(7) NULL,
    CONSTRAINT fk_perfil_estudiante_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE perfiles_estudiante
    ADD COLUMN IF NOT EXISTS ciclo_academico TINYINT UNSIGNED NULL
    CHECK (ciclo_academico BETWEEN 1 AND 10);
