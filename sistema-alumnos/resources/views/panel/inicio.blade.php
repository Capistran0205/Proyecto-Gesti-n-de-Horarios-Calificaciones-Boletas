@extends('layouts.panel')

{{-- Menú principal de cada rol: muestra como tarjetas las opciones a las que puede entrar quien inició sesión. --}}
{{-- Las opciones se definen más abajo, en la lista $opciones; para agregar una, basta con añadirla al rol que corresponda. --}}
@php
    // Usuario que inició sesión.
    $usuario = auth()->user();

    // Opciones del menú según el rol de quien entró (0 SuperUsuario, 1 Administrador, 2 Docente, 3 Alumno).
    // Cada opción lleva tres datos: título, descripción y la dirección a la que entra.
    // Si la dirección está vacía (null), la opción todavía no está disponible y su botón sale desactivado.
    $opciones = match ($usuario->rol) {
        0 => [
            ['Administradores', 'Registrar, consultar, modificar y dar de baja administradores.', route('superusuario.administradores.index')],
            ['Capacidad de grupos', 'Consultar los grupos y ampliar o ajustar su capacidad máxima.', route('superusuario.grupos.index')],
            ['Aulas', 'Registrar y modificar las aulas, incluidas las especiales (laboratorios, talleres, cómputo). No se dan de baja.', route('superusuario.aulas.index')],
            ['Periodos escolares', 'Registrar y modificar los periodos escolares (semestres). No se dan de baja.', route('superusuario.periodos.index')],
            ['Cupo de ofertas CA/FL', 'Consultar el cupo de cada oferta de currículum ampliado y formación laboral y ampliarlo cuando haga falta.', route('superusuario.ofertas.index')],
            ['Restablecer contraseñas', 'Restablecer la contraseña de los demás usuarios del sistema.', null],
        ],
        1 => [
            ['Gestión de Docentes', 'Registrar, consultar, modificar y dar de baja docentes.', route('admin.docentes.index')],
            ['Gestión de Alumnos', 'Registrar, consultar, modificar y dar de baja alumnos.', route('admin.alumnos.index')],
            ['Gestión de Materias', 'Registrar, consultar, modificar y dar de baja materias.', route('admin.materias.index')],
            ['Gestión de Grupos', 'Registrar y consultar grupos, y asignar alumnos a cada uno.', route('admin.grupos.index')],
            ['Gestión de Horarios', 'Armar el horario de cada grupo y consultar el horario de los docentes.', route('admin.horarios.index')],
            ['Ofertas de CA y FL', 'Abrir cada periodo las opciones de currículum ampliado y formación laboral, asignarles docente y armar su horario.', route('admin.ofertas.index')],
        ],
        2 => [
            ['Mi horario', 'Consultar tus clases de la semana: materia, grupo y aula.', route('docente.horario.index')],
            ['Mi perfil académico', 'Elegir las materias que puedes impartir. Son las que el administrador puede asignarte en los horarios.', route('docente.perfil.index')],
            ['Mi disponibilidad', 'Registrar o modificar los días y las horas en que puedes dar clase.', route('docente.disponibilidad.edit')],
            ['Calificaciones', 'Capturar y editar las calificaciones de tus grupos por bloque.', route('docente.calificaciones.index')],
        ],
        3 => [
            ['Mi horario', 'Consultar el horario de tu grupo: materia, docente y aula de cada clase.', route('alumno.horario.index')],
            ['Mi currículum', 'Elegir tu currículum ampliado (1.º semestre) o tu formación laboral (3.º) y consultar las opciones que ya tienes.', route('alumno.curriculo.index')],
            ['Mis calificaciones', 'Consultar tus calificaciones por bloque y la final de cada materia.', route('alumno.calificaciones.index')],
        ],
        // Cualquier otro rol no tiene opciones.
        default => [],
    };
@endphp

{{-- Título de la pestaña del navegador: "Panel" y el nombre del rol (por ejemplo, Panel Docente). --}}
@section('titulo', 'Panel ' . $usuario->nombreRol())

@section('contenido')
    {{-- Si el rol tiene opciones, se muestran como tarjetas; si no, solo se muestra un mensaje. --}}
    @if (count($opciones) > 0)
        <p class="migas">Panel {{ $usuario->nombreRol() }}</p>
        <h1>Menú principal</h1>
        <p class="texto">Selecciona una opción para continuar.</p>

        <div class="tarjetas">
            {{-- Una tarjeta por cada opción del menú. --}}
            @foreach ($opciones as [$titulo, $descripcion, $ruta])
                <section class="opcion">
                    <h2>{{ $titulo }}</h2>
                    <p>{{ $descripcion }}</p>
                    {{-- Con dirección: el botón entra a la opción. Sin dirección (todavía no disponible): el botón aparece desactivado. --}}
                    @if ($ruta)
                        <a href="{{ $ruta }}" class="boton-oscuro">Entrar</a>
                    @else
                        <button type="button" class="boton-oscuro" disabled>Entrar</button>
                    @endif
                </section>
            @endforeach
        </div>
    @else
        {{-- Rol sin opciones: solo se muestra un mensaje con el nombre de su interfaz. --}}
        <div class="mensaje-central">
            <h2>Esta es la interfaz del {{ strtolower($usuario->nombreRol()) }}</h2>
        </div>
    @endif
@endsection