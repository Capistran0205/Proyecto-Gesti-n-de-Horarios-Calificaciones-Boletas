{{-- Programa pequeño que hace funcionar dos partes de las pantallas de docentes: las filas de estudios (agregar y quitar) y la tabla de disponibilidad (marcar días y horas) --}}
{{-- Lógica Alpine compartida por el formulario de docentes y la pantalla de disponibilidad.
     Se declara como funciones globales para poder combinarlas en x-data sin recompilar los assets. --}}
@php
    // Toma de la configuración los días y las horas de clase, para usar los mismos que el servidor
    $bloquesHorario = config('horario.bloques');
    $configDisponibilidad = [
        'dias' => config('horario.dias'),
        'cortos' => config('horario.dias_cortos'),
        'bloques' => array_values($bloquesHorario),
        'inicio' => $bloquesHorario[array_key_first($bloquesHorario)]['inicio'],
        'fin' => $bloquesHorario[array_key_last($bloquesHorario)]['fin'],
    ];
@endphp
<script>
    // Deja disponibles en la página los días y las horas de clase
    window.configDisponibilidad = @js($configDisponibilidad);

    // ESTUDIOS: controla las filas de estudios. Siempre hay al menos una y no se pasa del máximo indicado
    window.estudiosDocente = function (filas, maximo) {
        // Cada fila lleva un número propio para que no se confunda con las demás al agregar o quitar
        let contador = 0;
        const conId = function (fila) {
            contador++;
            return { id: contador, grado: fila.grado || '', descripcion: fila.descripcion || '' };
        };

        return {
            // Si no hay estudios guardados, empieza con una fila vacía
            estudios: (filas.length ? filas : [{}]).map(conId),
            maximoEstudios: maximo,
            // Agrega una fila nueva, siempre que no se pase del máximo
            agregarEstudio() { if (this.estudios.length < this.maximoEstudios) this.estudios.push(conId({})); },
            // Quita una fila, pero nunca deja la lista vacía
            quitarEstudio(indice) { if (this.estudios.length > 1) this.estudios.splice(indice, 1); },
        };
    };

    // DISPONIBILIDAD: controla la tabla donde se marca qué días trabaja el docente y de qué hora a qué hora. Después el servidor convierte esas horas en bloques de clase
    window.disponibilidadDocente = function (rangos) {
        const config = window.configDisponibilidad;

        // Escribe los días en forma corta, por ejemplo "Lun a Vie" o "Mar y Jue"
        const textoDeDias = function (dias) {
            const primero = config.cortos[dias[0]];
            const ultimo = config.cortos[dias[dias.length - 1]];
            if (dias.length >= 3 && dias[dias.length - 1] - dias[0] + 1 === dias.length) return primero + ' a ' + ultimo;
            if (dias.length === 2) return primero + ' y ' + ultimo;
            return dias.map(function (dia) { return config.cortos[dia]; }).join(', ');
        };

        return {
            // Lo que se ve en la tabla: por cada día, si está marcado y su hora de inicio y de fin
            disp: rangos,
            // Mensaje de error que se muestra debajo de la tabla (vacío si todo está bien)
            errorDisp: '',
            // Copia de respaldo: sirve para regresar a lo anterior si la persona cancela
            copiaDisp: null,
            // Botón "Lunes a viernes": marca todos los días
            todosLosDias() { Object.values(this.disp).forEach(function (d) { d.activo = true; }); },
            // Botón "Limpiar": quita todas las marcas
            limpiar() { Object.values(this.disp).forEach(function (d) { d.activo = false; }); },
            // Guarda la copia de respaldo antes de empezar a cambiar la tabla
            copiar() { this.copiaDisp = JSON.parse(JSON.stringify(this.disp)); },
            // Regresa la tabla a como estaba al abrirla (cuando se cancela)
            restaurar() { if (this.copiaDisp) this.disp = this.copiaDisp; this.errorDisp = ''; },

            // Revisa la tabla antes de enviarla y avisa si algo está mal (el servidor vuelve a revisar lo mismo)
            validarDisp() {
                this.errorDisp = '';
                const activos = Object.entries(this.disp).filter(function (par) { return par[1].activo; });

                // Debe haber al menos un día marcado
                if (activos.length === 0) {
                    this.errorDisp = 'Selecciona al menos un día de disponibilidad.';
                    return false;
                }

                // Revisa día por día: que tenga las dos horas, que estén dentro del horario de la escuela, que "Hasta" sea mayor que "Desde" y que alcance para al menos una clase completa
                for (const [dia, d] of activos) {
                    const nombre = config.dias[dia];
                    if (!d.desde || !d.hasta) {
                        this.errorDisp = nombre + ': indica la hora «Desde» y la hora «Hasta».';
                    } else if (d.desde < config.inicio || d.hasta > config.fin) {
                        this.errorDisp = nombre + ': el horario debe estar entre ' + config.inicio + ' y ' + config.fin + '.';
                    } else if (d.hasta <= d.desde) {
                        this.errorDisp = nombre + ': la hora «Hasta» debe ser mayor que «Desde».';
                    } else if (!config.bloques.some(function (b) { return b.inicio >= d.desde && b.fin <= d.hasta; })) {
                        this.errorDisp = nombre + ': el rango debe incluir al menos un bloque de clase completo (50 minutos).';
                    }
                    if (this.errorDisp) return false;
                }

                return true;
            },

            // Arma el resumen que se muestra en el formulario, por ejemplo "Lun a Vie · 15:00 a 21:20"
            resumenDisp() {
                const grupos = {};
                Object.entries(this.disp).forEach(function (par) {
                    if (!par[1].activo) return;
                    const horario = par[1].desde + ' a ' + par[1].hasta;
                    (grupos[horario] = grupos[horario] || []).push(Number(par[0]));
                });

                const horarios = Object.keys(grupos);
                if (horarios.length === 0) return 'Aún sin definir';

                return horarios.map(function (horario) { return textoDeDias(grupos[horario]) + ' · ' + horario; }).join(' | ');
            },
        };
    };
</script>
