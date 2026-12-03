@extends('layouts.panel')

@section('titulo', 'Modificar docente')
@section('titulo-errores', 'No se pudieron guardar los cambios')

@php
    // Filas de estudios: si hubo un error se conserva lo que se escribió; si no, se muestran los estudios ya guardados del docente
    $estudiosIniciales = old('estudios') !== null
        ? collect(old('estudios'))->map(fn ($e) => ['grado' => (string) ($e['grado_estudio'] ?? ''), 'descripcion' => $e['descripcion'] ?? ''])->values()->all()
        : $docente->docente->estudios->sortBy('id')->map(fn ($e) => ['grado' => (string) $e->grado_estudio, 'descripcion' => $e->descripcion])->values()->all();
@endphp

@section('contenido')
{{-- Carga las funciones que hacen trabajar las filas de estudios --}}
@include('admin.docentes._scripts')

{{-- Formulario para modificar los datos de un docente ya registrado. Aquí no se cambian la contraseña ni el número de empleado; la disponibilidad se cambia en su propia pantalla --}}
<form method="POST" action="{{ route('admin.docentes.update', $docente) }}" class="formulario-tarjeta" novalidate
      x-data="{ ...estudiosDocente(@js($estudiosIniciales), 4) }">
    @csrf
    @method('PUT')
    <h1>Modificar docente</h1>

    {{-- Campos del formulario (están en _form.blade.php) --}}
    @include('admin.docentes._form', ['modo' => 'editar'])

    <p class="ayuda">El correo, la CURP y el RFC deben ser únicos: no pueden repetirse con los de otro docente.</p>
    {{-- Aviso: la contraseña no se cambia desde esta pantalla --}}
    <div class="nota-vacia">La contraseña solo cambia por restablecimiento</div>

    {{-- Fecha en que se registró y fecha de la última modificación (solo informativas) --}}
    <div class="meta">
        Registrado: {{ $docente->fecha_registro->format('d/m/Y H:i') }}<br>
        Última modificación: {{ $docente->fecha_modificacion->format('d/m/Y H:i') }}
    </div>

    {{-- "Cancelar" regresa al listado sin guardar; "Guardar cambios" actualiza al docente --}}
    <div class="formulario-acciones">
        <a href="{{ route('admin.docentes.index') }}" class="btn btn-borde">Cancelar</a>
        <button type="submit" class="btn btn-primario">Guardar cambios</button>
    </div>
</form>
@endsection
