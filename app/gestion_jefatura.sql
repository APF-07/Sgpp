-- SGPP | Gestión de Jefatura. Importar en la base existente de XAMPP.
-- Conserva los registros. Las tablas base ya existen si se importó ampliar_sgpp.sql.
USE sgpp;

CREATE TABLE IF NOT EXISTS usuarios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(150) NOT NULL,
    correo VARCHAR(254) NOT NULL UNIQUE,
    contrasena VARCHAR(255) NOT NULL,
    rol ENUM('jefe', 'supervisor', 'estudiante', 'director') NOT NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE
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

CREATE TABLE IF NOT EXISTS archivos_convenio (
    convenio_id BIGINT UNSIGNED PRIMARY KEY,
    contenido MEDIUMBLOB NOT NULL,
    actualizado_por INT UNSIGNED NOT NULL,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_pdf_convenio FOREIGN KEY (convenio_id) REFERENCES convenios(id),
    CONSTRAINT fk_pdf_jefe FOREIGN KEY (actualizado_por) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
