-- =====================================================================
-- Datos de EJEMPLO: 10 docentes con su disponibilidad, estudios y las
-- materias que pueden impartir (docente_materia), para probar el armado
-- de horarios (Plan 07). Los nombres, CURP y RFC son ficticios.
--
-- Inicio de sesión de cada docente: número de empleado 910001 ... 910010,
-- contraseña temporal "Ejemplo2026" (se guarda hasheada; el sistema pide
-- cambiarla en el primer ingreso).
--
-- Las materias se asocian por ÁREA DISCIPLINAR: cada docente puede impartir
-- todas las materias ACTIVAS de su área. Para el estado actual:
--   Pensamiento Matemático (3 docentes) → CAL1, PROB_EST, CAL_VEC
--   Ciencias Naturales     (2 docentes) → CNETYT1, QUI_2
--   Ciencias Sociales      (2 docentes) → L.DI
--   Formación p/ el Trabajo(3 docentes) → FBD_1, PROG1
-- Si después registras más materias, vuelve a ejecutar este archivo y
-- también se asocian (lo ya existente se omite sin error).
--
-- Cómo ejecutarlo (desde la carpeta PostgreSQL/, con el contenedor en marcha;
-- el servicio, usuario y base salen de docker-compose.yml):
--   docker compose exec -T db psql -U portal -d portal_escolar < db/ejemplos/docentes_ejemplo.sql
-- No está en db/init a propósito: esa carpeta solo corre al crear la BD vacía.
-- =====================================================================

BEGIN;

-- Datos de partida. area = id de area_disciplinar (por nombre, no por número).
-- Disponibilidad: { "día": [bloques] }, día 1 = lunes ... 5 = viernes, bloques 1-7.
CREATE TEMP TABLE tmp_docentes_ejemplo ON COMMIT DROP AS
SELECT d.usuario, d.nombre, d.apellido_pat, d.apellido_mat, d.correo,
       a.id AS id_area, d.curp, d.rfc, d.horas_plaza,
       d.disponibilidad::jsonb AS disponibilidad,
       d.estudio, d.grado_estudio
FROM (VALUES
    -- Pensamiento Matemático
    ('910001', 'Ricardo',   'Salazar',   'Ibarra', 'docente.ejemplo01@escuela.mx', 'Pensamiento Matemático', 'EJDA800101HVZXXX01', 'EJDA800101AB1', 40,
        '{"1":[1,2,3,4,5,6,7],"2":[1,2,3,4,5,6,7],"3":[1,2,3,4,5,6,7],"4":[1,2,3,4,5,6,7],"5":[1,2,3,4,5,6,7]}',
        'Licenciatura en Matemáticas', 2),
    ('910002', 'Patricia',  'Mendoza',   'Ruiz',   'docente.ejemplo02@escuela.mx', 'Pensamiento Matemático', 'EJDB820215MVZXXX02', 'EJDB820215AB2', 20,
        '{"1":[1,2,3,4,5],"2":[1,2,3,4,5],"3":[1,2,3,4,5],"4":[1,2,3,4,5],"5":[1,2,3,4,5]}',
        'Maestría en Educación Matemática', 4),
    ('910003', 'Héctor',    'Valdés',    'Ortega', 'docente.ejemplo03@escuela.mx', 'Pensamiento Matemático', 'EJDC790730HVZXXX03', 'EJDC790730AB3', 10,
        '{"1":[1,2,3,4,5,6,7],"2":[],"3":[1,2,3,4,5,6,7],"4":[],"5":[1,2,3,4,5,6,7]}',
        'Licenciatura en Física', 2),
    -- Ciencias Naturales
    ('910004', 'Laura',     'Beltrán',   'Soto',   'docente.ejemplo04@escuela.mx', 'Ciencias Naturales', 'EJDD850412MVZXXX04', 'EJDD850412AB4', 40,
        '{"1":[1,2,3,4,5,6,7],"2":[1,2,3,4,5,6,7],"3":[1,2,3,4,5,6,7],"4":[1,2,3,4,5,6,7],"5":[1,2,3,4,5,6,7]}',
        'Licenciatura en Química', 2),
    ('910005', 'Mauricio',  'Cárdenas',  'Peña',   'docente.ejemplo05@escuela.mx', 'Ciencias Naturales', 'EJDE880920HVZXXX05', 'EJDE880920AB5', 15,
        '{"1":[],"2":[1,2,3,4,5,6,7],"3":[],"4":[1,2,3,4,5,6,7],"5":[]}',
        'Licenciatura en Biología', 2),
    -- Ciencias Sociales
    ('910006', 'Gabriela',  'Fuentes',   'Lara',   'docente.ejemplo06@escuela.mx', 'Ciencias Sociales', 'EJDF810608MVZXXX06', 'EJDF810608AB6', 20,
        '{"1":[1,2,3,4,5,6,7],"2":[1,2,3,4,5,6,7],"3":[1,2,3,4,5,6,7],"4":[1,2,3,4,5,6,7],"5":[1,2,3,4,5,6,7]}',
        'Licenciatura en Sociología', 2),
    ('910007', 'Armando',   'Quiroz',    'Vega',   'docente.ejemplo07@escuela.mx', 'Ciencias Sociales', 'EJDG770123HVZXXX07', 'EJDG770123AB7', 10,
        '{"1":[4,5,6,7],"2":[4,5,6,7],"3":[4,5,6,7],"4":[],"5":[]}',
        'Maestría en Ciencias Sociales', 4),
    -- Formación para el Trabajo
    ('910008', 'Daniela',   'Ochoa',     'Mejía',  'docente.ejemplo08@escuela.mx', 'Formación para el Trabajo', 'EJDH860317MVZXXX08', 'EJDH860317AB8', 40,
        '{"1":[1,2,3,4,5,6,7],"2":[1,2,3,4,5,6,7],"3":[1,2,3,4,5,6,7],"4":[1,2,3,4,5,6,7],"5":[1,2,3,4,5,6,7]}',
        'Ingeniería en Sistemas Computacionales', 2),
    ('910009', 'Sergio',    'Navarro',   'Cruz',   'docente.ejemplo09@escuela.mx', 'Formación para el Trabajo', 'EJDI830825HVZXXX09', 'EJDI830825AB9', 20,
        '{"1":[1,2,3,4,5,6,7],"2":[1,2,3,4,5,6,7],"3":[],"4":[1,2,3,4,5,6,7],"5":[]}',
        'Ingeniería en Informática', 2),
    ('910010', 'Mariana',   'Domínguez', 'Ríos',   'docente.ejemplo10@escuela.mx', 'Formación para el Trabajo', 'EJDJ910504MVZXXX10', 'EJDJ910504AB0', 12,
        '{"1":[],"2":[],"3":[1,2,3,4],"4":[],"5":[1,2,3,4,5,6,7]}',
        'Maestría en Tecnologías de la Información', 4)
) AS d(usuario, nombre, apellido_pat, apellido_mat, correo, area, curp, rfc, horas_plaza, disponibilidad, estudio, grado_estudio)
JOIN area_disciplinar a ON a.descripcion = d.area;

-- 1) Cuentas de acceso (rol 2 = docente). Si el número de empleado ya existe, se omite.
INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
SELECT nombre, apellido_pat, apellido_mat, 2, usuario, correo,
       '$2y$12$grw45DnSz62VXfFyEizmq.6JYEqE5yWZGMjqYFChV8RTRIVyITuQ6', -- "Ejemplo2026"
       1, TRUE
FROM tmp_docentes_ejemplo
ON CONFLICT (usuario) DO NOTHING;

-- 2) Perfil de docente (solo de las cuentas de este archivo)
INSERT INTO docente (id_docente, id_area_disciplinar, curp, rfc, disponibilidad, horas_plaza)
SELECT u.id, t.id_area, t.curp, t.rfc, t.disponibilidad, t.horas_plaza
FROM tmp_docentes_ejemplo t
JOIN usuario u ON u.usuario = t.usuario AND u.rol = 2
ON CONFLICT (id_docente) DO NOTHING;

-- 3) Un estudio por docente (no se repite si ya tiene alguno)
INSERT INTO docente_estudio (id_docente, descripcion, grado_estudio)
SELECT u.id, t.estudio, t.grado_estudio
FROM tmp_docentes_ejemplo t
JOIN usuario u ON u.usuario = t.usuario AND u.rol = 2
WHERE NOT EXISTS (SELECT 1 FROM docente_estudio e WHERE e.id_docente = u.id);

-- 4) Materias que puede impartir: las ACTIVAS de su área disciplinar
INSERT INTO docente_materia (id_docente, id_materia)
SELECT d.id_docente, m.id
FROM docente d
JOIN usuario u ON u.id = d.id_docente
JOIN tmp_docentes_ejemplo t ON t.usuario = u.usuario
JOIN materia m ON m.id_area_disciplinar = d.id_area_disciplinar AND m.estado = 1
ON CONFLICT (id_docente, id_materia) DO NOTHING;

COMMIT;

-- Comprobación: docentes de ejemplo, su plaza y las materias que pueden impartir
SELECT u.usuario AS n_empleado,
       u.nombre || ' ' || u.apellido_pat AS docente,
       a.descripcion AS area,
       d.horas_plaza AS plaza,
       coalesce(string_agg(m.clave, ', ' ORDER BY m.clave), '(sin materias)') AS materias
FROM docente d
JOIN usuario u ON u.id = d.id_docente
JOIN area_disciplinar a ON a.id = d.id_area_disciplinar
LEFT JOIN docente_materia dm ON dm.id_docente = d.id_docente
LEFT JOIN materia m ON m.id = dm.id_materia
WHERE u.usuario BETWEEN '910001' AND '910010'
GROUP BY u.usuario, u.nombre, u.apellido_pat, a.descripcion, d.horas_plaza
ORDER BY u.usuario;
