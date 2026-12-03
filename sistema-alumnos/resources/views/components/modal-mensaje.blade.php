{{-- Ventana emergente (modal) que se usa en todo el sistema para avisar de un éxito o de un error. Las pantallas no la llaman directamente: el diseño del panel (layouts/panel) la muestra solo cuando hay un mensaje de éxito, un mensaje de error o errores de validación. Datos que acepta: tipo ("exito" o "error"; define el ícono y el color), titulo, mensaje (el texto principal), intro e items (una frase de introducción y la lista de errores) y contrasena (la contraseña temporal que se entrega una sola vez). --}}
@props(['tipo' => 'exito', 'titulo', 'mensaje' => null, 'intro' => null, 'items' => [], 'contrasena' => null])

{{-- La ventana nace abierta. Se cierra con el botón "Entendido", con la tecla Esc o al pulsar fuera de ella. "copiado" sirve para cambiar el texto del botón "Copiar" cuando ya se copió la contraseña --}}
<div x-data="{ abierto: true, copiado: false }" x-show="abierto" x-cloak
     @keydown.escape.window="abierto = false" class="modal-fondo" role="dialog" aria-modal="true">
    <div class="modal modal-ancho" @click.outside="abierto = false">
        {{-- Cabecera: un ícono (palomita si es éxito, signo de admiración si es error) y el título --}}
        <div class="modal-cabecera">
            <span class="modal-icono {{ $tipo }}">{{ $tipo === 'error' ? '!' : '✓' }}</span>
            <h2>{{ $titulo }}</h2>
        </div>

        {{-- Frase de introducción (por ejemplo, "Revisa y corrige lo siguiente:"); solo se muestra si hay errores en la lista --}}
        @if ($intro && count($items) > 0)
            <p>{{ $intro }}</p>
        @endif

        {{-- Lista de errores (por ejemplo, los datos del formulario que hay que corregir) --}}
        @if (count($items) > 0)
            <div class="aviso error">
                <ul>
                    @foreach ($items as $item)
                        <li>{{ $item }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Mensaje principal (por ejemplo, "El alumno se registró correctamente") --}}
        @if ($mensaje)
            <p>{{ $mensaje }}</p>
        @endif

        {{-- Solo al registrar a un usuario: muestra la contraseña temporal una sola vez, con un botón para copiarla y entregársela a la persona --}}
        @if ($contrasena)
            <p class="nota-pequena">Contraseña temporal. Entrégasela directamente a la persona registrada: no se volverá a mostrar.</p>
            <div class="contrasena-entregada">
                <code>{{ $contrasena }}</code>
                <button type="button" class="btn btn-borde btn-mini"
                        @click="navigator.clipboard.writeText(@js($contrasena)); copiado = true"
                        x-text="copiado ? 'Copiada' : 'Copiar'">Copiar</button>
            </div>
        @endif

        {{-- Botón para cerrar la ventana --}}
        <div class="modal-acciones">
            <button type="button" class="btn btn-primario" @click="abierto = false" autofocus>Entendido</button>
        </div>
    </div>
</div>
