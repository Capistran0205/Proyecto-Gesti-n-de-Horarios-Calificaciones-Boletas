@extends('layouts.panel')

@section('titulo', 'Horario de ' . $oferta->materia->nombre)
@section('titulo-errores', 'No se guardó el horario')

@php
    $dias = config('horario.dias');
    $materia = $oferta->materia;
    $esCa = $materia->tipo === \App\Models\OpcionCaFl::TIPO_CA;

    // Todo lo que necesita la cuadrícula. Si el guardado falló por un error, se conservan las celdas y el aula que se habían elegido
    $configuracion = [
        'editable' => $editable,
        'filas' => $filas,
        'dias' => array_keys($dias),
        'nombresDias' => $dias,
        // null: el semestre no tiene bloque reservado y cualquier celda sirve
        'permitidas' => $celdasPermitidas,
        'marcadas' => array_values(old('celdas', $celdasActuales)),
        'aula' => (string) old('id_salon', $aulaActual ?? ''),
        'ocupacion' => (object) $ocupacion,
        'aulas' => $aulas,
        'horas' => $materia->horas_semana,
        'nombreMateria' => $materia->nombre,
    ];
@endphp

@section('contenido')
    {{-- Horario de una oferta de CA o FL: se marcan las celdas en que se imparte y se elige UNA aula. Es el mismo horario para todos sus alumnos --}}
    <script>
        window.ofertaHorario = function(c) {
            return {
                editable: c.editable,
                filas: c.filas,
                dias: c.dias,
                nombresDias: c.nombresDias,
                permitidas: c.permitidas,
                marcadas: c.marcadas,
                aula: c.aula,
                ocupacion: c.ocupacion,
                aulas: c.aulas,
                horas: c.horas,
                nombreMateria: c.nombreMateria,
                cambiandoDocente: false,

                clave(dia, bloque) {
                    return dia + '-' + bloque;
                },
                permitida(celda) {
                    return this.permitidas === null || this.permitidas.includes(celda);
                },
                marcada(celda) {
                    return this.marcadas.includes(celda);
                },
                // Por qué el docente no puede en esa celda (tiene clase en un grupo o no está disponible); vacío si puede
                bloqueoDocente(celda) {
                    return (this.ocupacion[celda] || {}).docente || '';
                },
                // Qué ocupa el aula elegida en esa celda (un grupo u otra oferta); vacío si está libre
                ocupanteAula(celda) {
                    return this.aula ? ((this.ocupacion[celda] || {}).aulas || {})[this.aula] || '' : '';
                },
                gruposEnCelda(celda) {
                    return (this.ocupacion[celda] || {}).grupos || [];
                },
                textoAula(id) {
                    const a = this.aulas.find(x => String(x.id) === String(id));
                    return a ? a.texto : '';
                },
                llena() {
                    return this.marcadas.length >= this.horas;
                },

                // Aspecto de la celda: marcada > docente ocupado > aula ocupada > libre > fuera del bloque
                estado(celda) {
                    if (this.marcada(celda)) return 'marcada';
                    if (this.bloqueoDocente(celda)) return 'docente';
                    if (!this.permitida(celda)) return 'fuera';
                    if (this.ocupanteAula(celda)) return 'aula';
                    return 'libre';
                },
                // Se puede marcar una celda libre, dentro del bloque permitido y sin choque de docente ni de aula, mientras falten horas
                puedeMarcar(celda) {
                    return this.editable && this.estado(celda) === 'libre' && !this.llena();
                },
                alternar(celda) {
                    if (!this.editable) return;
                    if (this.marcada(celda)) {
                        this.marcadas = this.marcadas.filter(x => x !== celda);
                    } else if (this.puedeMarcar(celda)) {
                        this.marcadas = this.marcadas.concat([celda]);
                    }
                },
                textoDe(celda) {
                    const [dia, bloque] = celda.split('-');
                    return this.nombresDias[dia].toLowerCase() + ' en el bloque ' + bloque;
                },
                // Una aula no se puede elegir si está ocupada en alguna celda marcada (la que ya está elegida siempre se muestra)
                aulaChoca(idAula) {
                    return this.marcadas.some(c => ((this.ocupacion[c] || {}).aulas || {})[idAula] !== undefined);
                },
                // Celdas marcadas donde el aula elegida ya está ocupada (solo puede pasar si se cambia el aula después de marcar)
                get choquesAula() {
                    return this.aula ? this.marcadas.filter(c => this.ocupanteAula(c)) : [];
                },
                // Grupos del semestre con clase en una celda marcada: sus alumnos no podrían asistir (es un aviso)
                get avisosGrupos() {
                    const avisos = [];
                    this.marcadas.forEach(c => this.gruposEnCelda(c).forEach(g => avisos.push('El grupo ' + g +
                        ' tiene clase el ' + this.textoDe(c) +
                        ': sus alumnos inscritos no podrían asistir a la opción.')));
                    return avisos;
                },
                get puedeGuardar() {
                    return this.editable && this.choquesAula.length === 0 && (this.marcadas.length === 0 || this
                        .aula !== '');
                },
            };
        };
    </script>

    <div class="pagina" x-data="ofertaHorario(@js($configuracion))">
        <div class="pagina-encabezado">
            <div>
                <p class="migas"> <a href="{{ route('panel.administrador') }}">Panel Administrador </a>›<a
                        href="{{ route('admin.ofertas.index') }}"> Currículum ampliado
                        y formación laboral</a> › <a href="{{ route('admin.ofertas.index') }}">Ofertas</a> › Horario</p>
                <div class="hor-titulo">
                    <h1>Horario de {{ $materia->nombre }}</h1>
                </div>
                <p class="encabezado-subtitulo">
                    Marca los bloques en que se imparte la opción. {{ $esCa ? 'Currículum ampliado' : 'Formación laboral' }}
                    son {{ $materia->horas_semana }} horas por semana; el horario es el mismo para todos sus alumnos.
                    @if ($celdasPermitidas !== null)
                        Solo se pueden marcar los bloques reservados del {{ $materia->semestre }}.º semestre.
                    @else
                        El {{ $materia->semestre }}.º semestre no tiene bloque reservado: se puede usar cualquier bloque que
                        no deje a un grupo sin opción.
                    @endif
                </p>
            </div>
            @unless ($editable)
                <div class="encabezado-acciones">
                    <a href="{{ route('admin.ofertas.index') }}" class="btn btn-borde">Volver a ofertas</a>
                </div>
            @endunless
        </div>

        @unless ($editable)
            <div class="aviso advertencia">El periodo {{ $oferta->periodo->nombre }} ya terminó: el horario de la oferta es solo
                de consulta y no se puede modificar.</div>
        @endunless

        {{-- Formulario del horario: solo lleva las celdas marcadas (campos ocultos). El aula y el botón Guardar están más abajo y apuntan a él con form="formHorario" --}}
        <form id="formHorario" method="POST" action="{{ route('admin.ofertas.horario.update', $oferta) }}" novalidate>
            @csrf
            @method('PUT')
            <template x-for="celda in marcadas" :key="celda">
                <input type="hidden" name="celdas[]" :value="celda">
            </template>
        </form>

        <div class="hor-layout">
            {{-- Cuadrícula semanal: pulsa una celda libre para marcarla o desmarcarla --}}
            <div>
                <div class="hor-contenedor">
                    <table class="hor-tabla">
                        <thead>
                            <tr>
                                <th class="hor-col-hora">Bloque</th>
                                @foreach ($dias as $nombreDia)
                                    <th>{{ $nombreDia }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="fila in filas" :key="fila.clave">
                                <tr :class="fila.tipo === 'descanso' ? 'hor-descanso' : ''">
                                    <td class="hor-hora">
                                        <strong x-show="fila.tipo === 'bloque'" x-text="fila.numero"></strong>
                                        <span x-text="fila.inicio + '–' + fila.fin"></span>
                                    </td>
                                    <template x-if="fila.tipo === 'descanso'">
                                        <td colspan="5">Descanso</td>
                                    </template>
                                    <template x-for="dia in (fila.tipo === 'bloque' ? dias : [])" :key="dia">
                                        <td>
                                            <button type="button" class="hor-celda"
                                                :class="{
                                                    'marcada': estado(clave(dia, fila.numero)) === 'marcada',
                                                    'ocupada-docente': estado(clave(dia, fila.numero)) === 'docente',
                                                    'ocupada-aula': estado(clave(dia, fila.numero)) === 'aula',
                                                    'no-permitida': estado(clave(dia, fila.numero)) === 'fuera',
                                                    'vacia': estado(clave(dia, fila.numero)) === 'libre',
                                                    'solo-lectura': !editable
                                                }"
                                                :disabled="!editable || (!marcada(clave(dia, fila.numero)) && !puedeMarcar(clave(
                                                    dia, fila.numero)))"
                                                :title="bloqueoDocente(clave(dia, fila.numero)) || (ocupanteAula(clave(dia, fila
                                                        .numero)) ? textoAula(aula) + ' ocupada por ' +
                                                    ocupanteAula(clave(dia, fila.numero)) : '')"
                                                :aria-label="nombresDias[dia] + ', bloque ' + fila.numero"
                                                @click="alternar(clave(dia, fila.numero))">
                                                <template x-if="estado(clave(dia, fila.numero)) === 'marcada'">
                                                    <strong x-text="nombreMateria"></strong>
                                                </template>
                                                <template x-if="estado(clave(dia, fila.numero)) === 'docente'">
                                                    <span class="detalle"
                                                        x-text="bloqueoDocente(clave(dia, fila.numero))"></span>
                                                </template>
                                                <template x-if="estado(clave(dia, fila.numero)) === 'aula'">
                                                    <span class="detalle"
                                                        x-text="textoAula(aula) + ' · ' + ocupanteAula(clave(dia, fila.numero))"></span>
                                                </template>
                                                <template x-if="estado(clave(dia, fila.numero)) === 'libre' && editable">
                                                    <span>+</span>
                                                </template>
                                            </button>
                                        </td>
                                    </template>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                <div class="hor-leyenda">
                    <span><i class="oferta-marcada"></i> Esta opción</span>
                    <span><i class="oferta-aula"></i> Aula ocupada por otro grupo u oferta</span>
                    <span><i class="oferta-docente"></i> Docente ocupado en un grupo o no disponible</span>
                    @if ($celdasPermitidas !== null)
                        <span><i class="oferta-libre"></i> Bloque reservado, libre</span>
                    @endif
                </div>
            </div>

            <div class="hor-lateral">
                <section class="hor-tarjeta">
                    <h2>Datos de la opción</h2>

                    <div class="campo-grupo" style="margin-top: .8rem">
                        <label class="etiqueta" for="docente_actual">Docente</label>
                        <input class="entrada" type="text" id="docente_actual"
                            value="{{ $oferta->docente->usuario->nombre_completo }}" readonly>
                        @if ($editable)
                            <button type="button" class="btn btn-mini editar" style="margin-top: .5rem"
                                x-show="!cambiandoDocente" @click="cambiandoDocente = true">Cambiar docente</button>
                        @endif
                    </div>

                    {{-- Cambio de docente: sus clases pasan al nuevo docente si está disponible y libre en cada una --}}
                    @if ($editable)
                        <form method="POST" action="{{ route('admin.ofertas.docente', $oferta) }}" class="campo-grupo"
                            x-show="cambiandoDocente" x-cloak novalidate>
                            @csrf
                            @method('PUT')
                            <label class="etiqueta" for="id_docente">Nuevo docente</label>
                            <select class="entrada" id="id_docente" name="id_docente">
                                @foreach ($docentes as $docente)
                                    <option value="{{ $docente['id'] }}" @selected($docente['id'] === $oferta->id_docente)>
                                        {{ $docente['nombre'] }}</option>
                                @endforeach
                            </select>
                            <p class="ayuda">Sus clases pasan al nuevo docente. Se revisa que esté disponible y libre en
                                cada una.</p>
                            <div class="botones-fila" style="margin-bottom: 0">
                                <button type="submit" class="btn btn-primario">Cambiar</button>
                                <button type="button" class="btn btn-borde"
                                    @click="cambiandoDocente = false">Cancelar</button>
                            </div>
                        </form>
                    @endif

                    <div class="campo-grupo">
                        <label class="etiqueta" for="id_salon">Aula @if ($editable)
                                <span style="color: #b4261b">*</span>
                            @endif
                        </label>
                        <select class="entrada" id="id_salon" name="id_salon" form="formHorario" x-model="aula"
                            :disabled="!editable">
                            <option value="">Elige un aula</option>
                            <template x-for="a in aulas" :key="a.id">
                                <option :value="String(a.id)"
                                    x-text="a.texto + (aulaChoca(a.id) && String(a.id) !== aula ? ' (ocupada en un bloque marcado)' : '')"
                                    :disabled="aulaChoca(a.id) && String(a.id) !== aula"
                                    :selected="String(a.id) === aula"></option>
                            </template>
                        </select>
                        <p class="ayuda">Todas las clases de la opción se dan en una sola aula. Solo se pueden elegir aulas
                            libres en los bloques marcados.</p>
                    </div>

                    <p style="margin: 0"><strong>Horas marcadas:</strong> <span
                            x-text="marcadas.length + ' de ' + horas"></span></p>
                    <p class="ayuda" x-show="editable && llena()" x-cloak>Ya marcaste todas las horas de la materia. Para
                        elegir otra celda, desmarca una.</p>
                    <p style="margin: .4rem 0 0"><strong>Inscritos:</strong> {{ $inscritos }} de
                        {{ $oferta->capacidad_max }}</p>
                </section>

                <section class="hor-tarjeta">
                    <h2>Validaciones</h2>
                    <ul class="validaciones">
                        <li class="ok">El docente está libre en esos bloques.</li>
                        <li class="ok" x-show="aula !== '' && choquesAula.length === 0" x-cloak>El aula está libre en
                            esos bloques.</li>
                        <li class="pendiente" x-show="aula === ''" x-cloak>Elige un aula para revisar que esté libre.</li>
                        <template x-for="c in choquesAula" :key="c">
                            <li class="error"
                                x-text="'El aula ' + textoAula(aula) + ' está ocupada el ' + textoDe(c) + '.'"></li>
                        </template>
                        <li class="ok">Bloques fuera de descansos.</li>
                        <li class="pendiente" x-show="editable && marcadas.length < horas" x-cloak
                            x-text="'Faltan ' + (horas - marcadas.length) + (horas - marcadas.length === 1 ? ' hora' : ' horas') + ' por marcar.'">
                        </li>
                        <template x-for="aviso in avisosGrupos" :key="aviso">
                            <li class="aviso-texto" x-text="'Aviso: ' + aviso"></li>
                        </template>
                    </ul>
                </section>
            </div>
        </div>

        @if ($editable)
            <div class="formulario-acciones" style="max-width: 1280px">
                <a href="{{ route('admin.ofertas.index') }}" class="btn btn-borde">Volver a ofertas</a>
                <button type="submit" form="formHorario" class="btn btn-primario" :disabled="!puedeGuardar">Guardar
                    horario</button>
            </div>
        @endif
    </div>
@endsection
