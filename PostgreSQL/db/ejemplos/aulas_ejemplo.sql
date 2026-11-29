-- =====================================================================
-- Datos de EJEMPLO: 10 aulas para probar el armado de horarios (Plan 07)
-- Tabla: salon (descripcion <= 40, edificio <= 20, tipo 1 = aula normal, 2 = aula especial)
--
-- Se puede ejecutar más de una vez: si el aula ya existe (mismo edificio y
-- descripción, restricción uq_salon_edificio) se omite sin error.
-- No está en db/init a propósito: esa carpeta solo corre al crear la BD vacía.
--
-- Cómo ejecutarlo (desde la carpeta PostgreSQL/, con el contenedor en marcha;
-- el servicio, usuario y base salen de docker-compose.yml):
--   docker compose exec -T db psql -U portal -d portal_escolar < db/ejemplos/aulas_ejemplo.sql
-- =====================================================================

INSERT INTO salon (descripcion, edificio, tipo) VALUES
    -- Edificio A: aulas normales
    ('Aula 101',                 'Edificio A', 1),
    ('Aula 102',                 'Edificio A', 1),
    ('Aula 103',                 'Edificio A', 1),
    ('Aula 104',                 'Edificio A', 1),
    -- Edificio B: aulas normales y una sala de cómputo
    ('Aula 201',                 'Edificio B', 1),
    ('Aula 202',                 'Edificio B', 1),
    ('Sala de cómputo',          'Edificio B', 2),
    -- Edificio C: espacios especiales
    ('Laboratorio de ciencias',  'Edificio C', 2),
    ('Laboratorio de informática', 'Edificio C', 2),
    ('Taller de dibujo',         'Edificio C', 2)
ON CONFLICT (edificio, descripcion) DO NOTHING;

-- Comprobación: lista las aulas registradas
SELECT id, edificio, descripcion, tipo FROM salon ORDER BY edificio, descripcion;
