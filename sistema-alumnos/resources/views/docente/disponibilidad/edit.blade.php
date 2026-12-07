@extends('layouts.panel')

@section('titulo', 'Mi disponibilidad')
{{-- Título de la ventana emergente de éxito (el texto lo manda el controlador con el resumen de la disponibilidad guardada) --}}
@section('titulo-exito', 'Disponibilidad actualizada')
@section('titulo-errores', 'No se pudo guardar la disponibilidad')

@php
    // Si hubo un error se conserva lo que el docente ya había marcado; si no, se muestra la disponibilidad que tiene guardada
    $reenviada = old('disponibilidad');
    $rangosIniciales = [];
    // Para cada día: si está marcado y su hora de inicio y de fin
    foreach ($rangos as $dia => $rango) {
        $rangosIniciales[$dia] = is_array($reenviada)
            ? [
                'activo' => filter_var($reenviada[$dia]['activo'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'desde' => $reenviada[$dia]['desde'] ?? $rango['desde'],
                'hasta' => $reenviada[$dia]['hasta'] ?? $rango['hasta'],
            ]
            : $rango;
    }
    // ¿Ya tiene al menos un día guardado?
    $definida = collect($rangos)->contains('activo', true);
@endphp

@section('contenido')
{{-- Carga las funciones que hacen trabajar la tabla de disponibilidad (las mismas que usa el administrador) --}}
@include('admin.docentes._scripts')

{{-- "Mi disponibilidad": el docente registra o modifica los días y horas en que puede dar clase, con la misma tabla que usa el administrador --}}
<div class="pagina">
    <div class="pagina-encabezado">
        <div>
            <p class="migas"><a href="{{ route('panel.docente') }}">Panel Docente</a> › Mi disponibilidad</p>
            <h1>Mi disponibilidad</h1>
            <p class="encabezado-subtitulo">Marca los días en que puedes dar clase (lunes a viernes) y el horario de cada día. El administrador arma tus horarios dentro de esta disponibilidad.</p>
        </div>
        <div class="encabezado-acciones">
            <x-boton-regresar />
        </div>
    </div>

    {{-- Datos del docente y la disponibilidad que tiene guardada --}}
    <div class="resumen-grupo">
        <dl class="resumen-datos">
            <div><dt>Nombre</dt><dd><strong>{{ $docente->nombre_completo }}</strong></dd></div>
            <div><dt>Número de empleado</dt><dd><strong>{{ $docente->usuario }}</strong></dd></div>
            <div><dt>Disponibilidad guardada</dt><dd><strong>{{ $perfil->resumenDisponibilidad() }}</strong></dd></div>
        </dl>
    </div>

    @if ($bloqueado)
        {{-- Con clases en el periodo vigente la disponibilidad solo se consulta --}}
        <div class="aviso advertencia aviso-con-icono aviso-ancho">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
            <span>Tienes clases en el horario{{ $periodo ? ' de ' . $periodo->nombre : ' del periodo vigente' }}, por eso tu disponibilidad no se puede modificar. Si necesitas un cambio, pídeselo al administrador.</span>
        </div>
    @elseif (! $definida)
        {{-- Todavía no tiene ningún día guardado --}}
        <div class="aviso advertencia aviso-con-icono aviso-ancho">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
            <span>Aún no has definido tu disponibilidad. Mientras no la definas, el administrador no puede asignarte clases al armar los horarios.</span>
        </div>
    @endif

    {{-- Tabla para marcar días y horas (está en admin/docentes/_cuadricula-disponibilidad.blade.php). Al guardar, primero se revisan las horas y después se envían --}}
    <form method="POST" action="{{ route('docente.disponibilidad.update') }}" class="formulario-tarjeta tarjeta-media" novalidate
          x-data="{ ...disponibilidadDocente(@js($rangosIniciales)), habilitado() { return @js(! $bloqueado); } }"
          @submit="if (!habilitado() || !validarDisp()) $event.preventDefault()">
        @csrf
        @method('PUT')

        @include('admin.docentes._cuadricula-disponibilidad')

        {{-- "Cancelar" regresa al panel sin guardar; sin permiso para modificar solo queda "Volver" --}}
        <div class="formulario-acciones">
            <a href="{{ route('panel.docente') }}" class="btn btn-borde">{{ $bloqueado ? 'Volver' : 'Cancelar' }}</a>
            @unless ($bloqueado)
                <button type="submit" class="btn btn-primario">Guardar disponibilidad</button>
            @endunless
        </div>
    </form>
</div>
@endsection
