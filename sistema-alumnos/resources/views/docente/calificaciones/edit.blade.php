@extends('layouts.panel')

@section('titulo', 'Captura de calificaciones')
{{-- Los errores de cada fila se muestran en la tabla; el modal genérico queda para los demás avisos --}}
@section('errores-en-linea', '1')

@section('contenido')
@php
    $nombreGrupo = $grupo->nombre_grupo;
    $inicial = [];
    $valores = [];
    $erroresPorId = [];

    foreach ($alumnos as $alumno) {
        $inicial[$alumno['id']] = $alumno['valor'];
        // Tras un error de validación se conserva lo que el docente escribió
        $valores[$alumno['id']] = (string) old("calificaciones.{$alumno['id']}", $alumno['valor']);

        if ($errors->has("calificaciones.{$alumno['id']}")) {
            $erroresPorId[$alumno['id']] = $errors->first("calificaciones.{$alumno['id']}");
        }
    }

    $filasConError = count($erroresPorId);
    $erroresGenerales = $errors->get('calificaciones');
@endphp

@include('docente.calificaciones._scripts')

<div class="pagina">
    <div class="pagina-encabezado">
        <div>
            <p class="migas">
                Panel Docente › <a href="{{ route('docente.calificaciones.index') }}">Calificaciones</a> › {{ $nombreGrupo }} · {{ $materia->nombre }}
            </p>
            <h1>Captura de calificaciones</h1>
            <p class="encabezado-subtitulo">Captura el resultado final de cada alumno en el bloque; el sistema no calcula evidencias ni examen.</p>
        </div>
        <x-boton-regresar :ruta="route('docente.calificaciones.index')" texto="Volver a mis grupos" />
    </div>

    <dl class="hor-resumen hor-bloque-resumen">
        <div><dt>Grupo</dt><dd>{{ $nombreGrupo }}</dd></div>
        <div><dt>Materia</dt><dd>{{ $materia->clave }} · {{ $materia->nombre }}</dd></div>
        <div><dt>Alumnos inscritos</dt><dd>{{ count($alumnos) }}</dd></div>
        <div><dt>Periodo</dt><dd>{{ $periodo->rango_corto }}</dd></div>
    </dl>

    <div class="hor-tarjeta">
        <nav class="cal-pestanas" aria-label="Bloques">
            @foreach ($bloques as $numero => $avance)
                <a href="{{ route('docente.calificaciones.edit', [$grupo, $materia, $numero]) }}"
                   class="cal-pestana {{ $numero === $bloque ? 'activa' : '' }}"
                   @if ($numero === $bloque) aria-current="page" @endif>
                    <strong>Bloque {{ $numero }}</strong>
                    <small>{{ $avance['capturadas'] }} / {{ $avance['total'] }} capturadas</small>
                </a>
            @endforeach
        </nav>

        <p class="ayuda">Escala de 5 a 10 con un solo decimal (por ejemplo, 8.1). Deja el campo vacío si aún no tienes la calificación. Las menores a 6 se marcan en rojo.</p>

        @if ($filasConError > 0 || count($erroresGenerales) > 0)
            <div class="aviso error" role="alert">
                @if ($filasConError > 0)
                    <strong>No se guardó. Corrige {{ $filasConError }} {{ $filasConError === 1 ? 'calificación marcada' : 'calificaciones marcadas' }} en rojo.</strong>
                @else
                    <strong>No se guardó.</strong>
                @endif
                @foreach ($erroresGenerales as $mensaje)
                    <div>{{ $mensaje }}</div>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('docente.calificaciones.update', [$grupo, $materia, $bloque]) }}"
              x-data="capturaCalificaciones(@js((object) $inicial), @js((object) $valores), @js((object) $erroresPorId))"
              @submit="enviando = true" @pageshow.window="enviando = false">
            @csrf
            @method('PUT')

            <div class="tabla-contenedor cal-contenedor">
                <table class="tabla cal-tabla">
                    <thead>
                        <tr>
                            <th>No.</th>
                            <th>Matrícula</th>
                            <th>Alumno</th>
                            <th>Calificación</th>
                            <th>Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($alumnos as $alumno)
                            @php $id = $alumno['id']; @endphp
                            <tr>
                                <td>{{ $alumno['numero'] }}</td>
                                <td>{{ $alumno['matricula'] }}</td>
                                <td><strong>{{ $alumno['nombre'] }}</strong></td>
                                <td>
                                    <input type="text" inputmode="decimal" autocomplete="off" maxlength="6" placeholder="—"
                                           name="calificaciones[{{ $id }}]" value="{{ $valores[$id] }}"
                                           x-model="valores[{{ $id }}]" @input="errores[{{ $id }}] = ''"
                                           class="cal-entrada" :class="{ 'cal-error': estado({{ $id }}) === 'error', 'cal-bajo': estado({{ $id }}) === 'bajo' }"
                                           aria-label="Calificación de {{ $alumno['nombre'] }}">
                                </td>
                                <td>
                                    <span class="insignia baja cal-estado-error" x-show="estado({{ $id }}) === 'error'" x-cloak x-text="'Error: ' + mensaje({{ $id }})"></span>
                                    <span class="insignia neutra" x-show="estado({{ $id }}) === 'vacio'" x-cloak>Sin capturar</span>
                                    <span class="insignia baja" x-show="estado({{ $id }}) === 'bajo'" x-cloak>No aprobatoria</span>
                                    <span class="insignia activo" x-show="estado({{ $id }}) === 'ok'" x-cloak>Aprobatoria</span>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="vacio">Este grupo todavía no tiene alumnos inscritos.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <p class="cal-resumen">
                <span><strong>Capturadas:</strong> <span x-text="capturadas">0</span> de {{ count($alumnos) }}</span>
                <span><strong>No aprobatorias (menores a 6):</strong> <span x-text="noAprobatorias">0</span></span>
            </p>

            <div class="cal-acciones">
                <button type="submit" class="btn btn-primario" :disabled="enviando || {{ count($alumnos) === 0 ? 'true' : 'false' }}">Guardar calificaciones</button>
                <span class="cal-cambios" x-show="hayCambios && !enviando" x-cloak>Tienes cambios sin guardar. Si sales de la página, se perderán.</span>
            </div>
        </form>
    </div>
</div>
@endsection
