-- =====================================================================
-- Generación de 30 alumnos de 5.º semestre (NO ejecutado en la BD).
-- Requiere que las especialidades ya existan: ejecutar antes
-- db/ejemplos/especialidades.sql (la especialidad se busca por descripción,
-- no por id, así que no depende del orden en que se registraron).
--   * Nombres: Ximena Barragán y Rodrigo Zamora salen de alumnos ya
--     registrados; los otros 28 combinan nombre y apellidos de alumnos
--     actuales (ya se usaron todos los nombres completos en otras cargas).
--   * Matrícula 23nXXXXX: n = semestre (5) y XXXXX consecutivo desde 00001
--     (235 00001 ... 235 00030).
--   * Correo nombre.apellido.<matrícula>@alumnos.ejemplo.mx
--   * Contraseña: primer nombre sin acentos + 123 (bcrypt), con
--     cambio_contrasena_ini = FALSE.
--   * Semestre 5, anio_ingreso 2024, sin grupo. Especialidad (obligatoria
--     desde 5.º) repartida en orden: Físico-Matemáticas, Biológicas,
--     Económico Administrativo, Humanidades y Ciencias Sociales
--     (8, 8, 7 y 7 alumnos).
--   * CURP y NSS ficticios (CURP con la regex del esquema).
-- Ejecutar (desde la carpeta PostgreSQL), tras reiniciar el contenedor:
--   docker compose exec -T db psql -U portal -d portal_escolar < db/ejemplos/especialidades.sql
--   docker compose exec -T db psql -U portal -d portal_escolar < db/ejemplos/alumnos_quinto_semestre_generacion.sql
-- =====================================================================

BEGIN;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Karla', 'Domínguez', 'Rodríguez', 3, '23500001', 'karla.dominguez.23500001@alumnos.ejemplo.mx', '$2y$12$HDIW3mVroJ5N8cjdNYKQ6uXuzag.q.853JuH220EizIxRJC2mEMlW', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, (SELECT id FROM especialidad WHERE descripcion = 'Físico-Matemáticas'), 'DORK090906MTSMDRJ5', '80310962689', 2024, 5 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Mateo', 'Castillo', 'Chávez', 3, '23500002', 'mateo.castillo.23500002@alumnos.ejemplo.mx', '$2y$12$F1RIAes3b1ANrapt2YvHEuHzcL4DYfPbnRDQfMIMk2KPILe46R3py', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, (SELECT id FROM especialidad WHERE descripcion = 'Biológicas'), 'CACM091111HBCSHTR7', '22285398724', 2024, 5 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Abril', 'Gutiérrez', 'Sánchez', 3, '23500003', 'abril.gutierrez.23500003@alumnos.ejemplo.mx', '$2y$12$uMaSYmXkHXCUuWGN7TRNnerKWu.1bqFZMT5qP/oULZ7zZAyhucnn.', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, (SELECT id FROM especialidad WHERE descripcion = 'Económico Administrativo'), 'GUSA090523MCHTNBQ3', '13075250574', 2024, 5 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Camila', 'Ortiz', 'Morales', 3, '23500004', 'camila.ortiz.23500004@alumnos.ejemplo.mx', '$2y$12$8IPnMsp9niCKBAO7/SXRG.Q6LZG7aE.zPGo4epvrJHOYMNcyZTmzG', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, (SELECT id FROM especialidad WHERE descripcion = 'Humanidades y Ciencias Sociales'), 'OIMC090617MZSRRM64', '96120597996', 2024, 5 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Emiliano', 'Castillo', 'Castillo', 3, '23500005', 'emiliano.castillo.23500005@alumnos.ejemplo.mx', '$2y$12$H0fzBdBGr/VaT3gh8U1OMubblhV28bbZka/CmXbyoCepPscjg0c/2', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, (SELECT id FROM especialidad WHERE descripcion = 'Físico-Matemáticas'), 'CACE090412HMNSSMF5', '36443392659', 2024, 5 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Natalia', 'Ibarra', 'Soto', 3, '23500006', 'natalia.ibarra.23500006@alumnos.ejemplo.mx', '$2y$12$K4NeQ15QbhO.zkq1lpQ3ZeyvMDRj7kMxSauQ1Ys4HJZ0u2aYTlu9y', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, (SELECT id FROM especialidad WHERE descripcion = 'Biológicas'), 'IASN090612MTSBTT57', '07617834046', 2024, 5 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Sebastián', 'Gutiérrez', 'García', 3, '23500007', 'sebastian.gutierrez.23500007@alumnos.ejemplo.mx', '$2y$12$g8OMTCSYraIkCWKdv4zRUO/lknr5SUk6QZ31GU691FBOwueXU19RK', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, (SELECT id FROM especialidad WHERE descripcion = 'Económico Administrativo'), 'GUGS090822HYNTRB25', '31853807579', 2024, 5 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Natalia', 'Ortiz', 'Medina', 3, '23500008', 'natalia.ortiz.23500008@alumnos.ejemplo.mx', '$2y$12$K4NeQ15QbhO.zkq1lpQ3ZeyvMDRj7kMxSauQ1Ys4HJZ0u2aYTlu9y', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, (SELECT id FROM especialidad WHERE descripcion = 'Humanidades y Ciencias Sociales'), 'OIMN090626MDGRDTR8', '48459252981', 2024, 5 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Emilio', 'Castillo', 'Navarro', 3, '23500009', 'emilio.castillo.23500009@alumnos.ejemplo.mx', '$2y$12$3WhE1owX3HGTqEoGzJ45luRlZHSyIo9W5aJ14TlR8nqFJScAcsRDK', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, (SELECT id FROM especialidad WHERE descripcion = 'Físico-Matemáticas'), 'CANE091205HBSSVM16', '44101871759', 2024, 5 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Bruno', 'Morales', 'Rodríguez', 3, '23500010', 'bruno.morales.23500010@alumnos.ejemplo.mx', '$2y$12$yrFn38CBv4vBQk1mo583sO5q6jRtc0FcEiFRGuMH6g5UlyQUDlZZy', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, (SELECT id FROM especialidad WHERE descripcion = 'Biológicas'), 'MORB080803HMSRDRG7', '44292097242', 2024, 5 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Valeria', 'Pérez', 'García', 3, '23500011', 'valeria.perez.23500011@alumnos.ejemplo.mx', '$2y$12$UJgQ2h.8NqQeIggYRJ/KSeEFoD1Jo6lXyMwsL8/y/h9Agr.AHj/y.', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, (SELECT id FROM especialidad WHERE descripcion = 'Económico Administrativo'), 'PEGV090505MQRRRL86', '74170560696', 2024, 5 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Diego', 'Torres', 'Morales', 3, '23500012', 'diego.torres.23500012@alumnos.ejemplo.mx', '$2y$12$J1Nz8KLgMv/zqDD9/weY.O.IDl6jeuxVoGAUThXRK92QPhm7p1ACu', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, (SELECT id FROM especialidad WHERE descripcion = 'Humanidades y Ciencias Sociales'), 'TOMD080708HCCRRGH9', '99898733564', 2024, 5 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Fernanda', 'Morales', 'Rodríguez', 3, '23500013', 'fernanda.morales.23500013@alumnos.ejemplo.mx', '$2y$12$kK3W5es/rF8zGFIzV5ttEuoATpRbj6TW2H3bRlCSKjMCv7YUc4FRW', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, (SELECT id FROM especialidad WHERE descripcion = 'Físico-Matemáticas'), 'MORF090426MSRRDRM8', '81319236575', 2024, 5 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Juan Pablo', 'Chávez', 'González', 3, '23500014', 'juan.chavez.23500014@alumnos.ejemplo.mx', '$2y$12$XYDWLPgIwQa6vsahmESxWO/zX5LS5eNDCB4.BTUnoVOs/.TBGLwKu', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, (SELECT id FROM especialidad WHERE descripcion = 'Biológicas'), 'CAGJ091015HOCHNND3', '81678149674', 2024, 5 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Alexa', 'Lara', 'Quintero', 3, '23500015', 'alexa.lara.23500015@alumnos.ejemplo.mx', '$2y$12$J07/PZhQDWB9sQEce.kjZ.r1aFPH8WuyWbZniUX23GuZLOZZzIO9e', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, (SELECT id FROM especialidad WHERE descripcion = 'Económico Administrativo'), 'LAQA090518MSRRNLK7', '14967780129', 2024, 5 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Frida', 'Ramírez', 'Domínguez', 3, '23500016', 'frida.ramirez.23500016@alumnos.ejemplo.mx', '$2y$12$DRemeBuHd8ra1M/icMlY4u/qyMdDmTFURmMp0LnRo3Nurxp0/Ju8K', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, (SELECT id FROM especialidad WHERE descripcion = 'Humanidades y Ciencias Sociales'), 'RADF080621MGRMMR84', '45917456735', 2024, 5 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Natalia', 'Paredes', 'Núñez', 3, '23500017', 'natalia.paredes.23500017@alumnos.ejemplo.mx', '$2y$12$K4NeQ15QbhO.zkq1lpQ3ZeyvMDRj7kMxSauQ1Ys4HJZ0u2aYTlu9y', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, (SELECT id FROM especialidad WHERE descripcion = 'Físico-Matemáticas'), 'PANN090706MQTRNT33', '49148500844', 2024, 5 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Natalia', 'Torres', 'Cruz', 3, '23500018', 'natalia.torres.23500018@alumnos.ejemplo.mx', '$2y$12$K4NeQ15QbhO.zkq1lpQ3ZeyvMDRj7kMxSauQ1Ys4HJZ0u2aYTlu9y', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, (SELECT id FROM especialidad WHERE descripcion = 'Biológicas'), 'TOCN080811MPLRRT32', '67754636399', 2024, 5 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Axel', 'Ruiz', 'Vargas', 3, '23500019', 'axel.ruiz.23500019@alumnos.ejemplo.mx', '$2y$12$Bp4IXWuIYXWW2nAVzHE7p.P8wlxYEXPqk0eNCRavbjJSTJthYhASe', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, (SELECT id FROM especialidad WHERE descripcion = 'Económico Administrativo'), 'RUVA080206HCHZRXE1', '41554452128', 2024, 5 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Sofía', 'Morales', 'Rodríguez', 3, '23500020', 'sofia.morales.23500020@alumnos.ejemplo.mx', '$2y$12$K3s3DRn2FAo8Mm3DvtyhQOV3DcxHk4mClnyALgfl4eKJHVobNe.vy', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, (SELECT id FROM especialidad WHERE descripcion = 'Humanidades y Ciencias Sociales'), 'MORS081014MASRDFB0', '51272847040', 2024, 5 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Ricardo', 'Esquivel', 'Rangel', 3, '23500021', 'ricardo.esquivel.23500021@alumnos.ejemplo.mx', '$2y$12$m5.ZImWXK0e.8be6w0gYhu39iC9h/2sVhggV35OGGwcvNFkPJVIIO', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, (SELECT id FROM especialidad WHERE descripcion = 'Físico-Matemáticas'), 'EURR080115HZSSNC89', '29101170318', 2024, 5 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Emilio', 'Ortiz', 'Medina', 3, '23500022', 'emilio.ortiz.23500022@alumnos.ejemplo.mx', '$2y$12$3WhE1owX3HGTqEoGzJ45luRlZHSyIo9W5aJ14TlR8nqFJScAcsRDK', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, (SELECT id FROM especialidad WHERE descripcion = 'Biológicas'), 'OIME080114HZSRDM36', '86996659765', 2024, 5 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Axel', 'Ortiz', 'Morales', 3, '23500023', 'axel.ortiz.23500023@alumnos.ejemplo.mx', '$2y$12$Bp4IXWuIYXWW2nAVzHE7p.P8wlxYEXPqk0eNCRavbjJSTJthYhASe', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, (SELECT id FROM especialidad WHERE descripcion = 'Económico Administrativo'), 'OIMA090112HTSRRXR1', '37063777060', 2024, 5 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Luis', 'González', 'Díaz', 3, '23500024', 'luis.gonzalez.23500024@alumnos.ejemplo.mx', '$2y$12$fkvSh2v8e1UxvzWVzZEoT.BaGV9kBfNeFFELM00scK2xj8CpJLLuq', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, (SELECT id FROM especialidad WHERE descripcion = 'Humanidades y Ciencias Sociales'), 'GODL080928HSRNZSC1', '72177936753', 2024, 5 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Ricardo', 'Castillo', 'Navarro', 3, '23500025', 'ricardo.castillo.23500025@alumnos.ejemplo.mx', '$2y$12$m5.ZImWXK0e.8be6w0gYhu39iC9h/2sVhggV35OGGwcvNFkPJVIIO', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, (SELECT id FROM especialidad WHERE descripcion = 'Físico-Matemáticas'), 'CANR081013HBCSVCU3', '93524653042', 2024, 5 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Rodrigo', 'Zamora', 'Ibáñez', 3, '23500026', 'rodrigo.zamora.23500026@alumnos.ejemplo.mx', '$2y$12$5UJ/Ruf2UbziwnBB8YUkruqCqq3Gi5FvydiZ3SmrQ0dqtKjMwHuMa', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, (SELECT id FROM especialidad WHERE descripcion = 'Biológicas'), 'ZAIR080519HBCMBDX1', '40374188115', 2024, 5 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Emiliano', 'Vargas', 'Ramírez', 3, '23500027', 'emiliano.vargas.23500027@alumnos.ejemplo.mx', '$2y$12$H0fzBdBGr/VaT3gh8U1OMubblhV28bbZka/CmXbyoCepPscjg0c/2', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, (SELECT id FROM especialidad WHERE descripcion = 'Económico Administrativo'), 'VARE090326HHGRMMM5', '02317324257', 2024, 5 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Ximena', 'Barragán', 'Solís', 3, '23500028', 'ximena.barragan.23500028@alumnos.ejemplo.mx', '$2y$12$c4PTEk/bvcenqJmzYthDOOYZ08pe2EYy9gEeqjeJ51U5uRRkmotDW', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, (SELECT id FROM especialidad WHERE descripcion = 'Humanidades y Ciencias Sociales'), 'BASX080427MGTRLMJ2', '32994460870', 2024, 5 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Regina', 'Morales', 'Reyes', 3, '23500029', 'regina.morales.23500029@alumnos.ejemplo.mx', '$2y$12$TCstCqJ1AzzLTEL46ZmDE.ewARKdtBaiwQi0YjTYaZebOOIVhqvBq', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, (SELECT id FROM especialidad WHERE descripcion = 'Físico-Matemáticas'), 'MORR080527MNTRYGT8', '90065886901', 2024, 5 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Frida', 'Mendoza', 'Navarro', 3, '23500030', 'frida.mendoza.23500030@alumnos.ejemplo.mx', '$2y$12$DRemeBuHd8ra1M/icMlY4u/qyMdDmTFURmMp0LnRo3Nurxp0/Ju8K', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, (SELECT id FROM especialidad WHERE descripcion = 'Biológicas'), 'MENF091128MQRNVR68', '25031318862', 2024, 5 FROM u;

COMMIT;
