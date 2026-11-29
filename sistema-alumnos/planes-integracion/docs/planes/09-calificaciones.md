# Plan 09 — Carga y edición de calificaciones (HU-11)

**Historia:** Como docente, quiero cargar y editar las calificaciones de mis alumnos por bloque.
**Rol que opera:** Docente (rol 2). **Depende de:** Plan 07 (y reutiliza consultas del Plan 08).

## Tablas
`calificacion_alumno` (+ lectura de horario y grupos). **Sin cambios de esquema:** se queda como está (`CHECK` de 5 a 10, `NUMERIC(4,2)`).

## Reglas de negocio
- Tres bloques (parciales) por semestre: `bloque` 1, 2 o 3 (no confundir con el bloque horario 1–7).
- El docente calcula la calificación fuera del sistema (evidencias 70 % + examen 30 %) y **captura solo el resultado** por bloque.
- **Escala 5–10, con un solo decimal** (por ejemplo, 8.1). Un valor con más de un decimal se rechaza.
- **Solo se admiten números.** Por ahora no se capturan "NP", "A" ni "N/A". Un valor menor a 5 no se acepta (el mínimo capturable es 5).
- **Sin redondeo de lo capturado:** el valor se guarda tal como el docente lo escribió.
- Los valores no aprobatorios (menores a 6) se marcan en rojo.
- El docente solo captura en grupo + materia que **imparte en el periodo vigente**, y solo para alumnos inscritos en ese grupo.
- Única por `(id_alumno, id_materia, id_periodo, bloque)`: capturar de nuevo **actualiza** (upsert).
- Puede editar en cualquier momento: apertura y cierre de captura quedan fuera de alcance.
- **Final = promedio:** suma de los tres bloques entre 3. **No se guarda**: se calcula al mostrarla (Planes 10 y 11), solo si están los tres bloques.
- **Importar desde el Excel del docente: fuera de alcance.** La captura es manual en el sistema.

## Capa Modelo
- `CalificacionAlumno`: `$table = 'calificacion_alumno'`, fechas mapeadas, `$fillable`, cast `calificacion => 'decimal:2'`. Relaciones: `docente()`, `alumno()`, `grupo()`, `materia()`, `periodo()`.
- Clase de apoyo **`app/Support/Calificacion.php`** (estática, sin estado) porque la usan los Planes 09, 10 y 11:
  - `esAprobatoria(float $valor): bool` → `>= 6`.
  - `formato(?float $valor): string` → el valor con un decimal (`8.1`); `"—"` si es nulo.
  - `final(array $bloques): ?float` → `(b1 + b2 + b3) / 3`, solo si están los tres; si no, `null`.
  - `promedioGeneral(array $finales): ?float` → promedio de las finales de las materias (lo usa el Plan 11).
  - Sin `redondear()` ni lógica de NP.
- En `Docente`: `imparte(int $idGrupo, int $idMateria, int $idPeriodo): bool`.

## Capa Controlador
- `Docente\CalificacionController`:
  - `index`: combinaciones grupo + materia que imparte en el periodo vigente, con avance de captura por bloque.
  - `edit(Grupo $grupo, Materia $materia, int $bloque)`: lista de alumnos del grupo con su calificación actual de ese bloque. `abort(403)` si no la imparte.
  - `update(...)`: recibe `calificaciones[id_alumno] => valor`; guarda con `upsert()` en una transacción; ignora filas vacías (alumno sin capturar todavía).
- `GuardarCalificacionesRequest`: `bloque` in:1,2,3; `calificaciones.*` `nullable|numeric|between:5,10` más un solo decimal (`regex:/^\d{1,2}(\.\d)?$/`, o `decimal:0,1` si la versión de Laravel lo incluye); las claves deben ser alumnos del grupo (validar en `after()`). Mensajes en español.

## Capa Vista — solicitar interfaces
Pide mockups de: selección de grupo/materia/bloque y tabla de captura (alumno + campo numérico con un decimal). En la captura, Alpine marca en rojo al instante el valor menor a 6 y avisa si se sale de la página con cambios sin guardar. **Los mockups se definen más adelante** (decisión del equipo); no se diseñan todavía.

## Criterios de aceptación
- El docente captura y edita calificaciones por bloque solo de sus grupos y materias.
- No se aceptan valores fuera de 5–10, con más de un decimal ni texto.
- Volver a guardar actualiza sin duplicar.

## Decisiones tomadas
- Un solo decimal (por ejemplo, 8.1) y solo números.
- El esquema de `calificacion_alumno` no cambia; NP, "A" y "N/A" quedan fuera por ahora.
- Final = suma de los tres bloques entre 3, calculada al mostrarla.
- No se importa desde el Excel del docente.
- **Redondeo (resuelto en Fase 0):** la final se redondea a un decimal con half up (suma de bloques entre 3). El promedio general es el promedio de las finales ya redondeadas, también con half up. Lo capturado no se redondea. El rojo (menor a 6) se evalúa sobre el valor a un decimal que se muestra.
- **Mínimo aprobatorio:** 6 (confirmado).

## Preguntas abiertas (resolver en Fase 0)
1. **La final tiene un solo decimal?** El promedio de tres bloques con un decimal puede dar varios decimales (8.1, 8.2 y 8.4 dan 8.2333…). Si la final y el promedio general se muestran con un decimal, falta definir si se **redondea** o se **trunca**.
2. **Mínimo aprobatorio:** se mantiene en 6; confirmar.
3. **NP, "A" y "N/A":** pospuestos. Si se retoman, requieren cambio de esquema y aprobación.
