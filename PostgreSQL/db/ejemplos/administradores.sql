-- =====================================================================
-- Administradores del sistema (NO ejecutado en la BD)
-- Tablas: usuario (rol 1) + administrador, en una sola transacción.
-- Son los 6 administradores registrados actualmente (mismo número de
-- empleado, correo, CURP y RFC); sirve para recrearlos tras reiniciar el
-- contenedor. No incluye al SuperUsuario (rol 0), que es único.
--
-- Acceso: número de empleado en usuario. Contraseña: primer nombre sin
-- acentos + 123 (p. ej. Lucero -> Lucero123), guardada con bcrypt y con
-- cambio_contrasena_ini = FALSE.
--
-- Se puede ejecutar más de una vez: si el número de empleado ya existe, se
-- omite sin error (no se cambia la contraseña de una cuenta existente).
-- No está en db/init a propósito: esa carpeta solo corre al crear la BD vacía.
--
-- Cómo ejecutarlo (desde la carpeta PostgreSQL/, con el contenedor en marcha;
-- el servicio, usuario y base salen de docker-compose.yml):
--   docker compose exec -T db psql -U portal -d portal_escolar < db/ejemplos/administradores.sql
-- =====================================================================

BEGIN;

CREATE TEMP TABLE tmp_administradores ON COMMIT DROP AS
SELECT * FROM (VALUES
    ('Ricardo', 'Hernández', 'Rodríguez', '87654321', '237o00327@itsx.edu.mx', 'XEXX010101HVZXXX09', 'XEXX010101AB1', '$2y$12$iOPem6whLkWfvPLhk1zUeuRFXKTFooW7SRnh.lsujgEE6VvMq0KMm'),
    ('Lucero', 'Cruz', 'Mendoza', '12345678', 'claudetech@gmail.com', 'CMLU050502HVZPRGA5', 'CMLU0505021AB', '$2y$12$LkRD7uRg1cIUPYaBLbVdTu5QiHeFVnaMN0CHW0LKMUcdhbEhn9joy'),
    ('Dana', 'Veslasco', 'Hernandez', '0987', 'dan098@gmail.com', 'GAPA950815HVERRN09', 'GAPA950815H23', '$2y$12$u348zxei2GNrQjZJOYN8LuN8t.Uv/XPVs3VAk.f0D1Il2MvHAnQJi'),
    ('Felipe', 'Sánchez', 'Cortés', '102030', 'felipe@itsx.edu.mx', 'ILOE050502HVZPRGA1', 'ILOE050502HV1', '$2y$12$U3ItzwDQqVO1ODqINPFNpOznvweAyvXkV9fDg6.LtD8NhTAMDMg1u'),
    ('Diego', 'Capistran', 'Ortiz', '20050502', 'capistran5601@gmail.com', 'CAOD050502HVZPRGA5', 'CAOD050502HVZ', '$2y$12$lXH7KYtmBeVvizNqOs/3qerDuD5BuIVyHZdrg/uyQjH3OugSYTsZ.'),
    ('Eduardo', 'Ortiz', 'Rojas', '02052005', 'eduardo@gmail.com', 'ROED050502HVZPRGA5', 'ROED050502AB1', '$2y$12$T.dUYo.A5FAbAQIN7W/U2.7TEPGFfIeMUP56maFPjugQrP74VFPzS')
) AS a(nombre, apellido_pat, apellido_mat, usuario, correo, curp, rfc, contrasena);

-- 1) Cuentas de acceso (rol 1 = administrador, estado 1 = activo)
INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
SELECT nombre, apellido_pat, apellido_mat, 1, usuario, correo, contrasena, 1, FALSE
FROM tmp_administradores
ON CONFLICT (usuario) DO NOTHING;

-- 2) Perfil de administrador (solo de las cuentas de este archivo)
INSERT INTO administrador (id_admin, curp, rfc)
SELECT u.id, t.curp, t.rfc
FROM tmp_administradores t
JOIN usuario u ON u.usuario = t.usuario AND u.rol = 1
ON CONFLICT (id_admin) DO NOTHING;

COMMIT;

-- Comprobación: administradores registrados
SELECT u.usuario AS n_empleado, u.nombre || ' ' || u.apellido_pat AS administrador,
       u.correo_electronico, u.estado, u.cambio_contrasena_ini
FROM usuario u
JOIN administrador a ON a.id_admin = u.id
ORDER BY u.id;
