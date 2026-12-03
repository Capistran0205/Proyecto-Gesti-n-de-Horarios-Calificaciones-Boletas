@extends('layouts.panel')

@section('titulo', 'Alumno')

@section('contenido')
{{-- Pantalla de solo lectura: muestra todos los datos del alumno, sin poder cambiarlos --}}
<div class="formulario-tarjeta">
    <h1>{{ $alumno->nombre_completo }}</h1>

    {{-- Matrícula y si el alumno está activo o de baja --}}
    <div class="fila">
        <dl class="dato-lectura"><dt>Matrícula</dt><dd>{{ $alumno->usuario }}</dd></dl>
        <dl class="dato-lectura">
            <dt>Estado</dt>
            <dd>
                @if ($alumno->estado === \App\Models\User::ESTADO_ACTIVO)
                    <span class="insignia activo">Activo</span>
                @else
                    <span class="insignia baja">De baja</span>
                @endif
            </dd>
        </dl>
    </div>
    {{-- Correo electrónico del alumno --}}
    <dl class="dato-lectura"><dt>Correo electrónico</dt><dd>{{ $alumno->correo_electronico }}</dd></dl>
    {{-- CURP y NSS (si no tiene NSS, aparece "Sin NSS") --}}
    <div class="fila">
        <dl class="dato-lectura"><dt>CURP</dt><dd>{{ $alumno->alumno->curp }}</dd></dl>
        <dl class="dato-lectura"><dt>NSS</dt><dd>{{ $alumno->alumno->nss ?? 'Sin NSS' }}</dd></dl>
    </div>
    {{-- Año en que ingresó y semestre que cursa --}}
    <div class="fila">
        <dl class="dato-lectura"><dt>Generación (año de ingreso)</dt><dd>{{ $alumno->alumno->anio_ingreso }}</dd></dl>
        <dl class="dato-lectura"><dt>Semestre</dt><dd>{{ $alumno->alumno->semestre }}</dd></dl>
    </div>
    {{-- Especialidad (solo desde 5.º semestre) y grupo del periodo en curso --}}
    <div class="fila">
        <dl class="dato-lectura"><dt>Área de especialidad</dt><dd>{{ $alumno->alumno->especialidad->descripcion ?? 'No aplica (desde 5.º semestre)' }}</dd></dl>
        <dl class="dato-lectura"><dt>Grupo del periodo vigente</dt><dd>{{ $grupoVigente->nombre ?? 'Sin grupo' }}</dd></dl>
    </div>

    {{-- Fecha en que se registró y fecha de la última modificación --}}
    <div class="meta">
        Registrado: {{ $alumno->fecha_registro->format('d/m/Y H:i') }}<br>
        Última modificación: {{ $alumno->fecha_modificacion->format('d/m/Y H:i') }}
    </div>

    {{-- Botón para volver al listado y, si el alumno está activo, botón para editarlo --}}
    <div class="formulario-acciones">
        <a href="{{ route('admin.alumnos.index') }}" class="btn btn-borde">Volver</a>
        @if ($alumno->estado === \App\Models\User::ESTADO_ACTIVO)
            <a href="{{ route('admin.alumnos.edit', $alumno) }}" class="btn btn-primario">Editar</a>
        @endif
    </div>
</div>
@endsection
