-- Cuentas ficticias para XAMPP local. Ejecutar después de schema.sql.
-- Contraseña de demostración de las cuatro cuentas: SgppDemo2026!
INSERT INTO usuarios (nombre, correo, contrasena, rol)
VALUES
    ('Lucía Mendoza', 'director@sgpp.test', '$2y$12$Rjhdty1.4BvpI2Q77myrDOzphy9dDN7YsAR6zmFrny1U2TjnyUod6', 'director'),
    ('Carlos Quispe', 'jefe@sgpp.test', '$2y$12$Rjhdty1.4BvpI2Q77myrDOzphy9dDN7YsAR6zmFrny1U2TjnyUod6', 'jefe'),
    ('Mariana Salazar', 'supervisor@sgpp.test', '$2y$12$Rjhdty1.4BvpI2Q77myrDOzphy9dDN7YsAR6zmFrny1U2TjnyUod6', 'supervisor'),
    ('Diego Rojas', 'estudiante@sgpp.test', '$2y$12$Rjhdty1.4BvpI2Q77myrDOzphy9dDN7YsAR6zmFrny1U2TjnyUod6', 'estudiante')
ON DUPLICATE KEY UPDATE id = id;
