-- =====================================================================
-- Generación de 30 alumnos de 3.er semestre (NO ejecutado en la BD).
-- Los nombres y apellidos salen de 30 alumnos ya registrados; el resto
-- de los datos es nuevo para no chocar con los campos únicos del esquema.
--   * Matrícula 23nXXXXX: n = semestre (3) y XXXXX consecutivo desde 00001
--     (233 00001 ... 233 00030).
--   * Correo nombre.apellido.<matrícula>@alumnos.ejemplo.mx
--   * Contraseña: primer nombre sin acentos + 123 (bcrypt), con
--     cambio_contrasena_ini = FALSE.
--   * Semestre 3, sin especialidad, anio_ingreso 2025, sin grupo.
--   * CURP y NSS ficticios (CURP con la regex del esquema).
-- Ejecutar (desde la carpeta PostgreSQL), tras reiniciar el contenedor:
--   docker compose exec -T db psql -U portal -d portal_escolar < db/ejemplos/alumnos_tercer_semestre_generacion.sql
-- =====================================================================

BEGIN;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Valeria', 'Torres', 'Ramírez', 3, '23300001', 'valeria.torres.23300001@alumnos.ejemplo.mx', '$2y$12$36RE8Kk50AXsCDTPei2RRetVs6aCbB7z7BrHlqFt9Rtf11esGQBtS', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'TORV090908MYNRMLZ3', '11430139341', 2025, 3 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Fernando', 'Flores', 'Ramos', 3, '23300002', 'fernando.flores.23300002@alumnos.ejemplo.mx', '$2y$12$nah0Tmcp/pfxMmrob4PYBenp9xS/sXHHimY6dbziNk7joM/KnxSba', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'FORF100607HCMLMRI7', '82954187460', 2025, 3 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Frida', 'Pérez', 'García', 3, '23300003', 'frida.perez.23300003@alumnos.ejemplo.mx', '$2y$12$2ndfII9loqjbc3YZmkOs.e9U7ojzlO3BTgVT5n9pL5BHa2rObXN5y', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'PEGF101206MCCRRR41', '32558872071', 2025, 3 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Mateo', 'Gutiérrez', 'Ramírez', 3, '23300004', 'mateo.gutierrez.23300004@alumnos.ejemplo.mx', '$2y$12$3zg9z8OfgjDRpm6HdvJ5HeUsrp75.WpjorCY123kqFdmDKfNUIEBq', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'GURM101226HCSTMT59', '50648098760', 2025, 3 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Jorge', 'Sánchez', 'Cruz', 3, '23300005', 'jorge.sanchez.23300005@alumnos.ejemplo.mx', '$2y$12$7IqNhB1TmYIsmf3pgfHfiuWvMLO1ptTo.zPhkGnECJ30AgRjm7tvm', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'SACJ090812HSLNRR87', '54923782623', 2025, 3 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Sebastián', 'Castillo', 'Castillo', 3, '23300006', 'sebastian.castillo.23300006@alumnos.ejemplo.mx', '$2y$12$j8eJldb1L72wfX6WtvcrdeziuBxT6WFBqJ0ein32aRveQUSGZX2ru', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'CACS090111HTSSSBT3', '95952489318', 2025, 3 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Regina', 'Gutiérrez', 'Salazar', 3, '23300007', 'regina.gutierrez.23300007@alumnos.ejemplo.mx', '$2y$12$GpvZagUFJMebyf/5FaKk6exjwRfglTyEu5bYCII3d0WmEr5N6pj9e', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'GUSR091202MGRTLGQ9', '43140855636', 2025, 3 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Lucía', 'Torres', 'Díaz', 3, '23300008', 'lucia.torres.23300008@alumnos.ejemplo.mx', '$2y$12$1dPSvZxKSMpwNp30upZ4C.OkzBwEeROEerv.9Dbfpu1dWZhruEsAu', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'TODL090714MJCRZCI4', '19978466631', 2025, 3 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Iván', 'Rodríguez', 'Ruiz', 3, '23300009', 'ivan.rodriguez.23300009@alumnos.ejemplo.mx', '$2y$12$lROenzRaJvzT8Nwz5g03/OZqMZcZb/LO0Mk0r7EzyC9C.6kfczjY.', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'RORI090421HCMDZVO8', '96396687820', 2025, 3 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Rodrigo', 'Navarro', 'Hernández', 3, '23300010', 'rodrigo.navarro.23300010@alumnos.ejemplo.mx', '$2y$12$Lim5tiXx4m12z46MezvFneI.jzOHw/sDvpEd1Mu0.9hIhWjd7TCMK', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'NAHR091208HMNVRDJ1', '96834725709', 2025, 3 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Camila', 'Cruz', 'Pérez', 3, '23300011', 'camila.cruz.23300011@alumnos.ejemplo.mx', '$2y$12$.Uy5tHeGRxWuBm.grrWLou0KChkyhGAModJa13kOCe5wiovEjlMea', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'CUPC100906MASRRMY6', '49053971789', 2025, 3 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Camila', 'Jiménez', 'Gutiérrez', 3, '23300012', 'camila.jimenez.23300012@alumnos.ejemplo.mx', '$2y$12$.Uy5tHeGRxWuBm.grrWLou0KChkyhGAModJa13kOCe5wiovEjlMea', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'JIGC100109MQRMTMZ8', '54957049295', 2025, 3 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Rodrigo', 'Ortiz', 'Rodríguez', 3, '23300013', 'rodrigo.ortiz.23300013@alumnos.ejemplo.mx', '$2y$12$Lim5tiXx4m12z46MezvFneI.jzOHw/sDvpEd1Mu0.9hIhWjd7TCMK', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'OIRR100502HHGRDD71', '71211987204', 2025, 3 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Ricardo', 'Vargas', 'Rojas', 3, '23300014', 'ricardo.vargas.23300014@alumnos.ejemplo.mx', '$2y$12$KPXcRs9C99p/Shd9pzsq9eCf1TGEti7.EjxYs.ktq0WbFsFrFTdX6', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'VARR091010HPLRJCG2', '46600773065', 2025, 3 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Héctor', 'Medina', 'Domínguez', 3, '23300015', 'hector.medina.23300015@alumnos.ejemplo.mx', '$2y$12$aPDrk8shLk1OHE0hz5hZK.MMj7eeV.BrlkyJ71DxW6jNXhGEhX9GC', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'MEDH101010HDFDMCE9', '01202078668', 2025, 3 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Gael', 'Castillo', 'Chávez', 3, '23300016', 'gael.castillo.23300016@alumnos.ejemplo.mx', '$2y$12$.VajoFfsPEX57OIJiDPZV.NQ05/G4gDCuY4VUPPzK4Y.GNyaK0jO6', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'CACG091008HCMSHLL5', '40468941331', 2025, 3 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Emiliano', 'Ruiz', 'Vargas', 3, '23300017', 'emiliano.ruiz.23300017@alumnos.ejemplo.mx', '$2y$12$PDfTr5xezMHMyx43Px48SeRMGa0nFXzo2axG9n9vq5gfxC10IyKQK', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'RUVE090419HQRZRM75', '46181470969', 2025, 3 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Axel', 'Navarro', 'Medina', 3, '23300018', 'axel.navarro.23300018@alumnos.ejemplo.mx', '$2y$12$nsySBCRu7buJ8/yNR/Kt1eSz/nJ4FNGJUnJooMXNgLcCx09tZTZiS', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'NAMA101113HJCVDXA0', '13723861799', 2025, 3 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Mateo', 'Rodríguez', 'Aguilar', 3, '23300019', 'mateo.rodriguez.23300019@alumnos.ejemplo.mx', '$2y$12$3zg9z8OfgjDRpm6HdvJ5HeUsrp75.WpjorCY123kqFdmDKfNUIEBq', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'ROAM100323HOCDGTD8', '78155009041', 2025, 3 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Andrés', 'Mendoza', 'Navarro', 3, '23300020', 'andres.mendoza.23300020@alumnos.ejemplo.mx', '$2y$12$Hsl3uaX9XTCBB3oL0yTrq.2kz4/Os9d9oKkK8gmF6xQmHAQQ9rqGy', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'MENA090718HASNVNR7', '44773649579', 2025, 3 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Iván', 'Ramírez', 'Domínguez', 3, '23300021', 'ivan.ramirez.23300021@alumnos.ejemplo.mx', '$2y$12$lROenzRaJvzT8Nwz5g03/OZqMZcZb/LO0Mk0r7EzyC9C.6kfczjY.', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'RADI091214HMCMMVN6', '92673720085', 2025, 3 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Ricardo', 'Martínez', 'Pérez', 3, '23300022', 'ricardo.martinez.23300022@alumnos.ejemplo.mx', '$2y$12$KPXcRs9C99p/Shd9pzsq9eCf1TGEti7.EjxYs.ktq0WbFsFrFTdX6', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'MAPR101112HTCRRCI8', '12161407170', 2025, 3 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Óscar', 'Díaz', 'Sánchez', 3, '23300023', 'oscar.diaz.23300023@alumnos.ejemplo.mx', '$2y$12$AxdNg3FgYXfg5L5Y8BG8oeib87MfYS6zYHXKDrObmww8/5dfQyrJ6', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'DISO090524HJCZNSY2', '74591471920', 2025, 3 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Emilio', 'Cervantes', 'Luna', 3, '23300024', 'emilio.cervantes.23300024@alumnos.ejemplo.mx', '$2y$12$NqpaXGpzeJSRqY.zRaIcJuAEOgBpv7dHx4nHlRI9FwlBg1ww6gGm2', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'CELE100223HHGRNMU6', '26729963959', 2025, 3 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Valentina', 'Ibarra', 'Soto', 3, '23300025', 'valentina.ibarra.23300025@alumnos.ejemplo.mx', '$2y$12$b6/SZ9.10KfsicBNKPks7eC/Ak9KP2tRLIbBJoOOOOwaQQSMCYcgq', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'IASV100719MNLBTL20', '15140798067', 2025, 3 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Leonardo', 'Paredes', 'Núñez', 3, '23300026', 'leonardo.paredes.23300026@alumnos.ejemplo.mx', '$2y$12$CJCVnOpEZajktptxMqEiouA0PiTVj2Xp8F/ajIgkRf.y9lc.Ydyza', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'PANL100212HCHRNNN9', '00105200222', 2025, 3 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Regina', 'Montes', 'Vega', 3, '23300027', 'regina.montes.23300027@alumnos.ejemplo.mx', '$2y$12$GpvZagUFJMebyf/5FaKk6exjwRfglTyEu5bYCII3d0WmEr5N6pj9e', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'MOVR090614MSLNGGR8', '78080985249', 2025, 3 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Aarón', 'Lara', 'Quintero', 3, '23300028', 'aaron.lara.23300028@alumnos.ejemplo.mx', '$2y$12$Mv.SyQKWeoQvB.qeU193Cu1Hj5CzIK./9/9x4YMy6G00Rvd4xUbvO', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'LAQA101103HTSRNRC6', '66566270642', 2025, 3 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Sebastián', 'Orozco', 'Beltrán', 3, '23300029', 'sebastian.orozco.23300029@alumnos.ejemplo.mx', '$2y$12$j8eJldb1L72wfX6WtvcrdeziuBxT6WFBqJ0ein32aRveQUSGZX2ru', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'OOBS100517HDFRLBJ4', '13980779079', 2025, 3 FROM u;

WITH u AS (
    INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
    VALUES ('Camila', 'Esquivel', 'Rangel', 3, '23300030', 'camila.esquivel.23300030@alumnos.ejemplo.mx', '$2y$12$.Uy5tHeGRxWuBm.grrWLou0KChkyhGAModJa13kOCe5wiovEjlMea', 1, FALSE)
    RETURNING id
)
INSERT INTO alumno (id_alumno, id_especialidad, curp, nss, anio_ingreso, semestre)
SELECT id, NULL, 'EURC091204MTSSNME9', '99162740902', 2025, 3 FROM u;

COMMIT;
