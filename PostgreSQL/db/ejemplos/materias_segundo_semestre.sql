-- =====================================================================
-- Materias de 2.º semestre (tronco común) y su asignación a docentes
-- Compatible con esquema_preparatoria.sql (materia + docente_materia).
--   * Cada materia se asigna a los docentes ACTIVOS (usuario.estado = 1)
--     cuya área disciplinar principal coincide con la de la materia.
-- Ejecutar (desde la carpeta PostgreSQL):
--   docker compose exec -T db psql -U portal -d portal_escolar < db/ejemplos/materias_segundo_semestre.sql
-- =====================================================================

BEGIN;

INSERT INTO materia (id_especialidad, id_area_disciplinar, nombre, clave, horas_semana, tipo, semestre) VALUES
    (NULL, 1, 'Geometría y Trigonometría',                          'GEO_TRI', 5, 1, 2),
    (NULL, 2, 'Ciencias Naturales, Experimentales y Tecnología II', 'CNETYT2', 5, 1, 2),
    (NULL, 5, 'Lengua y Comunicación II',                           'LENG2',   4, 1, 2),
    (NULL, 6, 'Inglés II',                                          'ING2',    3, 1, 2),
    (NULL, 3, 'Humanidades II',                                     'HUM2',    3, 1, 2),
    (NULL, 4, 'Ciencias Sociales II',                               'CSOC2',   3, 1, 2),
    (NULL, 7, 'Formación para el Trabajo II',                       'FTRAB2',  3, 1, 2);

INSERT INTO docente_materia (id_docente, id_materia)
SELECT d.id_docente, m.id
FROM materia m
JOIN docente d ON d.id_area_disciplinar = m.id_area_disciplinar
JOIN usuario u ON u.id = d.id_docente AND u.estado = 1
WHERE m.clave IN ('GEO_TRI','CNETYT2','LENG2','ING2','HUM2','CSOC2','FTRAB2')
ON CONFLICT (id_docente, id_materia) DO NOTHING;

COMMIT;
