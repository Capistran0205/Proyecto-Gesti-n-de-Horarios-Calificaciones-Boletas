{{-- Botón "Regresar" reutilizable: se coloca en el encabezado de las pantallas de cada módulo. Por defecto lleva al menú principal del rol de quien inició sesión --}}
{{-- (administrador, docente, etc.); si se le indica otra dirección, lleva a esa. --}}
{{-- Datos que acepta: "ruta" (a dónde regresar; si no se manda, al menú principal) y "texto" (lo que dice el botón; por defecto, "Regresar") --}}
@props(['ruta' => null, 'texto' => 'Regresar'])

{{-- El enlace usa la ruta indicada o, si no hay, el panel del usuario que inició sesión. Cualquier otro atributo que se le ponga (por ejemplo, otra clase de estilo) se suma a los del botón. --}}
<a href="{{ $ruta ?? route(auth()->user()->rutaPanel()) }}" {{ $attributes->merge(['class' => 'btn btn-borde']) }}>← {{ $texto }}</a>
