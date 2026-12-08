@extends('layouts.panel')

@section('titulo', 'Alumnos')
@section('titulo-exito', $contrasenaEntregada ?? null ? 'Alumno registrado' : 'Operación exitosa')
@section('titulo-errores', 'No se pudo completar la operación')

@section('contenido')
    {{-- Pantalla principal de alumnos. Las ventanas de confirmación (baja y reactivación) están al final y se abren con los botones de cada fila. La tecla Esc las cierra --}}
    <div class="pagina" @keydown.escape.window="modal = null" x-data="{
        modal: null,
        nombre: '',
        matricula: '',
        grupo: '',
        accion: '',
        semestre: '',
        especialidad: '',
        requiereEspecialidad() { return Number(this.semestre) >= 5; }
    }">
        {{-- Título de la pantalla y botones para regresar o registrar un alumno nuevo --}}
        <div class="pagina-encabezado">
            <div>
                <p class="migas"> <a href="{{ route('panel.administrador') }}">Panel Administrador </a>› Alumnos</p>
                <h1>Alumnos</h1>
            </div>
            <div class="encabezado-acciones">
                <x-boton-regresar />
                <a href="{{ route('admin.alumnos.create') }}" class="btn btn-primario">+ Nuevo alumno</a>
            </div>
        </div>

        {{-- Buscador por matrícula o nombre, y filtros por semestre, grupo (del periodo en curso) y estado (activo o de baja); se aplican solos al escribir o al elegir un valor --}}
        <form method="GET" action="{{ route('admin.alumnos.index') }}" class="filtros" x-data>
            <div class="grupo crece">
                <label class="etiqueta" for="buscar">Buscar</label>
                <input class="entrada" type="search" id="buscar" name="buscar" value="{{ $buscar }}"
                    autocomplete="off" placeholder="Matrícula o nombre"
                    @if ($buscar !== '') autofocus onfocus="this.setSelectionRange(this.value.length, this.value.length)" @endif
                    @input.debounce.500ms="$el.form.requestSubmit()">
            </div>
            <div class="grupo medio">
                <label class="etiqueta" for="semestre">Semestre</label>
                <select class="entrada" id="semestre" name="semestre" @change="$el.form.requestSubmit()">
                    <option value="todos" @selected($semestre === 'todos')>Todos</option>
                    @for ($numero = \App\Models\Alumno::SEMESTRE_MINIMO; $numero <= \App\Models\Alumno::SEMESTRE_MAXIMO; $numero++)
                        <option value="{{ $numero }}" @selected($semestre === (string) $numero)>{{ $numero }}</option>
                    @endfor
                </select>
            </div>
            <div class="grupo medio">
                <label class="etiqueta" for="grupo">Grupo</label>
                <select class="entrada" id="grupo" name="grupo" @change="$el.form.requestSubmit()">
                    <option value="todos" @selected($grupo === 'todos')>Todos</option>
                    @foreach ($grupos as $grupoVigente)
                        <option value="{{ $grupoVigente->id }}" @selected($grupo === (string) $grupoVigente->id)>{{ $grupoVigente->nombre }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="grupo medio">
                <label class="etiqueta" for="estado">Estado</label>
                <select class="entrada" id="estado" name="estado" @change="$el.form.requestSubmit()">
                    <option value="todos" @selected($estado === 'todos')>Todos</option>
                    <option value="1" @selected($estado === '1')>Activo</option>
                    <option value="0" @selected($estado === '0')>De baja</option>
                </select>
            </div>
            <a href="{{ route('admin.alumnos.index') }}" class="btn btn-borde">Limpiar</a>
        </form>

        {{-- Lista de alumnos: una fila por cada alumno --}}
        <div class="tabla-contenedor">
            <table class="tabla tabla-ancha">
                <thead>
                    <tr>
                        <th>Matrícula</th>
                        <th>Nombre completo</th>
                        <th>CURP</th>
                        <th>Correo</th>
                        <th>Sem.</th>
                        <th>Área</th>
                        <th>Grupo</th>
                        <th>Estado</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    {{-- Se repite una fila por cada alumno encontrado --}}
                    @forelse ($alumnos as $usuario)
                        {{-- Grupo de este alumno en el periodo en curso (puede no tener) --}}
                        @php $grupoDelAlumno = $gruposDeAlumnos->get($usuario->id); @endphp
                        <tr>
                            <td class="sin-salto">{{ $usuario->usuario }}</td>
                            <td class="sin-salto">{{ $usuario->nombre_completo }}</td>
                            <td class="sin-salto">{{ $usuario->alumno->curp }}</td>
                            <td>{{ $usuario->correo_electronico }}</td>
                            <td>{{ $usuario->alumno->semestre }}</td>
                            <td>{{ $usuario->alumno->especialidad->descripcion ?? '—' }}</td>
                            <td class="sin-salto">
                                {{-- Muestra su grupo o, si no tiene, "Sin grupo" --}}
                                @if ($grupoDelAlumno)
                                    {{ $grupoDelAlumno->nombre }}
                                @else
                                    <span class="tenue">Sin grupo</span>
                                @endif
                            </td>
                            <td>
                                {{-- Etiqueta verde si está activo y roja si está de baja --}}
                                @if ($usuario->estado === \App\Models\User::ESTADO_ACTIVO)
                                    <span class="insignia activo">Activo</span>
                                @else
                                    <span class="insignia baja">De baja</span>
                                @endif
                            </td>
                            <td>
                                <div class="acciones">
                                    {{-- Alumno activo: se puede editar o dar de baja. Alumno de baja: solo se puede reactivar --}}
                                    @if ($usuario->estado === \App\Models\User::ESTADO_ACTIVO)
                                        <a href="{{ route('admin.alumnos.edit', $usuario) }}"
                                            class="btn btn-mini editar">Editar</a>
                                        {{-- Registrar o corregir su currículum ampliado y su formación laboral (Plan 13) --}}
                                        <a href="{{ route('admin.alumnos.opcion.edit', $usuario) }}"
                                            class="btn btn-mini editar">CA / FL</a>
                                        <button type="button" class="btn btn-mini baja"
                                            @click="modal = 'baja'; nombre = @js($usuario->nombre_completo); matricula = @js($usuario->usuario); grupo = @js($grupoDelAlumno->nombre ?? ''); accion = @js(route('admin.alumnos.baja', $usuario))">Dar
                                            de baja</button>
                                    @else
                                        <button type="button" class="btn btn-mini reactivar"
                                            @click="modal = 'reactivar'; nombre = @js($usuario->nombre_completo); matricula = @js($usuario->usuario); semestre = @js((string) $usuario->alumno->semestre); especialidad = @js((string) ($usuario->alumno->id_especialidad ?? '')); accion = @js(route('admin.alumnos.reactivar', $usuario))">Reactivar</button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                        {{-- Mensaje que sale cuando la búsqueda no encuentra a nadie --}}
                    @empty
                        <tr>
                            <td colspan="9" class="vacio">No se encontraron alumnos.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Total de alumnos y botones para cambiar de página (15 por página) --}}
        <div class="pie-tabla">
            <span>Mostrando {{ $alumnos->count() }} de {{ $alumnos->total() }} alumnos</span>
            <x-paginacion :paginador="$alumnos" />
        </div>

        {{-- Ventana para confirmar la baja. Avisa que el alumno perderá el acceso y saldrá de su grupo actual, pero que su historial y sus calificaciones se conservan. La baja no borra nada: se puede reactivar --}}
        <div class="modal-fondo" x-show="modal === 'baja'" x-cloak role="dialog" aria-modal="true">
            <div class="modal" @click.outside="modal = null">
                <h2>Dar de baja alumno</h2>
                <p>Vas a dar de baja a <strong x-text="nombre"></strong> (<span x-text="matricula"></span>).</p>
                <div class="aviso advertencia">
                    El alumno perderá acceso<span x-show="grupo"> y saldrá de su grupo (<span x-text="grupo"></span>),
                        liberando el cupo</span>.
                    Conserva su historial y calificaciones.
                </div>
                <p class="nota-pequena">La baja es lógica: no se elimina ningún registro y se puede reactivar.</p>
                <form method="POST" :action="accion" class="modal-acciones">
                    @csrf
                    @method('PATCH')
                    <button type="button" class="btn btn-borde" @click="modal = null">Cancelar</button>
                    <button type="submit" class="btn btn-peligro">Confirmar baja</button>
                </form>
            </div>
        </div>

        {{-- Ventana para reactivar a un alumno dado de baja. El semestre no avanza solo: aquí se confirma o se corrige y, si queda en 5.º o 6.º, también hay que elegir la especialidad. El alumno queda sin grupo; se le asigna después --}}
        <div class="modal-fondo" x-show="modal === 'reactivar'" x-cloak role="dialog" aria-modal="true">
            <div class="modal" @click.outside="modal = null">
                <h2>Reactivar alumno</h2>
                <p>Vas a reactivar a <strong x-text="nombre"></strong> (<span x-text="matricula"></span>).</p>
                <div class="aviso exito">El alumno recupera su acceso y conserva su historial y calificaciones. Quedará sin
                    grupo: la asignación se hace después.</div>
                <form method="POST" :action="accion">
                    @csrf
                    @method('PATCH')
                    <div class="campo-grupo">
                        <label class="etiqueta" for="reactivar_semestre">Semestre actual *</label>
                        <select class="entrada" id="reactivar_semestre" name="semestre" x-model="semestre"
                            @change="if (!requiereEspecialidad()) especialidad = ''">
                            @for ($numero = \App\Models\Alumno::SEMESTRE_MINIMO; $numero <= \App\Models\Alumno::SEMESTRE_MAXIMO; $numero++)
                                <option value="{{ $numero }}">{{ $numero }}</option>
                            @endfor
                        </select>
                    </div>
                    {{-- La especialidad solo aparece si el semestre es 5 o 6 --}}
                    <div class="campo-grupo" x-show="requiereEspecialidad()">
                        <label class="etiqueta" for="reactivar_especialidad">Área de especialidad *</label>
                        <select class="entrada" id="reactivar_especialidad" name="id_especialidad"
                            x-model="especialidad" :disabled="!requiereEspecialidad()">
                            <option value="">Selecciona</option>
                            @foreach ($especialidades as $especialidad)
                                <option value="{{ $especialidad->id }}">{{ $especialidad->descripcion }}</option>
                            @endforeach
                        </select>
                    </div>
                    <p class="ayuda">El semestre no se actualiza solo: confírmalo o corrígelo antes de reactivar. Desde
                        5.º semestre es necesario asignar el área.</p>
                    <div class="modal-acciones">
                        <button type="button" class="btn btn-borde" @click="modal = null">Cancelar</button>
                        <button type="submit" class="btn btn-exito">Confirmar reactivación</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
