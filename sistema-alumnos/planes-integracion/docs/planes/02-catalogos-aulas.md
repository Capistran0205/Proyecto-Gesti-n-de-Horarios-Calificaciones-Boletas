# Plan 02 — Catálogos de apoyo y gestión de aulas

**Historias:** apoyo a HU-03 a HU-08 + historia propuesta "Como SuperUsuario, quiero gestionar aulas (incluidas las especiales) y periodos escolares para que el administrador los use al armar los horarios".
**Rol que opera:** SuperUsuario (rol 0) — **cambio:** antes lo operaba el Administrador; el administrador ya no gestiona aulas ni periodos (solo los usa en los horarios). **Depende de:** Paso 0.

> La gestión de aulas es una **historia propuesta** que el PO espera en la entrega. Confirma en la Fase 0 que el equipo ya la agregó al backlog.

## Tablas
`especialidad`, `area_disciplinar`, `periodo_escolar`, `salon`.

## Reglas de negocio
- **Especialidades** actuales: Laboratorista clínico, Informática/Tecnologías de la información y Dibujo. Se cargan con seeder (sin pantalla de gestión).
- **Áreas disciplinares** (área de las materias y del docente; distinta de la especialidad del alumno): se cargan con seeder a partir del mapa curricular.
- **Periodos escolares:** semestrales, `fecha_fin > fecha_inicio`, nombre único (p. ej. `2026-2027 A`). El **periodo vigente** es el que contiene la fecha actual; si no hay, el más reciente.
- **Aulas (`salon`):** descripción + edificio (atributo, no entidad), único por `(edificio, descripcion)`; tipo 1 = aula normal, 2 = aula especial (laboratorio, taller, cómputo).
- **Edificio o zona (lista desplegable, decisión del equipo):** se elige de una lista fija en `config/edificios.php` (Edificio A, Edificio B, Edificio C, Talleres); `Salon::edificios()` le suma los edificios que ya tengan aulas en la base, para que ninguna quede sin poder editarse. Para agregar una zona nueva se edita ese archivo (máx. 20 caracteres). Los requests validan con `Rule::in(Salon::edificios())`.
- **Modificar un aula:** si ya está en clases de horario, la pantalla muestra la advertencia (cuántas clases la usan; si cambia edificio o descripción, los horarios la muestran con el nombre nuevo; si cambia el tipo, las clases no se mueven de aula) y al guardar pide confirmación con el resumen de cambios. Si no tiene clases, se guarda directo (sin advertencia ni confirmación).
- **No hay baja:** ni los periodos ni las aulas se dan de baja ni se eliminan; solo se registran y se editan (el esquema no tiene `estado` en `salon` ni en `periodo_escolar`, y no se agrega).
- **Modificar un periodo sí se puede, pero con advertencia:** la pantalla de edición del periodo **siempre** muestra un aviso con lo que depende de él (cuántos grupos, clases de horario y calificaciones; si ya concluyó, que sus grupos conservan su historial) y que cambiar sus fechas puede modificar cuál es el periodo vigente y hasta cuándo se pueden editar sus horarios. **Además** (según los mockups aprobados) al pulsar "Guardar cambios" aparece una ventana de confirmación con el resumen de lo que cambia y cómo quedará el periodo. Los datos del aviso salen de `PeriodoEscolar::dependencias()`.
- **Estado del periodo:** Próximo, Vigente o Concluido; no se guarda, se calcula con las fechas y la fecha de hoy (`PeriodoEscolar::estado`). El periodo "en curso" es el que contiene la fecha de hoy (`PeriodoEscolar::enCurso()`).
- **Nombre del periodo (formatos válidos, definidos por el equipo):** mes y año de cada lado del guion, donde el mes es el nombre completo o sus 3 primeras letras y el año son los 4 dígitos o los 2 últimos (cualquier combinación): `Enero2026-Julio2026`, `Ene26-Jul26`, `Agosto26-Enero27`; o solo los 2 últimos dígitos de cada año: `26-26`, `26-27`. Máximo 40 caracteres y no puede repetirse. Antes de validar se limpia lo escrito: se quitan los espacios (también se acepta `Enero 2026 - Julio 2026`), se unifican los guiones y los meses quedan con inicial mayúscula. Los mockups sugerían `2026-2027 A`; se usó este formato y se adaptó el texto de ayuda. La regla está en `PeriodoEscolar::regexNombre()`.
- **Paso de semestre de los alumnos:** los mockups mencionaban que los alumnos pasan automáticamente al siguiente semestre al terminar el periodo. Ese proceso **no existe** en el sistema, por eso esas frases se quitaron de las pantallas; si se construye después, habrá que agregarlas.

## Capa Modelo
- Modelos `Especialidad`, `AreaDisciplinar`, `PeriodoEscolar`, `Salon` con `$table` explícita.
  - `Especialidad`, `AreaDisciplinar`, `Salon`: `const UPDATED_AT = null;`.
  - `PeriodoEscolar`: `$timestamps = false`, casts `date` en las fechas, método estático `vigente()`.
  - `Salon`: constantes `TIPO_NORMAL = 1`, `TIPO_ESPECIAL = 2`, accessor `tipo_texto`.
- Seeders: `EspecialidadSeeder`, `AreaDisciplinarSeeder` (con `firstOrCreate` para poder ejecutarlos más de una vez) y registro en `DatabaseSeeder`.
- **Verificación:** `php artisan db:seed --class=EspecialidadSeeder` y conteo en tinker.

## Capa Controlador
| Recurso | Rutas | Notas |
|---|---|---|
| Aulas | `superusuario/aulas` → `index, create, store, edit, update` (nombres `superusuario.aulas.*`, middleware `rol:0`) | `SuperUsuario\SalonController`; sin baja ni eliminación. |
| Periodos | `superusuario/periodos` → `index, create, store, edit, update` (nombres `superusuario.periodos.*`, middleware `rol:0`) | `SuperUsuario\PeriodoEscolarController`; validar que no se traslapen fechas con otro periodo; `index` envía cada periodo con su número de grupos; `create` envía `hoy` y `hayVigente`; `edit` envía `dependencias` y `hoy` para la advertencia y la confirmación; al registrar, regresa a `create` con `periodo_registrado` para mostrar la ventana "Periodo registrado". |

- Form Requests: `StoreSalonRequest`/`UpdateSalonRequest` (unique compuesto edificio + descripción con `Rule::unique()->where()`), `StorePeriodoRequest`/`UpdatePeriodoRequest` (`after:fecha_inicio`).

## Capa Vista
**Periodos (hecha, según los mockups del equipo):** `resources/views/superusuario/periodos/` — `index` (tabla con estado Próximo/Vigente/Concluido y número de grupos, aviso de que no hay baja, estado vacío), `create` (formulario con errores en línea, aviso de traslape, vista previa de cómo quedaría el periodo y ventana "Periodo registrado" con "Volver al listado"), `edit` (advertencia siempre visible, "Guardar cambios" solo se activa si algo cambió y abre la ventana de confirmación), `_form` y `_scripts` (lógica Alpine). Estilos nuevos al final de `public/css/portal.css`. Tarjeta "Periodos escolares" en el menú del SuperUsuario.

**Aulas (hecha, según los mockups del equipo):** `resources/views/superusuario/aulas/` — `index` (buscador por edificio o descripción y filtro por tipo que se aplican solos, tabla con tipo Normal/Especial y "Uso en horarios", aviso de que no hay baja, estados vacíos "Aún no hay aulas registradas" y "No hay aulas con esa búsqueda", Anterior / Página X de Y / Siguiente), `create` (formulario con errores en línea y ventana "Aula registrada" con "Volver al listado"), `edit` (advertencia cuando el aula tiene clases, "Guardar cambios" solo se activa si algo cambió, confirmación solo si hay clases), `_form` y `_scripts` (lógica Alpine `aulaFormulario`). Estilos al final de `public/css/portal.css`. Tarjeta "Aulas" en el menú del SuperUsuario. Sin botón de baja ni de eliminar.

## Criterios de aceptación
- Las especialidades y áreas disciplinares existen tras correr los seeders.
- El SuperUsuario registra y edita aulas normales y especiales; no se repite un aula en el mismo edificio.
- El SuperUsuario registra periodos sin traslape y el sistema identifica el vigente.
- El administrador no puede entrar a la gestión de aulas ni de periodos (error 403).
- No existe baja ni eliminación de aulas ni de periodos.
- Al modificar un periodo se muestra siempre la advertencia con lo que depende de él.

## Preguntas abiertas (resolver en Fase 0)
1. Lista definitiva de **áreas disciplinares** (¿se toman del mapa curricular?).
2. ~~¿Los periodos los gestiona el administrador en pantalla o basta con un seeder?~~ **Resuelta:** los gestiona el **SuperUsuario** en pantalla.
3. ~~¿Un aula puede darse de baja?~~ **Resuelta:** no; ni aulas ni periodos se dan de baja (sin cambio de esquema).
