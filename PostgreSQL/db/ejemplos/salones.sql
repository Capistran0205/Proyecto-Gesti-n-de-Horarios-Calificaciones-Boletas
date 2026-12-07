-- =====================================================================
-- Catálogo de salones (NO ejecutado en la BD)
-- Tabla: salon (descripcion <= 40, edificio <= 20,
--               tipo 1 = aula normal, 2 = aula especial)
--
--   * Aulas comunes (tipo 1): Edificio 1 al 6, aulas 101 a 106 (36 aulas).
--   * Aulas especiales (tipo 2):
--       Edificio Taller: Taller de Danza, Taller de Literatura,
--                        Taller de Música, Taller de Fútbol y Salón 1.
--       Campo o Cancha:  Campo Fútbol, Campo Tochito y Cancha Voleibol.
--
-- Se puede ejecutar más de una vez: si el salón ya existe (mismo edificio y
-- descripción, restricción uq_salon_edificio) se omite sin error.
-- No está en db/init a propósito: esa carpeta solo corre al crear la BD vacía.
--
-- Cómo ejecutarlo (desde la carpeta PostgreSQL/, con el contenedor en marcha;
-- el servicio, usuario y base salen de docker-compose.yml):
--   docker compose exec -T db psql -U portal -d portal_escolar < db/ejemplos/salones.sql
-- =====================================================================

BEGIN;

INSERT INTO salon (descripcion, edificio, tipo) VALUES
    -- Edificio 1: aulas comunes
    ('Aula 101', 'Edificio 1', 1),
    ('Aula 102', 'Edificio 1', 1),
    ('Aula 103', 'Edificio 1', 1),
    ('Aula 104', 'Edificio 1', 1),
    ('Aula 105', 'Edificio 1', 1),
    ('Aula 106', 'Edificio 1', 1),
    -- Edificio 2: aulas comunes
    ('Aula 201', 'Edificio 2', 1),
    ('Aula 202', 'Edificio 2', 1),
    ('Aula 203', 'Edificio 2', 1),
    ('Aula 204', 'Edificio 2', 1),
    ('Aula 205', 'Edificio 2', 1),
    ('Aula 206', 'Edificio 2', 1),
    -- Edificio 3: aulas comunes
    ('Aula 301', 'Edificio 3', 1),
    ('Aula 302', 'Edificio 3', 1),
    ('Aula 303', 'Edificio 3', 1),
    ('Aula 304', 'Edificio 3', 1),
    ('Aula 305', 'Edificio 3', 1),
    ('Aula 306', 'Edificio 3', 1),
    -- Edificio 4: aulas comunes
    ('Aula 401', 'Edificio 4', 1),
    ('Aula 402', 'Edificio 4', 1),
    ('Aula 403', 'Edificio 4', 1),
    ('Aula 404', 'Edificio 4', 1),
    ('Aula 405', 'Edificio 4', 1),
    ('Aula 406', 'Edificio 4', 1),
    -- Edificio 5: aulas comunes
    ('Aula 501', 'Edificio 5', 1),
    ('Aula 502', 'Edificio 5', 1),
    ('Aula 503', 'Edificio 5', 1),
    ('Aula 504', 'Edificio 5', 1),
    ('Aula 505', 'Edificio 5', 1),
    ('Aula 506', 'Edificio 5', 1),
    -- Edificio 6: aulas comunes
    ('Aula 601', 'Edificio 6', 1),
    ('Aula 602', 'Edificio 6', 1),
    ('Aula 603', 'Edificio 6', 1),
    ('Aula 604', 'Edificio 6', 1),
    ('Aula 605', 'Edificio 6', 1),
    ('Aula 606', 'Edificio 6', 1),
    -- Edificio Taller: aulas especiales
    ('Taller de Danza', 'Edificio Taller', 2),
    ('Taller de Literatura', 'Edificio Taller', 2),
    ('Taller de Música', 'Edificio Taller', 2),
    ('Taller de Fútbol', 'Edificio Taller', 2),
    ('Salón 1', 'Edificio Taller', 2),
    -- Campo o Cancha: aulas especiales
    ('Campo Fútbol', 'Campo o Cancha', 2),
    ('Campo Tochito', 'Campo o Cancha', 2),
    ('Cancha Voleibol', 'Campo o Cancha', 2)
ON CONFLICT (edificio, descripcion) DO NOTHING;

COMMIT;

-- Comprobación: salones registrados por edificio y tipo
SELECT edificio, tipo, count(*) AS salones
FROM salon
GROUP BY edificio, tipo
ORDER BY edificio, tipo;
