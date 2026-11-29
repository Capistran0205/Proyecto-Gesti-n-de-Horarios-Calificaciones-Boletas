@extends('layouts.panel')

@section('titulo', 'Mi horario')

@section('contenido')
<div class="pagina">
    <div class="pagina-encabezado">
        <div>
            <p class="migas">Panel Docente › Mi horario</p>
            <h1>Mi horario</h1>
            <p class="encabezado-subtitulo">{{ $periodo ? "Periodo vigente: {$periodo->rango_corto}" : 'No hay un periodo escolar registrado.' }}</p>
        </div>
        <x-boton-regresar />
    </div>

    <dl class="hor-resumen hor-bloque-resumen">
        <div><dt>Docente</dt><dd>{{ $docente->nombre_completo }}</dd></div>
        <div><dt>Número de empleado</dt><dd>{{ $docente->usuario }}</dd></div>
        <div><dt>Horas asignadas / plaza</dt><dd>{{ $horasAsignadas }} / {{ $horasPlaza }} h</dd></div>
        <div>
            <dt>Estado de la plaza</dt>
            <dd>
                @if ($diferenciaPlaza === 0)
                    <span class="insignia activo">Plaza cubierta</span>
                @elseif ($diferenciaPlaza < 0)
                    <span class="insignia aviso">Faltan {{ abs($diferenciaPlaza) }} h</span>
                @else
                    <span class="insignia baja">Sobran {{ $diferenciaPlaza }} h</span>
                @endif
            </dd>
        </div>
    </dl>

    <x-horario-cuadricula :cuadricula="$cuadricula" modo="docente" />

    <div class="hor-leyenda">
        <span><i></i> Clase asignada</span>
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
            <p class="ayuda">Aún no tienes clases asignadas en el periodo vigente.</p>
        @endforelse
        <div class="hor-fila-materia total solo-dos">
            <span></span>
            <span>Total de horas a la semana</span>
            <span class="horas">{{ $horasAsignadas }} / {{ $horasPlaza }} h</span>
        </div>
    </div>
</div>
@endsection
