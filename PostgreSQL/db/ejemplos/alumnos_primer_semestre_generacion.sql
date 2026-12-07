-- =====================================================================
-- Generación de 30 alumnos de 1.er semestre (NO ejecutado en la BD).
-- Los nombres y apellidos salen de 30 alumnos ya registrados; el resto
-- de los datos es nuevo para no chocar con los campos únicos del esquema.
--   * Matrícula 23nXXXXX: n = semestre (1) y XXXXX consecutivo desde 00001
--     (231 00001 ... 231 00030).
--   * Correo nombre.apellido.<matrícula>@alumnos.ejemplo.mx
--   * Contraseña: primer nombre sin acentos + 123 (bcrypt), con
--     cambio_contrasena_ini = FALSE.
--   * Semestre 1, sin especialidad, anio_ingreso 2026, sin grupo.
--   * CURP y NSS ficticios (CURP con la regex del esquema).
-- Ejecutar (desde la carpeta PostgreSQL), tras reiniciar el contenedor:
--   docker compose exec -T db psql -U portal -d portal_escolar < db/ejemplos/alumnos_primer_semestre_generacion.sql
-- =====================================================================

BEGIN;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Guadalupe', 'Gonzáles', 'Gonzáles', 3, '23100001', 'guadalupe.gonzales.23100001@alumnos.ejemplo.mx', '$2y$12$QRHcgVuTubmS3z5Ad67Eeu.3rVDcgCXQODHfMmdg/Yw6XoSU93sJS', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'GOGG100327MSLNNDK9', '33946759461', 2026, 1 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Juan Pablo', 'Trujillo', 'Trujillo', 3, '23100002', 'juan.trujillo.23100002@alumnos.ejemplo.mx', '$2y$12$Ol.5piBvWMYJQ/3R33usRealhqxC8RKv4BKc1k8r4RH660ybr3rWW', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'TUTJ100128HGTRRNM4', '45009607008', 2026, 1 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Diego', 'Capistran', 'Ortiz', 3, '23100003', 'diego.capistran.23100003@alumnos.ejemplo.mx', '$2y$12$3m2FI1hZwXAVubF9pdRNIuq7wp1XKLnOJX8r8.Pdm9bwhwrYqQAgm', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'CAOD100322HQRPRGN0', '36158508855', 2026, 1 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Natalia', 'Morales', 'Martínez', 3, '23100004', 'natalia.morales.23100004@alumnos.ejemplo.mx', '$2y$12$kMPB09Dy41IDIn4fEONZCOy1GtrpFR/PLjZeAxPYMi7HBkbRwVeL2', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'MOMN111103MGTRRTQ7', '35854154170', 2026, 1 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Bruno', 'González', 'Salazar', 3, '23100005', 'bruno.gonzalez.23100005@alumnos.ejemplo.mx', '$2y$12$A3LZPy.ZARGVd6pqvq4dkOmIq3zqTYt6Sg7/tGN1qrqV9W2DO8WGW', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'GOSB100726HQRNLR00', '66512703566', 2026, 1 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Karla', 'Morales', 'Rodríguez', 3, '23100006', 'karla.morales.23100006@alumnos.ejemplo.mx', '$2y$12$dEM4fESwaCceQ68T5t/EQu.yNs684QtcFtyCtAORVcF71DdjDzsJG', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'MORK110418MZSRDR34', '99284012093', 2026, 1 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Mariana', 'Domínguez', 'Rodríguez', 3, '23100007', 'mariana.dominguez.23100007@alumnos.ejemplo.mx', '$2y$12$H71fl.np1J7Md.jX1x4f9uvc6TojW8Ri7yWjbKPPEXXEA34o2p76S', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'DORM110922MPLMDRZ4', '62503918817', 2026, 1 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Ricardo', 'Torres', 'Cruz', 3, '23100008', 'ricardo.torres.23100008@alumnos.ejemplo.mx', '$2y$12$0Bp/VBzD6ii77y3oyOaDY.OCWZuWlEPMrnobTc9101QRcPeXWr86W', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'TOCR110811HSLRRCJ6', '04911226330', 2026, 1 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Sofía', 'Vargas', 'Ramírez', 3, '23100009', 'sofia.vargas.23100009@alumnos.ejemplo.mx', '$2y$12$GNN/IjB1eCabd8.aH2vdZeXIsFUxFWCdIBmjxIy3Rswq7yOr01HrO', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'VARS100928MBSRMF59', '51523499766', 2026, 1 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Bruno', 'Chávez', 'Ramírez', 3, '23100010', 'bruno.chavez.23100010@alumnos.ejemplo.mx', '$2y$12$A3LZPy.ZARGVd6pqvq4dkOmIq3zqTYt6Sg7/tGN1qrqV9W2DO8WGW', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'CARB110303HCLHMRK9', '46857728251', 2026, 1 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Alexa', 'Morales', 'Reyes', 3, '23100011', 'alexa.morales.23100011@alumnos.ejemplo.mx', '$2y$12$NxBBX2YwZkVkJoK.32m3Y.AgljRTHo0dy/fxOyAcZ.f.uc8yEKtGC', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'MORA111119MTCRYL49', '17384927979', 2026, 1 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Luis', 'Salazar', 'Díaz', 3, '23100012', 'luis.salazar.23100012@alumnos.ejemplo.mx', '$2y$12$ggXjP5o7LYX0b3JjbnWdeuxLkHHwf31wTm6BQznB0JI7R42A9J.E6', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'SADL101026HYNLZSM1', '83163235428', 2026, 1 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Natalia', 'Mendoza', 'Sánchez', 3, '23100013', 'natalia.mendoza.23100013@alumnos.ejemplo.mx', '$2y$12$kMPB09Dy41IDIn4fEONZCOy1GtrpFR/PLjZeAxPYMi7HBkbRwVeL2', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'MESN111016MPLNNT20', '90628101481', 2026, 1 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Rodrigo', 'Navarro', 'Pérez', 3, '23100014', 'rodrigo.navarro.23100014@alumnos.ejemplo.mx', '$2y$12$f4IdPHHqOcqdEohj2A1NDekCwLaWnD3AwwxKo4w3ItVjoiFr9dsLa', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'NAPR100604HCHVRD43', '11565175551', 2026, 1 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Natalia', 'López', 'Gutiérrez', 3, '23100015', 'natalia.lopez.23100015@alumnos.ejemplo.mx', '$2y$12$kMPB09Dy41IDIn4fEONZCOy1GtrpFR/PLjZeAxPYMi7HBkbRwVeL2', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'LOGN111124MDGPTTG2', '94264246198', 2026, 1 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Elena', 'Torres', 'Morales', 3, '23100016', 'elena.torres.23100016@alumnos.ejemplo.mx', '$2y$12$MtfJ0DYOpsaxvu5iRyVpoeCa7nQnHFwP7gSnlE9SkjyRZbnuuWMei', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'TOME101022MSLRRL11', '60750782728', 2026, 1 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Lucía', 'Chávez', 'González', 3, '23100017', 'lucia.chavez.23100017@alumnos.ejemplo.mx', '$2y$12$e9o7oq6ZFzNGWtiRDFm4au.Y5FWxgKOEiWgqFVm8uvvXlqYIzXeR2', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'CAGL110402MSLHNCL9', '17586587603', 2026, 1 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Sofía', 'García', 'Morales', 3, '23100018', 'sofia.garcia.23100018@alumnos.ejemplo.mx', '$2y$12$GNN/IjB1eCabd8.aH2vdZeXIsFUxFWCdIBmjxIy3Rswq7yOr01HrO', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'GAMS100311MZSRRFI8', '13604661048', 2026, 1 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Abril', 'Rodríguez', 'Mendoza', 3, '23100019', 'abril.rodriguez.23100019@alumnos.ejemplo.mx', '$2y$12$IlSMKzUTDON2UoasWyU8Du5yDFlbhV6Dhvpc.foYfWMpTDdiOgvlS', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'ROMA110322MMCDNBU4', '30068206255', 2026, 1 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Dulce', 'Morales', 'Torres', 3, '23100020', 'dulce.morales.23100020@alumnos.ejemplo.mx', '$2y$12$0D1RU8aFAJ/fM2KYxhJDeO8XgbaeQvfvNKR4ni.fW7Pol4EuLLye.', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'MOTD110104MQTRRLB5', '82307133337', 2026, 1 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Itzel', 'González', 'Díaz', 3, '23100021', 'itzel.gonzalez.23100021@alumnos.ejemplo.mx', '$2y$12$Z4R40kbjeQCEdkKRphC/9.VPKz2AYHeSK19BRZbI5aC15Hr71hd92', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'GODI101203MCCNZTD9', '96263856377', 2026, 1 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Diana', 'Ortiz', 'Morales', 3, '23100022', 'diana.ortiz.23100022@alumnos.ejemplo.mx', '$2y$12$Iv5f5aQVZLUDpmFJfHPwOOXp8BIid1yyQ9WK2NP8BeY/G3vk7h4eq', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'OIMD110316MCCRRNZ2', '34441798228', 2026, 1 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Axel', 'Medina', 'Navarro', 3, '23100023', 'axel.medina.23100023@alumnos.ejemplo.mx', '$2y$12$oAlulmBsKZTEfEJ3MOArZeDjG84FCsMDJ8YT8TlpCH/8fuykf4hZq', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'MENA100614HNLDVXW4', '79924503742', 2026, 1 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Camila', 'Ortiz', 'Medina', 3, '23100024', 'camila.ortiz.23100024@alumnos.ejemplo.mx', '$2y$12$QhdSlyjDiVOmHKr/PtkEtu7s.HrP7cwgsMaWMA7RXu4xfVTMUNkBu', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'OIMC110514MCMRDM34', '78003326245', 2026, 1 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Emiliano', 'Reyes', 'Chávez', 3, '23100025', 'emiliano.reyes.23100025@alumnos.ejemplo.mx', '$2y$12$X7bLOXg8vf52pEogeH/knOXFHPnzyt/UlQIR/wEbme6Y5glHH5l1O', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'RECE110128HASYHMH4', '13660318258', 2026, 1 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Fernanda', 'Rojas', 'Vargas', 3, '23100026', 'fernanda.rojas.23100026@alumnos.ejemplo.mx', '$2y$12$Q4kGVOHFa.ZSjZLj3F1YGu6FMoCQhHempKCpIIFf.Id0uXYS4v/em', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'ROVF111107MTSJRR57', '06128819036', 2026, 1 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Axel', 'Gutiérrez', 'García', 3, '23100027', 'axel.gutierrez.23100027@alumnos.ejemplo.mx', '$2y$12$oAlulmBsKZTEfEJ3MOArZeDjG84FCsMDJ8YT8TlpCH/8fuykf4hZq', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'GUGA101106HGTTRX72', '35399271785', 2026, 1 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Andrés', 'Martínez', 'Díaz', 3, '23100028', 'andres.martinez.23100028@alumnos.ejemplo.mx', '$2y$12$FICl4YqONUUew1SXCu0SJuAWVmolA3cpHWg3NTr6PyiG5ei12j.ka', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'MADA101215HVZRZNO9', '84912529104', 2026, 1 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Óscar', 'Gutiérrez', 'Sánchez', 3, '23100029', 'oscar.gutierrez.23100029@alumnos.ejemplo.mx', '$2y$12$JftcSv.3TbEAnZGKBRFJVOz6IbT7zQqZSleVkry.WwcdocU2U0Hlm', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'GUSO100519HTSTNS15', '83141459455', 2026, 1 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Frida', 'Castillo', 'Navarro', 3, '23100030', 'frida.castillo.23100030@alumnos.ejemplo.mx', '$2y$12$uIlwMsRuiOwp/okbzTi.y.5JRv8EgNphpjW.E/LkrBSCRWa4zVXAu', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'CANF101101MSLSVRN6', '50588401794', 2026, 1 FROM u;

COMMIT;
