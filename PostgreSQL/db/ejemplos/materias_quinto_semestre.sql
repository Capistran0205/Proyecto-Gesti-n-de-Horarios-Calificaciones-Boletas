-- =====================================================================
-- Materias de 5.º semestre (NO ejecutado en la BD)
-- Tabla: materia. Requiere cargar antes:
--   db/ejemplos/areas_disciplinares.sql  (el área se busca por nombre)
--   db/ejemplos/especialidades.sql       (la especialidad se busca por nombre)
--
-- A) Tronco común (tipo 1), semestre 5, sin especialidad:
--   Clave     Materia                                                        Área                                              Horas
--   ENER5     La energía en los procesos de la vida diaria                   Ciencias Naturales, Experimentales y Tecnología     4
--   CHIS5     Conciencia Histórica II: México durante el expansionismo...    Conciencia Histórica                                3
--   COMPL5    Comprensión Lectora                                            Lengua y Comunicación                               1
--   RLM5      Razonamiento Lógico Matemático                                 Pensamiento Matemático                              2
--   EIESYG-5  Educación integral en sexualidad y género (tipo C.A.)          Formación Socioemocional: social y ciudadanía       2
--   AD-5      Activación deportiva (tipo C.A.)                               Actividades físicas y deportivas                    1
--   Las dos "tipo C.A." son tronco común sin opción (decisión del PO,
--   catalogo_ca_fl.md sección 3); por eso no son tipo 3.
--
-- B) Optativas propedéuticas (tipo 2 = especialidad), semestre 5, 3 h cada
--    una, 4 por especialidad (16 en total). Cada alumno cursa las de su
--    especialidad (la columna id_especialidad las separa).
--
-- C) Formación laboral (tipo 4, 7 h por semana, el alumno cursa UNA opción):
--    las mismas 10 opciones que en 3.er semestre, con clave FL-<código>-5
--    (Administración 01, Comunicación 04, Contabilidad 05, Dibujo
--    arquitectónico y de construcción 07, Diseño gráfico 08, Interpretación y
--    traducción del idioma inglés 13, Laboratorista clínico 15, Mecánica
--    dental 18, Tecnologías de la información y la comunicación 24, Turismo 26).
--    Cada una queda ligada a su opción de opcion_ca_fl. Su área es "Formación
--    para el Trabajo", que no está en areas_disciplinares.sql: este archivo la
--    crea si falta, igual que materias_tercer_semestre.sql (ambos se pueden
--    cargar en cualquier orden).
--
-- Se puede ejecutar más de una vez: si la clave ya existe, esa materia se
-- omite sin error y no se modifica.
-- No está en db/init a propósito: esa carpeta solo corre al crear la BD vacía.
--
-- Cómo ejecutarlo (desde la carpeta PostgreSQL/, con el contenedor en marcha):
--   docker compose exec -T db psql -U portal -d portal_escolar < db/ejemplos/areas_disciplinares.sql
--   docker compose exec -T db psql -U portal -d portal_escolar < db/ejemplos/especialidades.sql
--   docker compose exec -T db psql -U portal -d portal_escolar < db/ejemplos/materias_quinto_semestre.sql
-- =====================================================================

BEGIN;

-- A) Tronco común
INSERT INTO materia (id_especialidad, id_area_disciplinar, nombre, clave, horas_semana, tipo, semestre, estado)
SELECT NULL, a.id, m.nombre, m.clave, m.horas_semana, 1, 5, 1
FROM (VALUES
    ('Ciencias Naturales, Experimentales y Tecnología', 'La energía en los procesos de la vida diaria',                     'ENER5',    4),
    ('Conciencia Histórica',                            'Conciencia Histórica II: México durante el expansionismo capitalista', 'CHIS5',    3),
    ('Lengua y Comunicación',                           'Comprensión Lectora',                                              'COMPL5',   1),
    ('Pensamiento Matemático',                          'Razonamiento Lógico Matemático',                                   'RLM5',     2),
    ('Formación Socioemocional: social y ciudadanía',   'Educación integral en sexualidad y género',                        'EIESYG-5', 2),
    ('Actividades físicas y deportivas',                'Activación deportiva',                                             'AD-5',     1)
) AS m(area, nombre, clave, horas_semana)
JOIN area_disciplinar a ON a.descripcion = m.area
ON CONFLICT (clave) DO NOTHING;

-- B) Optativas propedéuticas por especialidad (tipo 2, 3 h)
INSERT INTO materia (id_especialidad, id_area_disciplinar, nombre, clave, horas_semana, tipo, semestre, estado)
SELECT e.id, a.id, m.nombre, m.clave, 3, 2, 5, 1
FROM (VALUES
    -- Físico-Matemáticas
    ('Físico-Matemáticas', 'Pensamiento Matemático',                          'Cálculo Diferencial',                'FM_CALDIF'),
    ('Físico-Matemáticas', 'Ciencias Naturales, Experimentales y Tecnología', 'Temas Selectos de Física I',         'FM_TSF1'),
    ('Físico-Matemáticas', 'Pensamiento Matemático',                          'Lógica',                             'FM_LOG'),
    ('Físico-Matemáticas', 'Ciencias Naturales, Experimentales y Tecnología', 'Temas Selectos de Química I',        'FM_TSQ1'),
    -- Biológicas
    ('Biológicas', 'Ciencias Naturales, Experimentales y Tecnología', 'Ciencias de la Salud I',          'BIO_CS1'),
    ('Biológicas', 'Ciencias Naturales, Experimentales y Tecnología', 'Temas Selectos de Biología I',    'BIO_TSB1'),
    ('Biológicas', 'Lengua y Comunicación',                           'Etimologías Grecolatinas I',      'BIO_ETI1'),
    ('Biológicas', 'Ciencias Sociales',                               'Psicología I',                    'BIO_PSI1'),
    -- Económico Administrativo
    ('Económico Administrativo', 'Ciencias Sociales',       'Administración I',                  'EA_ADM1'),
    ('Económico Administrativo', 'Ciencias Sociales',       'Contabilidad I',                    'EA_CON1'),
    ('Económico Administrativo', 'Lengua y Comunicación',   'Ciencias de la Comunicación I',     'EA_COM1'),
    ('Económico Administrativo', 'Ciencias Sociales',       'Economía I',                        'EA_ECO1'),
    -- Humanidades (especialidad "Humanidades y Ciencias Sociales")
    ('Humanidades y Ciencias Sociales', 'Ciencias Sociales',                      'Sociología I',                    'HU_SOC1'),
    ('Humanidades y Ciencias Sociales', 'Pensamiento Filosófico y Humanidades',   'Historia del Arte I',             'HU_HAR1'),
    ('Humanidades y Ciencias Sociales', 'Pensamiento Filosófico y Humanidades',   'Temas Selectos de Filosofía I',   'HU_TSF1'),
    ('Humanidades y Ciencias Sociales', 'Ciencias Sociales',                      'Derecho I',                       'HU_DER1')
) AS m(especialidad, area, nombre, clave)
JOIN especialidad e     ON e.descripcion = m.especialidad
JOIN area_disciplinar a ON a.descripcion = m.area
ON CONFLICT (clave) DO NOTHING;

-- C) Formación laboral: área, opciones (si faltan) y una materia de 7 h por opción
INSERT INTO area_disciplinar (descripcion) VALUES ('Formación para el Trabajo')
ON CONFLICT (descripcion) DO NOTHING;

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

INSERT INTO materia (id_especialidad, id_area_disciplinar, nombre, clave, horas_semana, tipo, semestre, estado, id_opcion)
SELECT NULL, (SELECT id FROM area_disciplinar WHERE descripcion = 'Formación para el Trabajo'),
       o.nombre, f.clave, 7, 4, 5, 1, o.id
FROM (VALUES
    ('Administración',                                    'FL-01-5'),
    ('Comunicación',                                      'FL-04-5'),
    ('Contabilidad',                                      'FL-05-5'),
    ('Dibujo arquitectónico y de construcción',           'FL-07-5'),
    ('Diseño gráfico',                                    'FL-08-5'),
    ('Interpretación y traducción del idioma inglés',     'FL-13-5'),
    ('Laboratorista clínico',                             'FL-15-5'),
    ('Mecánica dental',                                   'FL-18-5'),
    ('Tecnologías de la información y la comunicación',   'FL-24-5'),
    ('Turismo',                                           'FL-26-5')
) AS f(opcion, clave)
JOIN opcion_ca_fl o ON o.tipo = 4 AND o.nombre = f.opcion
ON CONFLICT DO NOTHING;

COMMIT;

-- Comprobación: materias de 5.º semestre cargadas por este archivo
SELECT m.clave, m.nombre, a.descripcion AS area, e.descripcion AS especialidad,
       m.horas_semana AS horas, m.tipo
FROM materia m
JOIN area_disciplinar a ON a.id = m.id_area_disciplinar
LEFT JOIN especialidad e ON e.id = m.id_especialidad
WHERE m.semestre = 5 AND m.clave IN (
    'ENER5','CHIS5','COMPL5','RLM5','EIESYG-5','AD-5',
    'FM_CALDIF','FM_TSF1','FM_LOG','FM_TSQ1','BIO_CS1','BIO_TSB1','BIO_ETI1','BIO_PSI1',
    'EA_ADM1','EA_CON1','EA_COM1','EA_ECO1','HU_SOC1','HU_HAR1','HU_TSF1','HU_DER1',
    'FL-01-5','FL-04-5','FL-05-5','FL-07-5','FL-08-5','FL-13-5','FL-15-5','FL-18-5','FL-24-5','FL-26-5')
ORDER BY m.tipo, e.descripcion, m.clave;
