USE sgpp;
-- Importar después de ampliar_sgpp.sql
CREATE TABLE IF NOT EXISTS tramites_practica (
 solicitud_id BIGINT UNSIGNED PRIMARY KEY,
 empresa VARCHAR(180) NOT NULL,
 etapa ENUM('solicitada','corregir_carta','emitida','inscripcion','revision','observada','propuesta','designada') NOT NULL DEFAULT 'solicitada',
 comprobante MEDIUMBLOB NULL,
 aceptacion MEDIUMBLOB NULL,
 director_id INT UNSIGNED NULL,
 emitida_en DATETIME NULL,
 nombre_alumno VARCHAR(150) NULL,
 nombre_director VARCHAR(150) NULL,
 inicio DATE NULL,
 requisito ENUM('septimo','creditos') NULL,
 supervisor_id INT UNSIGNED NULL,
 resolucion VARCHAR(100) NULL,
 designada_por INT UNSIGNED NULL,
 designada_en DATETIME NULL,
 FOREIGN KEY (solicitud_id) REFERENCES solicitudes(id),
 FOREIGN KEY (director_id) REFERENCES usuarios(id),
 FOREIGN KEY (designada_por) REFERENCES usuarios(id),
 FOREIGN KEY (supervisor_id) REFERENCES usuarios(id),
 INDEX ix_etapa(etapa)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
