@extends('layouts.panel')

@section('titulo', 'Mi currículum')
@section('titulo-errores', 'No se pudo registrar tu elección')
@section('titulo-exito', 'Elección registrada')

@php
    use App\Models\OpcionCaFl;

    // "1.er", "3.er" y "2.º", "4.º"...: cómo se escribe el semestre en las frases de la pantalla
    $ordinal = fn(int $numero): string => in_array($numero, [1, 3], true) ? "{$numero}.er" : "{$numero}.º";

    // Une los nombres de día con "y" al final: "Lun y Mié", "Lun, Mar y Jue"
    $unirDias = function (array $nombres): string {
        $ultimo = array_pop($nombres);

        return $nombres === [] ? $ultimo : implode(', ', $nombres) . ' y ' . $ultimo;
    };

    // Texto del horario de una oferta a partir de sus clases (cada una con dia_semana y bloque).
    // Si todos los días tienen la misma hora: "Lun y Mié · 19:40–20:30". Si no: "7 h: Lun, Mar y Jue 15:00–16:40 · Vie 15:00–15:50".
    $horarioDe = function ($clases) use ($unirDias): string {
        if ($clases->isEmpty()) {
            return 'Por definir';
        }

        $bloques = config('horario.bloques');
        $nombresDias = config('horario.dias');

        // Por cada día, las horas de sus clases: los bloques seguidos se juntan en un solo tramo
        $horasPorDia = $clases
            ->groupBy('dia_semana')
            ->sortKeys()
            ->map(function ($delDia) use ($bloques) {
                $numeros = $delDia->pluck('bloque')->sort()->values()->all();
                $tramos = [];
                $inicio = $anterior = $numeros[0];

                foreach (array_slice($numeros, 1) as $numero) {
                    if ($numero !== $anterior + 1) {
                        $tramos[] = [$inicio, $anterior];
                        $inicio = $numero;
                    }
                    $anterior = $numero;
                }
                $tramos[] = [$inicio, $anterior];

                return implode(
                    ' y ',
                    array_map(fn($tramo) => $bloques[$tramo[0]]['inicio'] . '–' . $bloques[$tramo[1]]['fin'], $tramos),
                );
            });

        // Los días que comparten la misma hora se agrupan
        $grupos = $horasPorDia
            ->groupBy(fn($horas) => $horas, true)
            ->map(
                fn($dias, $horas) => [
                    $unirDias($dias->keys()->map(fn($dia) => mb_substr($nombresDias[$dia], 0, 3))->all()),
                    $horas,
                ],
            )
            ->values();

        if ($grupos->count() === 1) {
            return $grupos[0][0] . ' · ' . $grupos[0][1];
        }

        return $clases->count() . ' h: ' . $grupos->map(fn($grupo) => $grupo[0] . ' ' . $grupo[1])->implode(' · ');
    };

    // Datos de cada sección: el tipo (3 = CA, 4 = FL), su título, lo que se dice de ella y el semestre en que se elige
    $secciones = [
        OpcionCaFl::TIPO_CA => [
            'titulo' => 'Currículum ampliado',
            'meta' => '2 horas por semana',
            'nombre' => 'currículum ampliado',
        ],
        OpcionCaFl::TIPO_FL => [
            'titulo' => 'Formación laboral',
            'meta' => 'Capacitación · 7 horas por semana',
            'nombre' => 'formación laboral',
        ],
    ];

    $registradasPorTipo = collect($registradas)->keyBy('tipo');
    $cursaFl = $perfil->semestre >= OpcionCaFl::SEMESTRES[OpcionCaFl::TIPO_FL][0];

    // Datos de las ofertas para la ventana de confirmación y para dejar marcada la que se eligió antes de un error
    $datosOfertas = [];
    $preseleccion = null;
    foreach ($ofertas as $fila) {
        $oferta = $fila['oferta'];
        $datosOfertas[$oferta->id] = [
            'opcion' => $oferta->materia->opcion->nombre,
            'materia' => $oferta->materia->clave . ' · ' . $oferta->materia->nombre,
            'docente' => $oferta->docente->usuario->nombre_completo,
            'horario' => $horarioDe($oferta->clases),
            'aula' => $oferta->clases->first()?->salon?->etiqueta ?? 'Por definir',
        ];
        if ((int) old('id_oferta') === $oferta->id && $fila['estado'] === 'disponible') {
            $preseleccion = $oferta->id;
        }
    }

    // Texto bajo el título según lo que le toque hacer
    if ($tipo !== null) {
        $subtitulo =
            $tipo === OpcionCaFl::TIPO_CA
                ? 'Elige la opción que cursarás. Solo se elige una vez y se conserva durante toda tu estancia: cada semestre se te inscribe en ella automáticamente.'
                : ($registradasPorTipo->has(OpcionCaFl::TIPO_CA)
                        ? 'Tu currículum ampliado ya está establecido. '
                        : '') .
                    'Elige ahora tu formación laboral: se elige una sola vez y se conserva hasta que termines la preparatoria.';
    } elseif (count($registradas) === 1) {
        $subtitulo =
            'Esta es tu opción. Se estableció en ' .
            OpcionCaFl::SEMESTRES[$registradas[0]['tipo']][0] .
            '.º semestre y no cambia durante tu estancia; cada semestre se te inscribe automáticamente.';
    } elseif (count($registradas) > 1) {
        $subtitulo =
            'Estas son tus opciones. Se establecieron una sola vez y no cambian durante tu estancia; cada semestre se te inscribe automáticamente.';
    } else {
        $subtitulo = 'Aquí verás tu currículum ampliado y tu formación laboral.';
    }

    $titulo =
        $cursaFl || $tipo === OpcionCaFl::TIPO_FL || $registradasPorTipo->has(OpcionCaFl::TIPO_FL)
            ? 'Mi currículum ampliado y formación laboral'
            : 'Mi currículum ampliado';
@endphp

@section('contenido')
    {{-- Mi currículum (Plan 13): el alumno elige su currículum ampliado (en 1.º) o su formación laboral (en 3.º) entre las ofertas abiertas de su semestre, y consulta las opciones que ya tiene --}}
    <div class="pagina" x-data="{
        elegida: @js($preseleccion),
        datos: @js($datosOfertas),
        confirmando: false,
        enviando: false,
        get actual() { return this.elegida ? this.datos[this.elegida] : null; },
    }">
        <div class="pagina-encabezado">
            <div>
                <p class="migas"><a href="{{ route('panel.alumno') }}">Panel Alumno </a> › {{ $titulo }}</p>
                <h1>{{ $titulo }}</h1>
                <p class="encabezado-subtitulo">{{ $subtitulo }}</p>
            </div>
            <x-boton-regresar />
        </div>

        {{-- Resumen del alumno --}}
        <dl class="hor-resumen hor-bloque-resumen">
            <div>
                <dt>Nombre</dt>
                <dd>{{ $alumno->nombre_completo }}</dd>
            </div>
            <div>
                <dt>Matrícula</dt>
                <dd>{{ $alumno->usuario }}</dd>
            </div>
            <div>
                <dt>Grupo</dt>
                <dd>{{ $grupo ? $grupo->nombre : 'Sin grupo' }}</dd>
            </div>
            <div>
                <dt>Semestre</dt>
                <dd>{{ $perfil->semestre }}.º</dd>
            </div>
            <div>
                <dt>Periodo vigente</dt>
                <dd>{{ $periodo ? $periodo->rango_corto : 'Sin periodo' }}</dd>
            </div>
        </dl>

        {{-- Aviso general: qué debe saber el alumno según su situación --}}
        @if ($tipo !== null && $motivo === null)
            <div class="aviso informativo aviso-ancho">La opción que confirmes no se puede cambiar. Si te equivocas, pide al
                administrador que la corrija antes de tu primera calificación en ella.</div>
        @elseif ($tipo === null && count($registradas) > 0)
            <div class="aviso informativo aviso-ancho">No necesitas hacer nada: tu inscripción de este semestre la hace el
                sistema cuando el administrador abre la oferta.</div>
        @endif

        @foreach ($secciones as $tipoSeccion => $seccion)
            @php
                $registrada = $registradasPorTipo->get($tipoSeccion);
                $elige = OpcionCaFl::SEMESTRES[$tipoSeccion][0];
            @endphp

            <section class="cur-seccion">
                <div class="cur-seccion-encabezado">
                    <h2>{{ $seccion['titulo'] }}</h2>
                    <span class="tenue-celda">{{ $seccion['meta'] }}</span>
                </div>

                @if ($registrada)
                    {{-- Opción ya establecida: su materia de este semestre, el docente y el horario (o "Por definir" si todavía no se abre) --}}
                    @php
                        $clasesOpcion = $registrada['clases'];
                        $primera = $clasesOpcion->first();
                        $sinClases = $registrada['materia'] && $clasesOpcion->isEmpty();
                    @endphp
                    <div class="cur-tarjeta">
                        <div class="cur-tarjeta-titulo">
                            <span class="insignia activo">Establecida</span>
                            <h3>{{ $registrada['opcion']->nombre }}</h3>
                        </div>

                        @if ($registrada['materia'])
                            <div class="cur-datos">
                                <div><span>Materia de este semestre</span><strong>{{ $registrada['materia']->clave }} ·
                                        {{ $registrada['materia']->nombre }}</strong></div>
                                <div>
                                    <span>Docente</span><strong>{{ $registrada['oferta'] ? $registrada['oferta']->docente->usuario->nombre_completo : 'Por definir' }}</strong>
                                </div>
                                <div><span>Día y horario</span><strong>{{ $horarioDe($clasesOpcion) }}</strong></div>
                                <div>
                                    <span>Aula</span><strong>{{ $primera ? $primera->salon_edificio . ' · ' . $primera->salon_descripcion : 'Por definir' }}</strong>
                                </div>
                            </div>
                        @else
                            <p class="cur-meta">Esta opción no tiene materia en {{ $perfil->semestre }}.º semestre: no
                                necesitas hacer nada.</p>
                        @endif

                        <p class="cur-meta">Establecida en {{ $elige }}.º semestre.</p>
                        <div class="aviso informativo">Esta opción no cambia durante tu estancia: cada semestre se te
                            inscribe en ella automáticamente. Si hay un error, pide al administrador que la corrija; solo
                            puede hacerlo mientras no tengas calificaciones en ella.</div>
                    </div>

                    @if ($sinClases)
                        <div class="aviso advertencia aviso-con-icono aviso-ancho">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z" />
                                <path d="M12 9v4" />
                                <path d="M12 17h.01" />
                            </svg>
                            <div>Tu opción, {{ $registrada['opcion']->nombre }}, aún no tiene clases abiertas en este
                                periodo. El administrador las abrirá; en cuanto lo haga, el sistema te inscribirá
                                automáticamente y verás aquí tu docente y tu horario.</div>
                        </div>
                    @endif
                @elseif ($tipo === $tipoSeccion)
                    {{-- Le toca elegir esta opción: sin periodo/grupo o sin ofertas abiertas se explica por qué; si no, la lista para elegir --}}
                    @if ($motivo !== null)
                        <div class="aviso advertencia aviso-con-icono aviso-ancho">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z" />
                                <path d="M12 9v4" />
                                <path d="M12 17h.01" />
                            </svg>
                            <div>{{ $motivo }}</div>
                        </div>
                    @elseif ($ofertas->isEmpty())
                        <div class="aviso advertencia aviso-con-icono aviso-ancho">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z" />
                                <path d="M12 9v4" />
                                <path d="M12 17h.01" />
                            </svg>
                            <div>El administrador todavía no abre las opciones de {{ $seccion['nombre'] }} de este periodo.
                                No necesitas hacer nada: vuelve más tarde y las verás aquí.</div>
                        </div>
                    @else
                        <form method="POST" action="{{ route('alumno.curriculo.store') }}" @submit="enviando = true">
                            @csrf
                            <div class="tabla-contenedor">
                                <table class="tabla tabla-seleccion cur-tabla">
                                    <thead>
                                        <tr>
                                            <th>Elegir</th>
                                            <th>Opción</th>
                                            <th>Docente</th>
                                            <th>Día y horario</th>
                                            <th>Aula</th>
                                            <th>Lugares</th>
                                            <th>Estado</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($ofertas as $fila)
                                            @php
                                                $oferta = $fila['oferta'];
                                                $materiaOferta = $oferta->materia;
                                                $disponible = $fila['estado'] === 'disponible';
                                            @endphp
                                            <tr class="{{ $disponible ? '' : 'cur-fila-bloqueada' }}">
                                                <td>
                                                    <input type="radio" name="id_oferta" value="{{ $oferta->id }}"
                                                        x-model.number="elegida" @disabled(!$disponible)
                                                        aria-label="Elegir {{ $materiaOferta->opcion->nombre }}">
                                                </td>
                                                <td>
                                                    <strong>{{ $materiaOferta->opcion->nombre }}</strong><br>
                                                    <span class="tenue-celda">{{ $materiaOferta->clave }} ·
                                                        {{ $materiaOferta->nombre }}</span>
                                                </td>
                                                <td>{{ $oferta->docente->usuario->nombre_completo }}</td>
                                                <td>{{ $datosOfertas[$oferta->id]['horario'] }}</td>
                                                <td class="sin-salto">{{ $datosOfertas[$oferta->id]['aula'] }}</td>
                                                <td class="sin-salto">{{ $oferta->totalInscritos() }} de
                                                    {{ $oferta->capacidad_max }}</td>
                                                <td>
                                                    @if ($fila['estado'] === 'llena')
                                                        <span class="insignia baja">Sin lugares</span>
                                                    @elseif ($fila['estado'] === 'choque')
                                                        <span class="insignia lleno">Choca con tu horario</span>
                                                        <p class="cur-estado-detalle">Coincide con
                                                            {{ implode('; ', $fila['choques']) }}.</p>
                                                    @elseif ($fila['lugares'] <= 5)
                                                        <span class="insignia lleno">Últimos lugares</span>
                                                    @else
                                                        <span class="insignia activo">Disponible</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>

                            {{-- Barra de confirmación: el botón se activa al elegir una opción y abre la ventana de confirmación --}}
                            <div class="cur-barra" :class="{ 'con-eleccion': elegida }">
                                <span x-show="! elegida">Elige una opción de la lista para continuar.</span>
                                <span x-show="elegida" x-cloak>Elegiste: <strong
                                        x-text="actual ? actual.opcion : ''"></strong>. Aún no está confirmada.</span>
                                <button type="button" class="btn btn-primario" :disabled="!elegida"
                                    @click="confirmando = true">Confirmar mi elección</button>
                            </div>

                            {{-- Ventana de confirmación: la opción no se puede cambiar después --}}
                            <div x-show="confirmando" x-cloak @keydown.escape.window="confirmando = false"
                                class="modal-fondo" role="dialog" aria-modal="true">
                                <div class="modal modal-ancho" @click.outside="confirmando = false">
                                    <h2>¿Confirmar <span x-text="actual ? actual.opcion : ''"></span>?</h2>
                                    <dl class="cur-resumen-opcion" x-show="actual">
                                        <div>
                                            <dt>Materia</dt>
                                            <dd x-text="actual ? actual.materia : ''"></dd>
                                        </div>
                                        <div>
                                            <dt>Docente</dt>
                                            <dd x-text="actual ? actual.docente : ''"></dd>
                                        </div>
                                        <div>
                                            <dt>Horario</dt>
                                            <dd x-text="actual ? actual.horario : ''"></dd>
                                        </div>
                                        <div>
                                            <dt>Aula</dt>
                                            <dd x-text="actual ? actual.aula : ''"></dd>
                                        </div>
                                    </dl>
                                    <div class="aviso advertencia">Será tu {{ $seccion['nombre'] }} durante toda tu
                                        estancia y no se puede cambiar. Cada semestre se te inscribirá automáticamente en
                                        esta misma opción.</div>
                                    <div class="modal-acciones">
                                        <button type="button" class="btn btn-borde" @click="confirmando = false">Revisar mi
                                            elección</button>
                                        <button type="submit" class="btn btn-primario" :disabled="enviando">Sí,
                                            confirmar</button>
                                    </div>
                                </div>
                            </div>
                        </form>
                    @endif
                @elseif ($perfil->semestre < $elige)
                    <div class="cur-vacia">La {{ $seccion['nombre'] }} se elige en {{ $ordinal($elige) }} semestre. Por
                        ahora no tienes nada que hacer aquí.</div>
                @else
                    <div class="cur-vacia">Todavía no tienes registrada tu {{ $seccion['nombre'] }}. Pide al administrador
                        que la registre.</div>
                @endif
            </section>
        @endforeach
    </div>

    {{-- Choque de horario: la elección no se guardó. Se muestran las clases que chocan (llegan de la sesión) --}}
    @if (session('choque_eleccion'))
        <div x-data="{ abierto: true }" x-show="abierto" x-cloak @keydown.escape.window="abierto = false" class="modal-fondo"
            role="dialog" aria-modal="true">
            <div class="modal modal-ancho" @click.outside="abierto = false">
                <div class="modal-cabecera">
                    <span class="modal-icono error">!</span>
                    <h2>Tu horario no lo permite</h2>
                </div>
                <p>Las clases de la opción que elegiste coinciden con clases que ya están en tu horario:</p>
                <div class="aviso advertencia">
                    <ul>
                        @foreach (session('choque_eleccion')['choques'] as $choque)
                            <li>{{ ucfirst($choque) }}</li>
                        @endforeach
                    </ul>
                </div>
                <p class="tenue-celda">No se guardó ninguna elección. Puedes elegir otra opción.</p>
                <div class="modal-acciones">
                    <button type="button" class="btn btn-primario" @click="abierto = false" autofocus>Entendido</button>
                </div>
            </div>
        </div>
    @endif
@endsection
