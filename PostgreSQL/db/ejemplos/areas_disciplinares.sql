-- =====================================================================
-- Catálogo de áreas disciplinares (NO ejecutado en la BD)
-- Compatible con esquema_preparatoria.sql (tabla area_disciplinar).
--   * descripcion es UNIQUE: ON CONFLICT permite ejecutarlo más de una vez
--     sin duplicar ni fallar, y no modifica áreas que ya existan.
--   * Se agregan al final; los ids los asigna la BD en el orden de abajo.
-- Ejecutar (desde la carpeta PostgreSQL):
--   docker compose exec -T db psql -U portal -d portal_escolar < db/ejemplos/areas_disciplinares.sql
-- =====================================================================

BEGIN;

INSERT INTO area_disciplinar (descripcion) VALUES
    ('Lengua y Comunicación'),
    ('Pensamiento Matemático'),
    ('Ciencias Naturales, Experimentales y Tecnología'),
    ('Ciencias Sociales'),
    ('Conciencia Histórica'),
    ('Pensamiento Filosófico y Humanidades'),
    ('Cultura Digital'),
    ('Inglés'),
    ('Formación Socioemocional: social y ciudadanía'),
    ('Actividades artísticas y culturales'),
    ('Actividades físicas y deportivas')
ON CONFLICT (descripcion) DO NOTHING;

COMMIT;
