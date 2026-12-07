-- =====================================================================
-- Catálogo de especialidades (NO ejecutado en la BD)
-- Compatible con esquema_preparatoria.sql (tabla especialidad).
--   * descripcion es UNIQUE: ON CONFLICT permite ejecutarlo más de una vez
--     sin duplicar ni fallar.
--   * Si la BD acaba de reiniciarse, las nuevas quedan con los primeros ids
--     (1 a 4) porque la tabla está vacía; si ya existen otras
--     especialidades, se agregan al final y no se modifica ni se borra nada.
-- Ejecutar (desde la carpeta PostgreSQL):
--   docker compose exec -T db psql -U portal -d portal_escolar < db/ejemplos/especialidades.sql
-- =====================================================================

BEGIN;

INSERT INTO especialidad (descripcion) VALUES
    ('Físico-Matemáticas'),
    ('Biológicas'),
    ('Económico Administrativo'),
    ('Humanidades y Ciencias Sociales')
ON CONFLICT (descripcion) DO NOTHING;

COMMIT;
