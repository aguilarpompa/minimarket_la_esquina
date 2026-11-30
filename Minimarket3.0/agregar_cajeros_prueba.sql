-- Cuentas opcionales para pruebas locales. Si un usuario ya existe, se conserva.
USE `bd_minimarket`;

INSERT INTO `usuario` (`nombre`, `login`, `password`, `estado`, `rol`)
SELECT nuevo.nombre, nuevo.login, nuevo.contrasena, 'ACTIVO', 'Cajero'
FROM (
    SELECT 'Cajero 2' AS nombre, 'cajero2' AS login, '$2y$10$FJfFNO0e42.1IxrhWBJtlunuHFtEDSt6s1EiTVd0keNg85zRXihte' AS contrasena
    UNION ALL
    SELECT 'Cajero 3', 'cajero3', '$2y$10$MPni3h0PFJ1KsD/IVYRLMuqPSNUtfFrDdgfPwPM7usTxHH2XYEYlC'
) AS nuevo
WHERE EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuario' AND COLUMN_NAME = 'password'
        AND CHARACTER_MAXIMUM_LENGTH >= 60
)
ON DUPLICATE KEY UPDATE `login` = `usuario`.`login`;
