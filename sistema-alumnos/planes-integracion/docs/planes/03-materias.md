# Plan 03 — Gestión de materias (HU-05)

**Historia:** Como administrador, quiero gestionar materias para posteriormente asignarlas a horarios.
**Rol que opera:** Administrador (rol 1). **Depende de:** Plan 02 (especialidad, área disciplinar).

## Tablas
`materia` (+ lectura de `especialidad` y `area_disciplinar`).

## Reglas de negocio
- Campos: nombre, clave (única, no es PK), horas semanales (un solo campo, 1–10), tipo, semestre (1–6), área disciplinar (obligatoria), especialidad.
- Tipo: **1 = "Tronco común"**, **2 = "Especialidad"**, **3 = "Currículum ampliado"**, **4 = "Formación laboral"**. Solo la especialidad lleva `id_especialidad` y solo existe en 5.º y 6.º; los demás tipos existen en cualquier semestre y no llevan especialidad.
- Los tipos 3 y 4 **no entran a los horarios de grupo**; se programan como **ofertas** (Plan 13). Desde el Plan 13 (etapa A) llevan `id_opcion` obligatorio (opción del catálogo `opcion_ca_fl` de su mismo tipo): el formulario muestra el selector "Opción de currículum ampliado/formación laboral" y el detalle la muestra. Cada opción tiene una sola materia por semestre; CA se registra en 1.º–2.º y FL en 3.º–6.º.
- **Colores en el listado** (etiqueta de la columna Tipo): Tronco común naranja, Especialidad verde, Currículum ampliado rojo, Formación laboral gris (`.insignia.tipo-*` en `portal.css`, accessor `tipo_clase`).
- **Cambio de esquema** (aprobado): `materia_tipo_check` pasa a `tipo IN (1,2,3,4)` y `ck_materia_especialidad_semestre` a `tipo <> 2 OR semestre >= 5`; ver `esquema_preparatoria.sql`.
  - Tipo 2 ⇒ especialidad obligatoria y semestre 5 o 6.
  - Tipo 1 ⇒ especialidad vacía.
  (Son `CHECK` en la BD: valida lo mismo en el Form Request para mostrar un mensaje claro.)
- Se puede modificar nombre, clave, semestre y tipo (y los demás campos del formulario).
- **Excepción — materia que ya está en un horario:** no se puede modificar directamente ningún valor. Para cambiarla hay que quitarla del horario y volver a asignarla. En la vista, todos los campos aparecen bloqueados, con la nota "Ya está en un horario: no se puede modificar. Para cambiarla, primero quítala del horario y vuelve a asignarla." y el botón de guardar deshabilitado.
- Baja lógica (`estado = 0`): la materia deja de poder asignarse a docentes y horarios; las asignaciones existentes **no cambian**.

## Capa Modelo
- `app/Models/Materia.php`: `$table = 'materia'`, `CREATED_AT`/`UPDATED_AT` mapeados, `$fillable`, constantes `TIPO_TRONCO_COMUN`, `TIPO_ESPECIALIDAD`, `ESTADO_ACTIVA`, `ESTADO_BAJA`.
- Relaciones: `especialidad()`, `areaDisciplinar()` (`belongsTo`); `docentes()` (`belongsToMany` vía `docente_materia`, se usará en el Plan 04).
- Scopes: `activas()`, `delSemestre($semestre)`, `paraGrupo($semestre, $idEspecialidad)` (tronco común del semestre + especialidad del grupo; se usa en el Plan 07).
- Accessor `tipo_texto`.
- Método `estaEnHorario(): bool` (existe alguna fila en `detalle_horario_grupo` con su `id_materia`); lo usan la vista de modificación y `UpdateMateriaRequest`.

## Capa Controlador
- `Admin\MateriaController`: `index` (filtros por semestre, tipo, estado y búsqueda por nombre/clave), `create`, `store`, `show`, `edit`, `update`, `baja` (PATCH).
- `StoreMateriaRequest` / `UpdateMateriaRequest`:
  - `clave` única (`ignore` en update), `horas_semana` entero 1–10, `semestre` 1–6, `tipo` in:1,2,3,4.
  - `id_especialidad`: `required_if:tipo,2`, `prohibited_unless:tipo,2`, `exists:especialidad,id`.
  - Si `tipo = 2` y `semestre < 5` → error "Las materias de especialidad solo existen en 5.º y 6.º semestre".
  - En `prepareForValidation`: si el tipo no es 2, forzar `id_especialidad = null`.
  - `UpdateMateriaRequest`: si `$materia->estaEnHorario()`, rechazar la modificación con el mensaje "La materia ya está en un horario: quítala del horario antes de modificarla." (la vista ya muestra los campos bloqueados; esto protege el servidor).

## Capa Vista — solicitar interfaces
Pide mockups de: listado con filtros, registro, consulta, modificación (incluido el estado con la materia ya en un horario) y confirmación de baja. Con Alpine, el selector de especialidad se muestra y se vuelve obligatorio solo cuando el tipo es "Especialidad".

## Criterios de aceptación
- Alta, consulta, edición y baja de materias.
- No se puede guardar una materia de especialidad sin especialidad o en semestres 1–4.
- Una materia dada de baja no aparece en los selectores de docentes ni de horarios.
- Una materia que ya está en un horario no se puede modificar hasta quitarla del horario.

## Preguntas abiertas (resolver en Fase 0)
1. ¿Se cargan las materias del mapa curricular con un seeder o el administrador las captura una por una?
2. ¿Se permite reactivar una materia dada de baja?
