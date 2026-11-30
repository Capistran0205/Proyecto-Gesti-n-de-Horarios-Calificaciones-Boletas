@extends('layouts.panel')

@section('titulo', 'Mis calificaciones')

@section('contenido')
@php
    use App\Support\Calificacion;
@endphp
<div class="pagina">
    <div class="pagina-encabezado">
        <div>
            <p class="migas">Panel Alumno › Mis calificaciones</p>
            <h1>Mis calificaciones</h1>
            <p class="encabezado-subtitulo">{{ $periodo ? "Periodo vigente: {$periodo->rango_corto}" : 'No hay un periodo escolar registrado.' }}</p>
        </div>
        <div class="pagina-acciones">
            @if (Route::has('alumno.boleta.index'))
                <a href="{{ route('alumno.boleta.index') }}" class="btn btn-borde">Ver mi boleta</a>
            @endif
            <x-boton-regresar />
        </div>
    </div>

    <dl class="hor-resumen hor-bloque-resumen">
        <div><dt>Alumno</dt><dd>{{ $alumno->nombre_completo }}</dd></div>
        <div><dt>Matrícula</dt><dd>{{ $alumno->usuario }}</dd></div>
        @if ($grupo)
            <div><dt>Grupo</dt><dd>{{ $grupo->nombre_grupo }}</dd></div>
            <div><dt>Semestre</dt><dd>{{ $grupo->semestre }}</dd></div>
            @if ($grupo->especialidad)
                <div><dt>Especialidad</dt><dd>{{ $grupo->especialidad->descripcion }}</dd></div>
            @endif
        @endif
    </dl>

    @if (! $periodo)
        <div class="nota-vacia">No hay un periodo escolar registrado.</div>
    @elseif (! $grupo)
        <div class="nota-vacia">Aún no tienes grupo asignado.</div>
    @elseif (count($filas) === 0)
        <div class="nota-vacia">Tu grupo aún no tiene materias.</div>
    @else
        <div class="hor-tarjeta">
            <h2>Calificaciones del periodo</h2>

            <div class="tabla-contenedor cal-contenedor">
                <table class="tabla cal-tabla-alumno">
                    <thead>
                        <tr>
                            <th>Materia</th>
                            <th class="cal-centro">Bloque 1</th>
                            <th class="cal-centro">Bloque 2</th>
                            <th class="cal-centro">Bloque 3</th>
                            <th class="cal-centro">Final</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($filas as $fila)
                            <tr>
                                <td>
                                    <strong>{{ $fila['clave'] }}</strong>
                                    <small class="cal-subtexto">{{ $fila['nombre'] }}</small>
                                </td>
                                @foreach ($fila['bloques'] as $valor)
                                    <td class="cal-centro cal-num {{ $valor !== null && ! Calificacion::esAprobatoria($valor) ? 'cal-nota-baja' : '' }}">{{ Calificacion::formato($valor) }}</td>
                                @endforeach
                                <td class="cal-centro cal-num cal-final {{ $fila['final'] !== null && ! Calificacion::esAprobatoria($fila['final']) ? 'cal-nota-baja' : '' }}">{{ Calificacion::formato($fila['final']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <p class="ayuda">La calificación final es el promedio de los tres bloques y aparece cuando los tres ya están capturados. Las calificaciones menores a 6 se muestran en rojo.</p>
        </div>
    @endif
</div>
@endsection
