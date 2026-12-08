@extends('layouts.panel')

@section('titulo', 'Criterios de evaluación')

@section('contenido')
    {{-- Pantalla "Criterios de evaluación por materia": una fila por materia que el docente da en el periodo, con el estado de sus tres bloques --}}
    {{-- y si la captura de calificaciones está habilitada (solo lo está cuando los tres bloques tienen criterios que suman 10). --}}
    <div class="pagina">
        <div class="pagina-encabezado">
            <div>
                <p class="migas"><a href="{{ route('panel.docente') }}">Panel Docente </a>› <a
                        href="{{ route('docente.calificaciones.index') }}">Calificaciones</a> › Criterios de evaluación</p>
                <h1>Criterios de evaluación</h1>
                <p class="encabezado-subtitulo">
                    {{ $periodo ? "Periodo vigente: {$periodo->rango_corto} · {$docente->nombre_completo}" : 'No hay un periodo escolar registrado.' }}
                </p>
            </div>
            <x-boton-regresar :ruta="route('docente.calificaciones.index')" texto="Volver a mis grupos" />
        </div>

        @include('docente.calificaciones._pestanas', ['activa' => 'criterios'])

        <div class="aviso informativo" role="note">
            <strong>Cómo funcionan los criterios</strong>
            <ul>
                <li>Defines, por materia y por bloque, en qué se evalúa y cuántos puntos vale cada cosa. Los puntos de cada
                    bloque deben sumar exactamente 10.</li>
                <li>Los criterios valen para todos tus grupos de esa materia, incluido el grupo de opción si es currículum
                    ampliado o formación laboral.</li>
                <li>Solo podrás capturar calificaciones cuando los tres bloques de la materia tengan criterios.</li>
                <li>Al guardar la primera calificación de un bloque, sus criterios quedan bloqueados.</li>
            </ul>
        </div>

        <div class="hor-tarjeta">
            <h2>Mis materias</h2>
            <div class="tabla-contenedor cal-contenedor">
                <table class="tabla cal-tabla-grupos">
                    <thead>
                        <tr>
                            <th>Materia</th>
                            <th>Captura</th>
                            <th>Bloque 1</th>
                            <th>Bloque 2</th>
                            <th>Bloque 3</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($filas as $fila)
                            <tr>
                                <td>
                                    <strong>{{ $fila['clave'] }}</strong>
                                    @if ($fila['es_opcion'])
                                        <span
                                            class="insignia oferta-ampliado">{{ \App\Models\Materia::TIPOS[$fila['tipo']] ?? 'Opción' }}</span>
                                    @endif
                                    <small class="cal-subtexto">{{ $fila['materia'] }}</small>
                                    <small
                                        class="cal-subtexto">{{ $fila['grupos'] ? 'Grupos: ' . implode(', ', $fila['grupos']) : 'Grupo de opción' }}</small>
                                </td>
                                <td>
                                    @if ($fila['habilitada'])
                                        <span class="insignia activo">Captura habilitada</span>
                                    @else
                                        <span class="insignia aviso">Captura deshabilitada:
                                            falta{{ count($fila['faltantes']) === 1 ? '' : 'n' }} el bloque
                                            {{ implode(' y ', $fila['faltantes']) }}</span>
                                    @endif
                                </td>
                                @foreach ($fila['bloques'] as $numero => $bloque)
                                    <td>
                                        <a href="{{ route('docente.calificaciones.criterios.edit', [$fila['id'], $numero]) }}"
                                            class="cal-chip {{ $bloque['definido'] ? 'completo' : 'sin_criterios' }}"
                                            aria-label="Bloque {{ $numero }} de {{ $fila['clave'] }}: {{ $bloque['definido'] ? 'criterios definidos' : 'sin criterios' }}">
                                            @if ($bloque['definido'])
                                                <strong>10 / 10 @if ($bloque['bloqueado'])
                                                        <span aria-hidden="true">🔒</span>
                                                    @endif
                                                </strong>
                                                <span>{{ $bloque['criterios']->count() }}
                                                    {{ $bloque['criterios']->count() === 1 ? 'criterio' : 'criterios' }} ·
                                                    {{ $bloque['bloqueado'] ? 'bloqueado' : 'editable' }}</span>
                                                @if ($bloque['bloqueado'])
                                                    <span>Ver criterios</span>
                                                @endif
                                            @else
                                                <strong>Sin criterios</strong>
                                                <span>Definir criterios</span>
                                            @endif
                                        </a>
                                    </td>
                                @endforeach
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="vacio">Aún no tienes clases asignadas en el periodo vigente.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
