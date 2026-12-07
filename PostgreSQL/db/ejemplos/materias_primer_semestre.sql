-- =====================================================================
-- Materias de 1.er semestre (NO ejecutado en la BD)
-- Tabla: materia. Todas son tronco común (tipo 1), semestre 1, activas y
-- sin especialidad. El área disciplinar se busca por nombre, así que hay que
-- cargar antes db/ejemplos/areas_disciplinares.sql.
--
--   Clave     Materia                                          Área                                     Horas
--   CNETYT1   Ciencias Naturales, Experimentales y Tec. I      Ciencias Naturales, Exp. y Tecnología       4
--   CSOC1     Ciencias Sociales I                              Ciencias Sociales                           2
--   CDIG1     Cultura Digital I                                Cultura Digital                             3
--   PMAT1     Pensamiento Matemático I                         Pensamiento Matemático                      4
--   LENG1     Lengua y Comunicación I                          Lengua y Comunicación                       3
--   PFH1      Pensamiento Filosófico y Humanidades I           Pensamiento Filosófico y Humanidades        4
--   ING1      Inglés I                                         Inglés                                      3
--   LAB_INV   Laboratorio de Investigación                     Ciencias Sociales                           3
--
-- clave es UNIQUE: se puede ejecutar más de una vez; si la clave ya existe,
-- esa materia se omite sin error y no se modifica.
-- No está en db/init a propósito: esa carpeta solo corre al crear la BD vacía.
--
-- Cómo ejecutarlo (desde la carpeta PostgreSQL/, con el contenedor en marcha):
--   docker compose exec -T db psql -U portal -d portal_escolar < db/ejemplos/areas_disciplinares.sql
--   docker compose exec -T db psql -U portal -d portal_escolar < db/ejemplos/materias_primer_semestre.sql
-- =====================================================================

BEGIN;

INSERT INTO materia (id_especialidad, id_area_disciplinar, nombre, clave, horas_semana, tipo, semestre, estado)
SELECT NULL, a.id, m.nombre, m.clave, m.horas_semana, 1, 1, 1
FROM (VALUES
    ('Ciencias Naturales, Experimentales y Tecnología', 'Ciencias Naturales, Experimentales y Tecnología I: Naturaleza de la materia', 'CNETYT1', 4),
    ('Ciencias Sociales',                                'Ciencias Sociales I: Estado, ciudadanía y relaciones de poder',               'CSOC1',   2),
    ('Cultura Digital',                                  'Cultura Digital I: Ciudadanía digital',                                       'CDIG1',   3),
    ('Pensamiento Matemático',                           'Pensamiento Matemático I: Pensamiento aritmético',                            'PMAT1',   4),
    ('Lengua y Comunicación',                            'Lengua y Comunicación I: Leer y escribir para pensarnos juntos',              'LENG1',   3),
    ('Pensamiento Filosófico y Humanidades',             'Pensamiento Filosófico y Humanidades I',                                      'PFH1',    4),
    ('Inglés',                                           'Inglés I: To be, or not to be',                                               'ING1',    3),
    ('Ciencias Sociales',                                'Laboratorio de Investigación',                                                'LAB_INV', 3)
) AS m(area, nombre, clave, horas_semana)
JOIN area_disciplinar a ON a.descripcion = m.area
ON CONFLICT (clave) DO NOTHING;

COMMIT;

-- Comprobación: materias de 1.er semestre con su área
SELECT m.clave, m.nombre, a.descripcion AS area, m.horas_semana AS horas, m.tipo
FROM materia m
JOIN area_disciplinar a ON a.id = m.id_area_disciplinar
WHERE m.semestre = 1 AND m.tipo = 1
ORDER BY m.clave;
