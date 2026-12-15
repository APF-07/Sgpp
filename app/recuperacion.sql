USE sgpp;

CREATE TABLE IF NOT EXISTS recuperaciones_contrasena (
    usuario_id INT UNSIGNED PRIMARY KEY,
    correo VARCHAR(254) NOT NULL,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    solicitado_en DATETIME NOT NULL,
    vence_en DATETIME NOT NULL,
    CONSTRAINT fk_recuperacion_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
