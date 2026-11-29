# Plan 10 — Consultas del alumno (HU-12 y HU-13)

**Historias:**
- HU-12: Como alumno, quiero consultar mi horario.
- HU-13: Como alumno, quiero consultar mis calificaciones.

**Rol que opera:** Alumno (rol 3), solo lectura. **Depende de:** Planes 07 y 09.

## Tablas (lectura)
`detalle_grupo`, `grupo`, `horario_grupo`, `detalle_horario_grupo`, `materia`, `salon`, `usuario` (docente), `calificacion_alumno`.

## Reglas de negocio
- El alumno solo ve su propia información; su id sale de la sesión.
- **Horario:** el del grupo en que está inscrito en el periodo escolar **vigente** (no consulta periodos anteriores). Si no tiene grupo, mensaje "Aún no tienes grupo asignado".
- **Contenido de cada celda del horario:** clave de la materia, nombre completo del docente, y edificio y salón (aula) asociados. Las celdas sin clase quedan vacías ("—").
- Debajo de la cuadrícula se lista **"Materias del grupo"**: clave, nombre completo y horas semanales de cada una, porque en la celda solo aparece la clave.
- **Calificaciones:** por materia del grupo vigente, bloques 1–3 y final. **Solo del periodo vigente**: el alumno no consulta calificaciones de semestres anteriores (igual que el horario).
  - Cada bloque se muestra **con un decimal** (por ejemplo, 8.1), tal como se capturó. Los valores menores a 6 se marcan en rojo.
  - Final = promedio de los tres bloques (suma entre 3); si falta algún bloque, se muestra "—".
- Las materias se toman del horario del grupo (materias distintas), para que aparezcan aunque aún no tengan calificación.

## Capa Modelo
- Reutiliza modelos. Agrega en `Alumno`:
  - `grupoVigente()` (si no se hizo en el Plan 05).
  - `calificacionesDelPeriodo($idPeriodo)`: agrupadas por materia → `[id_materia => [1 => x, 2 => y, 3 => z]]`.

## Capa Controlador
- `Alumno\MiHorarioController@index`: matriz `[dia][bloque] => clase` con clave de la materia, nombre completo del docente (nombre y apellidos de `usuario`), edificio y descripción del salón, más la lista de materias del grupo con su nombre y horas semanales. Cargar `materia`, `docente.usuario` y `salon` con `with` para evitar consultas N+1.
- `Alumno\MisCalificacionesController@index`: arreglo de filas `{materia, bloque1, bloque2, bloque3, final}` ya calculado con `App\Support\Calificacion`; la vista no hace cálculos. Sin selector de periodo: siempre el vigente.

## Capa Vista — interfaces
- **Mi horario** (diseñado, canvas "Gestión de horarios — Panel Administrador", tablero `Alumno`): arriba, datos del alumno (nombre, matrícula, grupo y semestre); cuadrícula semanal con los dos descansos como filas fijas, donde cada celda muestra clave de la materia, nombre completo del docente, edificio y salón (por ejemplo, "Edificio A · Aula 101"); abajo, la tarjeta "Materias del grupo".
- **Vista del administrador** (tablero `HorarioGrupoAlumno`, Plan 07): el mismo componente en modo solo lectura para el administrador, con grupo, semestre, periodo, alumnos inscritos y estado del horario en lugar del nombre y la matrícula, y un botón para volver a la cuadrícula del grupo.
- En celular, la cuadrícula se desplaza horizontalmente; la **lista por día no está diseñada**.
- **Pendiente de mockup:** tabla de calificaciones (los mockups de calificaciones se definen más adelante).
- La celda del alumno lleva el docente en lugar del grupo; la cuadrícula comparte estructura con la del docente (Plan 08).

## Criterios de aceptación
- El alumno ve su horario con clave de la materia, docente, edificio y salón en cada celda.
- El alumno ve debajo la lista de materias de su grupo con nombre completo y horas semanales.
- El alumno ve sus calificaciones por bloque y la final del periodo vigente, con un decimal; las menores a 6 aparecen en rojo.

## Decisiones tomadas
- El horario del alumno es solo el del periodo escolar vigente.
- Las calificaciones también son solo del periodo vigente (no se consultan semestres anteriores).
- Un solo decimal; solo números (sin NP por ahora).
- Se muestra el nombre completo del docente en cada celda.
- El horario se acompaña de la lista "Materias del grupo", porque la celda solo trae la clave.

## Preguntas abiertas (resolver en Fase 0)
1. Cómo se reduce la final a un decimal (redondear o truncar). Ver Plan 09.
2. Confirmar que "solo periodo vigente" aplica también a las calificaciones.
