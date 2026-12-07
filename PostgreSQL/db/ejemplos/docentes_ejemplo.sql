-- =====================================================================
-- Datos de EJEMPLO (NO ejecutado en la BD): 20 docentes con su
-- disponibilidad, estudios y las materias que pueden impartir
-- (docente_materia), para probar el armado de horarios (Plan 07).
-- Los nombres salen de docentes ya registrados (combinando nombre y
-- apellidos de varios, para no repetir ningún nombre completo); la CURP,
-- el RFC y el correo son ficticios y no chocan con los existentes.
--
-- Inicio de sesión: número de empleado 920001 ... 920020.
-- Contraseña: primer nombre sin acentos + 123 (p. ej. Marcos -> Marcos123),
-- guardada con bcrypt y con cambio_contrasena_ini = FALSE.
--
-- Requiere que las áreas disciplinares ya existan: ejecutar antes
-- db/ejemplos/areas_disciplinares.sql (se busca el área por nombre).
-- Las materias se asocian por ÁREA DISCIPLINAR: cada docente puede impartir
-- todas las materias ACTIVAS de su área. Si después registras más materias,
-- vuelve a ejecutar este archivo y también se asocian (lo ya existente se
-- omite sin error).
--
-- Cómo ejecutarlo (desde la carpeta PostgreSQL/, con el contenedor en marcha;
-- el servicio, usuario y base salen de docker-compose.yml):
--   docker compose exec -T db psql -U portal -d portal_escolar < db/ejemplos/areas_disciplinares.sql
--   docker compose exec -T db psql -U portal -d portal_escolar < db/ejemplos/docentes_ejemplo.sql
-- No está en db/init a propósito: esa carpeta solo corre al crear la BD vacía.
-- =====================================================================

BEGIN;

-- Datos de partida. area = descripción de area_disciplinar (se busca por nombre).
-- Disponibilidad: { "día": [bloques] }, día 1 = lunes ... 5 = viernes, bloques 1-7.
CREATE TEMP TABLE tmp_docentes_ejemplo ON COMMIT DROP AS
SELECT d.usuario, d.nombre, d.apellido_pat, d.apellido_mat, d.correo,
       a.id AS id_area, d.curp, d.rfc, d.horas_plaza,
       d.disponibilidad::jsonb AS disponibilidad,
       d.estudio, d.grado_estudio
FROM (VALUES
    ('920001', 'Luis Enrique', 'González', 'González', 'luis.robles.920001@escuela.mx', 'Lengua y Comunicación', 'ROCL880918HNTBVS69', 'ROCL88091896L', 40,
        '{"1":[1,2,3,4,5,6,7],"2":[1,2,3,4,5,6,7],"3":[1,2,3,4,5,6,7],"4":[1,2,3,4,5,6,7],"5":[1,2,3,4,5,6,7]}',
        'Ingeniería en Sistemas Computacionales', 3),
    ('920002', 'Joaquín Junior', 'Domínguez', 'Ríos', 'joaquin.dominguez.920002@escuela.mx', 'Lengua y Comunicación', 'DORJ710128HBCMSQA9', 'DORJ710128LL2', 20,
        '{"1":[1,2,3,4,5],"2":[1,2,3,4,5],"3":[1,2,3,4,5],"4":[1,2,3,4,5],"5":[1,2,3,4,5]}',
        'Maestría en Lingüística', 4),
    ('920003', 'Marcos', 'Salazar', 'Ibarra', 'marcos.salazar.920003@escuela.mx', 'Pensamiento Matemático', 'SAIM920222HDGLBRT1', 'SAIM9202223Z2', 40,
        '{"1":[1,2,3,4,5,6,7],"2":[1,2,3,4,5,6,7],"3":[1,2,3,4,5,6,7],"4":[1,2,3,4,5,6,7],"5":[1,2,3,4,5,6,7]}',
        'Licenciatura en Matemáticas', 2),
    ('920004', 'Marco Heber', 'Quiroz', 'Vega', 'marco.quiroz.920004@escuela.mx', 'Pensamiento Matemático', 'QUVM751206HMCRGRB3', 'QUVM751206K6A', 20,
        '{"1":[1,2,3,4,5,6,7],"2":[1,2,3,4,5,6,7],"3":[1,2,3,4,5,6,7],"4":[],"5":[]}',
        'Maestría en Educación Matemática', 4),
    ('920005', 'Daniela', 'Fuentes', 'Lara', 'daniela.fuentes.920005@escuela.mx', 'Pensamiento Matemático', 'FULD790522MCSNRNX0', 'FULD790522Y0J', 10,
        '{"1":[1,2,3,4,5,6,7],"2":[],"3":[1,2,3,4,5,6,7],"4":[],"5":[1,2,3,4,5,6,7]}',
        'Licenciatura en Física', 2),
    ('920006', 'Gabriela', 'Domínguez', 'Ríos', 'gabriela.dominguez.920006@escuela.mx', 'Ciencias Naturales, Experimentales y Tecnología', 'DORG920203MZSMSBV2', 'DORG920203UWJ', 40,
        '{"1":[1,2,3,4,5,6,7],"2":[1,2,3,4,5,6,7],"3":[1,2,3,4,5,6,7],"4":[1,2,3,4,5,6,7],"5":[1,2,3,4,5,6,7]}',
        'Licenciatura en Química', 2),
    ('920007', 'Sergio', 'Beltrán', 'Soto', 'sergio.beltran.920007@escuela.mx', 'Ciencias Naturales, Experimentales y Tecnología', 'BESS870928HZSLTRD2', 'BESS870928WAC', 15,
        '{"1":[],"2":[1,2,3,4,5,6,7],"3":[],"4":[1,2,3,4,5,6,7],"5":[]}',
        'Licenciatura en Biología', 2),
    ('920008', 'Joaquín Junior', 'Mendoza', 'Ruiz', 'joaquin.mendoza.920008@escuela.mx', 'Ciencias Sociales', 'MERJ910920HQRNZQV1', 'MERJ910920FM8', 20,
        '{"1":[1,2,3,4,5,6,7],"2":[1,2,3,4,5,6,7],"3":[1,2,3,4,5,6,7],"4":[],"5":[]}',
        'Licenciatura en Sociología', 2),
    ('920009', 'Mariana', 'Escamilla', 'Barrera', 'mariana.escamilla.920009@escuela.mx', 'Ciencias Sociales', 'EABM940201MCSSRRQ6', 'EABM940201NQZ', 10,
        '{"1":[4,5,6,7],"2":[4,5,6,7],"3":[4,5,6,7],"4":[],"5":[]}',
        'Maestría en Ciencias Sociales', 4),
    ('920010', 'Karen', 'Gonzalez', 'Gonzalez', 'karen.gonzalez.920010@escuela.mx', 'Conciencia Histórica', 'GOGK870506MJCNNRQ9', 'GOGK8705061M4', 20,
        '{"1":[],"2":[],"3":[1,2,3,4,5,6,7],"4":[1,2,3,4,5,6,7],"5":[1,2,3,4,5,6,7]}',
        'Licenciatura en Historia', 2),
    ('920011', 'Joaquín Junior', 'Escamilla', 'Barrera', 'joaquin.escamilla.920011@escuela.mx', 'Pensamiento Filosófico y Humanidades', 'EABJ900606HPLSRQC8', 'EABJ9006061CF', 20,
        '{"1":[1,2,3,4,5,6,7],"2":[1,2,3,4,5,6,7],"3":[],"4":[1,2,3,4,5,6,7],"5":[]}',
        'Licenciatura en Filosofía', 2),
    ('920012', 'Gabriela', 'Ochoa', 'Mejía', 'gabriela.ochoa.920012@escuela.mx', 'Cultura Digital', 'OOMG700428MHGCJBZ2', 'OOMG700428W5E', 40,
        '{"1":[1,2,3,4,5,6,7],"2":[1,2,3,4,5,6,7],"3":[1,2,3,4,5,6,7],"4":[1,2,3,4,5,6,7],"5":[1,2,3,4,5,6,7]}',
        'Ingeniería en Sistemas Computacionales', 2),
    ('920013', 'Mauricio', 'Gonzalez', 'Gonzalez', 'mauricio.gonzalez.920013@escuela.mx', 'Cultura Digital', 'GOGM931211HGTNNRO6', 'GOGM931211VHC', 12,
        '{"1":[],"2":[],"3":[1,2,3,4],"4":[],"5":[1,2,3,4,5,6,7]}',
        'Maestría en Tecnologías de la Información', 4),
    ('920014', 'Fernanda', 'Navarro', 'Cruz', 'fernanda.navarro.920014@escuela.mx', 'Inglés', 'NACF790720MASVRRN8', 'NACF790720RWS', 20,
        '{"1":[1,2,3,4,5,6,7],"2":[1,2,3,4,5,6,7],"3":[1,2,3,4,5,6,7],"4":[],"5":[]}',
        'Licenciatura en Enseñanza del Inglés', 2),
    ('920015', 'Mauricio', 'Domínguez', 'Ríos', 'mauricio.dominguez.920015@escuela.mx', 'Inglés', 'DORM700605HJCMSRR4', 'DORM700605355', 15,
        '{"1":[],"2":[],"3":[1,2,3,4,5,6,7],"4":[1,2,3,4,5,6,7],"5":[1,2,3,4,5,6,7]}',
        'Maestría en Lingüística Aplicada', 4),
    ('920016', 'Mauricio', 'Villarreal', 'Montoya', 'mauricio.villarreal.920016@escuela.mx', 'Formación Socioemocional: social y ciudadanía', 'VIMM940809HCSLNR14', 'VIMM940809FHR', 10,
        '{"1":[1,2,3,4],"2":[],"3":[1,2,3,4],"4":[],"5":[]}',
        'Licenciatura en Psicología', 2),
    ('920017', 'Marcos', 'Domínguez', 'Ríos', 'marcos.dominguez.920017@escuela.mx', 'Actividades artísticas y culturales', 'DORM930809HJCMSRV5', 'DORM930809D3G', 10,
        '{"1":[],"2":[1,2,3,4,5,6,7],"3":[],"4":[1,2,3,4,5,6,7],"5":[]}',
        'Licenciatura en Artes Visuales', 2),
    ('920018', 'Gabriela', 'Escobar', 'Ocaña', 'gabriela.escobar.920018@escuela.mx', 'Actividades artísticas y culturales', 'EOOG950502MCCSCBR0', 'EOOG950502BQQ', 6,
        '{"1":[4,5,6,7],"2":[],"3":[4,5,6,7],"4":[],"5":[]}',
        'Licenciatura en Música', 2),
    ('920019', 'Marco Heber', 'Salinas', 'Duarte', 'marco.salinas.920019@escuela.mx', 'Actividades físicas y deportivas', 'SADM720312HQRLRRC3', 'SADM7203125BM', 20,
        '{"1":[1,2,3,4,5,6,7],"2":[1,2,3,4,5,6,7],"3":[],"4":[1,2,3,4,5,6,7],"5":[]}',
        'Licenciatura en Educación Física', 2),
    ('920020', 'Marco Heber', 'Beltrán', 'Soto', 'marco.beltran.920020@escuela.mx', 'Actividades físicas y deportivas', 'BESM931202HOCLTRJ6', 'BESM931202AFE', 10,
        '{"1":[],"2":[],"3":[1,2,3,4,5,6,7],"4":[],"5":[1,2,3,4,5,6,7]}',
        'Licenciatura en Ciencias del Deporte', 2)
) AS d(usuario, nombre, apellido_pat, apellido_mat, correo, area, curp, rfc, horas_plaza, disponibilidad, estudio, grado_estudio)
JOIN area_disciplinar a ON a.descripcion = d.area;

-- Hash bcrypt de cada contraseña (formato: primer nombre + 123)
CREATE TEMP TABLE tmp_contrasenas_ejemplo (usuario VARCHAR(30), hash VARCHAR(255)) ON COMMIT DROP;
INSERT INTO tmp_contrasenas_ejemplo (usuario, hash) VALUES
    ('920001', '$2y$12$uBozcT5t1Wj05n1A76KL6OIclLAXEUkW5/5Si2GI0WI1ZNR36RAGm'),
    ('920002', '$2y$12$Ro2RW5WG28KACWTdwxwGWe1D8sERqmEU124KMDBK9vpPz.UTHA8T2'),
    ('920003', '$2y$12$sLpcLAJU2PgxzeZeVGUx5.HQDwBZZF.RvdYOMMF87HTYLIHhP8Z/.'),
    ('920004', '$2y$12$ffVGeEI4fcFW6D4a2mX5vupDvTHomBNFGFHJVAFXnm7FDt9Yj6eea'),
    ('920005', '$2y$12$nshPnGMvTPDnvoT.uVGte.4QDIeKYoXRH63wHo2NiKpjSGCiroV0S'),
    ('920006', '$2y$12$p/sNA04iPm4UR.HbZceoGeC.qp1R1FPc8JPvh0cvR6v/grfBwmEJW'),
    ('920007', '$2y$12$/v/r/VYZTpg7DW5g5xsOJupUFiH5/5tEyE3bBv0nunfijarXscEXG'),
    ('920008', '$2y$12$Ro2RW5WG28KACWTdwxwGWe1D8sERqmEU124KMDBK9vpPz.UTHA8T2'),
    ('920009', '$2y$12$Wo8cFn3.qnwkbt2971KNX.Cnxi4O26hnRg.E5S9HlTc66QD//3Zg6'),
    ('920010', '$2y$12$qQigK3fAtHgwBKJMk29vbeMknoV3BYvSs5LiqkX7QDz4YhqVgY6fq'),
    ('920011', '$2y$12$Ro2RW5WG28KACWTdwxwGWe1D8sERqmEU124KMDBK9vpPz.UTHA8T2'),
    ('920012', '$2y$12$p/sNA04iPm4UR.HbZceoGeC.qp1R1FPc8JPvh0cvR6v/grfBwmEJW'),
    ('920013', '$2y$12$O58NOOEFBPYhEzp5zveV1uZBPmYqcz5q6hh4oQo00u.tKYHcofwrS'),
    ('920014', '$2y$12$CYxgcNKSKYJZSam1G6osge2DwwcXy.k7HYHjpLofjAppkjidsK8Di'),
    ('920015', '$2y$12$O58NOOEFBPYhEzp5zveV1uZBPmYqcz5q6hh4oQo00u.tKYHcofwrS'),
    ('920016', '$2y$12$O58NOOEFBPYhEzp5zveV1uZBPmYqcz5q6hh4oQo00u.tKYHcofwrS'),
    ('920017', '$2y$12$sLpcLAJU2PgxzeZeVGUx5.HQDwBZZF.RvdYOMMF87HTYLIHhP8Z/.'),
    ('920018', '$2y$12$p/sNA04iPm4UR.HbZceoGeC.qp1R1FPc8JPvh0cvR6v/grfBwmEJW'),
    ('920019', '$2y$12$ffVGeEI4fcFW6D4a2mX5vupDvTHomBNFGFHJVAFXnm7FDt9Yj6eea'),
    ('920020', '$2y$12$ffVGeEI4fcFW6D4a2mX5vupDvTHomBNFGFHJVAFXnm7FDt9Yj6eea');

-- 1) Cuentas de acceso (rol 2 = docente). Si el número de empleado ya existe, se omite.
INSERT INTO usuario (nombre, apellido_pat, apellido_mat, rol, usuario, correo_electronico, contrasena, estado, cambio_contrasena_ini)
SELECT t.nombre, t.apellido_pat, t.apellido_mat, 2, t.usuario, t.correo, c.hash, 1, FALSE
FROM tmp_docentes_ejemplo t
JOIN tmp_contrasenas_ejemplo c ON c.usuario = t.usuario
ON CONFLICT (usuario) DO NOTHING;

-- 2) Perfil de docente (solo de las cuentas de este archivo)
INSERT INTO docente (id_docente, id_area_disciplinar, curp, rfc, disponibilidad, horas_plaza)
SELECT u.id, t.id_area, t.curp, t.rfc, t.disponibilidad, t.horas_plaza
FROM tmp_docentes_ejemplo t
JOIN usuario u ON u.usuario = t.usuario AND u.rol = 2
ON CONFLICT (id_docente) DO NOTHING;

-- 3) Un estudio por docente (no se repite si ya tiene alguno)
INSERT INTO docente_estudio (id_docente, descripcion, grado_estudio)
SELECT u.id, t.estudio, t.grado_estudio
FROM tmp_docentes_ejemplo t
JOIN usuario u ON u.usuario = t.usuario AND u.rol = 2
WHERE NOT EXISTS (SELECT 1 FROM docente_estudio e WHERE e.id_docente = u.id);

-- 4) Materias que puede impartir: las ACTIVAS de su área disciplinar
INSERT INTO docente_materia (id_docente, id_materia)
SELECT d.id_docente, m.id
FROM docente d
JOIN usuario u ON u.id = d.id_docente
JOIN tmp_docentes_ejemplo t ON t.usuario = u.usuario
JOIN materia m ON m.id_area_disciplinar = d.id_area_disciplinar AND m.estado = 1
ON CONFLICT (id_docente, id_materia) DO NOTHING;

COMMIT;

-- Comprobación: docentes de ejemplo, su plaza y las materias que pueden impartir
SELECT u.usuario AS n_empleado,
       u.nombre || ' ' || u.apellido_pat AS docente,
       a.descripcion AS area,
       d.horas_plaza AS plaza,
       coalesce(string_agg(m.clave, ', ' ORDER BY m.clave), '(sin materias)') AS materias
FROM docente d
JOIN usuario u ON u.id = d.id_docente
JOIN area_disciplinar a ON a.id = d.id_area_disciplinar
LEFT JOIN docente_materia dm ON dm.id_docente = d.id_docente
LEFT JOIN materia m ON m.id = dm.id_materia
WHERE u.usuario BETWEEN '920001' AND '920020'
GROUP BY u.usuario, u.nombre, u.apellido_pat, a.descripcion, d.horas_plaza
ORDER BY u.usuario;
