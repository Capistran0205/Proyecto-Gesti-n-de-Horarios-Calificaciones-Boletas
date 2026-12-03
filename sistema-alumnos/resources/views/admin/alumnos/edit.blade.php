@extends('layouts.panel')

@section('titulo', 'Modificar alumno')
@section('titulo-errores', 'No se pudieron guardar los cambios')

@section('contenido')
{{-- Formulario para modificar los datos de un alumno ya registrado. No se cambian su matrícula ni su contraseña. Si ya está en un grupo del periodo en curso, su semestre y su especialidad quedan bloqueados --}}
<form method="POST" action="{{ route('admin.alumnos.update', $alumno) }}" class="formulario-tarjeta" novalidate
      x-data="{
          semestre: @js((string) old('semestre', $alumno->alumno->semestre)),
          especialidad: @js((string) old('id_especialidad', $alumno->alumno->id_especialidad ?? '')),
          requiereEspecialidad() { return Number(this.semestre) >= 5; }
      }">
    @csrf
    @method('PUT')
    <h1>Modificar alumno</h1>

    {{-- Campos del formulario (están en _form.blade.php) --}}
    @include('admin.alumnos._form', ['modo' => 'editar'])

    <p class="ayuda">El correo y la CURP deben ser únicos: no pueden repetirse con los de otro alumno. El área de especialidad se asigna desde 5.º semestre.</p>

    {{-- Si el alumno ya tiene grupo, se explica por qué el semestre no se puede cambiar --}}
    @if ($grupoVigente)
        <div class="nota-vacia">Está en el grupo {{ $grupoVigente->nombre }}: el semestre no se puede cambiar sin sacarlo del grupo.</div>
    @endif
    {{-- Aviso: la contraseña no se cambia desde esta pantalla --}}
    <div class="nota-vacia">La contraseña no se modifica aquí: el propio alumno la restablece desde el apartado correspondiente del sistema.</div>

    {{-- Fecha en que se registró y fecha de la última modificación (solo informativas) --}}
    <div class="meta">
        Registrado: {{ $alumno->fecha_registro->format('d/m/Y H:i') }}<br>
        Última modificación: {{ $alumno->fecha_modificacion->format('d/m/Y H:i') }}
    </div>

    {{-- "Cancelar" regresa al listado sin guardar; "Guardar cambios" actualiza al alumno --}}
    <div class="formulario-acciones">
        <a href="{{ route('admin.alumnos.index') }}" class="btn btn-borde">Cancelar</a>
        <button type="submit" class="btn btn-primario">Guardar cambios</button>
    </div>
</form>
@endsection
