-- Actualización para bases SGPP existentes. Conserva los adjuntos históricos.
USE sgpp;
ALTER TABLE tramites_practica MODIFY COLUMN comprobante MEDIUMBLOB NULL;

CREATE TABLE IF NOT EXISTS pagos_certificado (
    practica_id BIGINT UNSIGNED PRIMARY KEY,
    comprobante MEDIUMBLOB NOT NULL,
    version INT UNSIGNED NOT NULL DEFAULT 1,
    registrado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_pago_certificado_practica FOREIGN KEY (practica_id) REFERENCES practicas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
