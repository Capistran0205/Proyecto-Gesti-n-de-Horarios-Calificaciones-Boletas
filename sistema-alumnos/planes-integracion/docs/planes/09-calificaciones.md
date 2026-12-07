# Plan 09 — Carga y edición de calificaciones (HU-11)

**Historia:** Como docente, quiero cargar y editar las calificaciones de mis alumnos por bloque.
**Rol que opera:** Docente (rol 2). **Depende de:** Plan 07 (y reutiliza consultas del Plan 08).

## Tablas
`calificacion_alumno` (+ lectura de horario y grupos). **`calificacion_alumno` no cambia:** sigue guardando el resultado del bloque (`CHECK` de 5 a 10, `NUMERIC(4,2)`).
Tablas nuevas (cambio 5 del esquema, [`plan09_criterios.sql`](../../../../PostgreSQL/db/actualizaciones/plan09_criterios.sql), aprobado; ya incluido en `esquema_preparatoria.sql`): `criterio_evaluacion` y `calificacion_criterio`.

> **Actualización del PO (4-dic-2026):** se descarta el 70/30 y el docente deja de calcular la nota fuera del sistema. Definen criterios con puntaje por bloque y capturan puntos por criterio. Origen: `criterios_evaluacion.md`. Las reglas de abajo ya reflejan el cambio.

## Reglas de negocio
- Tres bloques (parciales) por semestre: `bloque` 1, 2 o 3 (no confundir con el bloque horario 1–7).
- **Criterios por bloque:** el docente define, por **docente + materia + periodo + bloque**, sus criterios (de 1 a **5**, cada uno con nombre de máximo 60 y puntaje entero de 1 a 10). La suma de cada bloque debe ser **exactamente 10**; si no, no se guarda. Un solo conjunto por bloque, compartido por todos sus grupos de esa materia y por su oferta de CA/FL. Se edita todo el conjunto en un formulario con total en vivo "X / 10".
- **Requisito para calificar (decisión del PO):** solo se captura si los **tres bloques** de la materia tienen criterios con suma 10. Si falta alguno, no se habilita la captura de ningún bloque y se indica cuáles faltan. Un bloque completo no puede volver a quedar incompleto. Se valida al abrir la captura y al guardar.
- **Captura por criterio:** puntos de cada alumno en cada criterio, de 0 al puntaje del criterio, con **un solo decimal**. Campo vacío = sin capturar; 0 es válido. La fila de un alumno se captura completa.
- **Calificación del bloque = suma de puntos**, con decimal, mínimo **5** (si la suma es menor a 5 se guarda 5) y máximo 10. Ejemplo: criterios 5 + 4 + 1; 4.5, 3.8 y 1 dan 9.3; 1.2, 0.8 y 0 suman 2.0 y se guarda 5.
- **Solo se admiten números.** Por ahora no se capturan "NP", "A" ni "N/A".
- Los valores no aprobatorios (menores a 6) se marcan en rojo.
- **Bloqueo por bloque:** con una calificación capturada en el bloque (en cualquiera de los grupos del docente), los criterios de ese bloque no se modifican ni se borran. Los otros bloques siguen editables. Al guardar la primera calificación se avisa con una confirmación.
- **Copiar del bloque 1** a los bloques 2 y/o 3: no sobrescribe un bloque bloqueado y pide confirmación si el destino ya tiene criterios.
- *Supuesto:* el alumno sigue viendo solo la calificación del bloque, sin desglose.
- El docente solo captura en grupo + materia que **imparte en el periodo vigente**, y solo para alumnos inscritos en ese grupo.
- Única por `(id_alumno, id_materia, id_periodo, bloque)`: capturar de nuevo **actualiza** (upsert). Los puntos por criterio son únicos por `(id_criterio, id_alumno)`.
- **CA y FL** se califican igual, sin grupo (`id_grupo` nulo), por el docente de la oferta (Plan 13, RN-CAFL-11).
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
  - `deCriterios(array $puntos): array` → `[suma, calificacion, piso]`: suma los puntos en décimas, aplica el piso de 5 y el máximo de 10.
  - Sin `redondear()` ni lógica de NP.
- `CriterioEvaluacion` y `CalificacionCriterio` (tablas `criterio_evaluacion` y `calificacion_criterio`).
- `CriteriosEvaluacionService`: guardar el conjunto del bloque (suma 10, enteros, nombres únicos sin importar mayúsculas), copiar del bloque 1, estado y bloqueo por bloque, captura habilitada.
- `CapturaCalificacionesService`: valida los puntos, calcula, y escribe `calificacion_criterio` y `calificacion_alumno` en una transacción.
- En `Docente`: `imparte(int $idGrupo, int $idMateria, int $idPeriodo): bool`, `imparteMateria(int $idMateria, int $idPeriodo): bool` (criterios) e `imparteOferta(int $idOferta): bool` (CA/FL).

## Capa Controlador
- `Docente\CalificacionController`:
  - `index`: combinaciones grupo + materia que imparte en el periodo vigente, con avance de captura por bloque.
  - `edit(Grupo $grupo, Materia $materia, int $bloque)`: lista de alumnos del grupo con su calificación actual de ese bloque. `abort(403)` si no la imparte.
  - `update(...)`: recibe `puntos[id_alumno][id_criterio] => valor`; guarda con `CapturaCalificacionesService` en una transacción; ignora filas totalmente vacías (alumno sin capturar todavía).
  - `editOferta` / `updateOferta`: lo mismo para una oferta de CA/FL (`docente/calificaciones/oferta/{oferta}/{bloque}`), sin grupo; los alumnos salen de `alumno_materia`.
- `Docente\CriterioEvaluacionController`: `index` (criterios por materia), `edit` / `update` (definir el conjunto del bloque) y `copiar` (del bloque 1).
- `GuardarCalificacionesRequest`: permiso (grupo u oferta) y forma de los datos; los puntos (0 al máximo, un decimal, fila completa) y que los alumnos sean de la captura los valida el servicio, con un mensaje por alumno. `GuardarCriteriosRequest` y `CopiarCriteriosRequest`: permiso y forma; las reglas de negocio las valida `CriteriosEvaluacionService`. Mensajes en español.

## Capa Vista — solicitar interfaces
Mockups: `Criterios_Evaluacion_Interfaces.zip` y `Captura_de_Calificaciones_Interfaces_cambios_de_diseño.zip`. Pantallas: mis grupos y materias con el estado de los criterios, criterios por materia, definir criterios del bloque (total en vivo, errores, copiar del bloque 1, bloque bloqueado), captura por criterio (matriz con suma y calificación en vivo, aviso de bloqueo, captura no disponible) y captura de grupo de opción (columna Grupo). Alpine hace las cuentas al instante y avisa si se sale de la página con cambios sin guardar.

## Criterios de aceptación
- El docente define criterios por bloque que suman exactamente 10, y no puede calificar hasta tener los tres bloques.
- Captura y edita calificaciones por criterio solo de sus grupos, materias y ofertas.
- No se aceptan puntos mayores al puntaje del criterio, con más de un decimal ni texto; una suma menor a 5 se guarda como 5.
- Con calificaciones en un bloque, sus criterios no se pueden modificar ni borrar.
- Volver a guardar actualiza sin duplicar.

## Decisiones tomadas
- Un solo decimal (por ejemplo, 8.1) y solo números.
- El esquema de `calificacion_alumno` no cambia; NP, "A" y "N/A" quedan fuera por ahora.
- El 70/30 se descarta: criterios por bloque con suma 10 y captura por criterio (PO, 4-dic-2026).
- Máximo 5 criterios por bloque (equipo). Los alumnos dados de baja no aparecen en la captura de grupo ni de oferta.
- Los nombres de criterio repetidos se detectan en la aplicación sin importar mayúsculas (no cambia el `UNIQUE` del esquema).
- Final = suma de los tres bloques entre 3, calculada al mostrarla.
- No se importa desde el Excel del docente.
- **Redondeo (resuelto en Fase 0):** la final se redondea a un decimal con half up (suma de bloques entre 3). El promedio general es el promedio de las finales ya redondeadas, también con half up. Lo capturado no se redondea. El rojo (menor a 6) se evalúa sobre el valor a un decimal que se muestra.
- **Mínimo aprobatorio:** 6 (confirmado).

## Preguntas abiertas (resolver en Fase 0)
1. **La final tiene un solo decimal?** El promedio de tres bloques con un decimal puede dar varios decimales (8.1, 8.2 y 8.4 dan 8.2333…). Si la final y el promedio general se muestran con un decimal, falta definir si se **redondea** o se **trunca**.
2. **Mínimo aprobatorio:** se mantiene en 6; confirmar.
3. **NP, "A" y "N/A":** pospuestos. Si se retoman, requieren cambio de esquema y aprobación.
