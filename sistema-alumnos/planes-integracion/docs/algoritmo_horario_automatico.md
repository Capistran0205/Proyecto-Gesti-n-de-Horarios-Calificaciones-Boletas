# Algoritmo del armado automático del horario

Este documento explica cómo el sistema arma solo el horario de un grupo de **1.º a 4.º semestre**. Primero se presenta el algoritmo en **pseudocódigo** (una línea numerada por paso) y después una **explicación de cada línea**.

El código real está en [`app/Services/GeneradorHorario.php`](../../../app/Services/GeneradorHorario.php) y lo llama `HorarioGrupoController::generar()`. Cada procedimiento del pseudocódigo indica entre corchetes la función del código que representa.

---

## 1. Ideas básicas (para entender el pseudocódigo)

| Concepto | Qué significa |
|---|---|
| **Celda** | Un día y un bloque de la cuadrícula. Se escribe `día-bloque`; por ejemplo `3-5` es miércoles, bloque 5. Hay 5 días × 7 bloques = 35 celdas por grupo. |
| **Clase** | Una hora de una materia, con su docente y su aula, puesta en una celda. Cada clase vale 1 hora. |
| **Estado** | Una "foto" en memoria de lo que está ocupado: celdas del grupo, horas de cada docente, aulas ocupadas, etc. El algoritmo trabaja sobre **copias** del estado y solo guarda en la base de datos al final. |
| **Faltante** | Las horas que todavía le faltan a una materia (`horas_semana` menos las que ya tiene en el grupo). |
| **Candidatos** | Los docentes que podrían dar una materia en este grupo. |
| **Pendiente** | Una materia a la que no se le pudieron acomodar todas sus horas. Se reporta con el motivo para completarla a mano. |

**Reglas del horario que se respetan** (son las mismas de la captura manual, en `ValidadorHorario`):

| Regla | Qué exige |
|---|---|
| 1 | La celda del grupo está libre. |
| 2 | La materia corresponde al grupo (su semestre) y está activa. |
| 3 | El docente está activo y tiene registrada la materia. |
| 4 | El docente está disponible ese día y bloque. |
| 5 | El docente no tiene otra clase a esa hora en otro grupo del periodo. |
| 6 | El aula no está ocupada a esa hora por otro grupo del periodo. |
| 6 bis | Si el grupo tiene **aula fija** (`grupo.id_salon`), todas sus clases van en esa aula. |
| 7 | Un docente de tiempo completo (40 h) da como máximo 3 materias distintas. |
| 10 | En un grupo, cada materia la da un solo docente. |

Además, **solo en la generación automática**, el algoritmo nunca rebasa las horas de la materia (`horas_semana`) ni las horas de la plaza del docente (`horas_plaza`), de modo que no provoca los avisos 8 y 9.

---

## 2. Pseudocódigo

```text
PROCEDIMIENTO GenerarHorario(grupo, modo)            [controlador + GeneradorHorario::generar]
 1   SI el periodo ya terminó O el grupo es de especialidad (5.º/6.º) ENTONCES
 2       RECHAZAR con un mensaje y TERMINAR
 3   INICIAR TRANSACCIÓN
 4       crear el horario del grupo si no existe y BLOQUEARLO
 5       SI modo = "rehacer" ENTONCES borrar todas las clases del grupo
 6       materias ← materias activas del grupo (de su semestre), ordenadas por clave
 7       candidatos ← CandidatosPorMateria(grupo, materias)
 8       BLOQUEAR a los docentes candidatos (en orden de id) y al aula: SI el grupo tiene aula fija, solo esa;
         SI NO (grupo anterior a ese cambio), todas las aulas normales
 9       estado ← EstadoInicial(grupo)
10       PARA CADA materia:  faltan[materia] ← horas_semana − horas que ya tiene en el grupo  (solo si es > 0)
11       SI no falta ninguna ENTONCES  DEVOLVER (0 creadas, sin pendientes)
12       mejor ← MejorAcomodo(estado, faltan, materias, candidatos)
13       DEVOLVER Guardar(grupo, mejor, faltan)
14   CONFIRMAR TRANSACCIÓN

PROCEDIMIENTO CandidatosPorMateria(grupo, materias)  [candidatosPorMateria]
15   PARA CADA materia
16       activos   ← docentes ACTIVOS que tienen registrada la materia
17       asignados ← docentes que YA dan esa materia en este grupo
18       SI asignados no está vacío ENTONCES  candidatos[materia] ← asignados ∩ activos      (regla 10)
19       SI NO                                candidatos[materia] ← activos

PROCEDIMIENTO EstadoInicial(grupo)                   [estadoInicial]
20   PARA CADA clase que ya existe en TODOS los grupos del periodo
21       anotar: celda ocupada del docente, aula ocupada, horas del docente, materias del docente
22       SI la clase es de ESTE grupo ENTONCES
             anotar: celda ocupada del grupo, horas de la materia, horas de la materia por día,
                     clases del grupo por día, uso de cada aula

PROCEDIMIENTO MejorAcomodo(estado, faltan, materias, candidatos)   [mejorAcomodo]
23   ordenBase ← materias con faltante, de la más difícil a la más fácil
                 (menos candidatos primero; a igualdad, más horas faltantes primero)
24   mejor ← nada
25   PARA intento DESDE 0 HASTA 29
26       SI intento = 0 ENTONCES orden ← ordenBase
         SI NO                   orden ← ordenBase revuelto con semilla = intento
27       prueba ← COPIA de estado;  colocadas ← 0
28       PARA CADA materia EN orden
29           (prueba, horas, motivo) ← AcomodarMateria(prueba, materia, faltan[materia], candidatos[materia])
30           colocadas ← colocadas + horas;  SI hay motivo ENTONCES guardarlo para esa materia
31       SI mejor = nada O colocadas > mejor.colocadas ENTONCES  mejor ← (prueba, colocadas, motivos)
32       SI colocadas = total de horas faltantes ENTONCES  SALIR del ciclo
33   DEVOLVER mejor

PROCEDIMIENTO AcomodarMateria(estado, materia, faltan, candidatos)   [acomodarMateria]
34   SI no hay candidatos ENTONCES  DEVOLVER (estado sin cambios, 0 horas, motivo "ningún docente")
35   maxPorDia ← 2 SI la materia tiene más de 5 horas a la semana, SI NO 1
36   ordenar los candidatos: primero el que tenga más horas libres en su plaza
37   mejorDocente ← nada
38   PARA CADA docente EN candidatos
39       SI es de tiempo completo Y la materia es nueva para él Y ya da 3 materias ENTONCES
             anotar motivo;  PASAR al siguiente docente
40       prueba ← COPIA de estado;  colocadas ← 0
41       MIENTRAS colocadas < faltan
42           SI las horas del docente ≥ las horas de su plaza ENTONCES  marcar "sin plaza";  SALIR
43           celda ← SiguienteCelda(prueba, docente, materia, maxPorDia)
44           SI celda = nada ENTONCES  SALIR
45           prueba ← PonerClase(prueba, materia, docente, celda);  colocadas ← colocadas + 1
46       SI colocadas < faltan ENTONCES  anotar motivo (sin plaza, o no coinciden horarios)
47       SI mejorDocente = nada O colocadas > mejorDocente.colocadas ENTONCES  mejorDocente ← (prueba, colocadas)
48       SI colocadas = faltan ENTONCES  DEVOLVER (prueba, colocadas, sin motivo)
49   SI mejorDocente colocó al menos 1 hora ENTONCES  DEVOLVER (mejorDocente.prueba, mejorDocente.colocadas, motivos)
50   SI NO                                           DEVOLVER (estado sin cambios, 0 horas, motivos)

PROCEDIMIENTO SiguienteCelda(estado, docente, materia, maxPorDia)    [siguienteCelda]
51   dias ← los días 1 a 5, ordenados por: menos horas de esta materia ese día,
                                           luego menos clases del grupo ese día, luego número de día
52   PARA CADA dia EN dias
53       SI la materia ya tiene maxPorDia horas ese día ENTONCES  PASAR al siguiente día
54       PARA CADA bloque DE 1 A 7
55           SI la celda del grupo está ocupada, O el docente no está disponible,
             O el docente ya tiene clase a esa hora ENTONCES  PASAR al siguiente bloque
56           aula ← ElegirAula(estado, celda)
57           SI hay aula ENTONCES  DEVOLVER (dia, bloque, aula)
58   DEVOLVER nada

PROCEDIMIENTO ElegirAula(estado, celda)              [elegirAula]
       (la lista de aulas es SOLO el aula fija del grupo, si la tiene; si no, todas las normales)
59   PARA CADA aula que este grupo ya usa, de la más usada a la menos usada
60       SI está en la lista de aulas Y está libre en esa celda ENTONCES  DEVOLVERLA
61   PARA CADA aula de la lista (ordenadas por edificio y nombre)
62       SI está libre en esa celda ENTONCES  DEVOLVERLA
63   DEVOLVER nada

PROCEDIMIENTO PonerClase(estado, materia, docente, celda)            [ponerClase]
64   anotar en el estado: la celda del grupo, del docente y del aula como ocupadas;
     sumar 1 a las horas del docente, de la materia, de la materia ese día, del grupo ese día y del aula;
     agregar la materia a la lista de materias del docente
65   agregar la clase (materia, docente, aula, día, bloque) a la lista "nuevas"

PROCEDIMIENTO Guardar(grupo, mejor, faltan)          [guardar]
66   PARA CADA clase EN mejor.estado.nuevas
67       resultado ← ValidarClase(clase)            (reglas 1 a 7 y 10 de ValidadorHorario)
68       SI hay errores ENTONCES  anotar el primer error como motivo de esa materia;  PASAR a la siguiente clase
69       CREAR la clase en la base de datos;  faltan[materia] ← faltan[materia] − 1;  creadas ← creadas + 1
70   pendientes ← las materias con faltan > 0, cada una con su motivo (o uno genérico)
71   DEVOLVER (creadas, pendientes)
```

---

## 3. Explicación de cada línea

### Procedimiento `GenerarHorario` (líneas 1 a 14)

| Línea | Qué hace | Por qué |
|---|---|---|
| 1–2 | Antes de empezar se comprueba que el horario se pueda modificar (el periodo no ha terminado) y que el grupo sea de 1.º a 4.º semestre sin especialidad. Si no, se rechaza con un mensaje. | La generación automática solo aplica a tronco común; los grupos de especialidad se arman a mano. Esta revisión está en el controlador (`generar()`), con `GeneradorHorario::aplicaA()`. |
| 3 | Se abre una **transacción**: todo lo que sigue se guarda completo o no se guarda nada. | Si algo falla a la mitad, el horario no queda a medias. |
| 4 | Se crea el registro del horario del grupo si todavía no existe y se **bloquea** su fila en la base de datos. | El bloqueo impide que otra persona modifique el mismo horario mientras se genera. Es el mismo bloqueo que usa la captura manual, y siempre se toma primero (horario → docentes → aulas) para que dos procesos nunca se atoren entre sí. |
| 5 | En modo `rehacer` se borran todas las clases del grupo; en modo `completar` no se toca nada. | `rehacer` parte de la cuadrícula vacía; `completar` respeta lo que el administrador ya capturó. |
| 6 | Se obtienen las materias del grupo: activas, de su semestre y de tronco común, ordenadas por clave. | Son las únicas que se pueden poner en el horario (regla 2). |
| 7 | Se calculan los docentes candidatos de cada materia (ver líneas 15 a 19). | Hay que saber quién puede dar cada materia antes de acomodar. |
| 8 | Se bloquean los docentes candidatos (ordenados por id) y el aula: solo el aula fija del grupo si la tiene; si no (grupos anteriores), todas las aulas normales. | Para que otra captura simultánea no les asigne clases a la misma hora mientras se calcula. Ordenar por id evita bloqueos cruzados. |
| 9 | Se arma el estado inicial: lo que ya está ocupado en todo el periodo (ver líneas 20 a 22). | Sin esto no se podrían evitar choques de docente ni de aula. |
| 10 | Para cada materia se calcula cuántas horas le faltan: `horas_semana` menos las que ya tiene en el grupo. Solo se guardan las que faltan más de 0. | Así nunca se rebasan las horas de la materia (evita el aviso 8). Con `completar`, las clases ya capturadas descuentan; con `rehacer` el grupo parte de cero. |
| 11 | Si no falta ninguna hora, se termina sin hacer nada y se avisa que el horario ya estaba completo. | Por eso, correr `completar` dos veces seguidas no crea nada la segunda vez. |
| 12 | Se busca el mejor acomodo posible (líneas 23 a 33). | Es el corazón del algoritmo. Todavía no se guarda nada en la base de datos. |
| 13 | Se guardan las clases del mejor acomodo y se devuelve el resultado (líneas 66 a 71). | Solo en este paso se escribe en la base de datos. |
| 14 | Si todo salió bien, se confirma la transacción y se liberan los bloqueos. | — |

### Procedimiento `CandidatosPorMateria` (líneas 15 a 19)

| Línea | Qué hace | Por qué |
|---|---|---|
| 15 | Recorre cada materia del grupo. | El docente se decide materia por materia. |
| 16 | Busca los docentes **activos** que tienen la materia registrada en `docente_materia`. | Regla 3: un docente dado de baja o sin esa materia no puede recibir la clase. |
| 17 | Busca si la materia **ya tiene docente** en este grupo (por ejemplo, de clases capturadas a mano). | Para respetar la regla 10. |
| 18 | Si ya tiene docente, el único candidato es ese mismo docente (siempre que siga activo). | Regla 10: en un grupo, cada materia la da una sola persona. Si el docente asignado se dio de baja, la lista queda vacía y la materia quedará pendiente con una explicación. |
| 19 | Si nadie la da todavía, todos los docentes activos que la tienen registrada son candidatos. | El algoritmo elegirá uno solo (líneas 38 a 48). |

### Procedimiento `EstadoInicial` (líneas 20 a 22)

| Línea | Qué hace | Por qué |
|---|---|---|
| 20 | Lee todas las clases que ya existen en **todos** los grupos del periodo. | Los choques (reglas 5 y 6) dependen de lo que hacen los demás grupos, no solo este. |
| 21 | Por cada clase anota: la celda ocupada del docente, el aula ocupada a esa hora, cuántas horas lleva el docente en el periodo y qué materias distintas da. | Con esto se evitan choques de docente y de aula, se respeta la plaza y se controla el límite de 3 materias de tiempo completo (regla 7). |
| 22 | Si la clase es del grupo que se está armando, además anota las celdas ocupadas del grupo, las horas de cada materia (total y por día), las clases del grupo por día y qué aulas usa. | Sirve para no pisar celdas, repartir las materias en días distintos y preferir siempre el mismo salón. |

### Procedimiento `MejorAcomodo` (líneas 23 a 33)

El acomodo es **voraz**: coloca clases una por una tomando siempre la primera opción que cumple las reglas. Ese método es rápido pero el resultado depende del **orden** en que se acomodan las materias; por eso se prueban varios órdenes.

| Línea | Qué hace | Por qué |
|---|---|---|
| 23 | Se arma el orden base: las materias más difíciles primero, es decir, las que tienen menos docentes candidatos (y, a igualdad, más horas por acomodar). | Una materia con un solo docente posible tiene menos opciones; si se deja al final, es probable que ya no quede lugar. |
| 24 | Se prepara la variable `mejor`, vacía al inicio. | Guardará el intento que más horas acomode. |
| 25 | Se repite el proceso hasta 30 veces (intentos 0 a 29; `MAX_INTENTOS`). | Un solo orden puede dejar horas sin acomodar aunque con otro sí cupieran. |
| 26 | El primer intento usa el orden base; los demás **revuelven** ese orden con una semilla igual al número de intento. | Al usar semillas fijas, los intentos son siempre los mismos: dos corridas con los mismos datos dan el mismo horario. |
| 27 | Cada intento trabaja con una **copia** del estado y con el contador de horas colocadas en cero. | Así un intento fallido no daña a los demás ni a la base de datos. |
| 28–30 | Se acomoda cada materia en el orden elegido (líneas 34 a 50). Se suman las horas colocadas y, si una materia no se completó, se anota el motivo. | — |
| 31 | Si este intento colocó **más** horas que el mejor hasta ahora, se convierte en el mejor. | Un intento que empata no reemplaza al anterior (por eso se conserva el primero que alcanzó ese resultado). |
| 32 | Si ya se acomodaron todas las horas, se detiene el ciclo. | No tiene sentido seguir buscando cuando el horario ya está completo. |
| 33 | Se devuelve el mejor intento. | Aún no se ha escrito nada en la base de datos. |

### Procedimiento `AcomodarMateria` (líneas 34 a 50)

| Línea | Qué hace | Por qué |
|---|---|---|
| 34 | Si no hay candidatos, devuelve el estado sin cambios y el motivo "ningún docente activo puede darla". | La materia queda pendiente con una explicación clara. |
| 35 | Define el máximo de horas de esa materia por día: 1, o 2 si la materia tiene más de 5 horas a la semana. | Reparte la materia a lo largo de la semana (una materia de 5 horas queda de lunes a viernes). |
| 36 | Ordena a los candidatos: primero el que tiene más horas libres en su plaza. | Si hay varios docentes, se prefiere al que más holgura tiene. |
| 37 | Prepara `mejorDocente`, vacío al inicio. | Si ningún docente completa la materia, se usará el que más horas haya logrado colocar. |
| 38 | Prueba a cada candidato, uno por uno. | La regla 10 exige que **un solo** docente dé toda la materia, así que se prueba con cada uno por separado y no se mezclan. |
| 39 | Si el docente es de tiempo completo, la materia es nueva para él y ya da 3 materias distintas, se descarta y se anota el motivo. | Regla 7. |
| 40 | Se parte de una copia del estado, con 0 horas colocadas. | Cada docente se prueba desde el mismo punto de partida. |
| 41 | Se repite mientras falten horas por colocar. | Se coloca una clase a la vez. |
| 42 | Si el docente ya completó las horas de su plaza, se detiene y se marca "sin plaza". | Evita el aviso 9 (rebasar la plaza). Las horas del docente incluyen las que tiene en **todos** los grupos. |
| 43 | Se busca la siguiente celda posible (líneas 51 a 58). | Aquí se aplican las reglas 1, 4, 5 y 6. |
| 44 | Si no hay celda posible, se detiene. | Ya no cabe una hora más con ese docente. |
| 45 | Se coloca la clase en el estado (líneas 64 y 65) y se suma una hora colocada. | Aún en memoria. |
| 46 | Si no se completaron las horas, se anota por qué: no hay plaza, o no coinciden la disponibilidad del docente, una celda libre y un aula libre. | Ese texto es el que se mostrará al administrador. |
| 47 | Si este docente colocó más horas que los anteriores, se vuelve el mejor. | Así, si nadie completa, se aprovecha al que más aporta. |
| 48 | Si el docente completó todas las horas, se devuelve de inmediato. | No hace falta probar a los demás. |
| 49 | Si ningún docente completó la materia pero el mejor sí colocó al menos 1 hora, se queda con ese resultado parcial y los motivos. | Se guarda lo posible y las horas restantes se reportan como pendientes. |
| 50 | Si nadie colocó nada, el estado queda sin cambios. | — |

### Procedimiento `SiguienteCelda` (líneas 51 a 58)

| Línea | Qué hace | Por qué |
|---|---|---|
| 51 | Ordena los días: primero los que tienen **menos horas de esa materia**, luego los que tienen menos clases del grupo, y por último el número de día. | Reparte las materias por toda la semana y mantiene parejos los días. |
| 52 | Recorre los días en ese orden. | — |
| 53 | Si la materia ya tiene el máximo de horas ese día, se pasa al siguiente. | Cumple el reparto de línea 35. |
| 54 | Dentro del día recorre los bloques del 1 al 7. | Toma siempre el primer bloque libre que sirva, por lo que las clases tienden a quedar en las primeras horas. |
| 55 | Descarta la celda si el grupo ya tiene clase ahí (regla 1), si el docente no está disponible (regla 4) o si el docente ya tiene clase a esa hora en otro grupo (regla 5). | Las tres condiciones deben cumplirse a la vez. |
| 56 | Busca un aula libre a esa hora (líneas 59 a 63). | Regla 6. |
| 57 | Si hay aula, devuelve día, bloque y aula. | Ya se encontró un lugar. |
| 58 | Si no se encontró ninguna celda en toda la semana, devuelve "nada". | La materia no cabe con ese docente. |

### Procedimiento `ElegirAula` (líneas 59 a 63)

| Línea | Qué hace | Por qué |
|---|---|---|
| 59–60 | Primero intenta con las aulas que **este grupo ya usa**, de la más usada a la menos usada, siempre que estén en la lista de aulas y libres en esa celda. | Se busca que el grupo quede, en lo posible, siempre en el mismo salón. |
| 61–62 | Si no, toma la primera aula de la lista que esté libre, ordenada por edificio y nombre. | Es una elección sencilla y repetible. |
| 63 | Si no hay ninguna libre, devuelve "nada" y esa celda no sirve. | Regla 6 (choque de aula). Las aulas especiales (laboratorios, talleres) no se usan en la generación automática. |

**Con aula fija** la lista de aulas tiene **una sola aula** (la del grupo): el generador ya no "busca" aula, solo comprueba que esa aula esté libre en la celda. Como ningún otro grupo nuevo del periodo puede tener la misma aula, esa comprobación solo falla por clases de grupos anteriores al aula fija (que llevan aula por clase); en ese caso la celda se salta y, si faltan horas, el motivo dice que el aula del grupo no está libre. "Rehacer" borra solo las clases del grupo y su aula no cambia.

### Procedimiento `PonerClase` (líneas 64 y 65)

| Línea | Qué hace | Por qué |
|---|---|---|
| 64 | Actualiza la copia del estado: marca como ocupadas la celda del grupo, la del docente y la del aula; suma una hora al docente, a la materia, a la materia en ese día, al grupo en ese día y al aula; y anota la materia entre las del docente. | Para que las siguientes clases del mismo intento vean esa ocupación y no choquen con ella. |
| 65 | Agrega la clase a la lista `nuevas`. | Es la lista de clases que se guardarán al final si este intento resulta el mejor. |

### Procedimiento `Guardar` (líneas 66 a 71)

| Línea | Qué hace | Por qué |
|---|---|---|
| 66 | Recorre las clases propuestas por el mejor intento. | Es el único momento en que se escribe en la base de datos. |
| 67 | Cada clase se revisa **otra vez** con el validador oficial del horario (`ValidadorHorario::validarClase`). | El validador sigue siendo la autoridad: si el generador tuviera un error, no se guardaría una clase inválida. |
| 68 | Si el validador encuentra un error, esa clase no se guarda y su primer error queda como motivo de la materia. | En condiciones normales esto no ocurre, porque el generador ya respetó las mismas reglas; es una red de seguridad. |
| 69 | Si no hay errores, se crea la clase, se descuenta una hora del faltante de la materia y se cuenta como creada. | — |
| 70 | Al final se arma la lista de pendientes: las materias con horas sin acomodar, cada una con su motivo (o un texto genérico). | Es lo que la pantalla muestra al administrador. |
| 71 | Se devuelve el número de clases creadas y los pendientes. | El controlador lo convierte en el mensaje ("Se agregaron N clases…") y actualiza la cuadrícula. |

---

## 4. Ejemplo corto

Grupo **1°A** (periodo vigente), modo `rehacer`. Tiene 3 materias de 5 horas: CAL1, CNETYT1 y PROB_EST.

1. Se borran las clases del grupo y faltan 5 + 5 + 5 = **15 horas**.
2. Candidatos: CAL1 tiene 3 docentes, CNETYT1 tiene 2 y PROB_EST tiene 3. El orden base empieza por CNETYT1 (la que menos opciones tiene).
3. Para cada materia se prueba a un docente a la vez. Con el que cabe, se colocan sus 5 horas, **una por día**, en el primer bloque que cumple todas las reglas (celda libre, docente disponible y sin choques, aula libre).
4. Si con ese orden caben las 15 horas, el ciclo se detiene; si no, se prueban otros órdenes (hasta 30 intentos) y se conserva el que más horas colocó.
5. Cada clase se vuelve a validar y se guarda. En la prueba con los datos actuales, el resultado fue: **15 clases creadas, sin pendientes**.

---

## 5. Límites conocidos

- **No busca el mejor horario posible**, solo uno válido. Es un método voraz con reintentos; si existe una solución muy difícil de encontrar, puede dejar horas pendientes aunque otra combinación hubiera cabido.
- **Reparto de máximo 1 hora por día** (2 si la materia tiene más de 5 horas). Si el docente solo está disponible pocos días, una materia de 5 horas puede quedar incompleta aunque haya horas libres en esos días (se reportará como pendiente).
- **Un solo docente por materia** en el grupo (regla 10). Si un docente solo cubre parte de las horas, esas se guardan y el resto queda pendiente; al correr `completar` otra vez, solo ese mismo docente puede dar la materia.
- **Aulas:** los grupos nuevos tienen aula fija (normal) y todas sus clases van en ella. Solo los grupos anteriores al aula fija buscan aula normal libre celda por celda. Las aulas especiales (laboratorios, talleres) no se usan en la generación automática.
- **Tiempo:** en la prueba más exigente (7 materias, 35 horas), tardó unos 2.5 segundos con 30 intentos.
- **Los grupos de especialidad (5.º y 6.º)** y cualquier ajuste fino siguen haciéndose a mano en la cuadrícula.
