@extends('layouts.panel')

@section('titulo', 'Modificar disponibilidad')
@section('titulo-errores', 'No se pudo guardar la disponibilidad')

@php
    // Si hubo un error se conserva lo que la persona ya había marcado; si no, se muestra la disponibilidad que el docente ya tenía guardada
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
@endphp

@section('contenido')
{{-- Carga las funciones que hacen trabajar la tabla de disponibilidad --}}
@include('admin.docentes._scripts')

{{-- Pantalla para cambiar la disponibilidad de un docente que ya está registrado. Al guardar, primero se revisan las horas y después se envían --}}
<form method="POST" action="{{ route('admin.docentes.disponibilidad.update', $docente) }}" class="formulario-tarjeta tarjeta-media" novalidate
      x-data="{ ...disponibilidadDocente(@js($rangosIniciales)), habilitado() { return true; } }"
      @submit="if (!validarDisp()) $event.preventDefault()">
    @csrf
    @method('PUT')
    <h1>Modificar Disponibilidad Semanal</h1>
    <p class="subtitulo">Cambio de Disponibilidad de Docente Registrado · Marca los días en que labora (lunes a viernes) y su horario de cada día.</p>

    {{-- Tabla para marcar días y horas (está en _cuadricula-disponibilidad.blade.php) --}}
    @include('admin.docentes._cuadricula-disponibilidad')

    {{-- "Cancelar" regresa a la pantalla de modificar docente sin guardar --}}
    <div class="formulario-acciones">
        <a href="{{ route('admin.docentes.edit', $docente) }}" class="btn btn-borde">Cancelar</a>
        <button type="submit" class="btn btn-primario">Guardar disponibilidad</button>
    </div>
</form>
@endsection
