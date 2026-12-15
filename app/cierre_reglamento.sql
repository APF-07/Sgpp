USE sgpp;

CREATE TABLE IF NOT EXISTS adjuntos_informe_final (
    version_id BIGINT UNSIGNED NOT NULL,
    tipo ENUM('ficha_control', 'certificacion_empresa') NOT NULL,
    contenido MEDIUMBLOB NOT NULL,
    PRIMARY KEY (version_id, tipo),
    CONSTRAINT fk_adjunto_final_version FOREIGN KEY (version_id) REFERENCES versiones_informe (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
