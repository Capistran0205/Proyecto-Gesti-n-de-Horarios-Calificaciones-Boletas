<!DOCTYPE html>
{{-- Plantilla del PDF de la boleta (dompdf). Es independiente del layout web: CSS propio, tablas simples y sin flexbox ni grid. --}}
@php
    use App\Support\Calificacion;
@endphp
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Boleta de calificaciones</title>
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
    <p class="sobretitulo">Final de semestre</p>
    <h1>Boleta de calificaciones</h1>
    <div class="linea"></div>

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
            <tr class="promedio">
                <td>Promedio general del semestre</td>
                <td class="nota {{ Calificacion::esAprobatoria($datos['promedio_general']) ? '' : 'baja' }}">{{ Calificacion::formato($datos['promedio_general']) }}</td>
            </tr>
        </tbody>
    </table>

    <p class="pie">La calificación final de cada materia es el promedio de los tres bloques. Las calificaciones menores a 6 se muestran en rojo.</p>
</body>
</html>
