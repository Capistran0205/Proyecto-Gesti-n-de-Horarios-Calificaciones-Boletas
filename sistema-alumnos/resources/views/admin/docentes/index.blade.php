@extends('layouts.panel')

@section('titulo', 'Docentes')
@section('titulo-exito', $contrasenaEntregada ?? null ? 'Docente registrado' : 'Operación exitosa')
@section('titulo-errores', 'No se pudo completar la operación')

@php
    // Si se intentó dar de baja a un docente que tiene clases en el periodo actual, el sistema guarda un aviso; con ese aviso la ventana de confirmación se abre sola
    $advertencia = session('advertencia_baja');
@endphp

@section('contenido')
    {{-- Pantalla principal de docentes. Las ventanas de confirmación (baja y reactivar) están al final y se abren con los botones de cada fila. La tecla Esc las cierra --}}
    <div class="pagina" @keydown.escape.window="modal = null" x-data="{
        modal: @js($advertencia ? 'baja' : null),
        nombre: @js($advertencia['nombre'] ?? ''),
        numero: @js($advertencia['usuario'] ?? ''),
        curp: @js($advertencia['curp'] ?? ''),
        accion: @js($advertencia ? route('admin.docentes.baja', $advertencia['id']) : ''),
        aviso: @js($advertencia['mensaje'] ?? ''),
        confirmar: @js($advertencia !== null)
    }">
        {{-- Título de la pantalla y botones para regresar o registrar un docente nuevo --}}
        <div class="pagina-encabezado">
            <div>
                <p class="migas"> <a href="{{ route('panel.administrador') }}">Panel Administrador </a>› Docentes</p>
                <h1>Docentes</h1>
            </div>
            <div class="encabezado-acciones">
                <x-boton-regresar />
                <a href="{{ route('admin.docentes.create') }}" class="btn btn-primario">+ Nuevo docente</a>
            </div>
        </div>

        {{-- Aviso: docentes activos que todavía no han elegido materias (sin materias no aparecen al asignar clases). Se oculta si ya se está viendo solo a esos docentes --}}
        @if ($sinMaterias > 0 && $materias !== 'sin')
            <div class="aviso advertencia aviso-docentes">
                <div class="aviso-texto">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                        stroke-linejoin="round" aria-hidden="true">
                        <path
                            d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z" />
                        <line x1="12" y1="9" x2="12" y2="13" />
                        <line x1="12" y1="17" x2="12.01" y2="17" />
                    </svg>
                    <div>
                        <strong>{{ $sinMaterias }}
                            {{ $sinMaterias === 1 ? 'docente activo aún no ha elegido materias' : 'docentes activos aún no han elegido materias' }}</strong>
                        Mientras no elijan materias, no aparecen al asignar clases en los horarios. Pídeles que las elijan
                        en su perfil o elígelas tú.
                    </div>
                </div>
                <a href="{{ route('admin.docentes.index', ['materias' => 'sin']) }}" class="btn btn-borde">Ver solo estos
                    docentes</a>
            </div>
        @endif

        {{-- Buscador: por número de empleado o nombre, y filtros por área, por estado (activo o de baja) y por si ya eligieron materias; se aplican solos al escribir o al elegir un valor --}}
        <form method="GET" action="{{ route('admin.docentes.index') }}" class="filtros" x-data>
            <div class="grupo crece">
                <label class="etiqueta" for="buscar">Buscar</label>
                <input class="entrada" type="search" id="buscar" name="buscar" value="{{ $buscar }}"
                    autocomplete="off" placeholder="Número de empleado o nombre"
                    @if ($buscar !== '') autofocus onfocus="this.setSelectionRange(this.value.length, this.value.length)" @endif
                    @input.debounce.500ms="$el.form.requestSubmit()">
            </div>
            <div class="grupo fijo">
                <label class="etiqueta" for="area">Área</label>
                <select class="entrada" id="area" name="area" @change="$el.form.requestSubmit()">
                    <option value="todos" @selected($area === 'todos')>Todas</option>
                    @foreach ($areas as $areaDisciplinar)
                        <option value="{{ $areaDisciplinar->id }}" @selected($area === (string) $areaDisciplinar->id)>
                            {{ $areaDisciplinar->descripcion }}</option>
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
            <div class="grupo fijo">
                <label class="etiqueta" for="materias">Materias</label>
                <select class="entrada" id="materias" name="materias" @change="$el.form.requestSubmit()">
                    <option value="todas" @selected($materias !== 'sin')>Todos</option>
                    <option value="sin" @selected($materias === 'sin')>Sin materias elegidas</option>
                </select>
            </div>
            <a href="{{ route('admin.docentes.index') }}" class="btn btn-borde">Limpiar</a>
        </form>

        {{-- Lista de docentes: una fila por cada docente --}}
        <div class="tabla-contenedor">
            <table class="tabla tabla-ancha">
                <thead>
                    <tr>
                        <th>Número de empleado</th>
                        <th>Nombre completo</th>
                        <th>CURP</th>
                        <th>Horas de plaza</th>
                        <th>Materias elegidas</th>
                        <th>Estado</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    {{-- Se repite una fila por cada docente encontrado --}}
                    @forelse ($docentes as $usuario)
                        <tr>
                            <td>{{ $usuario->usuario }}</td>
                            <td>{{ $usuario->nombre_completo }}</td>
                            <td>{{ $usuario->docente->curp }}</td>
                            <td class="sin-salto">{{ $usuario->docente->horas_plaza }} h</td>
                            <td class="sin-salto">
                                {{-- Cuántas materias activas tiene elegidas; en ámbar si todavía no eligió ninguna --}}
                                @if ((int) $usuario->materias_count === 0)
                                    <span class="insignia sin-materias">Sin materias</span>
                                @else
                                    <span class="insignia neutra">{{ $usuario->materias_count }}
                                        {{ (int) $usuario->materias_count === 1 ? 'materia' : 'materias' }}</span>
                                @endif
                            </td>
                            <td class="sin-salto">
                                {{-- Etiqueta verde si está activo y roja si está de baja --}}
                                @if ($usuario->estado === \App\Models\User::ESTADO_ACTIVO)
                                    <span class="insignia activo">Activo</span>
                                @else
                                    <span class="insignia baja">De baja</span>
                                @endif
                            </td>
                            <td>
                                <div class="acciones">
                                    {{-- Docente activo: se puede editar o dar de baja. Docente de baja: solo se puede reactivar --}}
                                    @if ($usuario->estado === \App\Models\User::ESTADO_ACTIVO)
                                        <a href="{{ route('admin.docentes.edit', $usuario) }}"
                                            class="btn btn-mini editar">Editar</a>
                                        <a href="{{ route('admin.docentes.materias.edit', $usuario) }}"
                                            class="btn btn-mini editar">Materias</a>
                                        <button type="button" class="btn btn-mini baja"
                                            @click="modal = 'baja'; aviso = ''; confirmar = false; nombre = @js($usuario->nombre_completo); numero = @js($usuario->usuario); curp = @js($usuario->docente->curp); accion = @js(route('admin.docentes.baja', $usuario))">Dar
                                            de baja</button>
                                    @else
                                        <button type="button" class="btn btn-mini reactivar"
                                            @click="modal = 'reactivar'; nombre = @js($usuario->nombre_completo); numero = @js($usuario->usuario); curp = @js($usuario->docente->curp); accion = @js(route('admin.docentes.reactivar', $usuario))">Reactivar</button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                        {{-- Mensaje que sale cuando la búsqueda no encuentra a nadie --}}
                    @empty
                        <tr>
                            <td colspan="7" class="vacio">No se encontraron docentes.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Total de docentes y botones para cambiar de página (15 por página) --}}
        <div class="pie-tabla">
            <span>Mostrando {{ $docentes->count() }} de {{ $docentes->total() }} docentes</span>
            <x-paginacion :paginador="$docentes" />
        </div>

        {{-- Ventana para confirmar la baja. Si el docente tiene clases en el periodo actual, aquí aparece un aviso y hay que confirmar otra vez. La baja no borra nada: el docente se puede reactivar después --}}
        <div class="modal-fondo" x-show="modal === 'baja'" x-cloak role="dialog" aria-modal="true">
            <div class="modal" @click.outside="modal = null">
                <h2>¿Dar de baja a <span x-text="nombre"></span>?</h2>
                <p>El docente ya no podrá ingresar al sistema. Sus datos, horarios y calificaciones registradas se
                    conservan, y puedes reactivarlo cuando lo necesites.</p>
                <div class="aviso advertencia" x-show="aviso" x-text="aviso"></div>
                <dl class="ficha">
                    <div>
                        <dt>Número de empleado</dt>
                        <dd x-text="numero"></dd>
                    </div>
                    <div>
                        <dt>CURP</dt>
                        <dd x-text="curp"></dd>
                    </div>
                </dl>
                <form method="POST" :action="accion" class="modal-acciones">
                    @csrf
                    @method('PATCH')
                    {{-- Marca que indica que ya se vio el aviso y se quiere continuar con la baja --}}
                    <input type="hidden" name="confirmar" :value="confirmar ? 1 : 0">
                    <button type="button" class="btn btn-borde" @click="modal = null">Cancelar</button>
                    <button type="submit" class="btn btn-peligro" x-text="aviso ? 'Confirmar baja' : 'Dar de baja'">Dar
                        de baja</button>
                </form>
            </div>
        </div>

        {{-- Ventana para confirmar que se reactiva a un docente dado de baja --}}
        <div class="modal-fondo" x-show="modal === 'reactivar'" x-cloak role="dialog" aria-modal="true">
            <div class="modal" @click.outside="modal = null">
                <h2>¿Reactivar a <span x-text="nombre"></span>?</h2>
                <p>El docente podrá volver a ingresar al sistema con su número de empleado. Su información se conserva tal
                    como estaba al darlo de baja.</p>
                <dl class="ficha">
                    <div>
                        <dt>Número de empleado</dt>
                        <dd x-text="numero"></dd>
                    </div>
                    <div>
                        <dt>CURP</dt>
                        <dd x-text="curp"></dd>
                    </div>
                </dl>
                <form method="POST" :action="accion" class="modal-acciones">
                    @csrf
                    @method('PATCH')
                    <button type="button" class="btn btn-borde" @click="modal = null">Cancelar</button>
                    <button type="submit" class="btn btn-exito">Reactivar</button>
                </form>
            </div>
        </div>
    </div>
@endsection
