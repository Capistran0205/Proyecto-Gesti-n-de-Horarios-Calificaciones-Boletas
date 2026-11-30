@extends('layouts.panel')

@php
    $usuario = auth()->user();

    // [título, descripción, ruta (null = aún no disponible)]
    $opciones = match ($usuario->rol) {
        0 => [
            ['Administradores', 'Registrar, consultar, modificar y dar de baja administradores.', route('superusuario.administradores.index')],
            ['Capacidad de grupos', 'Consultar los grupos y ampliar o ajustar su capacidad máxima.', route('superusuario.grupos.index')],
            ['Restablecer contraseñas', 'Restablecer la contraseña de los demás usuarios del sistema.', null],
        ],
        1 => [
            ['Gestión de Docentes', 'Registrar, consultar, modificar y dar de baja docentes.', route('admin.docentes.index')],
            ['Gestión de Alumnos', 'Registrar, consultar, modificar y dar de baja alumnos.', route('admin.alumnos.index')],
            ['Gestión de Materias', 'Registrar, consultar, modificar y dar de baja materias.', route('admin.materias.index')],
            ['Gestión de Grupos', 'Registrar y consultar grupos, y asignar alumnos a cada uno.', route('admin.grupos.index')],
            ['Gestión de Horarios', 'Armar el horario de cada grupo y consultar el horario de los docentes.', route('admin.horarios.index')],
        ],
        2 => [
            ['Mi horario', 'Consultar tus clases de la semana: materia, grupo y aula.', route('docente.horario.index')],
            ['Calificaciones', 'Capturar y editar las calificaciones de tus grupos por bloque.', route('docente.calificaciones.index')],
        ],
        3 => [
            ['Mi horario', 'Consultar el horario de tu grupo: materia, docente y aula de cada clase.', route('alumno.horario.index')],
            ['Mis calificaciones', 'Consultar tus calificaciones por bloque y la final de cada materia.', route('alumno.calificaciones.index')],
        ],
        default => [],
    };
@endphp

@section('titulo', 'Panel ' . $usuario->nombreRol())

@section('contenido')
    @if (count($opciones) > 0)
        <p class="migas">Panel {{ $usuario->nombreRol() }}</p>
        <h1>Menú principal</h1>
        <p class="texto">Selecciona una opción para continuar.</p>

        <div class="tarjetas">
            @foreach ($opciones as [$titulo, $descripcion, $ruta])
                <section class="opcion">
                    <h2>{{ $titulo }}</h2>
                    <p>{{ $descripcion }}</p>
                    @if ($ruta)
                        <a href="{{ $ruta }}" class="boton-oscuro">Entrar</a>
                    @else
                        <button type="button" class="boton-oscuro" disabled>Entrar</button>
                    @endif
                </section>
            @endforeach
        </div>
    @else
        <div class="mensaje-central">
            <h2>Esta es la interfaz del {{ strtolower($usuario->nombreRol()) }}</h2>
        </div>
    @endif
@endsection