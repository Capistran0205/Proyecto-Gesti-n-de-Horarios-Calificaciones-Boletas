# Plan 07 — Armado de horarios (HU-07 y HU-08)

**Historias:**
- HU-07: Como administrador, quiero crear el horario de un docente con sus materias y aulas, considerando su disponibilidad, para organizar sus clases.
- HU-08: Como administrador, quiero asignar el horario a los grupos conformados por alumnos.

**Rol que opera:** Administrador (rol 1). **Depende de:** Planes 02, 03, 04 y 06.

> Es el módulo más complejo. Conviene integrarlo con la capa Modelo y Controlador revisadas con calma antes de las vistas.

## Tablas
`horario_grupo` (1:1 con `grupo`) y `detalle_horario_grupo` (cada clase: docente + materia + salón + día + bloque).

## Modelo de trabajo
Hay **un solo horario**: el del grupo. Cada celda (día × bloque) del grupo se llena con materia + docente + aula. El **horario del docente** (HU-07) es la vista de todas sus celdas en los grupos del periodo; no se guarda aparte. Por eso HU-07 y HU-08 se integran juntas.

## Reglas de validación de una clase (celda)
Al guardar una celda se valida, en este orden y con mensaje claro para cada caso:
1. **Grupo:** la celda (día, bloque) del grupo está libre (`UNIQUE` en la BD).
2. **Materia:** activa y válida para el grupo: tronco común del mismo semestre, o de especialidad con la misma especialidad del grupo (`Materia::paraGrupo`).
3. **Docente:** activo y con la materia **activa** en `docente_materia` (`estado = 1`; la FK compuesta no revisa el estado, así que se valida en la aplicación con `Docente::materias()`). Los docentes que aún no han elegido materias no aparecen para asignar clases.
3 bis. **Un solo docente por materia en el grupo (regla 10 en `ValidadorHorario`):** si el grupo ya tiene esa materia con otro docente, no se puede asignar a alguien más. Otro grupo sí puede tener otro docente para la misma materia. Para cambiar de docente hay que vaciar primero las demás clases de esa materia en el grupo (o quedarse con una sola). Se revisa con el horario del grupo bloqueado, así dos capturas simultáneas no se saltan la regla. No cambia el esquema de la BD. (No confundir con el punto 10 de más abajo, que es el estado "horario completo" y no una validación.)
4. **Disponibilidad:** el docente está disponible en ese día y bloque (`Docente::estaDisponible`).
5. **Choque de docente:** no tiene otra clase en el mismo día y bloque en **otro grupo del mismo periodo**.
6. **Choque de aula:** el aula no está ocupada en el mismo día y bloque en el mismo periodo.
6 bis. **Aula fija del grupo:** si el grupo tiene aula fija (`grupo.id_salon`, ver Plan 06), todas sus clases se dan en ella: el panel de captura no pide aula, el servidor usa la del grupo y el validador rechaza cualquier otra. Los grupos anteriores a este cambio (sin aula fija) siguen eligiendo aula por clase. La regla 6 se conserva para los choques con esos grupos.
7. **Tiempo completo (RN-HOR-01):** si `horas_plaza = 40`, máximo **3 materias distintas** en el periodo; la misma materia en varios grupos cuenta como una.

Los choques 5 y 6 cruzan `detalle_horario_grupo → horario_grupo → grupo.id_periodo`.

## Avisos de horas (no bloquean el guardado)
Las clases deben coincidir con las horas de la materia y con la plaza del docente. Mientras el horario se arma, los totales van incompletos; por eso estas reglas **no impiden guardar la celda**: se muestra el aviso y la celda se guarda.

8. **Horas de la materia en el grupo:** el número de clases de esa materia en el grupo debe ser igual a `materia.horas_semana`.
   - Al guardar: si la celda hace que se **rebasen**, aviso "La materia X ya tiene N de M horas en este grupo".
   - En la cuadrícula: resumen por materia con horas asignadas / requeridas (completa, faltan N, sobran N).
9. **Horas de plaza del docente:** el total de clases del docente en el periodo (todos sus grupos) debe ser igual a `docente.horas_plaza`.
   - Al guardar: si la celda hace que se **rebasen**, aviso "El docente X tendría N horas y su plaza es de M".
   - En el horario del docente y en el listado: horas asignadas / horas de plaza.
10. **Horario completo:** un grupo se marca como "completo" en el listado solo cuando todas sus materias tienen exactamente sus `horas_semana`; si no, "incompleto" con el detalle de faltantes o sobrantes.

> Cada clase vale 1 hora (bloque de 50 min), igual que en la escuela.

## Generación automática (grupos de 1.º a 4.º semestre)
En la cuadrícula del grupo, la tarjeta "Generar horario automáticamente" (solo grupos de 1.º a 4.º; los de especialidad se arman a mano) acomoda las horas que le faltan a cada materia. La captura manual sigue disponible para todos los grupos.
- **Modos:** *Completar lo que falta* (respeta las clases existentes) y *Rehacer desde cero* (quita las clases del grupo y genera todo, con confirmación).
- **Reglas que respeta:** las mismas de la captura (1–7 y 10). Además, como límites duros solo en la generación: no rebasa `horas_semana` de la materia ni `horas_plaza` del docente (los avisos 8 y 9 no se provocan).
- **Reparto:** máximo 1 hora de una materia por día (2 si la materia tiene más de 5 horas). Un solo docente por materia en el grupo. Aula: con aula fija, todas las clases van en el aula del grupo (solo puede chocar con clases de grupos anteriores); en grupos anteriores sin aula fija, la que el grupo ya usa más y, si está ocupada, la primera aula normal libre. "Rehacer" borra solo las clases del grupo y conserva su aula.
- **Método:** acomodo voraz con hasta 30 intentos en distinto orden (semilla fija, resultado reproducible); se guarda el intento que más horas acomodó. Cada clase se revisa otra vez con `ValidadorHorario::validarClase()` antes de guardarse, en una transacción con los mismos bloqueos que la captura manual.
- **Resultado parcial:** se guarda lo que sí cumple las reglas y se reporta cada materia con horas pendientes y su motivo; esas horas se completan a mano.
- Archivos: `App\Services\GeneradorHorario`, `HorarioGrupoController::generar`, `GenerarHorarioRequest` y la ruta `POST admin/horarios/{grupo}/generar` (`admin.horarios.generar`).

## Capa Modelo
- `HorarioGrupo`: `$table = 'horario_grupo'`, fechas mapeadas, `grupo()`, `clases()` (`hasMany` DetalleHorarioGrupo).
- `DetalleHorarioGrupo`: `$table = 'detalle_horario_grupo'`, `$timestamps = false`, relaciones `horario()`, `docente()`, `materia()`, `salon()`.
  - Scope `delPeriodo($idPeriodo)` (join con `horario_grupo` y `grupo`).
  - Scope `enDiaBloque($dia, $bloque)`.
- `config/horario.php` con la tabla de bloques (si no existe ya).
- **`app/Services/ValidadorHorario.php`** (se justifica porque lo usan la captura y la edición de celdas): un método público `validarClase(array $datos, ?int $idDetalleIgnorar = null): array` que devuelve `['errores' => [...], 'avisos' => [...]]` (reglas 1–7 y 10 son errores; 8 y 9 son avisos) y un método privado por regla. Más métodos públicos que usa la vista: `resumenHorasGrupo(Grupo $grupo): array`, `horasAsignadasDocente(int $idDocente, int $idPeriodo): int` y `docentesDeLaMateriaEnGrupo(int $idGrupo, int $idMateria, ?int $idIgnorar = null): Collection` (quién ya da la materia en el grupo; lo usan la regla 10 y el endpoint de apoyo).

## Capa Controlador
- `Admin\HorarioGrupoController`:
  - `index`: grupos del periodo vigente con indicador de horario completo/incompleto.
  - `edit(Grupo $grupo)`: crea el `horario_grupo` si no existe (`firstOrCreate`) y entrega la cuadrícula 5 × 7 con las clases actuales, materias válidas, docentes que pueden darlas y aulas.
- `Admin\ClaseHorarioController`:
  - `store`: agrega una clase a una celda (usa `ValidadorHorario`; si hay **errores** no guarda y los regresa; si solo hay **avisos**, guarda y los regresa junto con el resumen de horas actualizado).
  - `update`: cambia docente, materia o aula de una celda.
  - `destroy`: vacía una celda.
  - Respuestas **JSON** cuando la petición es AJAX (la cuadrícula usa Alpine con `fetch`) y redirección con mensajes cuando no.
- `Admin\HorarioDocenteController@show(Docente $docente)`: cuadrícula del docente en el periodo vigente (HU-07, vista de consulta para el administrador).
- Endpoint de apoyo `GET admin/horarios/docentes-disponibles?materia=&dia=&bloque=&periodo=[&grupo=][&ignorar=]`: docentes que pueden dar la materia, están disponibles y no tienen choque (facilita la captura). Con `grupo`, si la materia ya tiene docente en ese grupo, devuelve solo a ese docente y `docente_asignado` (`{id, nombre}`); `ignorar` es la clase que se está editando, que no cuenta.
- `StoreClaseRequest`: `id_materia`, `id_docente`, `id_salon` con `exists`; `dia_semana` 1–5; `bloque` 1–7.

## Capa Vista — solicitar interfaces
Pide mockups de: listado de grupos con estado del horario, cuadrícula de captura del grupo y horario del docente visto por el administrador. Las cuadrículas usan la tabla de `config/horario.php` e incluyen los dos descansos como filas fijas.

**Captura de una celda: panel lateral.** Al elegir una celda de la cuadrícula se abre un panel lateral con materia, docente y aula (el docente se filtra con el endpoint de apoyo). En él se muestran los errores y avisos de validación y, si la celda ya tiene clase, la opción de vaciarla.

## Criterios de aceptación
- El administrador arma el horario de un grupo celda por celda.
- El sistema impide: materia que no corresponde al grupo, docente sin esa materia, dos docentes distintos para la misma materia en un mismo grupo, docente no disponible, choque de docente, choque de aula y más de 3 materias distintas para tiempo completo.
- El horario del docente se refleja automáticamente al llenar los grupos.
- En los grupos de 1.º a 4.º semestre, el horario se puede generar automáticamente (completar o rehacer) respetando las mismas reglas; lo que no quepa se reporta y se completa a mano.
- Se muestra aviso (sin bloquear) cuando una materia rebasa sus horas semanales en el grupo o el docente rebasa sus horas de plaza; la cuadrícula y el horario del docente muestran horas asignadas contra requeridas.

## Decisiones tomadas
- Las clases de una materia en el grupo deben coincidir con `horas_semana`, y el total del docente con `horas_plaza`; si no coinciden, se muestra el aviso correspondiente.
- La celda se captura en un **panel lateral** (no modal ni selects en línea).
- **En un grupo, cada materia la da un solo docente** (alcance por grupo; otro grupo puede tener otro docente). Al elegir la materia, el selector muestra solo al docente ya asignado. Cambiar de docente con varias clases ya asignadas se bloquea: hay que vaciar primero las demás clases de esa materia en el grupo (no hay cambio en cascada).
- Las materias de aula especial **no** se restringen a aulas especiales (por ahora no importa).
- **Cada grupo nuevo tiene una aula fija todo el periodo** (Plan 06): el panel lateral no muestra el selector de aula (solo "Aula del grupo", de lectura) y el generador no busca aula. Si se cambia el aula del grupo, sus clases se mueven con ella. Los 7 grupos anteriores se conservan con aula por clase.
- **Celdas reservadas para CA y FL (Plan 13, RN-CAFL-17):** `config/horario.php` define por semestre las celdas del bloque común (`bloque_opciones`: 1.º lunes 17:50–19:30; 3.º y 5.º 7 h de FL; 2.º, 4.º y 6.º ninguna). En la cuadrícula del grupo salen rayadas con "CA/FL" y no admiten clases; una clase anterior dentro de ese bloque se marca en ámbar para moverla. Las ofertas se arman en `admin/ofertas/{oferta}/horario` y comparten la tabla `detalle_horario_grupo` (`id_oferta`).
- **No** se copia el horario de un grupo a otro del mismo semestre (por ahora no es necesario).
- Los horarios del docente y del alumno solo se consultan del periodo escolar vigente (Planes 08 y 10).
- En el horario del alumno cada celda muestra clave de la materia, nombre completo del docente, edificio y salón (Plan 10).
- **Una materia que ya está en un horario no se puede modificar directamente** (Plan 03): hay que quitarla del horario y volver a asignarla.

## Preguntas abiertas (resolver en Fase 0)
Ninguna por ahora.