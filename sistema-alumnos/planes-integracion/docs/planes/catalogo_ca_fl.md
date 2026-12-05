# Catálogo de opciones de CA y FL (extraído de los Excel del plantel)

Fuentes: `Copia de CARGAS 26-27.xlsx` (hoja CARGAS, semestres 1.º, 3.º y 5.º) y `Copia de Horario 26-27 AMRV ARCHIVO DE IMPRESION.xlsx` (hojas Grupos y Docentes). Este catálogo alimenta la tabla `opcion_ca_fl` (Plan 13). Estado: **borrador por validar con el PO**.

## 1. Currículum ampliado (tipo 3), 1.º semestre: 2 h por semana

Son 13 opciones. Varonil y femenil aparecen como opciones separadas en la hoja Grupos, así que se registran por separado.

| # | Nombre de la opción | Código del plantel | Docente en Cargas 26-27 | Observación |
|---|---|---|---|---|
| 1 | Artes plásticas | AC03 | Lic. Rocío Rebollar | |
| 2 | Bandas marciales | AC04 | Lic. Dayán Rodríguez | No está en la lista de docentes |
| 3 | Creación literaria | AC07 | Lic. Arlet Escobar | |
| 4 | Danza | AC10 | Lic. Israel Cueto | |
| 5 | Música | AC11 | Isaí Acosta | |
| 6 | Fútbol varonil | sin código | Profr. José Jaime Reyes Kim | |
| 7 | Fútbol femenil | sin código | Profr. José Jaime Reyes Kim | |
| 8 | Tochito bandera | sin código | Mtra. Roxana Landa Castellanos | Solo aparece en Cargas, no en Grupos |
| 9 | Taekwondo | sin código | Mtra. Patricia Ortiz Valdés | Solo en Cargas; docente fuera de la lista y con la nota "servicio social" |
| 10 | Básquetbol varonil | DR03 | Profr. Salvador Trad | Docente fuera de la lista |
| 11 | Básquetbol femenil | DR03 | Prof. Sergio López | |
| 12 | Voleibol varonil | DR12 | Prof. Camacho (o suplente) | Docente fuera de la lista; en Grupos no tiene docente |
| 13 | Voleibol femenil | DR12 | Prof. Andros Estrada | |

## 2. Formación laboral (tipo 4), desde 3.º semestre: 7 h por semana

Son 11 opciones. La clave numérica es la del plantel.

| # | Nombre de la opción | Código | Docente 3.º | Docente 5.º |
|---|---|---|---|---|
| 1 | Administración | 01 | Lic. Amilcar Rodríguez | Lic. Amilcar Rodríguez |
| 2 | Comunicación | 04 | Mtra. Yukari Morales | Donaji Figueroa Velásquez |
| 3 | Contabilidad | 05 | María Elena Segovia Montini | Mtra. Ileana Hurtado Rosas |
| 4 | Dibujo arquitectónico y de construcción | 07 | Arq. Rafael Vega | Arq. Rafael Vega Jaimes |
| 5 | Diseño gráfico | 08 | Lic. Itzel Vargas | Lic. Itzel Vargas |
| 6 | Interpretación y traducción del idioma inglés | 13 | Lic. Félix Barrera | Lic. Félix Barrera |
| 7 | Laboratorista clínico | 15 | M.V.Z. Martín Moreno | M.V.Z. Martín Moreno |
| 8 | Mecánica dental | 18 | Mtra. Mercedes Belda | Mtra. Mercedes Belda |
| 9 | Tecnologías de la información y la comunicación | 24 | Lic. Adriana Ahumada | Lic. Adriana Ahumada |
| 10 | Tramitación aduanal | 25 | Lic. Gabriel E. Jiménez | No aparece |
| 11 | Turismo | 26 | Lic. Ingrid Couttolenc | Mtra. Leticia Gámez |

Tramitación aduanal solo está en la hoja Grupos de 3.º; Cargas trae 10 opciones. Se incluye en el catálogo hasta que el PO confirme. El docente cambia entre 3.º y 5.º en tres opciones, lo que confirma que el docente va en la oferta de cada semestre y no en la opción.

## 3. Materias de grupo con nombre de CA: tronco común (tipo 1)

Decisión del PO (5-dic): estas materias se imparten por grupo, con docente distinto en cada grupo, y se clasifican como **tronco común (tipo 1)**. No entran en `opcion_ca_fl` ni llevan `id_opcion`.

| Materia | Semestre | Horas | Clave en el horario |
|---|---|---|---|
| Práctica y colaboración ciudadana | 1.º | 2 | C.A.PYCC |
| Currículum ampliado: Educación para la salud | 3.º | 2 | CA3 EPS |
| Activación deportiva | 3.º | 1 | CA III AD |
| Educación integral en sexualidad y género | 5.º | 2 | EIESYG |
| Activación deportiva | 5.º | 1 | CA5 AD |

Falta ver los semestres pares (2.º, 4.º y 6.º), que no están en estos archivos.

## 4. Hallazgo de los horarios: bloque común reservado

En la hoja Grupos, todos los grupos de un semestre llevan las opciones en **las mismas celdas**:

- 1.º, clave CA1: lunes 17:50–19:30 (bloques 4 y 5) en los grupos A a F. El grupo G no trae esa celda.
- 3.º, clave CDFLB3: lunes 17:50, 18:40 y 19:40; martes 15:50 y 16:40; miércoles 15:00 y 15:50 (7 h) en los seis grupos.
- 5.º, clave CDFLB5: martes 18:40, 19:40 y 20:30; miércoles 17:50 y 18:40; jueves 19:40 y 20:30 (7 h) en los seis grupos.

Así, mientras la opción se imparta dentro de ese bloque, **no puede chocar con el horario del grupo** (RN-CAFL-17, por confirmar).

## 5. Docentes de las opciones que no están en `Docentes Horas Perfil.xlsx`

Para abrir una oferta el docente debe estar registrado y tener la materia en `docente_materia`. Faltan en la lista: Dayán Rodríguez (Bandas marciales), Salvador Trad (Básquetbol varonil), Patricia Ortiz Valdés (Taekwondo) y Camacho (Voleibol varonil). El resto de los docentes de CA y FL sí están.

## 6. Carga inicial propuesta (seeder)

```sql
INSERT INTO opcion_ca_fl (tipo, nombre) VALUES
 (3, 'Artes plásticas'), (3, 'Bandas marciales'), (3, 'Creación literaria'),
 (3, 'Danza'), (3, 'Música'), (3, 'Fútbol varonil'), (3, 'Fútbol femenil'),
 (3, 'Tochito bandera'), (3, 'Taekwondo'), (3, 'Básquetbol varonil'),
 (3, 'Básquetbol femenil'), (3, 'Voleibol varonil'), (3, 'Voleibol femenil'),
 (4, 'Administración'), (4, 'Comunicación'), (4, 'Contabilidad'),
 (4, 'Dibujo arquitectónico y de construcción'), (4, 'Diseño gráfico'),
 (4, 'Interpretación y traducción del idioma inglés'), (4, 'Laboratorista clínico'),
 (4, 'Mecánica dental'), (4, 'Tecnologías de la información y la comunicación'),
 (4, 'Tramitación aduanal'), (4, 'Turismo');
```

Materias por opción:
- **CA:** una por opción en 1.º (2 h). Si el PO confirma que la opción se cursa también en 2.º, otra en 2.º (pregunta 1 del Plan 13).
- **FL:** una por opción en cada semestre de 3.º a 6.º (7 h).
- Áreas disciplinares nuevas: "Currículum ampliado" y "Formación laboral".
- Clave sugerida: `CA-<código>-<semestre>` y `FL-<código>-<semestre>` (por ejemplo `FL-08-3`). Para las opciones de CA sin código se usa uno corto propio (FUV, FUF, TOB, TKD).
- Las materias de grupo de la sección 3 se cargan como tipo 1 con su área disciplinar, sin `id_opcion`.
