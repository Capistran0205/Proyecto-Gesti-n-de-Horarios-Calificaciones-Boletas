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
        'semestre' => $grupo->semestre,
        'urls' => [
            'clases' => route('admin.horarios.clases.store', $grupo),
            'clase' => route('admin.horarios.clases.update', [$grupo, 0]), // el 0 del final es un marcador: la pantalla lo cambia por el número de la clase que se edita
            'docentes' => route('admin.horarios.docentes-disponibles'),
        ],
        'dias' => array_keys($dias),
        'filas' => \App\Models\DetalleHorarioGrupo::filasDeLaCuadricula(),
        // Clases que el grupo ya tiene, por día y bloque
        'cuadricula' => (object) $cuadricula,
        // Horas asignadas y requeridas de cada materia
        'resumen' => $resumen,
        // Materias que se pueden elegir y aulas disponibles, solo con los datos que usa la pantalla
        'materias' => $materias->map(fn ($m) => ['id' => $m->id, 'clave' => $m->clave, 'nombre' => $m->nombre])->values(),
        'salones' => $salones->map(fn ($s) => ['id' => $s->id, 'texto' => "{$s->edificio} · {$s->descripcion}"])->values(),
        'nombresDias' => $dias,
    ];
@endphp

@section('contenido')
{{-- Programa de la cuadrícula (hecho con Alpine). Recuerda lo que se está haciendo en pantalla y se comunica con el servidor para guardar, cambiar o vaciar clases sin recargar la página --}}
<script>
    // Recibe la configuración preparada arriba (c) y devuelve lo que la pantalla necesita recordar y hacer
    window.horarioGrupo = function (c) {
        return {
            // LO QUE LA PANTALLA RECUERDA: si se puede editar, las filas de horas, los días, las clases actuales y el resumen de horas
            editable: c.editable,
            filas: c.filas,
            dias: c.dias,
            nombresDias: c.nombresDias,
            cuadricula: c.cuadricula,
            resumen: c.resumen,
            // Estado del panel lateral: inactivo (no se eligió nada), asignar (celda vacía) o modificar (celda con clase)
            modo: 'inactivo',          // 'inactivo' | 'asignar' | 'modificar'
            seleccion: null,           // { dia, bloque }
            // Número de la clase abierta en el panel (vacío si la celda es nueva)
            claseId: null,
            // Lo que la persona va eligiendo en el panel: materia, docente y aula
            form: { materia: '', docente: '', salon: '' },
            // Lista de docentes que pueden dar la materia elegida
            docentes: [],
            cargandoDocentes: false,
            // Mensajes del servidor: errores (impiden guardar), avisos (no lo impiden) y mensaje de éxito
            errores: [],
            avisos: [],
            exito: '',
            // Indica que se está esperando respuesta del servidor (evita guardar dos veces)
            guardando: false,
            confirmandoVaciar: false,

            // FUNCIONES DE APOYO: buscar la clase de una celda, darle color según la materia, saber si la celda está seleccionada y armar los textos del panel
            celda(dia, bloque) { return (this.cuadricula[dia] || {})[bloque] || null; },
            color(celda) { return 'color-' + (celda.id_materia % 6); },
            esSeleccion(dia, bloque) { return !!this.seleccion && this.seleccion.dia === dia && this.seleccion.bloque === bloque; },
            filaDelBloque(bloque) { return this.filas.find(f => f.tipo === 'bloque' && f.numero === bloque); },
            subtituloPanel() {
                if (!this.seleccion) return '';
                const fila = this.filaDelBloque(this.seleccion.bloque);
                return this.nombresDias[this.seleccion.dia] + ' · Bloque ' + this.seleccion.bloque + ' · ' + fila.inicio + ' – ' + fila.fin;
            },
            // Etiqueta del estado del horario: sin horario, completo o incompleto
            estadoHorario() {
                if (this.resumen.clases === 0) return { texto: 'Sin horario', clase: 'neutra' };
                return this.resumen.completo ? { texto: 'Completo', clase: 'activo' } : { texto: 'Incompleto', clase: 'aviso' };
            },
            // Texto y color de cada materia en "Horas por materia": completa, faltan N o sobran N
            etiquetaMateria(m) {
                return m.estado === 'completa' ? 'Completa' : (m.estado === 'faltan' ? 'Faltan ' + (-m.diferencia) : 'Sobran ' + m.diferencia);
            },
            claseMateria(m) { return m.estado === 'completa' ? 'activo' : (m.estado === 'faltan' ? 'aviso' : 'baja'); },

            // Materias que se pueden elegir. Si la clase abierta tiene una materia dada de baja, se agrega a la lista para que se siga viendo
            get materiasOpciones() {
                const lista = c.materias.slice();
                const actual = this.claseId ? this.celdaActual() : null;
                if (actual && !lista.some(m => m.id === actual.id_materia)) {
                    lista.push({ id: actual.id_materia, clave: actual.materia_clave, nombre: actual.materia_nombre });
                }
                return lista;
            },
            salones: c.salones,
            celdaActual() { return this.seleccion ? this.celda(this.seleccion.dia, this.seleccion.bloque) : null; },
            // El botón Guardar solo se activa cuando ya se eligieron materia, docente y aula
            puedeGuardar() { return this.form.materia && this.form.docente && this.form.salon && !this.guardando; },

            // Borra los mensajes del panel
            limpiarMensajes() { this.errores = []; this.avisos = []; this.exito = ''; this.confirmandoVaciar = false; },

            // Al pulsar una celda: si tiene clase, se abre para modificarla; si está vacía, para asignarla. Después se pide la lista de docentes
            seleccionar(dia, bloque) {
                if (!this.editable) return;
                this.limpiarMensajes();
                this.seleccion = { dia: dia, bloque: bloque };
                const celda = this.celda(dia, bloque);

                if (celda) {
                    this.modo = 'modificar';
                    this.claseId = celda.id;
                    this.form = { materia: String(celda.id_materia), docente: String(celda.id_docente), salon: String(celda.id_salon) };
                } else {
                    this.modo = 'asignar';
                    this.claseId = null;
                    this.form = { materia: '', docente: '', salon: '' };
                }
                this.cargarDocentes();
            },

            // Cierra el panel lateral y borra lo que se había elegido
            cerrar() {
                this.modo = 'inactivo';
                this.seleccion = null;
                this.claseId = null;
                this.docentes = [];
                this.limpiarMensajes();
            },

            // Al cambiar la materia se borra el docente elegido (puede que no imparta la nueva) y se vuelve a pedir la lista de docentes
            alCambiarMateria() {
                this.form.docente = '';
                return this.cargarDocentes();
            },

            // Pide al servidor los docentes que pueden dar la materia, con su situación en este día y bloque (disponible, ocupado o no disponible)
            async cargarDocentes() {
                this.docentes = [];
                if (!this.form.materia || !this.seleccion) return;

                const parametros = new URLSearchParams({
                    materia: this.form.materia, dia: this.seleccion.dia, bloque: this.seleccion.bloque, periodo: c.periodo,
                });
                if (this.claseId) parametros.set('ignorar', this.claseId);

                this.cargandoDocentes = true;
                try {
                    const respuesta = await fetch(c.urls.docentes + '?' + parametros.toString(), { headers: { 'Accept': 'application/json' } });
                    if (respuesta.ok) this.docentes = (await respuesta.json()).docentes;
                } catch (error) {
                    // Sin lista no se puede elegir docente; se puede reintentar cambiando la materia
                }
                this.cargandoDocentes = false;

                // Si se está editando una clase, su docente siempre aparece en la lista, aunque ya no pueda impartirla
                const actual = this.celdaActual();
                if (actual && this.form.docente === String(actual.id_docente) && !this.docentes.some(d => String(d.id) === this.form.docente)) {
                    this.docentes.push({ id: actual.id_docente, nombre: actual.docente_nombre, estado: 'actual', horas_asignadas: null, horas_plaza: null });
                }
            },

            // Envía una petición al servidor (con el permiso de seguridad de la página) y devuelve su respuesta
            peticion(metodo, url, cuerpo) {
                return fetch(url, {
                    method: metodo,
                    headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': c.token },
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
                if (clase) { copia[dia][bloque] = clase; } else { delete copia[dia][bloque]; }
                this.cuadricula = copia;
            },

            // Guarda la clase. Si el servidor la acepta, actualiza la celda y las horas; si hay errores, los muestra en el panel
            async guardar() {
                if (!this.puedeGuardar()) return;
                this.guardando = true;
                this.errores = []; this.avisos = []; this.exito = '';

                const cuerpo = { id_materia: this.form.materia, id_docente: this.form.docente, id_salon: this.form.salon };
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
                this.errores = []; this.avisos = []; this.exito = '';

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
        };
    };
</script>

{{-- Pantalla del horario de un grupo. Todo lo que está dentro usa el programa de arriba: la cuadrícula, el panel lateral y el resumen de horas. La tecla Esc cierra el panel --}}
<div class="pagina" x-data="horarioGrupo(@js($configuracion))" @keydown.escape.window="cerrar()">
    {{-- Título con el estado del horario (se actualiza solo) y las horas asignadas del total --}}
    <div class="pagina-encabezado">
        <div>
            <p class="migas">Panel Administrador › <a href="{{ route('admin.horarios.index') }}">Horarios</a> › {{ $grupo->nombre_grupo }}</p>
            <div class="hor-titulo">
                <h1>Horario del grupo {{ $grupo->nombre_grupo }}</h1>
                <span class="insignia" :class="estadoHorario().clase" x-text="estadoHorario().texto"></span>
            </div>
            <p class="encabezado-subtitulo">
                Periodo {{ $grupo->periodo->rango_corto }} · Semestre {{ $grupo->semestre }}{{ $grupo->especialidad ? ' · ' . $grupo->especialidad->descripcion : '' }} ·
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
        <div class="aviso advertencia">El periodo {{ $grupo->periodo->nombre }} ya terminó: su horario es solo de consulta y no se puede modificar.</div>
    @endunless

    {{-- Distribución de la pantalla: a la izquierda la cuadrícula; a la derecha el panel de captura y el resumen de horas --}}
    <div class="hor-layout">
        {{-- Cuadrícula semanal: 5 días × 7 bloques, con los descansos como filas fijas --}}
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
                            <template x-if="fila.tipo === 'descanso'"><td colspan="5">Descanso</td></template>
                            {{-- En cada bloque hay una celda por día. Pulsarla abre el panel lateral. Si tiene clase muestra la clave de la materia, el docente y el aula; si no, dice "+ Asignar" --}}
                            <template x-for="dia in (fila.tipo === 'bloque' ? dias : [])" :key="dia">
                                <td>
                                    <button type="button" class="hor-celda"
                                            :class="[celda(dia, fila.numero) ? color(celda(dia, fila.numero)) : 'vacia', esSeleccion(dia, fila.numero) ? 'seleccionada' : '', editable ? '' : 'solo-lectura']"
                                            :disabled="!editable && !celda(dia, fila.numero)"
                                            :aria-label="nombresDias[dia] + ', bloque ' + fila.numero"
                                            @click="seleccionar(dia, fila.numero)">
                                        <template x-if="celda(dia, fila.numero)">
                                            <span style="display: block">
                                                <strong x-text="celda(dia, fila.numero).materia_clave"></strong>
                                                <span class="secundario" x-text="celda(dia, fila.numero).docente_corto" :title="celda(dia, fila.numero).docente_nombre"></span>
                                                <span class="secundario" x-text="celda(dia, fila.numero).salon_edificio + ' · ' + celda(dia, fila.numero).salon_descripcion"></span>
                                            </span>
                                        </template>
                                        <template x-if="!celda(dia, fila.numero)">
                                            <span x-text="editable ? '+ Asignar' : '—'"></span>
                                        </template>
                                    </button>
                                </td>
                            </template>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <div class="hor-lateral">
            {{-- Panel lateral para asignar o modificar la clase de la celda elegida (solo aparece si el periodo permite cambios) --}}
            @if ($editable)
                <section class="hor-panel" :class="modo === 'inactivo' ? 'inactivo' : ''" aria-live="polite">
                    {{-- Mensaje inicial, cuando todavía no se ha elegido ninguna celda --}}
                    <div x-show="modo === 'inactivo'">
                        <h2>Captura de clases</h2>
                        <div class="aviso exito" x-show="exito" x-text="exito" style="margin-top: .8rem"></div>
                        <p class="ayuda" style="margin-top: .4rem">Elige una celda del horario para asignar o cambiar su clase. Aquí se abrirá un panel con la materia, el docente y el aula. Los descansos no se asignan.</p>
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
                            <ul><template x-for="error in errores" :key="error"><li x-text="error"></li></template></ul>
                        </div>
                        <div class="aviso advertencia" x-show="avisos.length > 0">
                            <strong class="hor-aviso-titulo">Clase guardada, con avisos</strong>
                            <ul><template x-for="aviso in avisos" :key="aviso"><li x-text="aviso"></li></template></ul>
                            <p class="nota-pequena" style="margin: .5rem 0 0">Estos avisos no bloquean: la clase quedó guardada.</p>
                        </div>
                        <div class="aviso exito" x-show="exito" x-text="exito"></div>

                        {{-- Materia: solo las del semestre del grupo (y de su especialidad, en 5.º y 6.º) --}}
                        <div class="campo-grupo">
                            <label class="etiqueta" for="clase_materia">Materia <span style="color: #b4261b">*</span></label>
                            <select class="entrada" id="clase_materia" x-model="form.materia" @change="alCambiarMateria()">
                                <option value="">Elige una materia del semestre {{ $grupo->semestre }}</option>
                                <template x-for="m in materiasOpciones" :key="m.id">
                                    <option :value="String(m.id)" x-text="m.clave + ' · ' + m.nombre" :selected="String(m.id) === form.materia"></option>
                                </template>
                            </select>
                        </div>

                        {{-- Docente: se elige de una lista que aparece al escoger la materia. Cada docente indica si está disponible, ocupado en otro grupo o fuera de su disponibilidad, y cuántas horas lleva de su plaza. Los no disponibles se pueden elegir, pero el servidor los rechaza al guardar --}}
                        <div class="campo-grupo">
                            <span class="etiqueta">Docente <span style="color: #b4261b">*</span></span>
                            <p class="ayuda" x-show="!form.materia" style="margin-top: 0">Elige primero la materia: aquí aparecerán los docentes que pueden impartirla, con su disponibilidad en este día y bloque.</p>
                            <p class="ayuda" x-show="form.materia && cargandoDocentes" style="margin-top: 0">Buscando docentes…</p>
                            <p class="ayuda" x-show="form.materia && !cargandoDocentes && docentes.length === 0" style="margin-top: 0">Ningún docente activo tiene esta materia entre las que puede impartir.</p>
                            <template x-for="d in docentes" :key="d.id">
                                <button type="button" class="hor-docente" :class="form.docente === String(d.id) ? 'seleccionado' : ''" @click="form.docente = String(d.id)">
                                    <strong x-text="d.nombre"></strong>
                                    <span class="linea">
                                        <span class="insignia activo" x-show="d.estado === 'disponible'">Disponible</span>
                                        <span class="insignia aviso" x-show="d.estado === 'ocupado'" x-text="'Ocupado en ' + d.grupo_ocupado + ' a esta hora'"></span>
                                        <span class="insignia neutra" x-show="d.estado === 'no_disponible'">No disponible a esta hora</span>
                                        <small x-show="d.horas_plaza !== null" x-text="d.horas_asignadas + ' de ' + d.horas_plaza + ' h de plaza'"></small>
                                    </span>
                                </button>
                            </template>
                        </div>

                        {{-- Aula donde se dará la clase --}}
                        <div class="campo-grupo">
                            <label class="etiqueta" for="clase_salon">Aula <span style="color: #b4261b">*</span></label>
                            <select class="entrada" id="clase_salon" x-model="form.salon">
                                <option value="">Elige un aula</option>
                                <template x-for="s in salones" :key="s.id">
                                    <option :value="String(s.id)" x-text="s.texto" :selected="String(s.id) === form.salon"></option>
                                </template>
                            </select>
                            @if ($salones->isEmpty())
                                <p class="ayuda">Aún no hay aulas registradas: regístralas en el módulo de aulas.</p>
                            @endif
                        </div>

                        {{-- Botones del panel: guardar (se activa cuando están los tres datos) y, si la celda ya tiene clase, vaciar la celda con una confirmación --}}
                        <div class="hor-acciones-panel">
                            <button type="button" class="btn btn-primario" :disabled="!puedeGuardar()" @click="guardar()" x-text="modo === 'modificar' ? 'Guardar cambios' : 'Guardar clase'"></button>

                            <template x-if="modo === 'modificar' && !confirmandoVaciar">
                                <button type="button" class="btn btn-vaciar" :disabled="guardando" @click="confirmandoVaciar = true">Vaciar celda</button>
                            </template>
                            <template x-if="modo === 'modificar' && confirmandoVaciar">
                                <div>
                                    <p class="nota-pequena" style="margin: 0 0 .5rem">¿Vaciar esta celda? La clase se quita del horario del grupo.</p>
                                    <button type="button" class="btn btn-peligro" :disabled="guardando" @click="vaciar()">Sí, vaciar</button>
                                    <button type="button" class="btn btn-borde" @click="confirmandoVaciar = false">No</button>
                                </div>
                            </template>
                        </div>
                        <p class="ayuda">Los errores impiden guardar. Los avisos de horas (materia o plaza del docente) se muestran, pero la clase se guarda.</p>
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
                <p class="ayuda" x-show="resumen.materias.length === 0">Este grupo aún no tiene materias que le correspondan.</p>
                <div class="hor-total"><span>Total</span><span x-text="resumen.clases + ' / ' + resumen.requeridas"></span></div>
            </section>
        </div>
    </div>
</div>
@endsection
