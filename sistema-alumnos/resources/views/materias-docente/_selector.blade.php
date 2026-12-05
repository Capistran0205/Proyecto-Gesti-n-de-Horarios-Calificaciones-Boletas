{{-- Selector de materias de un docente: filtros, tabla con casillas, paginación, barra de cambios y ventanas de confirmación. Es el MISMO para los tres contextos y solo cambian textos y reglas:
       'docente'  Mi perfil académico (el docente elige las suyas)
       'admin'    el administrador elige las del docente
       'alta'     bloque opcional del alta de docente (nada se guarda en el servidor; el formulario recibe la selección por evento)
     Va DENTRO de un contenedor con x-data="materiasDocente(...)" (lo declara cada pantalla, porque el contador de arriba también lo necesita).
     Variables: $modo, $tipos, $accion (ruta que guarda; null en el alta) y, en docente/admin, $periodo (para la ventana de bloqueo). --}}
@php
    $esAlta = $modo === 'alta';
    $esAdmin = $modo === 'admin';
    $etiquetaArea = $esAdmin ? 'Su área' : 'Tu área';
    // Ventana "No se pudo quitar la materia": la manda el servidor cuando alguna materia por quitar ya tiene clases en el periodo vigente
    $bloqueo = session('error_bloqueo');
@endphp

{{-- Filtros: por nombre o clave, semestre, tipo de materia y estado de la selección. Se aplican en el navegador --}}
<div class="filtros filtros-materias-docente" @keydown.enter.prevent>
    <div class="grupo crece">
        <label class="etiqueta" for="md-buscar">Buscar materia</label>
        <input class="entrada" type="search" id="md-buscar" x-model.debounce.200ms="buscar" placeholder="Nombre o clave" autocomplete="off">
    </div>
    <div class="grupo medio">
        <label class="etiqueta" for="md-semestre">Semestre</label>
        <select class="entrada" id="md-semestre" x-model="semestre">
            <option value="">Todos</option>
            @foreach (range(1, 6) as $semestre)
                <option value="{{ $semestre }}">{{ $semestre }}.º</option>
            @endforeach
        </select>
    </div>
    <div class="grupo fijo">
        <label class="etiqueta" for="md-tipo">Tipo de materia</label>
        <select class="entrada" id="md-tipo" x-model="tipo">
            <option value="">Todos</option>
            @foreach ($tipos as $valor => $texto)
                <option value="{{ $valor }}">{{ $texto }}</option>
            @endforeach
        </select>
    </div>
    <div class="grupo medio-ancho">
        <label class="etiqueta" for="md-mostrar">Mostrar</label>
        <select class="entrada" id="md-mostrar" x-model="mostrar">
            <option value="todas">Todas</option>
            <option value="elegidas">Elegidas</option>
            <option value="sin">Sin elegir</option>
        </select>
    </div>
    <button type="button" class="btn btn-borde" @click="quitarFiltros()" :disabled="!hayFiltros">Quitar filtros</button>
</div>

{{-- Catálogo de materias activas: las del área del docente van primero. Las que ya tienen clases en el periodo vigente no se pueden quitar --}}
<div class="tabla-contenedor">
    <table class="tabla tabla-seleccion tabla-materias-docente">
        <thead>
            <tr>
                <th>Elegir</th>
                <th>Clave</th>
                <th>Materia</th>
                <th>Sem.</th>
                <th>Tipo</th>
                <th>Área</th>
                <th>Horas</th>
                @unless ($esAlta)
                    <th>Estado</th>
                @endunless
            </tr>
        </thead>
        <tbody>
            <template x-for="m in visibles" :key="m.id">
                <tr :class="{ 'fila-elegida': estaMarcada(m.id) }">
                    <td>
                        <input type="checkbox" :checked="estaMarcada(m.id)" :disabled="estaBloqueada(m.id)" @change="alternar(m.id)"
                               :aria-label="'Elegir ' + m.clave + ' ' + m.nombre">
                    </td>
                    <td class="tenue-celda sin-salto" x-text="m.clave"></td>
                    <td><strong x-text="m.nombre"></strong></td>
                    <td class="sin-salto" x-text="m.semestre + '.º'"></td>
                    <td class="sin-salto"><span class="insignia" :class="'tipo-' + m.tipo_clase" x-text="m.tipo_texto"></span></td>
                    <td>
                        <div class="celda-area">
                            <span x-text="m.area"></span>
                            <span class="etiqueta-area" x-show="m.su_area">{{ $etiquetaArea }}</span>
                        </div>
                    </td>
                    <td class="sin-salto" x-text="m.horas + ' h'"></td>
                    @unless ($esAlta)
                        <td>
                            <span class="insignia activo" x-show="estadoDe(m.id) === 'elegida'">Elegida</span>
                            <span class="insignia proximo" x-show="estadoDe(m.id) === 'agregara'">Se agregará</span>
                            <span class="insignia baja" x-show="estadoDe(m.id) === 'quitara'">Se quitará</span>
                            <template x-if="estadoDe(m.id) === 'bloqueada'">
                                <div>
                                    <span class="insignia lleno">Con clases</span>
                                    <span class="estado-nota" x-text="textoBloqueo(m.id)"></span>
                                </div>
                            </template>
                        </td>
                    @endunless
                </tr>
            </template>
            <tr x-show="filtradas.length === 0">
                <td colspan="{{ $esAlta ? 7 : 8 }}" class="vacio">No hay materias con esos filtros.</td>
            </tr>
        </tbody>
    </table>
</div>

{{-- Resumen del listado y paginación (15 por página; los cambios se conservan al cambiar de página) --}}
<div class="pie-tabla">
    <span>
        <span x-text="filtradas.length ? 'Mostrando ' + desde + '–' + hasta + ' de ' + filtradas.length + (filtradas.length === 1 ? ' materia' : ' materias') + '.' : 'Sin resultados.'"></span>
        Los cambios se conservan al cambiar de página.
    </span>
    <nav class="paginacion" aria-label="Paginación" x-show="totalPaginas > 1">
        <button type="button" class="btn btn-borde" :class="{ inactivo: pagina <= 1 }" @click="irA(pagina - 1)">Anterior</button>
        <span x-text="'Página ' + Math.min(pagina, totalPaginas) + ' de ' + totalPaginas"></span>
        <button type="button" class="btn btn-borde" :class="{ inactivo: pagina >= totalPaginas }" @click="irA(pagina + 1)">Siguiente</button>
    </nav>
</div>

@if ($esAlta)
    {{-- Alta: la selección no se guarda todavía; queda en el formulario y se envía junto con el docente al pulsar "Registrar" --}}
    <div class="barra-cambios" :class="{ pendiente: totalElegidas > 0 }">
        <span x-text="totalElegidas === 0 ? 'No has elegido ninguna materia. Puedes guardar así y el docente las elegirá al iniciar sesión.' : 'Has elegido ' + totalElegidas + (totalElegidas === 1 ? ' materia.' : ' materias.')"></span>
        <div class="botones">
            <button type="button" class="btn btn-borde" @click="cancelarSeleccion()">Cancelar</button>
            <button type="button" class="btn btn-primario" @click="confirmarSeleccion()">Guardar selección</button>
        </div>
    </div>
@else
    {{-- Barra de cambios: resume lo que se va a agregar y quitar. "Guardar cambios" solo se activa si hay algo por guardar --}}
    <div class="barra-cambios" :class="{ pendiente: hayCambios }">
        <span x-text="resumen"></span>
        <div class="botones">
            <button type="button" class="btn btn-borde" @click="descartar()" :disabled="!hayCambios">Descartar cambios</button>
            <button type="button" class="btn btn-primario" @click="guardar()" :disabled="!hayCambios || enviando">Guardar cambios</button>
        </div>
    </div>

    {{-- Formulario oculto: manda al servidor solo los cambios (agregar[] y quitar[]) --}}
    <form method="POST" action="{{ $accion }}" x-ref="formulario" class="formulario-oculto">
        @csrf
        @method('PUT')
        <template x-for="id in agregar" :key="'a' + id"><input type="hidden" name="agregar[]" :value="id"></template>
        <template x-for="id in quitar" :key="'q' + id"><input type="hidden" name="quitar[]" :value="id"></template>
    </form>

    {{-- Confirmación: solo aparece si hay materias por quitar; si solo se agrega, se guarda directo --}}
    <div class="modal-fondo" x-show="confirmando" x-cloak role="dialog" aria-modal="true" @keydown.escape.window="confirmando = false">
        <div class="modal modal-ancho" @click.outside="confirmando = false">
            <h2>¿Quitar materias de la lista?</h2>
            <div class="resumen-cambio quitar">
                <strong>Se quitarán</strong>
                <template x-for="id in quitar" :key="'rq' + id"><p x-text="etiqueta(id)"></p></template>
            </div>
            <div class="resumen-cambio agregar" x-show="agregar.length > 0">
                <strong>Se agregarán</strong>
                <template x-for="id in agregar" :key="'ra' + id"><p x-text="etiqueta(id)"></p></template>
            </div>
            <p class="nota-confirmacion">
                @if ($esAdmin)
                    Los horarios ya armados no cambian. El docente dejará de aparecer para asignaciones nuevas de las materias que quitas; podrá volver a elegirlas cuando quiera.
                @else
                    Los horarios ya armados no cambian. Dejarás de aparecer para asignaciones nuevas de las materias que quitas; podrás volver a elegirlas cuando quieras.
                @endif
            </p>
            <div class="modal-acciones">
                <button type="button" class="btn btn-borde" @click="confirmando = false">Seguir editando</button>
                <button type="button" class="btn btn-primario" @click="enviar()">Sí, guardar los cambios</button>
            </div>
        </div>
    </div>

    {{-- Rechazo del servidor: alguna materia por quitar tiene clases en el periodo vigente (por ejemplo, se asignaron con la pantalla abierta). No se guarda ningún cambio --}}
    @if ($bloqueo)
        <div class="modal-fondo" x-data="{ abierto: true }" x-show="abierto" x-cloak role="dialog" aria-modal="true" @keydown.escape.window="abierto = false">
            <div class="modal modal-ancho" @click.outside="abierto = false">
                <div class="modal-cabecera">
                    <span class="modal-icono error">!</span>
                    <h2>{{ $bloqueo['titulo'] }}</h2>
                </div>
                @foreach ($bloqueo['detalle'] as $linea)
                    <p><strong>{{ $linea['materia'] }}.</strong> Ya tiene clases en el horario del periodo vigente{{ $periodo ? ' (' . $periodo->nombre . ')' : '' }}, en {{ $linea['grupos'] }}.</p>
                @endforeach
                <p>
                    @if ($esAdmin)
                        Para {{ count($bloqueo['detalle']) > 1 ? 'quitarlas' : 'quitarla' }}, saca primero esas clases del horario y vuelve a intentarlo.
                    @else
                        Para {{ count($bloqueo['detalle']) > 1 ? 'quitarlas' : 'quitarla' }}, pide al administrador que {{ count($bloqueo['detalle']) > 1 ? 'las saque' : 'la saque' }} del horario y vuelve a intentarlo.
                    @endif
                </p>
                <p class="nota-pequena">No se guardó ningún cambio.</p>
                <div class="modal-acciones">
                    <button type="button" class="btn btn-primario" @click="abierto = false" autofocus>Entendido</button>
                </div>
            </div>
        </div>
    @endif
@endif
