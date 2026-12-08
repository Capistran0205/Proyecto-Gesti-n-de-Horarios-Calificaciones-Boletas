@extends('layouts.panel')

@section('titulo', 'Mi horario')

@section('contenido')
    {{-- Pantalla "Mi horario" del alumno (solo consulta): muestra el horario semanal de su grupo en el periodo en curso, con el nombre completo de sus materias --}}
    <div class="pagina">
        {{-- Título de la pantalla y botón para regresar al menú --}}
        <div class="pagina-encabezado">
            <div>
                <p class="migas"><a href="{{ route('panel.alumno') }}">Panel Alumno </a> › Mi horario</p>
                <h1>Mi horario</h1>
                {{-- Dice qué periodo se está viendo o avisa que todavía no hay periodos registrados --}}
                <p class="encabezado-subtitulo">
                    {{ $periodo ? "Periodo vigente: {$periodo->rango_corto}" : 'No hay un periodo escolar registrado.' }}
                </p>
            </div>
            <x-boton-regresar />
        </div>

        {{-- Resumen del alumno: nombre, matrícula y, si tiene grupo, su grupo, semestre y especialidad (solo los grupos de 5.º y 6.º la tienen) --}}
        <dl class="hor-resumen hor-bloque-resumen">
            <div>
                <dt>Alumno</dt>
                <dd>{{ $alumno->nombre_completo }}</dd>
            </div>
            <div>
                <dt>Matrícula</dt>
                <dd>{{ $alumno->usuario }}</dd>
            </div>
            @if ($grupo)
                <div>
                    <dt>Grupo</dt>
                    <dd>{{ $grupo->nombre_grupo }}</dd>
                </div>
                <div>
                    <dt>Semestre</dt>
                    <dd>{{ $grupo->semestre }}</dd>
                </div>
                @if ($grupo->especialidad)
                    <div>
                        <dt>Especialidad</dt>
                        <dd>{{ $grupo->especialidad->descripcion }}</dd>
                    </div>
                @endif
            @endif
        </dl>

        {{-- Según la situación se muestra un aviso o el horario: sin periodo registrado, sin grupo asignado, o con grupo (cuadrícula y materias) --}}
        @if (!$periodo)
            <div class="nota-vacia">No hay un periodo escolar registrado.</div>
        @elseif (!$grupo)
            <div class="nota-vacia">Aún no tienes grupo asignado.</div>
        @else
            {{-- Si el alumno tiene grupo pero el grupo todavía no tiene clases, se avisa que el horario aún no está asignado --}}
            @if ($sinClases)
                <div class="aviso advertencia">Tu grupo aún no tiene horario asignado.</div>
            @endif

            {{-- Si todavía le toca elegir su currículum ampliado o su formación laboral (Plan 13), se le avisa y se le lleva a elegirla --}}
            @if ($perfil->tipoPorElegir() !== null)
                <div class="aviso advertencia aviso-ancho">
                    Todavía no eliges tu
                    {{ $perfil->tipoPorElegir() === \App\Models\OpcionCaFl::TIPO_CA ? 'currículum ampliado' : 'formación laboral' }}.
                    <a href="{{ route('alumno.curriculo.index') }}"><strong>Elígela aquí</strong></a>; al hacerlo aparecerá
                    en tu horario.
                </div>
            @endif

            {{-- Cuadrícula de la semana: cada celda muestra la clave de la materia, el docente y el aula. Las horas sin clase llevan un guion y los descansos son filas fijas.
             Las clases de tu currículum ampliado o formación laboral aparecen junto a las de tu grupo, marcadas con "CA/FL" --}}
            <x-horario-cuadricula :cuadricula="$cuadricula" modo="alumno" />

            {{-- Lista de las materias del grupo con su nombre completo y sus horas a la semana (en la cuadrícula solo aparece la clave) --}}
            <div class="hor-tarjeta hor-lista-materias">
                <h2>Materias del grupo</h2>
                <p class="ayuda" style="margin-top: 0">En cada celda aparece la clave; aquí está su nombre completo.</p>
                @forelse ($materias as $materia)
                    <div class="hor-fila-materia solo-dos">
                        <strong>{{ $materia['clave'] }}</strong>
                        <span>{{ $materia['nombre'] }}</span>
                        <span class="horas">{{ $materia['horas'] }} h a la semana</span>
                    </div>
                    {{-- Mensaje cuando el grupo todavía no tiene materias que le correspondan --}}
                @empty
                    <p class="ayuda">Tu grupo aún no tiene materias que le correspondan.</p>
                @endforelse
            </div>

            {{-- Materias de currículum ampliado y formación laboral en que está inscrito este periodo (si no tiene, no se muestra) --}}
            @if (count($opciones) > 0)
                <div class="hor-tarjeta hor-lista-materias">
                    <h2>Mi currículum ampliado y formación laboral</h2>
                    @foreach ($opciones as $opcion)
                        <div class="hor-fila-materia solo-dos">
                            <strong>{{ $opcion['clave'] }}</strong>
                            <span>
                                <span class="etiqueta-opcion">{{ $opcion['siglas'] }}</span>
                                {{ $opcion['nombre'] }}
                                <br><span
                                    class="tenue-celda">{{ $opcion['docente'] ?? 'Docente y horario por definir' }}</span>
                            </span>
                            <span class="horas">{{ $opcion['horas'] }} h a la semana</span>
                        </div>
                    @endforeach
                </div>
            @endif
        @endif
    </div>
@endsection
