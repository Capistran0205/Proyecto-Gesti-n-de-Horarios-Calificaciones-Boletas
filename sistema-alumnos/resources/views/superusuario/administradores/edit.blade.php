@extends('layouts.panel')

@section('titulo', 'Modificar administrador')
@section('titulo-errores', 'No se pudieron guardar los cambios')

@section('contenido')
    <form method="POST" action="{{ route('superusuario.administradores.update', $administrador) }}" class="formulario-tarjeta"
        novalidate>
        @csrf
        @method('PUT') {{-- Necesario para que Laravel trate el método PUT (necesario para actualizar) ya que por defecto HTML solo envían GET y POST --}}
        <h1>Modificar administrador</h1>
        {{-- Mismos campos que el alta; 'modo' permite bloquear el número de empleado, que no se edita --}}
        @include('superusuario.administradores._form', ['modo' => 'editar'])
        {{-- La contraseña no se edita aquí: la cambia el propio usuario mediante la recuperación de contraseña --}}
        <div class="nota-vacia">La contraseña solo cambia por restablecimiento</div>

        <div class="meta"> {{-- Formateo de las fechas de registro y última modificación de un administrador --}}
            Registrado · {{ $administrador->fecha_registro->format('d/m/Y H:i') }}<br>
            Última modificación · {{ $administrador->fecha_modificacion->format('d/m/Y H:i') }}
        </div>

        <div class="formulario-acciones">
            <a href="{{ route('superusuario.administradores.index') }}" class="btn btn-borde">Cancelar</a>
            <button type="submit" class="btn btn-primario">Guardar cambios</button>
        </div>
    </form>
@endsection
