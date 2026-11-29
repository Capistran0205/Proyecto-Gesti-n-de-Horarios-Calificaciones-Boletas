-- =====================================================================
-- Vistas de consulta de horarios (perspectiva del docente y del alumno)
-- Para bases ya existentes: los scripts de db/init solo corren con el volumen vacío.
-- Re-ejecutable (CREATE OR REPLACE). Desde la carpeta PostgreSQL/:
--   docker compose exec -T db psql -U <usuario> -d <base> < db/actualizaciones/vistas_horario.sql
-- Mantener igual a la sección 11 de db/init/esquema_preparatoria.sql.
-- =====================================================================

BEGIN;

-- Perspectiva del docente: una fila por clase, con grupo y aula
CREATE OR REPLACE VIEW vw_horario_docente AS
SELECT d.id                         AS id_clase,
       g.id_periodo,
       d.id_docente,
       d.dia_semana,
       d.bloque,
       d.id_materia,
       m.clave                      AS materia_clave,
       m.nombre                     AS materia_nombre,
       g.id                         AS id_grupo,
       g.semestre || '°' || g.letra AS grupo_nombre,
       d.id_salon,
       s.edificio                   AS salon_edificio,
       s.descripcion                AS salon_descripcion
FROM detalle_horario_grupo d
JOIN horario_grupo h ON h.id = d.id_horario_grupo
JOIN grupo g         ON g.id = h.id_grupo
JOIN materia m       ON m.id = d.id_materia
JOIN salon s         ON s.id = d.id_salon;

-- Perspectiva del alumno: una fila por clase del grupo, con docente y aula
CREATE OR REPLACE VIEW vw_horario_alumno AS
SELECT d.id                         AS id_clase,
       g.id_periodo,
       g.id                         AS id_grupo,
       g.semestre || '°' || g.letra AS grupo_nombre,
       d.dia_semana,
       d.bloque,
       d.id_materia,
       m.clave                      AS materia_clave,
       m.nombre                     AS materia_nombre,
       d.id_docente,
       CONCAT_WS(' ', u.nombre, u.apellido_pat, u.apellido_mat) AS docente_nombre,
       d.id_salon,
       s.edificio                   AS salon_edificio,
       s.descripcion                AS salon_descripcion
FROM detalle_horario_grupo d
JOIN horario_grupo h ON h.id = d.id_horario_grupo
JOIN grupo g         ON g.id = h.id_grupo
JOIN materia m       ON m.id = d.id_materia
JOIN salon s         ON s.id = d.id_salon
JOIN usuario u       ON u.id = d.id_docente;

COMMIT;
