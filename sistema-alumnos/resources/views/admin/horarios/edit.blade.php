@extends('layouts.panel')

@section('titulo', 'Horario del grupo ' . $grupo->nombre_grupo)
@section('titulo-errores', 'No se pudo completar la operación')

@php
    $dias = config('horario.dias');

    // Todos los datos que necesita la cuadrícula para funcionar: direcciones para guardar, días, filas de horas, clases actuales, materias y aulas. Las clases se guardan sin recargar la pantalla
    $configuracion = [
        // Si el periodo ya terminó, la cuadrícula es solo de consulta
        'editable' => $editable,
        'token' => csrf_token(),
        'periodo' => $grupo->id_periodo,
        // Grupo que se está armando: sirve para saber qué materias ya tienen docente en este grupo
        'grupo' => $grupo->id,
        'semestre' => $grupo->semestre,
        'urls' => [
            'clases' => route('admin.horarios.clases.store', $grupo),
            'clase' => route('admin.horarios.clases.update', [$grupo, 0]), // el 0 del final es un marcador: la pantalla lo cambia por el número de la clase que se edita
            'docentes' => route('admin.horarios.docentes-disponibles'),
            // Generación automática del horario (solo grupos de 1.º a 4.º semestre)
            'generar' => route('admin.horarios.generar', $grupo),
        ],
        'dias' => array_keys($dias),
        'filas' => \App\Models\DetalleHorarioGrupo::filasDeLaCuadricula(),
        // Clases que el grupo ya tiene, por día y bloque
        'cuadricula' => (object) $cuadricula,
        // Horas asignadas y requeridas de cada materia
        'resumen' => $resumen,
        // Materias que se pueden elegir y aulas disponibles, solo con los datos que usa la pantalla
        'materias' => $materias
            ->map(fn($m) => ['id' => $m->id, 'clave' => $m->clave, 'nombre' => $m->nombre])
            ->values(),
        'salones' => $salones
            ->map(fn($s) => ['id' => $s->id, 'texto' => "{$s->edificio} · {$s->descripcion}"])
            ->values(),
        // Aula fija del grupo (vacía en los grupos anteriores a ese cambio): si existe, el panel no pide aula y todas las clases van en ella
        'salonFijo' => $grupo->salon ? ['id' => $grupo->salon->id, 'texto' => $grupo->salon->etiqueta] : null,
        'nombresDias' => $dias,
        // Celdas reservadas para las opciones de CA/FL ("día-bloque"): no se asignan clases del grupo en ellas
        'reservadas' => $celdasReservadas,
    ];
@endphp

@section('contenido')
    {{-- Programa de la cuadrícula (hecho con Alpine). Recuerda lo que se está haciendo en pantalla y se comunica con el servidor para guardar, cambiar o vaciar clases sin recargar la página --}}
    <script>
        // Recibe la configuración preparada arriba (c) y devuelve lo que la pantalla necesita recordar y hacer
        window.horarioGrupo = function(c) {
            return {
                // LO QUE LA PANTALLA RECUERDA: si se puede editar, las filas de horas, los días, las clases actuales y el resumen de horas
                editable: c.editable,
                filas: c.filas,
                dias: c.dias,
                nombresDias: c.nombresDias,
                cuadricula: c.cuadricula,
                resumen: c.resumen,
                // Estado del panel lateral: inactivo (no se eligió nada), asignar (celda vacía) o modificar (celda con clase)
                modo: 'inactivo', // 'inactivo' | 'asignar' | 'modificar'
                seleccion: null, // { dia, bloque }
                // Número de la clase abierta en el panel (vacío si la celda es nueva)
                claseId: null,
                // Lo que la persona va eligiendo en el panel: materia, docente y aula
                form: {
                    materia: '',
                    docente: '',
                    salon: ''
                },
                // Lista de docentes que pueden dar la materia elegida
                docentes: [],
                // Docente que ya da la materia elegida en este grupo ({ id, nombre }); vacío si nadie la da todavía. Si existe, solo él puede elegirse
                docenteAsignado: null,
                cargandoDocentes: false,
                // Mensajes del servidor: errores (impiden guardar), avisos (no lo impiden) y mensaje de éxito
                errores: [],
                avisos: [],
                exito: '',
                // Indica que se está esperando respuesta del servidor (evita guardar dos veces)
                guardando: false,
                confirmandoVaciar: false,
                // Generación automática: si se está generando, si se pidió confirmar "rehacer desde cero" y el resultado de la última generación
                generando: false,
                confirmandoRehacer: false,
                resultadoGeneracion: null, // { ok, mensaje, pendientes: [{ id_materia, clave, nombre, faltan, motivo }] }

                // FUNCIONES DE APOYO: buscar la clase de una celda, darle color según la materia, saber si la celda está seleccionada y armar los textos del panel
                reservadas: c.reservadas,
                celda(dia, bloque) {
                    return (this.cuadricula[dia] || {})[bloque] || null;
                },
                // ¿La celda está reservada para CA/FL? Sus clases de grupo (si quedó alguna de antes) se pueden mover o vaciar, pero no se asignan nuevas
                esReservada(dia, bloque) {
                    return this.reservadas.includes(dia + '-' + bloque);
                },
                color(celda) {
                    return 'color-' + (celda.id_materia % 6);
                },
                esSeleccion(dia, bloque) {
                    return !!this.seleccion && this.seleccion.dia === dia && this.seleccion.bloque === bloque;
                },
                filaDelBloque(bloque) {
                    return this.filas.find(f => f.tipo === 'bloque' && f.numero === bloque);
                },
                subtituloPanel() {
                    if (!this.seleccion) return '';
                    const fila = this.filaDelBloque(this.seleccion.bloque);
                    return this.nombresDias[this.seleccion.dia] + ' · Bloque ' + this.seleccion.bloque + ' · ' + fila
                        .inicio + ' – ' + fila.fin;
                },
                // Etiqueta del estado del horario: sin horario, completo o incompleto
                estadoHorario() {
                    if (this.resumen.clases === 0) return {
                        texto: 'Sin horario',
                        clase: 'neutra'
                    };
                    return this.resumen.completo ? {
                        texto: 'Completo',
                        clase: 'activo'
                    } : {
                        texto: 'Incompleto',
                        clase: 'aviso'
                    };
                },
                // Texto y color de cada materia en "Horas por materia": completa, faltan N o sobran N
                etiquetaMateria(m) {
                    return m.estado === 'completa' ? 'Completa' : (m.estado === 'faltan' ? 'Faltan ' + (-m.diferencia) :
                        'Sobran ' + m.diferencia);
                },
                claseMateria(m) {
                    return m.estado === 'completa' ? 'activo' : (m.estado === 'faltan' ? 'aviso' : 'baja');
                },

                // Materias que se pueden elegir. Si la clase abierta tiene una materia dada de baja, se agrega a la lista para que se siga viendo
                get materiasOpciones() {
                    const lista = c.materias.slice();
                    const actual = this.claseId ? this.celdaActual() : null;
                    if (actual && !lista.some(m => m.id === actual.id_materia)) {
                        lista.push({
                            id: actual.id_materia,
                            clave: actual.materia_clave,
                            nombre: actual.materia_nombre
                        });
                    }
                    return lista;
                },
                salones: c.salones,
                // Aula fija del grupo, si la tiene ({ id, texto }); con ella no se elige aula en el panel
                salonFijo: c.salonFijo,
                celdaActual() {
                    return this.seleccion ? this.celda(this.seleccion.dia, this.seleccion.bloque) : null;
                },
                // El botón Guardar solo se activa cuando ya se eligieron materia y docente (y aula, si el grupo no tiene aula fija)
                puedeGuardar() {
                    return this.form.materia && this.form.docente && (this.salonFijo || this.form.salon) && !this
                        .guardando;
                },

                // Borra los mensajes del panel
                limpiarMensajes() {
                    this.errores = [];
                    this.avisos = [];
                    this.exito = '';
                    this.confirmandoVaciar = false;
                },

                // Al pulsar una celda: si tiene clase, se abre para modificarla; si está vacía, para asignarla. Después se pide la lista de docentes
                seleccionar(dia, bloque) {
                    if (!this.editable) return;
                    this.limpiarMensajes();
                    this.seleccion = {
                        dia: dia,
                        bloque: bloque
                    };
                    const celda = this.celda(dia, bloque);

                    if (celda) {
                        this.modo = 'modificar';
                        this.claseId = celda.id;
                        this.form = {
                            materia: String(celda.id_materia),
                            docente: String(celda.id_docente),
                            salon: String(celda.id_salon)
                        };
                    } else {
                        this.modo = 'asignar';
                        this.claseId = null;
                        this.form = {
                            materia: '',
                            docente: '',
                            salon: ''
                        };
                    }
                    this.cargarDocentes();
                },

                // Cierra el panel lateral y borra lo que se había elegido
                cerrar() {
                    this.modo = 'inactivo';
                    this.seleccion = null;
                    this.claseId = null;
                    this.docentes = [];
                    this.docenteAsignado = null;
                    this.limpiarMensajes();
                },

                // Al cambiar la materia se borra el docente elegido (puede que no imparta la nueva) y se vuelve a pedir la lista de docentes
                alCambiarMateria() {
                    this.form.docente = '';
                    return this.cargarDocentes();
                },

                // Pide al servidor los docentes que pueden dar la materia, con su situación en este día y bloque (disponible, ocupado o no disponible).
                // Se le manda también el grupo: si la materia ya la da un docente en este grupo, el servidor devuelve solo a ese docente
                async cargarDocentes() {
                    this.docentes = [];
                    this.docenteAsignado = null;
                    if (!this.form.materia || !this.seleccion) return;

                    const parametros = new URLSearchParams({
                        materia: this.form.materia,
                        dia: this.seleccion.dia,
                        bloque: this.seleccion.bloque,
                        periodo: c.periodo,
                        grupo: c.grupo,
                    });
                    if (this.claseId) parametros.set('ignorar', this.claseId);

                    this.cargandoDocentes = true;
                    try {
                        const respuesta = await fetch(c.urls.docentes + '?' + parametros.toString(), {
                            headers: {
                                'Accept': 'application/json'
                            }
                        });
                        if (respuesta.ok) {
                            const datos = await respuesta.json();
                            this.docentes = datos.docentes;
                            this.docenteAsignado = datos.docente_asignado || null;
                        }
                    } catch (error) {
                        // Sin lista no se puede elegir docente; se puede reintentar cambiando la materia
                    }
                    this.cargandoDocentes = false;

                    // Si la materia ya tiene docente en el grupo y todavía no se eligió ninguno, se elige solo ese docente para ahorrar un paso
                    if (this.docenteAsignado && !this.form.docente && this.docentes.some(d => d.id === this
                            .docenteAsignado.id)) {
                        this.form.docente = String(this.docenteAsignado.id);
                    }

                    // Si se está editando una clase, su docente siempre aparece en la lista, aunque ya no pueda impartirla
                    const actual = this.celdaActual();
                    if (actual && this.form.docente === String(actual.id_docente) && !this.docentes.some(d =>
                            String(d.id) === this.form.docente)) {
                        this.docentes.push({
                            id: actual.id_docente,
                            nombre: actual.docente_nombre,
                            estado: 'actual',
                            horas_asignadas: null,
                            horas_plaza: null
                        });
                    }
                },

                // Envía una petición al servidor (con el permiso de seguridad de la página) y devuelve su respuesta
                peticion(metodo, url, cuerpo) {
                    return fetch(url, {
                        method: metodo,
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': c.token
                        },
                        body: cuerpo ? JSON.stringify(cuerpo) : undefined,
                    });
                },

                // Saca de la respuesta del servidor los mensajes de error para mostrarlos en el panel
                extraerErrores(datos, estado) {
                    if (datos.errores && datos.errores.length) return datos.errores;
                    if (datos.errors) return Object.values(datos.errors).flat();
                    return [datos.message || ('No se pudo completar la operación (código ' + estado + ').')];
                },

                // Pone (o quita) una clase en la cuadrícula sin recargar la página
                ponerCelda(dia, bloque, clase) {
                    const copia = Object.assign({}, this.cuadricula);
                    copia[dia] = Object.assign({}, copia[dia] || {});
                    if (clase) {
                        copia[dia][bloque] = clase;
                    } else {
                        delete copia[dia][bloque];
                    }
                    this.cuadricula = copia;
                },

                // Guarda la clase. Si el servidor la acepta, actualiza la celda y las horas; si hay errores, los muestra en el panel
                async guardar() {
                    if (!this.puedeGuardar()) return;
                    this.guardando = true;
                    this.errores = [];
                    this.avisos = [];
                    this.exito = '';

                    const cuerpo = {
                        id_materia: this.form.materia,
                        id_docente: this.form.docente
                    };
                    // Con aula fija no se manda aula: el servidor usa la del grupo
                    if (!this.salonFijo) cuerpo.id_salon = this.form.salon;
                    let url = c.urls.clases;
                    let metodo = 'POST';
                    // Una clase que ya existía se actualiza; una clase nueva se crea y lleva también su día y su bloque
                    if (this.claseId) {
                        url = c.urls.clase.replace(/0$/, this.claseId);
                        metodo = 'PUT';
                    } else {
                        cuerpo.dia_semana = this.seleccion.dia;
                        cuerpo.bloque = this.seleccion.bloque;
                    }

                    try {
                        const respuesta = await this.peticion(metodo, url, cuerpo);
                        const datos = await respuesta.json().catch(() => ({}));

                        // Si el servidor aceptó: se actualizan la celda, el resumen de horas y los avisos (los avisos no impiden que la clase quede guardada)
                        if (respuesta.ok) {
                            this.ponerCelda(this.seleccion.dia, this.seleccion.bloque, datos.clase);
                            this.resumen = datos.resumen;
                            this.claseId = datos.clase.id;
                            this.modo = 'modificar';
                            this.avisos = datos.avisos || [];
                            this.exito = this.avisos.length ? '' : 'Clase guardada.';
                            this.cargarDocentes();
                        } else {
                            this.errores = this.extraerErrores(datos, respuesta.status);
                        }
                    } catch (error) {
                        this.errores = ['No se pudo conectar con el servidor. Inténtalo de nuevo.'];
                    }
                    this.guardando = false;
                },

                // Vacía la celda: pide al servidor quitar la clase del horario del grupo
                async vaciar() {
                    this.guardando = true;
                    this.errores = [];
                    this.avisos = [];
                    this.exito = '';

                    try {
                        const respuesta = await this.peticion('DELETE', c.urls.clase.replace(/0$/, this.claseId));
                        const datos = await respuesta.json().catch(() => ({}));

                        // Si el servidor aceptó: se quita la clase de la celda, se actualiza el resumen de horas y se cierra el panel
                        if (respuesta.ok) {
                            this.ponerCelda(this.seleccion.dia, this.seleccion.bloque, null);
                            this.resumen = datos.resumen;
                            this.cerrar();
                            this.exito = 'La celda quedó vacía.';
                        } else {
                            this.errores = this.extraerErrores(datos, respuesta.status);
                        }
                    } catch (error) {
                        this.errores = ['No se pudo conectar con el servidor. Inténtalo de nuevo.'];
                    }
                    this.guardando = false;
                    this.confirmandoVaciar = false;
                },

                // Genera el horario automáticamente. modo: 'completar' (respeta las clases que ya hay) o 'rehacer' (las quita y genera todo de nuevo).
                // Al terminar se actualizan la cuadrícula y el resumen, y se muestra cuántas clases se agregaron y qué horas quedaron pendientes
                async generar(modo) {
                    if (this.generando) return;
                    this.generando = true;
                    this.confirmandoRehacer = false;
                    this.resultadoGeneracion = null;
                    this.cerrar();

                    try {
                        const respuesta = await this.peticion('POST', c.urls.generar, {
                            modo: modo
                        });
                        const datos = await respuesta.json().catch(() => ({}));

                        if (respuesta.ok) {
                            this.cuadricula = datos.cuadricula;
                            this.resumen = datos.resumen;
                            this.resultadoGeneracion = {
                                ok: true,
                                mensaje: datos.message,
                                pendientes: datos.pendientes || []
                            };
                        } else {
                            this.resultadoGeneracion = {
                                ok: false,
                                mensaje: this.extraerErrores(datos, respuesta.status).join(' '),
                                pendientes: []
                            };
                        }
                    } catch (error) {
                        this.resultadoGeneracion = {
                            ok: false,
                            mensaje: 'No se pudo conectar con el servidor. Inténtalo de nuevo.',
                            pendientes: []
                        };
                    }
                    this.generando = false;
                },
            };
        };
    </script>

    {{-- Pantalla del horario de un grupo. Todo lo que está dentro usa el programa de arriba: la cuadrícula, el panel lateral y el resumen de horas. La tecla Esc cierra el panel --}}
    <div class="pagina" x-data="horarioGrupo(@js($configuracion))" @keydown.escape.window="cerrar()">
        {{-- Título con el estado del horario (se actualiza solo) y las horas asignadas del total --}}
        <div class="pagina-encabezado">
            <div>
                <p class="migas"> <a href="{{ route('panel.administrador') }}">Panel Administrador </a>› <a
                        href="{{ route('admin.horarios.index') }}">Horarios</a> › {{ $grupo->nombre_grupo }}</p>
                <div class="hor-titulo">
                    <h1>Horario del grupo {{ $grupo->nombre_grupo }}</h1>
                    <span class="insignia" :class="estadoHorario().clase" x-text="estadoHorario().texto"></span>
                </div>
                <p class="encabezado-subtitulo">
                    Periodo {{ $grupo->periodo->rango_corto }} · Semestre
                    {{ $grupo->semestre }}{{ $grupo->especialidad ? ' · ' . $grupo->especialidad->descripcion : '' }}{{ $grupo->salon ? ' · Aula ' . $grupo->salon->etiqueta : '' }}
                    ·
                    <span x-text="resumen.clases"></span> de <span x-text="resumen.requeridas"></span> horas asignadas
                </p>
            </div>
            <div class="encabezado-acciones">
                {{-- Botones: ver el horario como lo ve el alumno y volver a la lista --}}
                <a href="{{ route('admin.horarios.alumno', $grupo) }}" class="btn btn-borde">Ver como lo ve el alumno</a>
                <a href="{{ route('admin.horarios.index') }}" class="btn btn-borde">Volver al listado</a>
            </div>
        </div>

        {{-- Aviso cuando el periodo ya terminó: el horario solo se puede consultar --}}
        @unless ($editable)
            <div class="aviso advertencia">El periodo {{ $grupo->periodo->nombre }} ya terminó: su horario es solo de consulta
                y no se puede modificar.</div>
        @endunless

        {{-- Generación automática (solo grupos de 1.º a 4.º semestre). "Completar lo que falta" respeta las clases actuales; "Rehacer desde cero" las quita y genera todo de nuevo (pide confirmación). Después todo se puede ajustar a mano con el panel lateral --}}
        @if ($generable)
            <section class="hor-tarjeta" style="margin-bottom: 1rem">
                <h2>Generar horario automáticamente</h2>
                @if ($grupo->tieneAulaFija())
                    <p class="ayuda" style="margin-top: 0">El sistema acomoda las horas que le faltan a cada materia
                        respetando la disponibilidad de los docentes, los choques de docente, las horas de cada plaza y un
                        solo docente por materia en el grupo. Todas las clases se dan en el aula del grupo
                        ({{ $grupo->salon->etiqueta }}). Lo que no se pueda acomodar se indica aquí y se completa a mano.
                    </p>
                @else
                    <p class="ayuda" style="margin-top: 0">El sistema acomoda las horas que le faltan a cada materia
                        respetando la disponibilidad de los docentes, los choques de docente y de aula, las horas de cada
                        plaza y un solo docente por materia en el grupo. Lo que no se pueda acomodar se indica aquí y se
                        completa a mano.</p>
                @endif

                <div class="hor-acciones-panel">
                    <button type="button" class="btn btn-primario" :disabled="generando"
                        @click="generar('completar')">Completar lo que falta</button>
                    <template x-if="!confirmandoRehacer">
                        <button type="button" class="btn btn-borde" :disabled="generando"
                            @click="confirmandoRehacer = true">Rehacer desde cero</button>
                    </template>
                </div>

                {{-- Confirmación antes de quitar las clases actuales del grupo --}}
                <template x-if="confirmandoRehacer">
                    <div class="aviso advertencia" style="margin-top: .8rem">
                        <p style="margin: 0 0 .5rem"
                            x-text="'Se quitarán las ' + resumen.clases + ' clases actuales del grupo y se generará el horario de nuevo. ¿Continuar?'">
                        </p>
                        <button type="button" class="btn btn-peligro" :disabled="generando"
                            @click="generar('rehacer')">Sí, rehacer</button>
                        <button type="button" class="btn btn-borde" @click="confirmandoRehacer = false">No</button>
                    </div>
                </template>

                <p class="ayuda" x-show="generando">Generando el horario…</p>

                {{-- Resultado: cuántas clases se agregaron y, si quedaron horas sin acomodar, qué materias y por qué --}}
                <template x-if="resultadoGeneracion">
                    <div :class="resultadoGeneracion.ok ? (resultadoGeneracion.pendientes.length ? 'aviso advertencia' :
                        'aviso exito') : 'aviso error'"
                        style="margin-top: .8rem">
                        <strong x-text="resultadoGeneracion.mensaje"></strong>
                        <ul x-show="resultadoGeneracion.pendientes.length > 0" style="margin: .5rem 0 0">
                            <template x-for="p in resultadoGeneracion.pendientes" :key="p.id_materia">
                                <li
                                    x-text="p.clave + ' · ' + p.nombre + ': faltan ' + p.faltan + (p.faltan === 1 ? ' hora. ' : ' horas. ') + p.motivo">
                                </li>
                            </template>
                        </ul>
                    </div>
                </template>
            </section>
        @elseif ($editable)
            <p class="ayuda">El horario de los grupos de especialidad se arma a mano, celda por celda.</p>
        @endif

        {{-- Distribución de la pantalla: a la izquierda la cuadrícula; a la derecha el panel de captura y el resumen de horas --}}
        <div class="hor-layout">
            {{-- Cuadrícula semanal: 5 días × 7 bloques, con los descansos como filas fijas --}}
            <div>
                <div class="hor-contenedor">
                    <table class="hor-tabla">
                        <thead>
                            <tr>
                                <th class="hor-col-hora">Hora</th>
                                @foreach ($dias as $nombreDia)
                                    <th>{{ $nombreDia }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            {{-- Se dibuja una fila por cada bloque de clase y por cada descanso --}}
                            <template x-for="fila in filas" :key="fila.clave">
                                <tr :class="fila.tipo === 'descanso' ? 'hor-descanso' : ''">
                                    <td class="hor-hora">
                                        <strong x-show="fila.tipo === 'bloque'" x-text="'Bloque ' + fila.numero"></strong>
                                        <span x-text="fila.inicio + ' – ' + fila.fin"></span>
                                    </td>
                                    <template x-if="fila.tipo === 'descanso'">
                                        <td colspan="5">Descanso</td>
                                    </template>
                                    {{-- En cada bloque hay una celda por día. Pulsarla abre el panel lateral. Si tiene clase muestra la clave de la materia, el docente y el aula; si no, dice "+ Asignar" --}}
                                    <template x-for="dia in (fila.tipo === 'bloque' ? dias : [])" :key="dia">
                                        <td>
                                            <button type="button" class="hor-celda"
                                                :class="[celda(dia, fila.numero) ? color(celda(dia, fila.numero)) : (
                                                        esReservada(dia, fila.numero) ? 'reservada' : 'vacia'),
                                                    esReservada(dia, fila.numero) && celda(dia, fila.numero) ?
                                                    'reservada-con-clase' : '', esSeleccion(dia, fila.numero) ?
                                                    'seleccionada' : '', editable ? '' : 'solo-lectura'
                                                ]"
                                                :disabled="(!editable && !celda(dia, fila.numero)) || generando || (esReservada(
                                                    dia, fila.numero) && !celda(dia, fila.numero))"
                                                :title="esReservada(dia, fila.numero) ? (celda(dia, fila.numero) ?
                                                    'Clase dentro del bloque reservado para CA/FL: conviene moverla' :
                                                    'Reservada para currículum ampliado y formación laboral') : ''"
                                                :aria-label="nombresDias[dia] + ', bloque ' + fila.numero"
                                                @click="seleccionar(dia, fila.numero)">
                                                <template x-if="celda(dia, fila.numero)">
                                                    <span style="display: block">
                                                        <strong x-text="celda(dia, fila.numero).materia_clave"></strong>
                                                        <span class="secundario"
                                                            x-text="celda(dia, fila.numero).docente_corto"
                                                            :title="celda(dia, fila.numero).docente_nombre"></span>
                                                        <span class="secundario"
                                                            x-text="celda(dia, fila.numero).salon_edificio + ' · ' + celda(dia, fila.numero).salon_descripcion"></span>
                                                    </span>
                                                </template>
                                                <template x-if="!celda(dia, fila.numero)">
                                                    <span
                                                        x-text="esReservada(dia, fila.numero) ? 'CA/FL' : (editable ? '+ Asignar' : '—')"></span>
                                                </template>
                                            </button>
                                        </td>
                                    </template>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
                {{-- Solo los semestres con bloque reservado (1.º, 3.º y 5.º) --}}
                @if (count($celdasReservadas) > 0)
                    <div class="hor-leyenda">
                        <span><i class="reservada"></i> Celdas reservadas para currículum ampliado y formación laboral: aquí
                            no se asignan clases del grupo.</span>
                    </div>
                @endif
            </div>

            <div class="hor-lateral">
                {{-- Panel lateral para asignar o modificar la clase de la celda elegida (solo aparece si el periodo permite cambios) --}}
                @if ($editable)
                    <section class="hor-panel" :class="modo === 'inactivo' ? 'inactivo' : ''" aria-live="polite">
                        {{-- Mensaje inicial, cuando todavía no se ha elegido ninguna celda --}}
                        <div x-show="modo === 'inactivo'">
                            <h2>Captura de clases</h2>
                            <div class="aviso exito" x-show="exito" x-text="exito" style="margin-top: .8rem"></div>
                            <p class="ayuda" style="margin-top: .4rem">Elige una celda del horario para asignar o cambiar
                                su clase. Aquí se abrirá un panel con la materia y el
                                docente{{ $grupo->tieneAulaFija() ? '' : ' y el aula' }}. Los descansos no se asignan.</p>
                        </div>

                        {{-- Formulario de la clase: aparece al elegir una celda --}}
                        <div x-show="modo !== 'inactivo'" x-cloak>
                            <div class="hor-panel-encabezado">
                                <div>
                                    <h2 x-text="modo === 'modificar' ? 'Modificar clase' : 'Asignar clase'"></h2>
                                    <p x-text="subtituloPanel()"></p>
                                </div>
                                <button type="button" class="btn btn-borde" @click="cerrar()">Cerrar</button>
                            </div>

                            {{-- Mensajes del servidor: errores en rojo (la clase no se guardó), avisos en amarillo (se guardó, pero conviene revisar) y mensaje de éxito --}}
                            <div class="aviso error" x-show="errores.length > 0">
                                <strong class="hor-aviso-titulo">No se guardó la clase</strong>
                                <ul><template x-for="error in errores" :key="error">
                                        <li x-text="error"></li>
                                    </template></ul>
                            </div>
                            <div class="aviso advertencia" x-show="avisos.length > 0">
                                <strong class="hor-aviso-titulo">Clase guardada, con avisos</strong>
                                <ul><template x-for="aviso in avisos" :key="aviso">
                                        <li x-text="aviso"></li>
                                    </template></ul>
                                <p class="nota-pequena" style="margin: .5rem 0 0">Estos avisos no bloquean: la clase quedó
                                    guardada.</p>
                            </div>
                            <div class="aviso exito" x-show="exito" x-text="exito"></div>

                            {{-- Materia: solo las del semestre del grupo (y de su especialidad, en 5.º y 6.º) --}}
                            <div class="campo-grupo">
                                <label class="etiqueta" for="clase_materia">Materia <span
                                        style="color: #b4261b">*</span></label>
                                <select class="entrada" id="clase_materia" x-model="form.materia"
                                    @change="alCambiarMateria()">
                                    <option value="">Elige una materia del semestre {{ $grupo->semestre }}</option>
                                    <template x-for="m in materiasOpciones" :key="m.id">
                                        <option :value="String(m.id)" x-text="m.clave + ' · ' + m.nombre"
                                            :selected="String(m.id) === form.materia"></option>
                                    </template>
                                </select>
                            </div>

                            {{-- Docente: se elige de una lista que aparece al escoger la materia. Cada docente indica si está disponible, ocupado en otro grupo o fuera de su disponibilidad, y cuántas horas lleva de su plaza. Los no disponibles se pueden elegir, pero el servidor los rechaza al guardar. Si la materia ya la da un docente en este grupo, solo aparece él, porque en un grupo cada materia la da una sola persona --}}
                            <div class="campo-grupo">
                                <span class="etiqueta">Docente <span style="color: #b4261b">*</span></span>
                                <p class="ayuda" x-show="!form.materia" style="margin-top: 0">Elige primero la materia:
                                    aquí aparecerán los docentes que pueden impartirla, con su disponibilidad en este día y
                                    bloque.</p>
                                <p class="ayuda" x-show="form.materia && cargandoDocentes" style="margin-top: 0">
                                    Buscando docentes…</p>
                                {{-- Aviso cuando la materia ya tiene docente en este grupo: explica por qué solo se puede elegir a esa persona (o, si ya no puede recibir clases, qué hacer) --}}
                                <p class="ayuda" x-show="docenteAsignado && !cargandoDocentes && docentes.length > 0"
                                    style="margin-top: 0"
                                    x-text="'Esta materia ya la imparte ' + docenteAsignado?.nombre + ' en este grupo, por eso solo puede elegirse a ese docente.'">
                                </p>
                                <p class="ayuda" x-show="docenteAsignado && !cargandoDocentes && docentes.length === 0"
                                    style="margin-top: 0"
                                    x-text="'Esta materia ya la imparte ' + docenteAsignado?.nombre + ' en este grupo, pero ya no puede recibir más clases (está dado de baja o ya no tiene la materia registrada). Para asignar a otro docente, vacía primero las demás clases de esta materia en el grupo.'">
                                </p>
                                <p class="ayuda"
                                    x-show="form.materia && !cargandoDocentes && docentes.length === 0 && !docenteAsignado"
                                    style="margin-top: 0">Ningún docente activo tiene esta materia entre las que puede
                                    impartir.</p>
                                <template x-for="d in docentes" :key="d.id">
                                    <button type="button" class="hor-docente"
                                        :class="form.docente === String(d.id) ? 'seleccionado' : ''"
                                        @click="form.docente = String(d.id)">
                                        <strong x-text="d.nombre"></strong>
                                        <span class="linea">
                                            <span class="insignia activo"
                                                x-show="d.estado === 'disponible'">Disponible</span>
                                            <span class="insignia aviso" x-show="d.estado === 'ocupado'"
                                                x-text="'Ocupado en ' + d.grupo_ocupado + ' a esta hora'"></span>
                                            <span class="insignia neutra" x-show="d.estado === 'no_disponible'">No
                                                disponible a esta hora</span>
                                            <small x-show="d.horas_plaza !== null"
                                                x-text="d.horas_asignadas + ' de ' + d.horas_plaza + ' h de plaza'"></small>
                                        </span>
                                    </button>
                                </template>
                            </div>

                            {{-- Aula donde se dará la clase. Si el grupo tiene aula fija no se elige: se muestra la del grupo (solo lectura) y el servidor la usa siempre.
                             Los grupos anteriores al aula fija conservan el selector --}}
                            @if ($grupo->tieneAulaFija())
                                <div class="campo-grupo">
                                    <label class="etiqueta" for="clase_salon">Aula del grupo</label>
                                    <input class="entrada" type="text" id="clase_salon"
                                        value="{{ $grupo->salon->etiqueta }}" disabled>
                                    <p class="ayuda">Todas las clases de este grupo se dan en esta aula.</p>
                                </div>
                            @else
                                <div class="campo-grupo">
                                    <label class="etiqueta" for="clase_salon">Aula <span
                                            style="color: #b4261b">*</span></label>
                                    <select class="entrada" id="clase_salon" x-model="form.salon">
                                        <option value="">Elige un aula</option>
                                        <template x-for="s in salones" :key="s.id">
                                            <option :value="String(s.id)" x-text="s.texto"
                                                :selected="String(s.id) === form.salon"></option>
                                        </template>
                                    </select>
                                    @if ($salones->isEmpty())
                                        <p class="ayuda">Aún no hay aulas registradas: pide al SuperUsuario que las
                                            registre.</p>
                                    @endif
                                </div>
                            @endif

                            {{-- Botones del panel: guardar (se activa cuando están los datos obligatorios) y, si la celda ya tiene clase, vaciar la celda con una confirmación --}}
                            <div class="hor-acciones-panel">
                                <button type="button" class="btn btn-primario" :disabled="!puedeGuardar()"
                                    @click="guardar()"
                                    x-text="modo === 'modificar' ? 'Guardar cambios' : 'Guardar clase'"></button>

                                <template x-if="modo === 'modificar' && !confirmandoVaciar">
                                    <button type="button" class="btn btn-vaciar" :disabled="guardando"
                                        @click="confirmandoVaciar = true">Vaciar celda</button>
                                </template>
                                <template x-if="modo === 'modificar' && confirmandoVaciar">
                                    <div>
                                        <p class="nota-pequena" style="margin: 0 0 .5rem">¿Vaciar esta celda? La clase se
                                            quita del horario del grupo.</p>
                                        <button type="button" class="btn btn-peligro" :disabled="guardando"
                                            @click="vaciar()">Sí, vaciar</button>
                                        <button type="button" class="btn btn-borde"
                                            @click="confirmandoVaciar = false">No</button>
                                    </div>
                                </template>
                            </div>
                            <p class="ayuda">Los errores impiden guardar. Los avisos de horas (materia o plaza del
                                docente) se muestran, pero la clase se guarda.</p>
                        </div>
                    </section>
                @endif

                {{-- Resumen de horas por materia: cuántas horas lleva cada materia contra las que necesita (completa, faltan o sobran) y el total del grupo --}}
                <section class="hor-tarjeta">
                    <h2>Horas por materia</h2>
                    <p class="ayuda" style="margin: 0 0 .6rem">Asignadas / requeridas por semana</p>
                    <template x-for="m in resumen.materias" :key="m.id">
                        <div class="hor-materia">
                            <div><strong x-text="m.clave"></strong><small x-text="m.nombre"></small></div>
                            <div class="horas">
                                <span x-text="m.asignadas + ' / ' + m.requeridas"></span><br>
                                <span class="insignia" :class="claseMateria(m)" x-text="etiquetaMateria(m)"></span>
                            </div>
                        </div>
                    </template>
                    <p class="ayuda" x-show="resumen.materias.length === 0">Este grupo aún no tiene materias que le
                        correspondan.</p>
                    <div class="hor-total"><span>Total</span><span
                            x-text="resumen.clases + ' / ' + resumen.requeridas"></span></div>
                </section>
            </div>
        </div>
    </div>
@endsection
