@extends('layouts.panel')

@section('titulo', 'Periodos escolares')
{{-- Título de la ventana emergente que aparece al modificar un periodo (el aviso de éxito lo manda el controlador) --}}
@section('titulo-exito', 'Periodo actualizado')

@section('contenido')
@php
    // Color de la etiqueta de cada estado del periodo
    $clasesEstado = ['proximo' => 'proximo', 'vigente' => 'activo', 'concluido' => 'neutra'];
@endphp
<div class="pagina">
    <div class="pagina-encabezado">
        <div>
            <p class="migas"><a href="{{ route('panel.superusuario') }}">Panel SuperUsuario</a> › Periodos</p>
            <h1>Periodos escolares</h1>
            <p class="encabezado-subtitulo">Cada periodo es un semestre. El periodo vigente es el que contiene la fecha de hoy.</p>
        </div>
        <div class="encabezado-acciones">
            {{-- Botón "Regresar": lleva al menú principal del SuperUsuario --}}
            <x-boton-regresar />
            <a href="{{ route('superusuario.periodos.create') }}" class="btn btn-primario">Registrar periodo</a>
        </div>
    </div>

    {{-- Recordatorio: los periodos no tienen baja ni se eliminan --}}
    <div class="aviso informativo">Los periodos no se eliminan ni se dan de baja: solo se registran y se editan.</div>

    @if ($periodos->total() === 0)
        {{-- Todavía no hay ningún periodo registrado --}}
        <div class="periodo-vacio">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
            <h2>Aún no hay periodos registrados</h2>
            <p>Registra el primero para que los administradores puedan crear grupos y armar horarios. Sin un periodo, el sistema no tiene un semestre en curso.</p>
            <a href="{{ route('superusuario.periodos.create') }}" class="btn btn-primario">Registrar el primer periodo</a>
        </div>
    @else
        {{-- Tabla de periodos, del más reciente al más antiguo --}}
        <div class="tabla-contenedor">
            <table class="tabla tabla-periodos">
                <thead>
                    <tr>
                        <th>Periodo</th>
                        <th>Inicio</th>
                        <th>Fin</th>
                        <th>Estado</th>
                        <th>Grupos</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($periodos as $periodo)
                        <tr>
                            <td class="sin-salto"><strong>{{ $periodo->nombre }}</strong></td>
                            <td class="sin-salto">{{ \App\Models\PeriodoEscolar::fechaCorta($periodo->fecha_inicio) }}</td>
                            <td class="sin-salto">{{ \App\Models\PeriodoEscolar::fechaCorta($periodo->fecha_fin) }}</td>
                            <td class="sin-salto"><span class="insignia {{ $clasesEstado[$periodo->estado] }}">{{ $periodo->estado_texto }}</span></td>
                            <td class="sin-salto">
                                @if ($periodo->grupos_count === 0)
                                    <span class="tenue">Sin grupos</span>
                                @else
                                    {{ $periodo->grupos_count }} {{ $periodo->grupos_count === 1 ? 'grupo' : 'grupos' }}
                                @endif
                            </td>
                            <td class="sin-salto">
                                <div class="acciones">
                                    <a href="{{ route('superusuario.periodos.edit', $periodo) }}" class="btn btn-mini editar">Editar</a>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- Resumen del listado y, si hay más de una página, la paginación --}}
        <div class="pie-tabla">
            <span>Mostrando {{ $periodos->count() }} de {{ $periodos->total() }} {{ $periodos->total() === 1 ? 'periodo' : 'periodos' }}, del más reciente al más antiguo.</span>
            @if ($periodos->hasPages())
                <x-paginacion :paginador="$periodos" />
            @endif
        </div>
    @endif
</div>
@endsection
