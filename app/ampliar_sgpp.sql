-- Ampliación de SGPP para MariaDB 10.11 (XAMPP).
-- Requiere usuarios, practicas y avisos_informe_final del esquema actual.
USE sgpp;

CREATE TABLE IF NOT EXISTS semestres (
    codigo VARCHAR(16) PRIMARY KEY,
    fecha_inicio DATE NULL,
    fecha_fin DATE NULL,
    CONSTRAINT ck_semestre_fechas CHECK (fecha_fin >= fecha_inicio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS empresas (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    razon_social VARCHAR(180) NOT NULL,
    ruc CHAR(11) NULL UNIQUE,
    correo_contacto VARCHAR(254) NULL,
    telefono_contacto VARCHAR(32) NULL,
    direccion VARCHAR(255) NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS convenios (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    empresa_id BIGINT UNSIGNED NOT NULL,
    codigo VARCHAR(64) NOT NULL UNIQUE,
    fecha_inicio DATE NOT NULL,
    fecha_fin DATE NOT NULL,
    archivo_ruta VARCHAR(255) NULL,
    firmado BOOLEAN NOT NULL DEFAULT FALSE,
    CONSTRAINT fk_convenio_empresa FOREIGN KEY (empresa_id) REFERENCES empresas (id),
    CONSTRAINT ck_convenio_fechas CHECK (fecha_fin >= fecha_inicio),
    INDEX ix_convenio_vencimiento (fecha_fin)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS plazas (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    convenio_id BIGINT UNSIGNED NOT NULL,
    semestre VARCHAR(16) NOT NULL,
    nombre VARCHAR(150) NOT NULL,
    cupos SMALLINT UNSIGNED NOT NULL,
    activa BOOLEAN NOT NULL DEFAULT TRUE,
    CONSTRAINT fk_plaza_convenio FOREIGN KEY (convenio_id) REFERENCES convenios (id),
    CONSTRAINT fk_plaza_semestre FOREIGN KEY (semestre) REFERENCES semestres (codigo),
    CONSTRAINT ck_plaza_cupos CHECK (cupos > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS solicitudes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    estudiante_id INT UNSIGNED NOT NULL,
    semestre VARCHAR(16) NOT NULL,
    plaza_id BIGINT UNSIGNED NULL,
    jefe_revisor_id INT UNSIGNED NULL,
    estado ENUM('registrada', 'observada', 'aprobada', 'rechazada') NOT NULL DEFAULT 'registrada',
    observacion TEXT NULL,
    registrada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    revisada_en DATETIME NULL,
    CONSTRAINT fk_solicitud_estudiante FOREIGN KEY (estudiante_id) REFERENCES usuarios (id),
    CONSTRAINT fk_solicitud_semestre FOREIGN KEY (semestre) REFERENCES semestres (codigo),
    CONSTRAINT fk_solicitud_plaza FOREIGN KEY (plaza_id) REFERENCES plazas (id),
    CONSTRAINT fk_solicitud_jefe FOREIGN KEY (jefe_revisor_id) REFERENCES usuarios (id),
    INDEX ix_solicitud_estado (semestre, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS documentos_solicitud (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    solicitud_id BIGINT UNSIGNED NOT NULL,
    tipo VARCHAR(80) NOT NULL,
    archivo_ruta VARCHAR(255) NOT NULL,
    subido_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_documento_solicitud FOREIGN KEY (solicitud_id) REFERENCES solicitudes (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Incorpora códigos de semestre que ya estén registrados en el sistema.
INSERT INTO semestres (codigo)
SELECT DISTINCT semestre FROM practicas
ON DUPLICATE KEY UPDATE codigo = VALUES(codigo);

ALTER TABLE practicas
    ADD COLUMN IF NOT EXISTS solicitud_id BIGINT UNSIGNED NULL,
    ADD COLUMN IF NOT EXISTS empresa_id BIGINT UNSIGNED NULL,
    ADD COLUMN IF NOT EXISTS plaza_id BIGINT UNSIGNED NULL,
    ADD COLUMN IF NOT EXISTS asignada_por INT UNSIGNED NULL,
    ADD UNIQUE INDEX IF NOT EXISTS uq_practica_solicitud (solicitud_id),
    ADD CONSTRAINT fk_practica_solicitud FOREIGN KEY IF NOT EXISTS (solicitud_id) REFERENCES solicitudes (id),
    ADD CONSTRAINT fk_practica_empresa FOREIGN KEY IF NOT EXISTS (empresa_id) REFERENCES empresas (id),
    ADD CONSTRAINT fk_practica_plaza FOREIGN KEY IF NOT EXISTS (plaza_id) REFERENCES plazas (id),
    ADD CONSTRAINT fk_practica_semestre FOREIGN KEY IF NOT EXISTS (semestre) REFERENCES semestres (codigo),
    ADD CONSTRAINT fk_practica_jefe FOREIGN KEY IF NOT EXISTS (asignada_por) REFERENCES usuarios (id);

CREATE TABLE IF NOT EXISTS planes_practica (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    practica_id BIGINT UNSIGNED NOT NULL UNIQUE,
    objetivos TEXT NOT NULL,
    actividades TEXT NOT NULL,
    archivo_ruta VARCHAR(255) NULL,
    registrado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_plan_practica FOREIGN KEY (practica_id) REFERENCES practicas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS registros_horas (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    practica_id BIGINT UNSIGNED NOT NULL,
    fecha DATE NOT NULL,
    horas DECIMAL(4,2) UNSIGNED NOT NULL,
    actividad VARCHAR(255) NOT NULL,
    CONSTRAINT fk_horas_practica FOREIGN KEY (practica_id) REFERENCES practicas (id),
    CONSTRAINT ck_horas_dia CHECK (horas > 0 AND horas <= 24),
    UNIQUE KEY uq_horas_por_dia (practica_id, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS informes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    practica_id BIGINT UNSIGNED NOT NULL,
    tipo ENUM('mensual', 'final') NOT NULL,
    estado ENUM('borrador', 'en_supervision', 'observado', 'en_jefatura', 'aprobado') NOT NULL DEFAULT 'borrador',
    periodo_inicio DATE NULL,
    periodo_fin DATE NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_informe_practica FOREIGN KEY (practica_id) REFERENCES practicas (id),
    CONSTRAINT ck_informe_periodo CHECK (periodo_fin >= periodo_inicio),
    UNIQUE KEY uq_informe_practica (practica_id, id),
    INDEX ix_informe_estado (estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS versiones_informe (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    informe_id BIGINT UNSIGNED NOT NULL,
    version SMALLINT UNSIGNED NOT NULL,
    archivo_ruta VARCHAR(255) NOT NULL,
    subida_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_version_informe FOREIGN KEY (informe_id) REFERENCES informes (id),
    CONSTRAINT ck_informe_version CHECK (version > 0),
    UNIQUE KEY uq_version_informe (informe_id, version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS revisiones_informe (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    version_id BIGINT UNSIGNED NOT NULL,
    revisor_id INT UNSIGNED NOT NULL,
    decision ENUM('observado', 'remitido', 'aprobado') NOT NULL,
    comentario TEXT NULL,
    revisado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_revision_version FOREIGN KEY (version_id) REFERENCES versiones_informe (id),
    CONSTRAINT fk_revision_revisor FOREIGN KEY (revisor_id) REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- La clave compuesta comprueba que el informe seleccionado pertenece a esa práctica.
ALTER TABLE practicas
    ADD CONSTRAINT fk_practica_informe_final FOREIGN KEY IF NOT EXISTS (id, informe_final_id)
        REFERENCES informes (practica_id, id);

ALTER TABLE avisos_informe_final
    ADD CONSTRAINT fk_aviso_informe FOREIGN KEY IF NOT EXISTS (informe_id) REFERENCES informes (id);

CREATE TABLE IF NOT EXISTS evaluaciones (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    practica_id BIGINT UNSIGNED NOT NULL,
    registrada_por INT UNSIGNED NOT NULL,
    origen ENUM('externa', 'docente') NOT NULL,
    evaluador_externo VARCHAR(150) NULL,
    calificacion DECIMAL(6,2) UNSIGNED NULL,
    comentario TEXT NULL,
    registrada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_evaluacion_practica FOREIGN KEY (practica_id) REFERENCES practicas (id),
    CONSTRAINT fk_evaluacion_usuario FOREIGN KEY (registrada_por) REFERENCES usuarios (id),
    UNIQUE KEY uq_evaluacion_origen (practica_id, origen)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notificaciones (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    destinatario_id INT UNSIGNED NOT NULL,
    informe_id BIGINT UNSIGNED NULL,
    asunto VARCHAR(160) NOT NULL,
    mensaje TEXT NOT NULL,
    enviada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    leida_en DATETIME NULL,
    CONSTRAINT fk_notificacion_destinatario FOREIGN KEY (destinatario_id) REFERENCES usuarios (id),
    CONSTRAINT fk_notificacion_informe FOREIGN KEY (informe_id) REFERENCES informes (id),
    INDEX ix_notificacion_bandeja (destinatario_id, leida_en, enviada_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS constancias (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    practica_id BIGINT UNSIGNED NOT NULL UNIQUE,
    emitida_por INT UNSIGNED NOT NULL,
    codigo VARCHAR(64) NOT NULL UNIQUE,
    archivo_ruta VARCHAR(255) NULL,
    emitida_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_constancia_practica FOREIGN KEY (practica_id) REFERENCES practicas (id),
    CONSTRAINT fk_constancia_emisor FOREIGN KEY (emitida_por) REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS auditoria (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NULL,
    accion VARCHAR(64) NOT NULL,
    entidad VARCHAR(64) NOT NULL,
    entidad_id BIGINT UNSIGNED NULL,
    registrado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_auditoria_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id),
    INDEX ix_auditoria_entidad (entidad, entidad_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
