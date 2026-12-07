-- =====================================================================
-- SuperUsuario del sistema (NO ejecutado en la BD)
-- Tablas: usuario (rol 0) + super_usuario, en una sola transacción.
-- Es el único registro actual: mismo usuario, correo y nombre. El
-- SuperUsuario es único: el índice uq_usuario_un_superusuario impide un segundo.
--
-- Acceso: usuario "superprueba". Contraseña: primer nombre + 123 (Super123),
-- guardada con bcrypt y con cambio_contrasena_ini = FALSE.
--
-- Se puede ejecutar más de una vez: si el usuario ya existe se omite sin
-- error (no se cambia la contraseña de una cuenta existente).
-- No está en db/init a propósito: esa carpeta solo corre al crear la BD vacía.
--
-- Cómo ejecutarlo (desde la carpeta PostgreSQL/, con el contenedor en marcha;
-- el servicio, usuario y base salen de docker-compose.yml):
--   docker compose exec -T db psql -U portal -d portal_escolar < db/ejemplos/superusuario.sql
-- =====================================================================

BEGIN;

-- 1) Cuenta de acceso (rol 0 = SuperUsuario, estado 1 = activo)
INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
VALUES ('Super', 'Prueba', NULL, 0, 'superprueba', '237o00526@itsx.edu.mx',
        '$2y$12$/s2L.BX/ZQ8agp6fM.IH8OcirQYDfVW9.uivWBtKlm1CfqQKfImWW', 1, FALSE)
ON CONFLICT (usuario) DO NOTHING;

-- 2) Perfil de SuperUsuario
INSERT INTO super_usuario (id_super_usuario)
SELECT id FROM usuario WHERE usuario = 'superprueba' AND rol = 0
ON CONFLICT (id_super_usuario) DO NOTHING;

COMMIT;

-- Comprobación: SuperUsuario registrado
SELECT u.usuario, u.nombre || ' ' || u.apellido_pat AS superusuario,
       u.correo_electronico, u.estado, u.cambio_contrasena_ini
FROM usuario u
JOIN super_usuario s ON s.id_super_usuario = u.id;
