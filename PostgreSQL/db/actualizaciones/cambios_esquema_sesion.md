# Cambios al esquema de la base de datos

Comandos para llevar una base existente (creada con una versión anterior de `esquema_preparatoria.sql`) al esquema actual. Los cambios 1 a 3 ya están reflejados en `PostgreSQL/db/init/esquema_preparatoria.sql`, así que una base nueva no necesita este archivo.

Los cambios se listan en el orden en que se hicieron. Se pueden ejecutar varias veces sin error (usan `IF NOT EXISTS` / `IF EXISTS`) y no borran datos.

| # | Módulo | Tabla | Cambio |
|---|---|---|---|
| 1 | Materias (tipos nuevos) | `materia` | El tipo admite 3 y 4; la regla de semestre solo aplica a especialidad |
| 2 | Docente elige materias | `docente_materia` | Columna `estado` (baja lógica) |
| 3 | Aula fija por grupo | `grupo` | Columna `id_salon` e índice único por periodo |
| 4 | Elección de CA y FL (Plan 13, etapa A) | `opcion_ca_fl`, `oferta_materia`, `alumno_materia`, `materia`, `alumno`, `detalle_horario_grupo`, `calificacion_alumno` y vistas | Script aparte: [`plan13_ca_fl.sql`](plan13_ca_fl.sql) (no se repite abajo) |
| 5 | Criterios de evaluación (Plan 09, HU-11) | `criterio_evaluacion`, `calificacion_criterio` | Script aparte: [`plan09_criterios.sql`](plan09_criterios.sql) (no se repite abajo). **Requiere aprobación.** Se aplica una sola vez, después del 4 |

## Cómo aplicarlos

Contenedor `portal_pg`, base `portal_escolar`, usuario `portal` (los mismos de `docker-compose.yml` y `.env`).

Abre `psql` dentro del contenedor y pega el bloque completo de la sección siguiente:

```powershell
docker exec -it portal_pg psql -U portal -d portal_escolar
```

O guarda el bloque en un archivo `.sql` y ejecútalo:

```powershell
Get-Content .\cambios.sql | docker exec -i portal_pg psql -U portal -d portal_escolar
```

## Script completo (cambios 1 a 3)

```sql
BEGIN;

-- 1. MATERIA: tipos 3 (Currículum ampliado) y 4 (Formación laboral)
--    Antes: tipo IN (1, 2) y especialidad solo en 5.º y 6.º para cualquier tipo distinto de 1.
--    Ahora: los tipos 3 y 4 existen en cualquier semestre; solo especialidad (2) exige semestre >= 5.
ALTER TABLE materia DROP CONSTRAINT IF EXISTS materia_tipo_check;
ALTER TABLE materia ADD  CONSTRAINT materia_tipo_check CHECK (tipo IN (1, 2, 3, 4));

ALTER TABLE materia DROP CONSTRAINT IF EXISTS ck_materia_especialidad_semestre;
ALTER TABLE materia ADD  CONSTRAINT ck_materia_especialidad_semestre CHECK (tipo <> 2 OR semestre >= 5);

-- 2. DOCENTE_MATERIA: baja lógica de la materia que el docente imparte
--    1 = activa, 0 = baja. Las filas existentes quedan activas.
--    La fila se conserva porque detalle_horario_grupo la referencia con la FK compuesta fk_dhg_docente_materia.
ALTER TABLE docente_materia
    ADD COLUMN IF NOT EXISTS estado SMALLINT NOT NULL DEFAULT 1 CHECK (estado IN (0, 1));

-- 3. GRUPO: aula fija durante todo el periodo
--    NULL en los grupos anteriores (su aula sigue yendo por clase en detalle_horario_grupo.id_salon).
--    El índice único permite varios NULL, así que no choca con los grupos anteriores.
ALTER TABLE grupo
    ADD COLUMN IF NOT EXISTS id_salon INTEGER REFERENCES salon (id);

CREATE UNIQUE INDEX IF NOT EXISTS uq_grupo_periodo_salon ON grupo (id_periodo, id_salon);

COMMENT ON COLUMN grupo.id_salon IS
    'Aula fija del grupo todo el periodo. NULL en los grupos anteriores a este cambio (su aula va por clase).';

COMMIT;
```

## Detalle de cada cambio

### 1. `materia`: tipos 3 y 4

| Constraint | Antes | Ahora |
|---|---|---|
| `materia_tipo_check` | `tipo IN (1, 2)` | `tipo IN (1, 2, 3, 4)` |
| `ck_materia_especialidad_semestre` | `tipo = 1 OR semestre >= 5` | `tipo <> 2 OR semestre >= 5` |

- `ck_materia_tipo_especialidad` (`(tipo = 2) = (id_especialidad IS NOT NULL)`) no cambia: los tipos 3 y 4 no llevan especialidad.
- Catálogo de `tipo`: 1 Tronco común, 2 Especialidad, 3 Currículum ampliado, 4 Formación laboral.
- Las filas existentes siguen cumpliendo ambas reglas.

### 2. `docente_materia.estado`

- Columna `estado SMALLINT NOT NULL DEFAULT 1 CHECK (estado IN (0, 1))`.
- Quitar una materia a un docente pasa a ser baja lógica (`estado = 0`), no `DELETE`. Así el historial de `detalle_horario_grupo` no rompe su llave foránea compuesta.

### 3. `grupo.id_salon` y `uq_grupo_periodo_salon`

- Columna `id_salon INTEGER REFERENCES salon (id)`, nullable.
- Índice único `(id_periodo, id_salon)`: una aula por grupo en cada periodo.
- `detalle_horario_grupo.id_salon` se conserva. En los grupos nuevos siempre vale el aula del grupo.

## Verificación

Cada consulta debe devolver lo indicado:

```sql
-- 1. Constraints de materia (2 filas con los CHECK nuevos)
SELECT conname, pg_get_constraintdef(oid)
FROM pg_constraint
WHERE conrelid = 'materia'::regclass
  AND conname IN ('materia_tipo_check', 'ck_materia_especialidad_semestre');

-- 2. Columna estado de docente_materia (1 fila: smallint, default 1)
SELECT column_name, data_type, column_default, is_nullable
FROM information_schema.columns
WHERE table_name = 'docente_materia' AND column_name = 'estado';

-- 3. Columna e índice de grupo (1 fila de columna, 1 fila de índice)
SELECT column_name, data_type, is_nullable
FROM information_schema.columns
WHERE table_name = 'grupo' AND column_name = 'id_salon';

SELECT indexname, indexdef
FROM pg_indexes
WHERE tablename = 'grupo' AND indexname = 'uq_grupo_periodo_salon';
```

## Reversa (solo si hay que deshacer)

Úsala solo si ninguna fila usa lo nuevo.

```sql
BEGIN;

-- 3. grupo
DROP INDEX IF EXISTS uq_grupo_periodo_salon;
ALTER TABLE grupo DROP COLUMN IF EXISTS id_salon;      -- pierde el aula fija de los grupos nuevos

-- 2. docente_materia
ALTER TABLE docente_materia DROP COLUMN IF EXISTS estado;  -- pierde las bajas lógicas

-- 1. materia (falla si ya hay materias de tipo 3 o 4)
ALTER TABLE materia DROP CONSTRAINT IF EXISTS ck_materia_especialidad_semestre;
ALTER TABLE materia ADD  CONSTRAINT ck_materia_especialidad_semestre CHECK (tipo = 1 OR semestre >= 5);
ALTER TABLE materia DROP CONSTRAINT IF EXISTS materia_tipo_check;
ALTER TABLE materia ADD  CONSTRAINT materia_tipo_check CHECK (tipo IN (1, 2));

COMMIT;
```

## Fuera de este archivo

El cambio 4 (CA y FL) tiene su propio script, `plan13_ca_fl.sql`: se aplica después de los cambios 1 a 3 con
`Get-Content .\PostgreSQL\db\actualizaciones\plan13_ca_fl.sql | docker exec -i portal_pg psql -U portal -d portal_escolar -v ON_ERROR_STOP=1`.
No es repetible (crea tablas): aplícalo una sola vez.

Las vistas `vw_horario_docente` y `vw_horario_alumno` son de un módulo anterior y tienen su propio script: `PostgreSQL/db/actualizaciones/vistas_horario.sql`.
