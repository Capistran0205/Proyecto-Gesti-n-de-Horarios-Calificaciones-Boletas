{{-- Lógica de los formularios de periodos (hecha con Alpine). Es una función global para poder usarla en la pantalla sin recompilar los archivos de estilos y scripts.
     La usan "Registrar periodo" (modo crear: dice cómo quedaría el periodo con las fechas escritas) y "Editar periodo" (modo editar: detecta los cambios y arma la ventana de confirmación).
     Todo se vuelve a revisar en el servidor (StorePeriodoRequest y UpdatePeriodoRequest); aquí solo se da respuesta inmediata a quien captura.
     Datos que recibe: modo, hoy (fecha de hoy), hayVigente, original (lo guardado; solo al editar) e inicial (lo que se muestra en los campos). --}}
<script>
    window.periodoFormulario = function (c) {
        const MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
        const TEXTOS = { proximo: 'Próximo', vigente: 'Vigente', concluido: 'Concluido' };
        const CLASES = { proximo: 'proximo', vigente: 'activo', concluido: 'neutra' };

        // Convierte un texto "2026-08-17" en fecha; devuelve null si no es una fecha real (por ejemplo, 2026-02-31)
        const fecha = function (texto) {
            const partes = /^(\d{4})-(\d{2})-(\d{2})$/.exec(texto || '');
            if (!partes) return null;
            const f = new Date(Date.UTC(Number(partes[1]), Number(partes[2]) - 1, Number(partes[3])));
            return f.getUTCMonth() === Number(partes[2]) - 1 ? f : null;
        };

        // Fecha en formato corto, por ejemplo "17 ago 2026"
        const corta = function (texto) {
            const f = fecha(texto);
            return f ? f.getUTCDate() + ' ' + MESES[f.getUTCMonth()] + ' ' + f.getUTCFullYear() : '';
        };

        // Días que hay de una fecha a otra
        const diasEntre = function (desde, hasta) { return Math.round((fecha(hasta) - fecha(desde)) / 86400000); };

        const plural = function (n, uno, varios) { return n + ' ' + (n === 1 ? uno : varios); };

        // Estado del periodo según la fecha de hoy: todavía no empieza, está en curso o ya terminó (igual que PeriodoEscolar::estado en el servidor)
        const estadoDe = function (inicio, fin) {
            if (inicio > c.hoy) return 'proximo';
            if (fin < c.hoy) return 'concluido';
            return 'vigente';
        };

        return {
            // Lo que hay escrito en los campos
            nombre: c.inicial.nombre,
            inicio: c.inicial.inicio,
            fin: c.inicial.fin,
            // Para evitar que se mande dos veces el formulario
            enviando: false,
            // Ventana de confirmación al editar: se abre al pulsar Guardar y "confirmado" deja pasar el envío real
            confirmando: false,
            confirmado: false,

            // Las dos fechas son reales y la de fin es posterior a la de inicio
            get fechasValidas() { return !!fecha(this.inicio) && !!fecha(this.fin) && this.fin > this.inicio; },

            // Cómo quedaría el periodo con las fechas escritas (vacío mientras las fechas no sean válidas)
            get estado() { return this.fechasValidas ? estadoDe(this.inicio, this.fin) : null; },
            get estadoTexto() { return this.estado ? TEXTOS[this.estado] : ''; },
            get estadoClase() { return this.estado ? CLASES[this.estado] : ''; },

            // Frase de la vista previa (solo al registrar): cuándo empieza, o que incluye hoy, o cuánto hace que terminó
            get vistaPrevia() {
                if (this.estado === 'proximo') {
                    const dias = diasEntre(c.hoy, this.inicio);
                    return 'Empieza en ' + plural(dias, 'día', 'días') + '. ' + (c.hayVigente ? 'Mientras tanto, el vigente sigue siendo el actual.' : 'Por ahora no hay un periodo vigente.');
                }
                if (this.estado === 'vigente') return 'Incluye la fecha de hoy: sería el periodo vigente (lo que ven docentes y alumnos).';
                if (this.estado === 'concluido') return 'Terminó hace ' + plural(diasEntre(this.fin, c.hoy), 'día', 'días') + ': sus horarios serían de solo consulta.';
                return '';
            },

            // --- Solo al editar ---

            // Hay algo distinto de lo guardado (el botón Guardar solo se activa si es así)
            get hayCambios() {
                return this.nombre.trim() !== c.original.nombre || this.inicio !== c.original.inicio || this.fin !== c.original.fin;
            },

            // Se cambió alguna de las fechas
            get cambiaronFechas() { return this.inicio !== c.original.inicio || this.fin !== c.original.fin; },

            // Lista de lo que cambió, para la ventana de confirmación: "Fin: 22 ene 2027 → 29 ene 2027"
            get cambios() {
                const lista = [];
                if (this.nombre.trim() !== c.original.nombre) lista.push('Nombre: ' + c.original.nombre + ' → ' + this.nombre.trim());
                if (this.inicio !== c.original.inicio) lista.push('Inicio: ' + corta(c.original.inicio) + ' → ' + (corta(this.inicio) || 'sin fecha'));
                if (this.fin !== c.original.fin) lista.push('Fin: ' + corta(c.original.fin) + ' → ' + (corta(this.fin) || 'sin fecha'));
                return lista;
            },

            // Qué pasará con el periodo si se cambian las fechas: seguirá igual o cambiará de estado, y hasta cuándo se pueden editar sus horarios
            get consecuencias() {
                if (!this.cambiaronFechas || !this.estado) return [];
                const lineas = [];
                lineas.push(this.estado === c.original.estado
                    ? 'El periodo seguirá como «' + TEXTOS[this.estado] + '».'
                    : 'El periodo pasará de «' + TEXTOS[c.original.estado] + '» a «' + TEXTOS[this.estado] + '».');
                lineas.push(this.estado === 'concluido'
                    ? 'Sus horarios quedarán de solo consulta.'
                    : 'Sus horarios se podrán editar hasta el ' + corta(this.fin) + '.');
                return lineas;
            },

            // Al editar, el envío del formulario primero abre la ventana de confirmación; al confirmar, ya sí se manda.
            // Al registrar, el formulario se manda directo.
            alEnviar(evento) {
                if (c.modo !== 'editar') { this.enviando = true; return; }
                if (this.confirmado) { this.enviando = true; return; }
                evento.preventDefault();
                if (this.hayCambios) this.confirmando = true;
            },
        };
    };
</script>
