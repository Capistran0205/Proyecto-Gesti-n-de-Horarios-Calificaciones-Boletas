@extends('layouts.panel')

@section('titulo', 'Cupo de la oferta')
@section('titulo-errores', 'No se pudo guardar el cupo')

@php
    $materia = $oferta->materia;
    $opcion = $materia->opcion;
@endphp

@section('contenido')
{{-- Mismo diseño que "Capacidad del grupo": aquí solo se edita el cupo; lo demás es de consulta --}}
<form method="POST" action="{{ route('superusuario.ofertas.cupo.update', $oferta) }}" class="formulario-tarjeta" novalidate>
    @csrf
    @method('PUT')
    <h1>Cupo de {{ $opcion->siglas }} {{ $opcion->nombre }}</h1>

    <div class="campo-grupo">
        <label class="etiqueta" for="periodo">Periodo</label>
        <input class="entrada" type="text" id="periodo" value="{{ $oferta->periodo->nombre }}" disabled>
    </div>

    <div class="campo-grupo">
        <label class="etiqueta" for="materia">Materia</label>
        <input class="entrada" type="text" id="materia" value="{{ $materia->clave }} · {{ $materia->nombre }} ({{ $materia->semestre }}.º semestre)" disabled>
    </div>

    <div class="campo-grupo">
        <label class="etiqueta" for="docente">Docente</label>
        <input class="entrada" type="text" id="docente" value="{{ $oferta->docente->usuario->nombre_completo }}" disabled>
    </div>

    @unless ($editable)
        <div class="aviso advertencia">El periodo {{ $oferta->periodo->nombre }} ya terminó: el cupo de la oferta no se puede modificar.</div>
    @endunless

    <div class="fila">
        <div class="campo-grupo">
            <label class="etiqueta" for="capacidad_max">Cupo máximo *</label>
            <input class="entrada @error('capacidad_max') invalido @enderror" type="number" id="capacidad_max" name="capacidad_max"
                   min="{{ max(1, $inscritos) }}" max="{{ $cupoMaximo }}" step="1" inputmode="numeric"
                   value="{{ old('capacidad_max', $oferta->capacidad_max) }}" @disabled(! $editable) @if ($editable) autofocus @endif>
        </div>
        <div class="campo-grupo">
            <label class="etiqueta" for="inscritos">Alumnos inscritos</label>
            <input class="entrada" type="text" id="inscritos" value="{{ $inscritos }}" readonly>
        </div>
    </div>

    @if ($oferta->sobrecupo() > 0)
        <div class="aviso advertencia">La oferta tiene {{ $inscritos }} inscritos y su cupo es de {{ $oferta->capacidad_max }}: la inscripción automática rebasó el cupo. Amplíalo si quieres que vuelva a haber lugares.</div>
    @endif

    <p class="ayuda">La oferta se abre con {{ $cupoInicial }} lugares. El cupo no puede ser menor a los alumnos ya inscritos y no puede pasar de {{ $cupoMaximo }}. El administrador no puede modificarlo.</p>

    <div class="meta">
        Registrada: {{ $oferta->fecha_registro->format('d/m/Y H:i') }}<br>
        Última modificación: {{ $oferta->fecha_modificacion->format('d/m/Y H:i') }}
    </div>

    <div class="formulario-acciones">
        <a href="{{ route('superusuario.ofertas.index', ['periodo' => $oferta->id_periodo]) }}" class="btn btn-borde">{{ $editable ? 'Cancelar' : 'Volver' }}</a>
        @if ($editable)
            <button type="submit" class="btn btn-primario">Guardar cupo</button>
        @endif
    </div>
</form>
@endsection
