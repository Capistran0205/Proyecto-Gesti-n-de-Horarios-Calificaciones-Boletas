@extends('layouts.panel')

@section('titulo', 'Horario del docente')

@php
    $filas = \App\Models\DetalleHorarioGrupo::filasDeLaCuadricula();
    $dias = config('horario.dias');
@endphp

@section('contenido')
<div class="pagina">
    <div class="pagina-encabezado">
        <div>
            <p class="migas">Panel Administrador › <a href="{{ route('admin.horarios.index') }}">Horarios</a> › Horarios de docentes</p>
            <h1>Horario del docente</h1>
            <p class="encabezado-subtitulo">{{ $periodo ? "Periodo vigente: {$periodo->rango_corto}" : 'No hay un periodo escolar registrado.' }}</p>
        </div>
        <a href="{{ route('admin.horarios.index') }}" class="btn btn-borde">Volver a horarios</a>
    </div>

    <div class="hor-seleccion">
        <div class="grupo">
            <label class="etiqueta" for="docente">Docente</label>
            <select class="entrada" id="docente" onchange="if (this.value) window.location = this.value">
                <option value="" @selected(! $docente)>Selecciona un docente</option>
                @foreach ($docentes as $opcion)
                    <option value="{{ route('admin.horarios.docentes.show', $opcion) }}" @selected($docente && $docente->id === $opcion->id)>
                        {{ $opcion->nombre_completo }} · {{ $opcion->usuario }}{{ $opcion->estado === \App\Models\User::ESTADO_BAJA ? ' (de baja)' : '' }}
                    </option>
                @endforeach
            </select>
        </div>
        <p>Solo consulta. Este horario se forma solo con las clases que se capturan en la cuadrícula de cada grupo.</p>
    </div>

    @if ($docente)
        @php
            $diferencia = $horasAsignadas - $horasPlaza;
        @endphp

        <dl class="hor-resumen hor-bloque-resumen">
            <div><dt>Docente</dt><dd>{{ $docente->nombre_completo }}</dd></div>
            <div><dt>Número de empleado</dt><dd>{{ $docente->usuario }}</dd></div>
            <div><dt>Horas asignadas / plaza</dt><dd>{{ $horasAsignadas }} / {{ $horasPlaza }} h</dd></div>
            <div>
                <dt>Estado de la plaza</dt>
                <dd>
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
                <div><dt>Cuenta</dt><dd><span class="insignia baja">De baja</span></dd></div>
            @endif
        </dl>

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
                    @foreach ($filas as $fila)
                        @if ($fila['tipo'] === 'descanso')
                            <tr class="hor-descanso">
                                <td class="hor-hora">{{ $fila['inicio'] }} – {{ $fila['fin'] }}</td>
                                <td colspan="{{ count($dias) }}">Descanso</td>
                            </tr>
                        @else
                            <tr>
                                <td class="hor-hora"><strong>Bloque {{ $fila['numero'] }}</strong>{{ $fila['inicio'] }} – {{ $fila['fin'] }}</td>
                                @foreach (array_keys($dias) as $dia)
                                    @php $clase = $cuadricula[$dia][$fila['numero']] ?? null; @endphp
                                    <td>
                                        @if ($clase)
                                            <div class="hor-celda estatica color-{{ $clase['id_materia'] % 6 }}" title="{{ $clase['materia_nombre'] }}">
                                                <strong>{{ $clase['materia_clave'] }}</strong>
                                                <span class="secundario">Grupo {{ $clase['grupo_nombre'] }}</span>
                                                <span class="secundario" title="{{ $clase['salon_edificio'] }} · {{ $clase['salon_descripcion'] }}">{{ $clase['salon_edificio'] }} · {{ $clase['salon_descripcion'] }}</span>
                                            </div>
                                        @elseif ($noDisponible[$dia][$fila['numero']])
                                            <div class="hor-celda estatica fuera" title="Fuera de su disponibilidad"></div>
                                        @else
                                            <div class="hor-celda estatica descarga">Descarga</div>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endif
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="hor-leyenda">
            <span><i></i> Clase asignada</span>
            <span><i class="fuera"></i> Fuera de la disponibilidad</span>
            <span><i class="descarga"></i> Descarga</span>
        </div>

        <div class="hor-tarjeta hor-lista-materias">
            <h2>Materias que imparte</h2>
            <p class="ayuda" style="margin-top: 0">En cada celda aparece la clave; aquí está su nombre completo, los grupos y las horas totales a la semana.</p>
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
        <div class="nota-vacia">Elige un docente para ver su horario del periodo vigente.</div>
    @endif
</div>
@endsection
