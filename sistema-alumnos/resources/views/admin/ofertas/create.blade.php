@extends('layouts.panel')

@section('titulo', 'Abrir oferta de CA o FL')
@section('titulo-errores', 'No se pudo abrir la oferta')

@php
    // Materia preseleccionada desde el listado (?materia=ID). Si viene de ahí, no se cambia; si no, se elige de la lista
    $idPreseleccionada = request()->integer('materia');
    $materiaFija = $idPreseleccionada > 0 && $materias->contains('id', $idPreseleccionada);
    $materiaInicial = old('id_materia', $materiaFija ? $idPreseleccionada : '');
@endphp

@section('contenido')
    {{-- Abrir la oferta de una materia de CA o FL en el periodo vigente: solo se elige el docente. La materia, la opción y el cupo vienen dados --}}
    <div class="pagina" x-data="{
        materias: @js($materias),
        docentes: @js($docentesPorMateria),
        tipos: @js($tipos),
        materia: @js((string) $materiaInicial),
        docente: @js((string) old('id_docente', '')),
        get actual() { return this.materias.find(m => String(m.id) === this.materia) || null; },
        get lista() { return this.actual ? (this.docentes[this.actual.id] || []) : []; },
        get docenteElegido() { return this.lista.find(d => String(d.id) === this.docente) || null; },
        // Cuántas horas tendría el docente con esta oferta
        get conOferta() { return this.docenteElegido ? this.docenteElegido.asignadas + this.actual.horas : 0; },
    }">
        <div class="pagina-encabezado">
            <div>
                <p class="migas"> <a href="{{ route('panel.administrador') }}">Panel Administrador </a>› <a
                        href="{{ route('admin.ofertas.index') }}">Currículum ampliado y formación laboral</a> › <a
                        href="{{ route('admin.ofertas.index') }}">Ofertas</a> › Abrir oferta</p>
                <h1 x-text="actual ? 'Abrir oferta de ' + actual.nombre : 'Abrir oferta'">Abrir oferta</h1>
                <p class="encabezado-subtitulo">Elige el docente. La materia ya existe en el plan de estudios; aquí solo se
                    abre para este periodo.</p>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.ofertas.store') }}" novalidate>
            @csrf

            <div class="formulario-tarjeta oferta-tarjeta">
                <div class="oferta-campos">
                    <div class="campo-grupo">
                        <label class="etiqueta" for="periodo">Periodo</label>
                        <input class="entrada" type="text" id="periodo" value="{{ $periodo->rango_corto }} (vigente)"
                            readonly>
                        <p class="ayuda">No se puede cambiar: la oferta es del periodo vigente.</p>
                    </div>
                    <div class="campo-grupo">
                        <label class="etiqueta" for="opcion">Opción</label>
                        <input class="entrada" type="text" id="opcion"
                            :value="actual ? actual.opcion + ' · ' + tipos[actual.tipo] : ''" readonly>
                        <p class="ayuda">
                            {{ $materiaFija ? 'Viene de la fila desde la que abriste la oferta.' : 'Depende de la materia que elijas.' }}
                        </p>
                    </div>
                    <div class="campo-grupo">
                        <label class="etiqueta" for="id_materia">Materia @unless ($materiaFija)
                                <span style="color: #b4261b">*</span>
                            @endunless
                        </label>
                        @if ($materiaFija)
                            {{-- Materia que viene del listado: se muestra y se envía oculta --}}
                            <input type="hidden" name="id_materia" :value="materia">
                            <input class="entrada" type="text" id="id_materia"
                                :value="actual ? actual.clave + ' · ' + actual.nombre : ''" readonly>
                        @else
                            <select class="entrada @error('id_materia') invalido @enderror" id="id_materia"
                                name="id_materia" x-model="materia" @change="docente = ''">
                                <option value="">Elige una materia</option>
                                <template x-for="m in materias" :key="m.id">
                                    <option :value="String(m.id)" x-text="m.clave + ' · ' + m.nombre"
                                        :selected="String(m.id) === materia"></option>
                                </template>
                            </select>
                        @endif
                        <p class="ayuda">Calculada por la opción y el semestre.</p>
                    </div>
                    <div class="campo-grupo">
                        <label class="etiqueta" for="cupo">Cupo</label>
                        <input class="entrada" type="text" id="cupo"
                            value="{{ \App\Models\OfertaMateria::CAPACIDAD_INICIAL }} lugares" readonly>
                        <p class="ayuda">Solo el superusuario puede cambiarlo.</p>
                    </div>
                </div>

                <div class="campo-grupo" style="margin-bottom: 0">
                    <label class="etiqueta" for="id_docente">Docente <span style="color: #b4261b">*</span></label>
                    <select class="entrada @error('id_docente') invalido @enderror" id="id_docente" name="id_docente"
                        x-model="docente" :disabled="!actual">
                        <option value=""
                            x-text="!actual ? 'Elige primero la materia' : (lista.length ? 'Elige un docente' : 'Ningún docente activo tiene esta materia')">
                            Elige primero la materia</option>
                        <template x-for="d in lista" :key="d.id">
                            <option :value="String(d.id)" x-text="d.nombre" :selected="String(d.id) === docente"></option>
                        </template>
                    </select>
                    <p class="ayuda">Solo aparecen docentes que tienen esta materia activa en su carga.</p>
                </div>
            </div>

            {{-- Cuántos alumnos se inscribirán al guardar --}}
            <div class="aviso informativo aviso-ancho" x-show="actual" x-cloak>
                <template x-if="actual && actual.alumnos > 0">
                    <span>Al guardar se inscribirá automáticamente a <strong
                            x-text="actual.alumnos + (actual.alumnos === 1 ? ' alumno' : ' alumnos') + ' de ' + actual.semestre + '.º semestre'"></strong>
                        que eligieron <span x-text="actual.opcion"></span> en <span
                            x-text="actual.semestre_eleccion + '.º'"></span>. Después de guardar define el horario de la
                        opción.</span>
                </template>
                <template x-if="actual && actual.alumnos === 0">
                    <span>Todavía ningún alumno de <span x-text="actual.semestre + '.º semestre'"></span> tiene <span
                            x-text="actual.opcion"></span>; se inscribirán aquí cuando la elijan. Después de guardar define
                        el horario de la opción.</span>
                </template>
            </div>

            {{-- Aviso de horas de plaza del docente elegido: no impide abrir la oferta --}}
            <div class="aviso advertencia aviso-con-icono aviso-ancho"
                x-show="docenteElegido && docenteElegido.plaza !== null" x-cloak>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                    stroke-linejoin="round" aria-hidden="true">
                    <path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z" />
                    <path d="M12 9v4" />
                    <path d="M12 17h.01" />
                </svg>
                <div
                    x-text="docenteElegido
                ? docenteElegido.nombre + ' ya tiene ' + docenteElegido.asignadas + ' de ' + docenteElegido.plaza + ' horas asignadas. '
                    + (conOferta <= docenteElegido.plaza
                        ? 'Con esta oferta quedan ' + conOferta + ' de ' + docenteElegido.plaza + ' horas.'
                        : 'Con esta oferta tendría ' + conOferta + ' y su plaza es de ' + docenteElegido.plaza + ' horas.')
                : ''">
                </div>
            </div>

            <div class="formulario-acciones">
                <a href="{{ route('admin.ofertas.index') }}" class="btn btn-borde">Cancelar</a>
                <button type="submit" class="btn btn-primario" :disabled="!actual || !docente">Guardar y definir
                    horario</button>
            </div>
        </form>
    </div>
@endsection
