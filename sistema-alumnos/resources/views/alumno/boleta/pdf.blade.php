<!DOCTYPE html>
{{-- Plantilla del PDF de la boleta (la genera la librería dompdf). No usa el diseño de la página: lleva sus propios estilos y solo tablas sencillas, --}}
{{-- porque dompdf no entiende los diseños modernos de la web (flexbox y grid). --}}
@php
    // Reglas de calificaciones: dan el formato con un decimal y dicen si una nota aprueba.
    use App\Support\Calificacion;
@endphp
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Boleta de calificaciones</title>
    {{-- Estilos propios del PDF. Se usa la letra DejaVu Sans porque viene con dompdf y muestra bien los acentos. --}}
    <style>
        @page { margin: 2cm 1.8cm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11pt; color: #1c2430; }
        .sobretitulo { margin: 0; font-size: 8.5pt; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; color: #5b6573; }
        h1 { margin: 4px 0 0; font-size: 20pt; color: #1c2430; }
        .linea { margin: 12px 0 16px; border-top: 2px solid #1f3a5f; height: 0; }
        table { border-collapse: collapse; width: 100%; }
        table.datos td { width: 50%; padding: 0 0 12px; vertical-align: top; }
        .etiqueta { display: block; font-size: 8.5pt; color: #5b6573; }
        .valor { display: block; margin-top: 2px; font-weight: bold; }
        table.materias th { padding: 9px 12px; font-size: 10pt; color: #ffffff; background-color: #1f3a5f; text-align: left; }
        table.materias td { padding: 9px 12px; border-bottom: 1px solid #e3e7ee; }
        .nota { text-align: center; font-weight: bold; }
        th.nota { text-align: center; }
        .baja { color: #9b1c14; }
        tr.promedio td { padding-top: 11px; padding-bottom: 11px; font-weight: bold; background-color: #f3f5f9; border-top: 2px solid #1f3a5f; border-bottom: 0; }
        tr.promedio td.nota { font-size: 13pt; }
        .pie { margin-top: 14px; font-size: 8.5pt; color: #5b6573; }
    </style>
</head>
<body>
    {{-- Encabezado de la boleta. --}}
    <p class="sobretitulo">Final de semestre</p>
    <h1>Boleta de calificaciones</h1>
    <div class="linea"></div>

    {{-- Datos del alumno: nombre, periodo, semestre y grupo (la especialidad solo si el grupo la tiene). --}}
    <table class="datos">
        <tr>
            <td><span class="etiqueta">Nombre</span><span class="valor">{{ $datos['alumno'] }}</span></td>
            <td><span class="etiqueta">Periodo</span><span class="valor">{{ $datos['periodo'] }}</span></td>
        </tr>
        <tr>
            <td><span class="etiqueta">Semestre</span><span class="valor">{{ $datos['semestre'] }}</span></td>
            <td><span class="etiqueta">Grupo</span><span class="valor">{{ $datos['grupo'] }}</span></td>
        </tr>
        @if ($datos['especialidad'])
            <tr>
                <td colspan="2"><span class="etiqueta">Especialidad</span><span class="valor">{{ $datos['especialidad'] }}</span></td>
            </tr>
        @endif
    </table>

    {{-- Tabla de materias con la calificación final de cada una (en rojo si es menor a 6) y, al final, el promedio general. --}}
    <table class="materias">
        <thead>
            <tr>
                <th>Materia</th>
                <th class="nota">Calificación final</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($datos['filas'] as $fila)
                <tr>
                    <td>{{ $fila['materia'] }}</td>
                    <td class="nota {{ Calificacion::esAprobatoria($fila['final']) ? '' : 'baja' }}">{{ Calificacion::formato($fila['final']) }}</td>
                </tr>
            @endforeach
            {{-- Fila final: promedio general del semestre. --}}
            <tr class="promedio">
                <td>Promedio general del semestre</td>
                <td class="nota {{ Calificacion::esAprobatoria($datos['promedio_general']) ? '' : 'baja' }}">{{ Calificacion::formato($datos['promedio_general']) }}</td>
            </tr>
        </tbody>
    </table>

    {{-- Nota al pie. --}}
    <p class="pie">La calificación final de cada materia es el promedio de los tres bloques. Las calificaciones menores a 6 se muestran en rojo.</p>
</body>
</html>
