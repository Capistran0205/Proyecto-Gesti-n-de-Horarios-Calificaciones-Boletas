@extends('layouts.panel')

@section('titulo', 'Mi horario')

@section('contenido')
<div class="pagina">
    <div class="pagina-encabezado">
        <div>
            <p class="migas">Panel Alumno › Mi horario</p>
            <h1>Mi horario</h1>
            <p class="encabezado-subtitulo">{{ $periodo ? "Periodo vigente: {$periodo->rango_corto}" : 'No hay un periodo escolar registrado.' }}</p>
        </div>
        <x-boton-regresar />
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
    @else
        @if ($sinClases)
            <div class="aviso advertencia">Tu grupo aún no tiene horario asignado.</div>
        @endif

        <x-horario-cuadricula :cuadricula="$cuadricula" modo="alumno" />

        <div class="hor-tarjeta hor-lista-materias">
            <h2>Materias del grupo</h2>
            <p class="ayuda" style="margin-top: 0">En cada celda aparece la clave; aquí está su nombre completo.</p>
            @forelse ($materias as $materia)
                <div class="hor-fila-materia solo-dos">
                    <strong>{{ $materia['clave'] }}</strong>
                    <span>{{ $materia['nombre'] }}</span>
                    <span class="horas">{{ $materia['horas'] }} h a la semana</span>
                </div>
            @empty
                <p class="ayuda">Tu grupo aún no tiene materias que le correspondan.</p>
            @endforelse
        </div>
    @endif
</div>
@endsection
