-- SGPP · UNDAC | Instalación y actualización para XAMPP con MariaDB 10.11
-- Antes de importar, exportar sgpp con sus datos. El DDL confirma cambios por etapas.
-- Ejecutar el archivo entero. No incluye cuentas de prueba, claves ni expedientes.
-- No hace falta importar los otros .sql de app.
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS sgpp CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE sgpp;

-- Cuentas de los cuatro roles
CREATE TABLE IF NOT EXISTS usuarios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(150) NOT NULL,
    correo VARCHAR(254) NOT NULL UNIQUE,
    contrasena VARCHAR(255) NOT NULL,
    rol ENUM('jefe', 'supervisor', 'estudiante', 'director') NOT NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Prácticas y avisos a Dirección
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

-- Catálogos, solicitudes, expedientes y seguimiento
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
SELECT DISTINCT p.semestre FROM practicas p
LEFT JOIN semestres s ON s.codigo = p.semestre
WHERE s.codigo IS NULL;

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

-- Archivos de cada versión
CREATE TABLE IF NOT EXISTS archivos_informe (
    version_id BIGINT UNSIGNED PRIMARY KEY,
    contenido MEDIUMBLOB NOT NULL,
    CONSTRAINT fk_archivo_version FOREIGN KEY (version_id) REFERENCES versiones_informe (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Entregas mensuales
ALTER TABLE informes
    ADD COLUMN IF NOT EXISTS numero_mes TINYINT UNSIGNED NULL
        CHECK (numero_mes IS NULL OR (tipo = 'mensual' AND numero_mes IN (1, 2))),
    ADD UNIQUE INDEX IF NOT EXISTS uq_informe_mes (practica_id, numero_mes);

-- Datos académicos y de contacto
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

-- Recuperación de acceso
CREATE TABLE IF NOT EXISTS recuperaciones_contrasena (
    usuario_id INT UNSIGNED PRIMARY KEY,
    correo VARCHAR(254) NOT NULL,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    solicitado_en DATETIME NOT NULL,
    vence_en DATETIME NOT NULL,
    CONSTRAINT fk_recuperacion_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cartas e inscripción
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

ALTER TABLE tramites_practica MODIFY COLUMN comprobante MEDIUMBLOB NULL;

CREATE TABLE IF NOT EXISTS pagos_certificado (
    practica_id BIGINT UNSIGNED PRIMARY KEY,
    comprobante MEDIUMBLOB NOT NULL,
    version INT UNSIGNED NOT NULL DEFAULT 1,
    registrado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_pago_certificado_practica FOREIGN KEY (practica_id) REFERENCES practicas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Convenios firmados
CREATE TABLE IF NOT EXISTS archivos_convenio (
    convenio_id BIGINT UNSIGNED PRIMARY KEY,
    contenido MEDIUMBLOB NOT NULL,
    actualizado_por INT UNSIGNED NOT NULL,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_pdf_convenio FOREIGN KEY (convenio_id) REFERENCES convenios(id),
    CONSTRAINT fk_pdf_jefe FOREIGN KEY (actualizado_por) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Envíos y revisiones del plan
CREATE TABLE IF NOT EXISTS versiones_plan (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    plan_id BIGINT UNSIGNED NOT NULL,
    version INT UNSIGNED NOT NULL,
    enviado_por INT UNSIGNED NOT NULL,
    objetivos TEXT NOT NULL,
    actividades TEXT NOT NULL,
    cronograma TEXT NOT NULL,
    pdf MEDIUMBLOB NULL,
    enviado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    estado ENUM('en_revision','observado','aprobado') NOT NULL DEFAULT 'en_revision',
    revisado_por INT UNSIGNED NULL,
    revisado_en DATETIME NULL,
    observacion TEXT NULL,
    UNIQUE KEY uq_plan_version (plan_id,version),
    CONSTRAINT fk_version_plan FOREIGN KEY (plan_id) REFERENCES planes_practica(id),
    CONSTRAINT fk_plan_autor FOREIGN KEY (enviado_por) REFERENCES usuarios(id),
    CONSTRAINT fk_plan_revisor FOREIGN KEY (revisado_por) REFERENCES usuarios(id),
    CONSTRAINT ck_plan_revision CHECK (
        (estado='en_revision' AND revisado_por IS NULL AND revisado_en IS NULL AND observacion IS NULL)
        OR (estado='observado' AND revisado_por IS NOT NULL AND revisado_en IS NOT NULL
            AND observacion IS NOT NULL AND CHAR_LENGTH(TRIM(observacion))>0)
        OR (estado='aprobado' AND revisado_por IS NOT NULL AND revisado_en IS NOT NULL AND observacion IS NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Asistencia, visitas y anexos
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

-- Adjuntos del informe final
CREATE TABLE IF NOT EXISTS adjuntos_informe_final (
    version_id BIGINT UNSIGNED NOT NULL,
    tipo ENUM('ficha_control', 'certificacion_empresa') NOT NULL,
    contenido MEDIUMBLOB NOT NULL,
    PRIMARY KEY (version_id, tipo),
    CONSTRAINT fk_adjunto_final_version FOREIGN KEY (version_id) REFERENCES versiones_informe (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Campana de notificaciones
ALTER TABLE notificaciones
    ADD COLUMN IF NOT EXISTS destino VARCHAR(160) NULL,
    ADD INDEX IF NOT EXISTS ix_notificacion_historial (destinatario_id,id);

-- Cola de correo en UTC para nuevos avisos. No envía correos por sí sola
CREATE TABLE IF NOT EXISTS correos_notificacion (
    notificacion_id BIGINT UNSIGNED PRIMARY KEY,
    correo VARCHAR(254) NOT NULL,
    estado ENUM('pendiente','enviando','enviado','fallido','omitido') NOT NULL DEFAULT 'pendiente',
    intentos TINYINT UNSIGNED NOT NULL DEFAULT 0,
    disponible_en DATETIME NOT NULL,
    enviado_en DATETIME NULL,
    detalle VARCHAR(180) NULL,
    CONSTRAINT fk_correo_notificacion FOREIGN KEY (notificacion_id)
        REFERENCES notificaciones(id) ON DELETE CASCADE,
    INDEX ix_correos_disponibles (estado,disponible_en,notificacion_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Un registro por destinatario dentro de la misma transacción que la campana.
CREATE TRIGGER IF NOT EXISTS sgpp_encolar_correo
AFTER INSERT ON notificaciones FOR EACH ROW
INSERT INTO correos_notificacion (notificacion_id,correo,disponible_en)
SELECT NEW.id,LOWER(TRIM(u.correo)),UTC_TIMESTAMP()
FROM usuarios u
WHERE u.id=NEW.destinatario_id AND u.activo=1
  AND u.rol IN ('director','jefe','supervisor','estudiante')
  AND LOWER(TRIM(u.correo)) LIKE '%@undac.edu.pe';

-- Evaluación externa (Anexo 05) y evaluación docente.
-- La nota global se registra explícitamente. No se presupone una ponderación.
ALTER TABLE evaluaciones
    ADD COLUMN IF NOT EXISTS cargo_evaluador VARCHAR(150) NULL,
    ADD COLUMN IF NOT EXISTS area_trabajo VARCHAR(180) NULL,
    ADD COLUMN IF NOT EXISTS fecha_evaluacion DATE NULL,
    ADD COLUMN IF NOT EXISTS publicada_en DATETIME NULL
        CHECK (publicada_en IS NULL OR (calificacion IS NOT NULL AND calificacion BETWEEN 0 AND 20)),
    ADD UNIQUE INDEX IF NOT EXISTS uq_eval_id_origen (id, origen);

CREATE TABLE IF NOT EXISTS criterios_evaluacion (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    origen ENUM('externa','docente') NOT NULL,
    codigo VARCHAR(32) NOT NULL,
    nombre VARCHAR(160) NOT NULL,
    orden SMALLINT UNSIGNED NOT NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    UNIQUE KEY uq_criterio_codigo (origen, codigo),
    UNIQUE KEY uq_criterio_origen (id, origen)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Solo se agregan criterios faltantes. Los criterios docentes quedan configurables.
INSERT INTO criterios_evaluacion (origen, codigo, nombre, orden)
SELECT 'externa', a.codigo, a.nombre, a.orden
FROM (
    SELECT 'A05_01' AS codigo, 'Iniciativa' AS nombre, 1 AS orden
    UNION ALL SELECT 'A05_02', 'Habilidad', 2
    UNION ALL SELECT 'A05_03', 'Cooperación', 3
    UNION ALL SELECT 'A05_04', 'Organización del trabajo', 4
    UNION ALL SELECT 'A05_05', 'Eficiencia', 5
    UNION ALL SELECT 'A05_06', 'Dedicación', 6
    UNION ALL SELECT 'A05_07', 'Cumplimiento', 7
    UNION ALL SELECT 'A05_08', 'Sociabilidad', 8
    UNION ALL SELECT 'A05_09', 'Puntualidad', 9
    UNION ALL SELECT 'A05_10', 'Asistencia', 10
) a
LEFT JOIN criterios_evaluacion c ON c.origen = 'externa' AND c.codigo = a.codigo
WHERE c.id IS NULL;

CREATE TABLE IF NOT EXISTS detalle_evaluacion (
    evaluacion_id BIGINT UNSIGNED NOT NULL,
    criterio_id BIGINT UNSIGNED NOT NULL,
    origen ENUM('externa','docente') NOT NULL,
    nota DECIMAL(4,2) NOT NULL,
    observacion VARCHAR(500) NULL,
    PRIMARY KEY (evaluacion_id, criterio_id),
    CONSTRAINT fk_detalle_evaluacion FOREIGN KEY (evaluacion_id, origen) REFERENCES evaluaciones(id, origen),
    CONSTRAINT fk_detalle_criterio FOREIGN KEY (criterio_id, origen) REFERENCES criterios_evaluacion(id, origen),
    CONSTRAINT ck_detalle_nota CHECK (nota BETWEEN 0 AND 20)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cada corrección del informe puede tener su propio dictamen y sus plazos.
CREATE TABLE IF NOT EXISTS dictamenes (
    version_id BIGINT UNSIGNED PRIMARY KEY,
    supervisor_id INT UNSIGNED NOT NULL,
    recibido_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    vence_revision DATE NOT NULL,
    resultado ENUM('pendiente','observado','favorable') NOT NULL DEFAULT 'pendiente',
    fundamento TEXT NULL,
    emitido_en DATETIME NULL,
    vence_subsanacion DATE NULL,
    nota_final DECIMAL(4,2) NULL,
    publicado_en DATETIME NULL,
    documento_pdf MEDIUMBLOB NULL,
    CONSTRAINT fk_dictamen_version FOREIGN KEY (version_id) REFERENCES versiones_informe(id),
    CONSTRAINT fk_dictamen_supervisor FOREIGN KEY (supervisor_id) REFERENCES usuarios(id),
    CONSTRAINT ck_dictamen_plazo CHECK (vence_revision >= DATE(recibido_en) AND
        (emitido_en IS NULL OR emitido_en >= recibido_en)),
    CONSTRAINT ck_dictamen_nota CHECK (nota_final IS NULL OR
        (resultado='favorable' AND nota_final BETWEEN 0 AND 20)),
    CONSTRAINT ck_dictamen_publicacion CHECK (publicado_en IS NULL OR
        (emitido_en IS NOT NULL AND publicado_en >= emitido_en)),
    CONSTRAINT ck_dictamen_estado CHECK (
        (resultado='pendiente' AND emitido_en IS NULL AND vence_subsanacion IS NULL)
        OR (resultado='observado' AND emitido_en IS NOT NULL AND vence_subsanacion IS NOT NULL
            AND vence_subsanacion >= DATE(emitido_en) AND CHAR_LENGTH(TRIM(COALESCE(fundamento,''))) > 0)
        OR (resultado='favorable' AND emitido_en IS NOT NULL AND vence_subsanacion IS NULL)
    ),
    INDEX ix_dictamen_pendiente (supervisor_id, resultado, vence_revision)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS recepciones_informe (
    version_id BIGINT UNSIGNED PRIMARY KEY,
    registrado_por INT UNSIGNED NOT NULL,
    impreso_en DATETIME NULL,
    digital_en DATETIME NULL,
    biblioteca_en DATETIME NULL,
    referencia VARCHAR(180) NULL,
    CONSTRAINT fk_recepcion_version FOREIGN KEY (version_id) REFERENCES versiones_informe(id),
    CONSTRAINT fk_recepcion_usuario FOREIGN KEY (registrado_por) REFERENCES usuarios(id),
    CONSTRAINT ck_recepcion_entrega CHECK (impreso_en IS NOT NULL OR digital_en IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Oferta, perfil de la plaza y orden de mérito.
ALTER TABLE plazas
    ADD COLUMN IF NOT EXISTS perfil_requerido TEXT NULL,
    ADD COLUMN IF NOT EXISTS abre_en DATETIME NULL,
    ADD COLUMN IF NOT EXISTS cierra_en DATETIME NULL CHECK (cierra_en >= abre_en),
    ADD INDEX IF NOT EXISTS ix_plaza_oferta (semestre, activa, cierra_en);

CREATE TABLE IF NOT EXISTS postulaciones_plaza (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    plaza_id BIGINT UNSIGNED NOT NULL,
    estudiante_id INT UNSIGNED NOT NULL,
    postulada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    cumple_perfil BOOLEAN NULL,
    orden_merito INT UNSIGNED NULL,
    estado ENUM('pendiente','adjudicada','no_adjudicada','retirada') NOT NULL DEFAULT 'pendiente',
    resuelta_por INT UNSIGNED NULL,
    resuelta_en DATETIME NULL,
    observacion TEXT NULL,
    UNIQUE KEY uq_postulante (plaza_id, estudiante_id),
    INDEX ix_postulaciones_alumno (estudiante_id, estado),
    INDEX ix_postulaciones_orden (plaza_id, estado, orden_merito),
    CONSTRAINT fk_postulacion_plaza FOREIGN KEY (plaza_id) REFERENCES plazas(id),
    CONSTRAINT fk_postulacion_alumno FOREIGN KEY (estudiante_id) REFERENCES usuarios(id),
    CONSTRAINT fk_postulacion_jefe FOREIGN KEY (resuelta_por) REFERENCES usuarios(id),
    CONSTRAINT ck_merito CHECK (orden_merito IS NULL OR orden_merito > 0),
    CONSTRAINT ck_postulacion_decision CHECK (estado NOT IN ('adjudicada','no_adjudicada')
        OR (resuelta_por IS NOT NULL AND resuelta_en IS NOT NULL AND resuelta_en >= postulada_en)),
    CONSTRAINT ck_postulacion_perfil CHECK (estado <> 'adjudicada'
        OR (COALESCE(cumple_perfil,0)=1 AND orden_merito IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Prórrogas. No se exige que Jefatura conozca la fecha final al asignar la práctica.
CREATE TABLE IF NOT EXISTS ampliaciones (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    practica_id BIGINT UNSIGNED NOT NULL,
    solicitada_por INT UNSIGNED NOT NULL,
    solicitada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fin_anterior DATE NULL,
    fin_propuesto DATE NOT NULL,
    motivo TEXT NOT NULL,
    sustento_pdf MEDIUMBLOB NULL,
    estado ENUM('pendiente','observada','aprobada','rechazada') NOT NULL DEFAULT 'pendiente',
    revisada_por INT UNSIGNED NULL,
    revisada_en DATETIME NULL,
    respuesta TEXT NULL,
    CONSTRAINT fk_ampliacion_practica FOREIGN KEY (practica_id) REFERENCES practicas(id),
    CONSTRAINT fk_ampliacion_solicitante FOREIGN KEY (solicitada_por) REFERENCES usuarios(id),
    CONSTRAINT fk_ampliacion_revisor FOREIGN KEY (revisada_por) REFERENCES usuarios(id),
    CONSTRAINT ck_ampliacion_fecha CHECK (fin_propuesto > fin_anterior),
    CONSTRAINT ck_ampliacion_revision CHECK (
        (estado='pendiente' AND revisada_por IS NULL AND revisada_en IS NULL)
        OR (estado<>'pendiente' AND revisada_por IS NOT NULL AND revisada_en IS NOT NULL
            AND revisada_en >= solicitada_en)),
    INDEX ix_ampliacion_estado (estado, solicitada_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Convalidación de experiencia laboral. Una solicitud puede acreditar varios periodos.
-- PHP calculará los vencimientos hábiles y comprobará el tiempo acumulado sin solapamientos.
ALTER TABLE practicas
    ADD UNIQUE INDEX IF NOT EXISTS uq_practica_alumno_semestre (id, estudiante_id, semestre);

CREATE TABLE IF NOT EXISTS convalidaciones (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    estudiante_id INT UNSIGNED NOT NULL,
    semestre VARCHAR(16) NOT NULL,
    fecha_egreso DATE NULL,
    presentada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    vence_derivacion DATE NOT NULL,
    director_id INT UNSIGNED NULL,
    derivada_en DATETIME NULL,
    jefe_id INT UNSIGNED NULL,
    vence_opinion DATE NULL,
    opinion_en DATETIME NULL,
    fundamento TEXT NULL,
    estado ENUM('presentada','derivada','observada','favorable','desfavorable') NOT NULL DEFAULT 'presentada',
    practica_id BIGINT UNSIGNED NULL UNIQUE,
    CONSTRAINT fk_conval_alumno FOREIGN KEY (estudiante_id) REFERENCES usuarios(id),
    CONSTRAINT fk_conval_semestre FOREIGN KEY (semestre) REFERENCES semestres(codigo),
    CONSTRAINT fk_conval_director FOREIGN KEY (director_id) REFERENCES usuarios(id),
    CONSTRAINT fk_conval_jefe FOREIGN KEY (jefe_id) REFERENCES usuarios(id),
    CONSTRAINT fk_conval_practica FOREIGN KEY (practica_id, estudiante_id, semestre)
        REFERENCES practicas(id, estudiante_id, semestre),
    CONSTRAINT ck_conval_derivacion CHECK (vence_derivacion >= DATE(presentada_en)
        AND (estado='presentada' OR (director_id IS NOT NULL AND derivada_en IS NOT NULL
        AND derivada_en >= presentada_en AND jefe_id IS NOT NULL AND vence_opinion IS NOT NULL
        AND vence_opinion >= DATE(derivada_en)))),
    CONSTRAINT ck_conval_opinion CHECK (estado IN ('presentada','derivada') OR
        (opinion_en IS NOT NULL AND opinion_en >= derivada_en AND CHAR_LENGTH(TRIM(COALESCE(fundamento,'')))>0)),
    CONSTRAINT ck_conval_vinculo CHECK (practica_id IS NULL OR estado='favorable'),
    INDEX ix_conval_pendiente (estado, vence_derivacion, vence_opinion)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS periodos_laborales (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    convalidacion_id BIGINT UNSIGNED NOT NULL,
    empleador VARCHAR(180) NOT NULL,
    cargo VARCHAR(150) NOT NULL,
    funciones TEXT NOT NULL,
    inicio DATE NOT NULL,
    fin DATE NULL,
    CONSTRAINT fk_periodo_conval FOREIGN KEY (convalidacion_id) REFERENCES convalidaciones(id),
    CONSTRAINT ck_periodo_fechas CHECK (fin >= inicio),
    UNIQUE KEY uq_periodo_conval (convalidacion_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS documentos_convalidacion (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    convalidacion_id BIGINT UNSIGNED NOT NULL,
    periodo_id BIGINT UNSIGNED NULL,
    tipo ENUM('solicitud','egreso','certificado_trabajo','boleta_pago','opinion','otro') NOT NULL,
    nombre VARCHAR(255) NOT NULL,
    contenido MEDIUMBLOB NOT NULL,
    subido_por INT UNSIGNED NOT NULL,
    subido_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_doc_conval FOREIGN KEY (convalidacion_id) REFERENCES convalidaciones(id),
    CONSTRAINT fk_doc_periodo FOREIGN KEY (convalidacion_id, periodo_id)
        REFERENCES periodos_laborales(convalidacion_id, id),
    CONSTRAINT fk_doc_usuario FOREIGN KEY (subido_por) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Una versión verificable por cada emisión o reemisión. El QR llevará un token aleatorio.
-- Guardar SHA-256 binario del token y del PDF definitivo. No guardar claves privadas.
CREATE TABLE IF NOT EXISTS certificados_verificables (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    constancia_id BIGINT UNSIGNED NOT NULL,
    version SMALLINT UNSIGNED NOT NULL,
    token_hash BINARY(32) NOT NULL UNIQUE,
    pdf_hash BINARY(32) NOT NULL,
    documento_pdf MEDIUMBLOB NOT NULL,
    registrado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    firmante_id INT UNSIGNED NULL,
    firmado_en DATETIME NULL,
    serie_certificado VARCHAR(160) NULL,
    revocado_por INT UNSIGNED NULL,
    revocado_en DATETIME NULL,
    motivo_revocacion VARCHAR(500) NULL,
    vigente BIGINT UNSIGNED AS (IF(revocado_en IS NULL, constancia_id, NULL)) PERSISTENT,
    UNIQUE KEY uq_certificado_version (constancia_id, version),
    UNIQUE KEY uq_certificado_vigente (vigente),
    CONSTRAINT fk_certificado_constancia FOREIGN KEY (constancia_id) REFERENCES constancias(id),
    CONSTRAINT fk_certificado_firmante FOREIGN KEY (firmante_id) REFERENCES usuarios(id),
    CONSTRAINT fk_certificado_revoca FOREIGN KEY (revocado_por) REFERENCES usuarios(id),
    CONSTRAINT ck_certificado_version CHECK (version > 0),
    CONSTRAINT ck_certificado_firma CHECK (
        (firmante_id IS NULL AND firmado_en IS NULL AND serie_certificado IS NULL)
        OR (firmante_id IS NOT NULL AND firmado_en IS NOT NULL AND serie_certificado IS NOT NULL)),
    CONSTRAINT ck_certificado_revoca CHECK (
        (revocado_por IS NULL AND revocado_en IS NULL AND motivo_revocacion IS NULL)
        OR (revocado_por IS NOT NULL AND revocado_en IS NOT NULL AND revocado_en >= registrado_en
            AND CHAR_LENGTH(TRIM(COALESCE(motivo_revocacion,'')))>0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Auditoría. Registrar solo cambios pertinentes, sin contraseñas, tokens ni archivos.
ALTER TABLE auditoria
    ADD COLUMN IF NOT EXISTS datos_anteriores JSON NULL,
    ADD COLUMN IF NOT EXISTS datos_nuevos JSON NULL,
    ADD COLUMN IF NOT EXISTS detalle VARCHAR(500) NULL,
    ADD INDEX IF NOT EXISTS ix_auditoria_fecha (registrado_en, id),
    ADD INDEX IF NOT EXISTS ix_auditoria_actor (usuario_id, registrado_en);

-- Vistas para PHP. Aplicar los filtros del usuario autenticado y su rol al consultar.
CREATE OR REPLACE SQL SECURITY INVOKER VIEW v_sgpp_notas AS
SELECT p.estudiante_id, p.semestre, p.id AS practica_id, e.id AS evaluacion_id,
       e.origen, e.calificacion, e.comentario, e.publicada_en
FROM practicas p JOIN evaluaciones e ON e.practica_id=p.id
WHERE e.publicada_en IS NOT NULL AND e.publicada_en <= CURRENT_TIMESTAMP;

-- Una adjudicación convertida en práctica solo consume un cupo.
CREATE OR REPLACE SQL SECURITY INVOKER VIEW v_sgpp_ocupacion AS
SELECT plaza_id, estudiante_id FROM practicas WHERE plaza_id IS NOT NULL
UNION
SELECT plaza_id, estudiante_id FROM postulaciones_plaza WHERE estado='adjudicada';

CREATE OR REPLACE SQL SECURITY INVOKER VIEW v_sgpp_vacantes AS
SELECT pl.id AS plaza_id, pl.semestre, pl.nombre, c.empresa_id, pl.cupos,
       COUNT(o.estudiante_id) AS ocupados,
       GREATEST(CAST(pl.cupos AS SIGNED) - CAST(COUNT(o.estudiante_id) AS SIGNED),0) AS disponibles,
       (pl.activa=1 AND e.activo=1 AND c.firmado=1 AND CURRENT_DATE BETWEEN c.fecha_inicio AND c.fecha_fin
        AND (pl.abre_en IS NULL OR CURRENT_TIMESTAMP >= pl.abre_en)
        AND (pl.cierra_en IS NULL OR CURRENT_TIMESTAMP <= pl.cierra_en)) AS convocatoria_abierta
FROM plazas pl JOIN convenios c ON c.id=pl.convenio_id JOIN empresas e ON e.id=c.empresa_id
LEFT JOIN v_sgpp_ocupacion o ON o.plaza_id=pl.id
GROUP BY pl.id, pl.semestre, pl.nombre, c.empresa_id, pl.cupos, pl.activa, e.activo,
         c.firmado, c.fecha_inicio, c.fecha_fin, pl.abre_en, pl.cierra_en;

CREATE OR REPLACE SQL SECURITY INVOKER VIEW v_sgpp_practicas AS
SELECT semestre, estado, supervisor_id, empresa_id, empresa, COUNT(*) AS cantidad,
       SUM(horas_registradas) AS horas_registradas
FROM practicas GROUP BY semestre, estado, supervisor_id, empresa_id, empresa;

CREATE OR REPLACE SQL SECURITY INVOKER VIEW v_sgpp_asistencias AS
SELECT p.semestre, p.supervisor_id, p.estudiante_id, a.practica_id, DATE_FORMAT(a.fecha,'%Y-%m') AS mes,
       a.estado, a.incidencia, COUNT(*) AS registros,
       SUM(CASE WHEN a.estado='aprobada' THEN COALESCE(h.horas,0) ELSE 0 END) AS horas_aprobadas
FROM asistencias a JOIN practicas p ON p.id=a.practica_id
LEFT JOIN registros_horas h ON h.id=a.registro_id AND h.practica_id=a.practica_id AND h.fecha=a.fecha
GROUP BY p.semestre, p.supervisor_id, p.estudiante_id, a.practica_id, DATE_FORMAT(a.fecha,'%Y-%m'), a.estado, a.incidencia;

-- Comprobación final. Los totales incluyen otros objetos que pudieran existir en sgpp.
SELECT DATABASE() AS base_actual,
       (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE') AS tablas,
       (SELECT COUNT(*) FROM information_schema.views WHERE table_schema=DATABASE() AND table_name LIKE 'v!_sgpp!_%' ESCAPE '!') AS vistas_sgpp,
       (SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE()) AS claves_foraneas,
       (SELECT COUNT(*) FROM criterios_evaluacion WHERE origen='externa' AND codigo LIKE 'A05!_%' ESCAPE '!') AS criterios_anexo_05,
       (SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema=DATABASE() AND trigger_name='sgpp_encolar_correo') AS trigger_correo;
