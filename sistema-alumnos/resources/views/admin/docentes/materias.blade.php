@extends('layouts.panel')

@section('titulo', 'Materias del docente')
{{-- Título de la ventana emergente de éxito (el texto lo manda el controlador con el número de materias que quedaron elegidas) --}}
@section('titulo-exito', 'Materias actualizadas')
@section('titulo-errores', 'No se pudieron guardar las materias')

@section('contenido')
{{-- Programa que hace funcionar la selección (filtros, casillas, cambios por guardar) --}}
@include('materias-docente._scripts')

@php
    // Lo que necesita el selector. "pendientes" son los cambios marcados si el servidor rechazó el guardado (así no se pierden)
    $config = [
        'modo' => 'admin',
        'catalogo' => $catalogo,
        'elegidas' => $elegidas,
        'bloqueadas' => $bloqueadas,
        'pendientes' => ['agregar' => old('agregar', []), 'quitar' => old('quitar', [])],
        'porPagina' => 15,
    ];
@endphp

{{-- Materias de un docente, elegidas por el administrador cuando haga falta. Es la misma pantalla del docente ("Mi perfil académico") y la misma regla de bloqueo --}}
<div class="pagina" x-data="materiasDocente(@js($config))">
    <div class="pagina-encabezado">
        <div>
            <p class="migas">
                <a href="{{ route('panel.administrador') }}">Panel Administrador</a> ›
                <a href="{{ route('admin.docentes.index') }}">Docentes</a> ›
                {{ $docente->nombre_completo }} › Materias
            </p>
            <h1>Materias de {{ $docente->nombre_completo }}</h1>
            <p class="encabezado-subtitulo">Elige o edita las materias que este docente puede impartir. Úsalo cuando el docente aún no las haya elegido o necesite ayuda.</p>
        </div>
        <div class="encabezado-acciones">
            <x-boton-regresar :ruta="route('admin.docentes.index')" texto="Volver a docentes" />
        </div>
    </div>

    {{-- Datos del docente y cuántas materias tiene elegidas (cuenta también lo que está marcado sin guardar) --}}
    <div class="resumen-grupo">
        <dl class="resumen-datos">
            <div><dt>Número de empleado</dt><dd><strong>{{ $docente->usuario }}</strong></dd></div>
            <div><dt>Área disciplinar</dt><dd><strong>{{ $perfil->areaDisciplinar?->descripcion ?? '—' }}</strong></dd></div>
            <div><dt>Horas de plaza</dt><dd><strong>{{ $perfil->horas_plaza }} h</strong></dd></div>
            <div><dt>Estado</dt><dd><span class="insignia activo">Activo</span></dd></div>
            <div class="empuja contador-materias">
                <strong x-text="totalElegidas"></strong>
                <span x-text="totalElegidas === 1 ? 'materia elegida' : 'materias elegidas'"></span>
            </div>
        </dl>
    </div>

    <div class="aviso informativo">Los cambios se aplican sin aprobación del docente y él los verá en su perfil académico. Si quitas una materia, deja de ofrecerse para horarios nuevos; los horarios ya armados no cambian.</div>

    {{-- Aviso mientras el docente no tenga ninguna materia guardada --}}
    <div class="aviso advertencia aviso-con-icono aviso-ancho" x-show="original.length === 0" x-cloak>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
        <span>Este docente aún no ha elegido ninguna materia. Mientras no tenga materias, no aparece al asignar clases en los horarios.</span>
    </div>

    {{-- Filtros, tabla, paginación, barra de cambios y ventanas de confirmación --}}
    @include('materias-docente._selector', ['modo' => 'admin', 'accion' => route('admin.docentes.materias.update', $docente)])
</div>
@endsection
