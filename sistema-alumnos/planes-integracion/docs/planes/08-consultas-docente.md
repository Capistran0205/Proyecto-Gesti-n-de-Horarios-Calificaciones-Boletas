# Plan 08 — Consultas del docente (HU-09 y HU-10)

**Historias:**
- HU-09: Como docente, quiero consultar mi horario para saber cuándo y dónde imparto clase.
- HU-10: Como docente, quiero consultar los grupos de mi horario con sus respectivos alumnos.

**Rol que opera:** Docente (rol 2), solo lectura. **Depende de:** Plan 07.

## Tablas (lectura)
`detalle_horario_grupo`, `horario_grupo`, `grupo`, `materia`, `salon`, `detalle_grupo`, `alumno`, `usuario`.

## Reglas de negocio
- El docente solo ve **su propia** información del **periodo escolar vigente** (no consulta periodos anteriores); el id del docente sale de la sesión, nunca de la URL.
- Un grupo solo es visible si el docente tiene al menos una clase en él.
- Solo se listan alumnos activos.
- **Contenido de cada celda del horario:** clave de la materia, grupo, y edificio y salón (aula). Las horas sin clase se rotulan "Descarga".
- Al final del horario se listan **las materias que imparte** con su nombre completo, los grupos y las horas totales de cada una, más el total contra su plaza.

## Capa Modelo
- Reutiliza los modelos existentes. Agrega en `Docente`:
  - `clasesDelPeriodo($idPeriodo)`: clases con `materia`, `salon` y `horario.grupo` cargados (`with`) para evitar consultas N+1.
  - `gruposDelPeriodo($idPeriodo)`: grupos distintos donde imparte, con las materias que da en cada uno.
  - `horasPorMateria($idPeriodo)`: por cada materia, los grupos donde la imparte y el número de clases (horas); alimenta la lista del final del horario.

## Capa Controlador
- `Docente\MiHorarioController@index`: arma una matriz `[dia][bloque] => clase` para la vista, más la lista de materias con grupos y horas totales (la vista no hace cálculos).
- `Docente\MisGruposController`:
  - `index`: grupos del periodo vigente con materia(s) y número de alumnos.
  - `show(Grupo $grupo)`: lista de alumnos (matrícula, nombre completo) ordenada por apellido; `abort(403)` si el docente no imparte en ese grupo.

## Capa Vista — interfaces
- **Mi horario** (diseñado, canvas "Gestión de horarios — Panel Administrador", tablero `MiHorarioDocente`): cuadrícula semanal con los dos descansos como filas fijas; cada celda muestra clave de la materia, grupo y edificio · aula (por ejemplo, "Ed. A · Aula 102"); las horas sin clase dicen "Descarga". Arriba, datos del docente (nombre, número de empleado, horas asignadas / plaza y estado de la plaza). Al final, la tarjeta "Materias que imparte" (clave, nombre completo, grupos y horas totales, con el total). Sin selector de periodo: siempre se muestra el vigente.
  - Es el mismo componente que usa el administrador para consultar el horario de un docente (Plan 07); en la versión del docente no hay selector de docente ni se rayan las celdas fuera de disponibilidad.
  - En celular, la cuadrícula se desplaza horizontalmente; la lista por día **no está diseñada**.
- **Pendientes de mockup:** lista de grupos del docente y lista de alumnos de un grupo.

## Criterios de aceptación
- El docente ve su horario semanal con materia, grupo y aula.
- El docente ve al final la lista de sus materias con las horas totales de cada una.
- El docente ve sus grupos y los alumnos de cada uno; no puede abrir grupos ajenos cambiando la URL.

## Decisiones tomadas
- El docente solo consulta el periodo escolar vigente.
- La hora sin clase se rotula "Descarga".
- El horario del docente cierra con la lista de materias, grupos y horas totales (igual que el horario del alumno cierra con la lista de materias del grupo).

## Preguntas abiertas (resolver en Fase 0)
1. ¿Se necesita imprimir o exportar la lista de alumnos? (Se preguntó para qué serviría; la única utilidad clara sería llevar matrícula y nombre a la hoja de Excel donde el docente calcula sus calificaciones. No está en el alcance actual.)
2. ¿El docente debe ver el estado de su plaza (cubierta, faltan o sobran N horas) en su propio horario, o ese dato es solo para el administrador? El diseño actual lo muestra en ambos.