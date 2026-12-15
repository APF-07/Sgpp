USE sgpp;

CREATE TABLE IF NOT EXISTS archivos_informe (
    version_id BIGINT UNSIGNED PRIMARY KEY,
    contenido MEDIUMBLOB NOT NULL,
    CONSTRAINT fk_archivo_version FOREIGN KEY (version_id) REFERENCES versiones_informe (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
