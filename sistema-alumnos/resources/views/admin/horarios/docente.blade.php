@extends('layouts.panel')

@section('titulo', 'Horario del docente')

@section('contenido')
    {{-- Pantalla de solo consulta: horario de un docente en el periodo vigente. No se edita aquí: se forma solo con las clases que se capturan en la cuadrícula de cada grupo --}}
    <div class="pagina">
        <div class="pagina-encabezado">
            <div>
                <p class="migas"> <a href="{{ route('panel.administrador') }}">Panel Administrador </a>› <a
                        href="{{ route('admin.horarios.index') }}">Horarios</a> › Horarios de docentes</p>
                <h1>Horario del docente</h1>
                <p class="encabezado-subtitulo">
                    {{ $periodo ? "Periodo vigente: {$periodo->rango_corto}" : 'No hay un periodo escolar registrado.' }}
                </p>
            </div>
            <a href="{{ route('admin.horarios.index') }}" class="btn btn-borde">Volver a horarios</a>
        </div>

        {{-- Selector de docente: al elegir uno, la página se abre con su horario --}}
        <div class="hor-seleccion">
            <div class="grupo">
                <label class="etiqueta" for="docente">Docente</label>
                <select class="entrada" id="docente" onchange="if (this.value) window.location = this.value">
                    <option value="" @selected(!$docente)>Selecciona un docente</option>
                    @foreach ($docentes as $opcion)
                        <option value="{{ route('admin.horarios.docentes.show', $opcion) }}" @selected($docente && $docente->id === $opcion->id)>
                            {{ $opcion->nombre_completo }} ·
                            {{ $opcion->usuario }}{{ $opcion->estado === \App\Models\User::ESTADO_BAJA ? ' (de baja)' : '' }}
                        </option>
                    @endforeach
                </select>
            </div>
            <p>Solo consulta. Este horario se forma solo con las clases que se capturan en la cuadrícula de cada grupo.</p>
        </div>

        {{-- Si ya se eligió un docente se muestra su horario; si no, aparece una indicación para elegirlo --}}
        @if ($docente)
            @php
                // Horas asignadas menos horas de su plaza: 0 es plaza cubierta, negativo es que faltan horas y positivo es que sobran
                $diferencia = $horasAsignadas - $horasPlaza;
            @endphp

            {{-- Resumen del docente: nombre, número de empleado, horas asignadas contra las de su plaza y estado de la plaza --}}
            <dl class="hor-resumen hor-bloque-resumen">
                <div>
                    <dt>Docente</dt>
                    <dd>{{ $docente->nombre_completo }}</dd>
                </div>
                <div>
                    <dt>Número de empleado</dt>
                    <dd>{{ $docente->usuario }}</dd>
                </div>
                <div>
                    <dt>Horas asignadas / plaza</dt>
                    <dd>{{ $horasAsignadas }} / {{ $horasPlaza }} h</dd>
                </div>
                <div>
                    <dt>Estado de la plaza</dt>
                    <dd>
                        {{-- Plaza cubierta, con horas por asignar o con horas de más --}}
                        @if ($diferencia === 0)
                            <span class="insignia activo">Plaza cubierta</span>
                        @elseif ($diferencia < 0)
                            <span class="insignia aviso">Faltan {{ abs($diferencia) }} h</span>
                        @else
                            <span class="insignia baja">Sobran {{ $diferencia }} h</span>
                        @endif
                    </dd>
                </div>
                @if ($docente->estado === \App\Models\User::ESTADO_BAJA)
                    <div>
                        <dt>Cuenta</dt>
                        <dd><span class="insignia baja">De baja</span></dd>
                    </div>
                @endif
            </dl>

            {{-- Cuadrícula de la semana: cada celda muestra la clave de la materia, el grupo y el aula. Las celdas rayadas están fuera de su disponibilidad y las que dicen "Descarga" son horas sin clase dentro de ella --}}
            <x-horario-cuadricula :cuadricula="$cuadricula" modo="docente" :no-disponible="$noDisponible" />

            {{-- Leyenda de los colores de la cuadrícula --}}
            <div class="hor-leyenda">
                <span><i></i> Clase asignada</span>
                <span><i class="fuera"></i> Fuera de la disponibilidad</span>
                <span><i class="descarga"></i> Descarga</span>
            </div>

            {{-- Materias que imparte: nombre completo, grupos y horas a la semana, con el total al final --}}
            <div class="hor-tarjeta hor-lista-materias">
                <h2>Materias que imparte</h2>
                <p class="ayuda" style="margin-top: 0">En cada celda aparece la clave; aquí está su nombre completo, los
                    grupos y las horas totales a la semana.</p>
                @forelse ($materias as $materia)
                    <div class="hor-fila-materia">
                        <strong>{{ $materia['clave'] }}</strong>
                        <span>{{ $materia['nombre'] }}</span>
                        <span class="grupos-txt">Grupos: {{ implode(', ', $materia['grupos']) }}</span>
                        <span class="horas">{{ $materia['horas'] }} h</span>
                    </div>
                @empty
                    <p class="ayuda">Este docente aún no tiene clases asignadas en el periodo vigente.</p>
                @endforelse
                <div class="hor-fila-materia total solo-dos">
                    <span></span>
                    <span>Total de horas a la semana</span>
                    <span class="horas">{{ $horasAsignadas }} / {{ $horasPlaza }} h</span>
                </div>
            </div>
        @else
            {{-- Indicación que se muestra mientras no se elija un docente --}}
            <div class="nota-vacia">Elige un docente para ver su horario del periodo vigente.</div>
        @endif
    </div>
@endsection
