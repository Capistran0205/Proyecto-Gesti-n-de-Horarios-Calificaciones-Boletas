@extends('layouts.panel')

@section('titulo', 'Mi horario')

@section('contenido')
    {{-- Pantalla "Mi horario" del docente (solo se consulta): sus datos, las horas que lleva contra las de su plaza, --}}
    {{-- la cuadrícula semanal y la lista de sus materias. --}}
    <div class="pagina">
        <div class="pagina-encabezado">
            <div>
                <p class="migas"><a href="{{ route('panel.docente') }}">Panel Docente </a>› Mi horario</p>
                <h1>Mi horario</h1>
                <p class="encabezado-subtitulo">
                    {{ $periodo ? "Periodo vigente: {$periodo->rango_corto}" : 'No hay un periodo escolar registrado.' }}
                </p>
            </div>
            {{-- Botón para regresar al menú principal del docente. --}}
            <x-boton-regresar />
        </div>

        {{-- Resumen: nombre, número de empleado, horas asignadas contra las de su plaza y estado de la plaza. --}}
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
                    {{-- Estado de la plaza: cubierta (las horas asignadas son iguales a las de su plaza), o cuántas horas le faltan o le sobran. --}}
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

        {{-- Cuadrícula semanal con sus clases (en este modo, cada celda muestra la clave de la materia, el grupo y el aula; la hora sin clase dice "Descarga"). --}}
        <x-horario-cuadricula :cuadricula="$cuadricula" modo="docente" />

        {{-- Leyenda de los colores de la cuadrícula. --}}
        <div class="hor-leyenda">
            <span><i></i> Clase asignada</span>
            <span><i class="descarga"></i> Descarga</span>
        </div>

        {{-- Lista de las materias que imparte, con sus grupos y las horas a la semana. --}}
        <div class="hor-tarjeta hor-lista-materias">
            <h2>Materias que imparte</h2>
            <p class="ayuda" style="margin-top: 0">En cada celda aparece la clave; aquí está su nombre completo, los grupos
                y las horas totales a la semana.</p>
            {{-- Una fila por materia: clave, nombre, grupos y horas. --}}
            @forelse ($materias as $materia)
                <div class="hor-fila-materia">
                    <strong>{{ $materia['clave'] }}</strong>
                    <span>{{ $materia['nombre'] }}</span>
                    <span class="grupos-txt">Grupos: {{ implode(', ', $materia['grupos']) }}</span>
                    <span class="horas">{{ $materia['horas'] }} h</span>
                </div>
                {{-- Si no tiene clases en el periodo, se muestra este aviso. --}}
            @empty
                <p class="ayuda">Aún no tienes clases asignadas en el periodo vigente.</p>
            @endforelse
            {{-- Fila de total: horas a la semana contra las de la plaza. --}}
            <div class="hor-fila-materia total solo-dos">
                <span></span>
                <span>Total de horas a la semana</span>
                <span class="horas">{{ $horasAsignadas }} / {{ $horasPlaza }} h</span>
            </div>
        </div>
    </div>
@endsection
