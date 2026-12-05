@extends('layouts.panel')

@section('titulo', 'Materia')

@section('contenido')
    <div class="formulario-tarjeta">
        <h1>{{ $materia->nombre }}</h1>

        <div class="fila">
            <dl class="dato-lectura">
                <dt>Clave</dt>
                <dd>{{ $materia->clave }}</dd>
            </dl>
            <dl class="dato-lectura">
                <dt>Semestre</dt>
                <dd>{{ $materia->semestre }}</dd>
            </dl>
        </div>
        <div class="fila">
            <dl class="dato-lectura">
                <dt>Tipo</dt>
                <dd>{{ $materia->tipo_texto }}</dd>
            </dl>
            <dl class="dato-lectura">
                <dt>Horas semanales</dt>
                <dd>{{ $materia->horas_semana }}</dd>
            </dl>
        </div>
        {{-- tipo_texto es el accessor del modelo Materia (Tronco común, Especialidad, Currículum ampliado o Formación laboral) --}}
        <dl class="dato-lectura">
            <dt>Área disciplinar</dt>
            <dd>{{ $materia->areaDisciplinar->descripcion }}</dd>
        </dl>
        <dl class="dato-lectura">
            {{-- Solo las materias de especialidad tienen especialidad: en las demás se muestra un guion --}}
            <dt>Especialidad</dt>
            <dd>{{ $materia->especialidad->descripcion ?? '—' }}</dd>
        </dl>
        {{-- Solo las materias de currículum ampliado y formación laboral pertenecen a una opción --}}
        @if ($materia->opcion)
            <dl class="dato-lectura">
                <dt>Opción de {{ $materia->opcion->siglas }}</dt>
                <dd>{{ $materia->opcion->nombre }}</dd>
            </dl>
        @endif
        <dl class="dato-lectura">
            <dt>Estado</dt>
            <dd>
                {{-- Comparación estricta: funciona porque el modelo castea estado a entero --}}
                @if ($materia->estado === \App\Models\Materia::ESTADO_ACTIVA)
                    <span class="insignia activo">Activo</span>
                @else
                    <span class="insignia baja">De baja</span>
                @endif
            </dd>
        </dl>
        {{-- Fechas: El modelo las convierte solo, por eso admiten format() --}}
        <div class="meta">
            Registrado: {{ $materia->fecha_registro->format('d/m/Y H:i') }}<br>
            Última modificación: {{ $materia->fecha_modificacion->format('d/m/Y H:i') }}
        </div>

        <div class="formulario-acciones">
            <a href="{{ route('admin.materias.index') }}" class="btn btn-borde">Volver</a>
            {{-- Solo las activas se editan: el controlador rechaza editar una materia de baja --}}
            @if ($materia->estado === \App\Models\Materia::ESTADO_ACTIVA)
                <a href="{{ route('admin.materias.edit', $materia) }}" class="btn btn-primario">Editar</a>
            @endif
        </div>
    </div>
@endsection
