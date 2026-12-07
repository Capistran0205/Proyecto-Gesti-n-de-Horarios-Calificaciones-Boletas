-- =====================================================================
-- Materias de 3.er semestre (NO ejecutado en la BD)
-- Tablas: area_disciplinar (solo si falta una), opcion_ca_fl y materia.
-- Requiere db/ejemplos/areas_disciplinares.sql cargado antes (el área se
-- busca por nombre).
--
-- A) Tronco común (tipo 1), semestre 3, sin opción ni especialidad:
--   Clave    Materia                                              Área                                              Horas
--   ECO3     Ecosistemas: interacciones, energía y dinámica       Ciencias Naturales, Experimentales y Tecnología     4
--   PMAT3    Pensamiento Matemático III                           Pensamiento Matemático                              4
--   LENG3    Lengua y Comunicación III                            Lengua y Comunicación                               3
--   ING3     Inglés III                                           Inglés                                              3
--   HUM3     Humanidades III                                      Pensamiento Filosófico y Humanidades                5
--   TCIE2    Taller de Ciencias II                                Ciencias Naturales, Experimentales y Tecnología     3
--   EPS-3    Educación para la salud (tipo C.A.)                  Formación Socioemocional: social y ciudadanía       2
--   AD-3     Activación deportiva (tipo C.A.)                     Actividades físicas y deportivas                    1
--   Las dos "tipo C.A." son tronco común sin opción (decisión del PO,
--   catalogo_ca_fl.md sección 3); por eso no son tipo 3.
--
-- B) Formación laboral (tipo 4, 7 h por semana, el alumno cursa UNA opción):
--   10 materias FL-<código>-3, cada una ligada a su opción de opcion_ca_fl
--   (Administración 01, Comunicación 04, Contabilidad 05, Dibujo
--   arquitectónico y de construcción 07, Diseño gráfico 08, Interpretación y
--   traducción del idioma inglés 13, Laboratorista clínico 15, Mecánica
--   dental 18, Tecnologías de la información y la comunicación 24, Turismo 26).
--   Su área es "Formación para el Trabajo", que no está en
--   areas_disciplinares.sql: este archivo la crea si falta.
--
-- Se puede ejecutar más de una vez: las áreas, opciones y claves que ya
-- existen se omiten sin error y no se modifican.
-- No está en db/init a propósito: esa carpeta solo corre al crear la BD vacía.
--
-- Cómo ejecutarlo (desde la carpeta PostgreSQL/, con el contenedor en marcha):
--   docker compose exec -T db psql -U portal -d portal_escolar < db/ejemplos/areas_disciplinares.sql
--   docker compose exec -T db psql -U portal -d portal_escolar < db/ejemplos/materias_tercer_semestre.sql
-- =====================================================================

BEGIN;

-- Área de las materias de Formación laboral (si no existe)
INSERT INTO area_disciplinar (descripcion) VALUES ('Formación para el Trabajo')
ON CONFLICT (descripcion) DO NOTHING;

-- Opciones de Formación laboral que se ofertan en 3.º (si no existen)
INSERT INTO opcion_ca_fl (tipo, nombre) VALUES
    (4, 'Administración'),
    (4, 'Comunicación'),
    (4, 'Contabilidad'),
    (4, 'Dibujo arquitectónico y de construcción'),
    (4, 'Diseño gráfico'),
    (4, 'Interpretación y traducción del idioma inglés'),
    (4, 'Laboratorista clínico'),
    (4, 'Mecánica dental'),
    (4, 'Tecnologías de la información y la comunicación'),
    (4, 'Turismo')
ON CONFLICT (tipo, nombre) DO NOTHING;

-- A) Tronco común
INSERT INTO materia (id_especialidad, id_area_disciplinar, nombre, clave, horas_semana, tipo, semestre, estado)
SELECT NULL, a.id, m.nombre, m.clave, m.horas_semana, 1, 3, 1
FROM (VALUES
    ('Ciencias Naturales, Experimentales y Tecnología', 'Ecosistemas: interacciones, energía y dinámica', 'ECO3',  4),
    ('Pensamiento Matemático',                          'Pensamiento Matemático III',                    'PMAT3', 4),
    ('Lengua y Comunicación',                           'Lengua y Comunicación III',                     'LENG3', 3),
    ('Inglés',                                          'Inglés III',                                    'ING3',  3),
    ('Pensamiento Filosófico y Humanidades',            'Humanidades III',                               'HUM3',  5),
    ('Ciencias Naturales, Experimentales y Tecnología', 'Taller de Ciencias II',                         'TCIE2', 3),
    ('Formación Socioemocional: social y ciudadanía',   'Educación para la salud',                       'EPS-3', 2),
    ('Actividades físicas y deportivas',                'Activación deportiva',                          'AD-3',  1)
) AS m(area, nombre, clave, horas_semana)
JOIN area_disciplinar a ON a.descripcion = m.area
ON CONFLICT (clave) DO NOTHING;

-- B) Formación laboral: una materia de 7 h por opción
INSERT INTO materia (id_especialidad, id_area_disciplinar, nombre, clave, horas_semana, tipo, semestre, estado, id_opcion)
SELECT NULL, (SELECT id FROM area_disciplinar WHERE descripcion = 'Formación para el Trabajo'),
       o.nombre, f.clave, 7, 4, 3, 1, o.id
FROM (VALUES
    ('Administración',                                    'FL-01-3'),
    ('Comunicación',                                      'FL-04-3'),
    ('Contabilidad',                                      'FL-05-3'),
    ('Dibujo arquitectónico y de construcción',           'FL-07-3'),
    ('Diseño gráfico',                                    'FL-08-3'),
    ('Interpretación y traducción del idioma inglés',     'FL-13-3'),
    ('Laboratorista clínico',                             'FL-15-3'),
    ('Mecánica dental',                                   'FL-18-3'),
    ('Tecnologías de la información y la comunicación',   'FL-24-3'),
    ('Turismo',                                           'FL-26-3')
) AS f(opcion, clave)
JOIN opcion_ca_fl o ON o.tipo = 4 AND o.nombre = f.opcion
ON CONFLICT DO NOTHING;

COMMIT;

-- Comprobación: materias de 3.er semestre con su área y opción
SELECT m.clave, m.nombre, a.descripcion AS area, m.horas_semana AS horas, m.tipo, o.nombre AS opcion
FROM materia m
JOIN area_disciplinar a ON a.id = m.id_area_disciplinar
LEFT JOIN opcion_ca_fl o ON o.id = m.id_opcion
WHERE m.semestre = 3 AND m.clave IN (
    'ECO3','PMAT3','LENG3','ING3','HUM3','TCIE2','EPS-3','AD-3',
    'FL-01-3','FL-04-3','FL-05-3','FL-07-3','FL-08-3','FL-13-3','FL-15-3','FL-18-3','FL-24-3','FL-26-3')
ORDER BY m.tipo, m.clave;
