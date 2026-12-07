# Plan 11 — Boleta final de semestre en PDF (HU-14)

**Historia:** Como alumno, quiero generar mi boleta final de semestre en PDF.
**Rol que opera:** Alumno (rol 3). **Depende de:** Planes 09 y 10.

## Tablas (lectura)
Las mismas del Plan 10, más `especialidad` y `periodo_escolar`.

## Contenido de la boleta (decisión del equipo)
- **Encabezado con los datos del alumno:** nombre completo, **semestre**, **periodo**, **grupo** y **especialidad** (solo si el grupo es de especialidad).
- **Tabla de materias:** una fila por cada materia del semestre del grupo, con su **calificación final**.
- **Promedio general** del semestre.
- Cada calificación va con un decimal; las menores a 6 se marcan en rojo.

## Reglas de negocio
- Es la boleta **del semestre del grupo** en el periodo seleccionado (por defecto el vigente).
- La calificación final de cada materia es el promedio de los tres bloques (suma entre 3), calculada con `App\Support\Calificacion`.
- El promedio general es el promedio de las calificaciones finales de las materias de la boleta.
- **Decisión tomada:** la boleta está disponible cuando **todas las materias del grupo, más la CA y la FL del alumno, tienen los tres bloques capturados** (equivale a la "carga final cerrada", ya que la apertura/cierre de captura está fuera de alcance). Si falta alguna, se informa qué materias faltan y no se genera.
- **CA y FL (Plan 13, RN-CAFL-11):** se listan junto a las materias del grupo y todas entran al promedio general. Su materia es la de la opción del alumno en el semestre del grupo.
- **Bloqueo por opción faltante (RN-CAFL-12, confirmada por el PO):** `BoletaRequisitosService` bloquea la boleta si falta registrar la CA (1.º y 2.º) o la CA o la FL (3.º en adelante). El mensaje dice qué falta. "Mis calificaciones" no se bloquea.
- Las calificaciones de los bloques salen de `calificacion_alumno` (suma de los criterios, con piso de 5, Plan 09): la boleta no muestra el desglose por criterio.
- Solo números: no hay NP, "A" ni "N/A" por ahora (ver Plan 09).

## Formato de la escuela (referencia)
Archivo `BOLETA FORMATO PARCIAL1C 1-2526-27 .xlsx` del Proyecto: "Boleta interna y provisional de calificaciones" con encabezado del plantel y logotipos, datos del educando, tabla de materias (clases impartidas, faltas, parciales I, II y III, promedio, final con número y letra), conducta, promedio general con letra, fecha de expedición y firmas de subdirección y dirección. Contiene datos reales de alumnos: no se copiaron a los planes.

La boleta del sistema **no replica** ese formato; toma solo lo definido arriba. **Por ahora no incluye:** parciales por materia, clases impartidas, faltas de asistencia, conducta, tipo de examen, calificación con letra, logotipos, firmas ni fecha de expedición.

## Dependencia nueva
- `barryvdh/laravel-dompdf` (`composer require barryvdh/laravel-dompdf`). **Pide aprobación antes de instalarla**, y confirma que la versión es compatible con la de Laravel del proyecto.

## Capa Modelo
- Sin modelos nuevos. Agrega en `Alumno` un método `datosBoleta($idPeriodo): array` (o una clase `app/Support/Boleta.php` si queda muy largo) que devuelva: nombre completo, semestre, periodo, grupo, especialidad (o `null`), filas `{materia, final}`, promedio general y la lista de materias incompletas.

## Capa Controlador
- `Alumno\BoletaController`:
  - `index`: vista previa en HTML con botón "Descargar PDF" (o aviso de materias incompletas).
  - `descargar`: `Pdf::loadView('alumno.boleta.pdf', $datos)->download("boleta_{$matricula}_{$periodo}.pdf")`; si está incompleta, regresa con el aviso.
- Envuelve la generación en `try-catch` y registra el error con `Log::error()`.

## Capa Vista — solicitar interfaces
El contenido de la boleta ya está definido arriba; falta el mockup de la pantalla previa y del PDF (**se definen más adelante**). La plantilla del PDF (`alumno/boleta/pdf.blade.php`) usa CSS en línea y tablas simples (dompdf no soporta flexbox ni grid) y no extiende el layout web.

## Criterios de aceptación
- El alumno descarga un PDF con su nombre, semestre, periodo, grupo, especialidad (si aplica), la calificación final de cada materia y el promedio general.
- Si faltan calificaciones, el sistema dice cuáles y no genera la boleta.
- Un alumno no puede descargar la boleta de otro.

## Preguntas abiertas (resolver en Fase 0)
1. Cómo se reducen a un decimal la final y el promedio general (redondear o truncar). Ver Plan 09.
2. ¿La boleta lleva logotipos, firmas o fecha de expedición? Por ahora no se incluyen; si se agregan, hay que pedir los archivos de imagen.
3. El formato de la escuela es de una boleta **parcial**; HU-14 pide la **final de semestre**. ¿Se generan también boletas por parcial en el futuro?
