USE sgpp;

ALTER TABLE informes
    ADD COLUMN IF NOT EXISTS numero_mes TINYINT UNSIGNED NULL
        CHECK (numero_mes IS NULL OR (tipo = 'mensual' AND numero_mes IN (1, 2))),
    ADD UNIQUE INDEX IF NOT EXISTS uq_informe_mes (practica_id, numero_mes);
