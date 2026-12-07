{{-- Lógica del formulario de criterios (Alpine, función global como la captura de calificaciones). Todo se vuelve a revisar en el servidor
     (CriteriosEvaluacionService); aquí solo se da respuesta inmediata: total en vivo "X / 10", errores por renglón y aviso de cambios sin guardar. --}}
<script>
    // filas: [{nombre, puntaje}] de lo que se ve; errores: errores del servidor por renglón { posición: { nombre, puntaje } }; guardados: lo que hay en la base.
    window.definirCriterios = function (filas, errores, guardados) {
        const texto = function (valor) { return String(valor === null || valor === undefined ? '' : valor).trim(); };
        const clave = function (lista) { return JSON.stringify(lista.map(function (f) { return [texto(f.nombre), texto(f.puntaje)]; })); };
        // Lo que se puede escribir en el puntaje: solo dígitos y un entero de 1 a 10. Si el número se pasa de 10, se quitan dígitos del final hasta que quepa ("15" queda "1").
        const soloPuntaje = function (valor) {
            let t = String(valor).replace(/\D/g, '').replace(/^0+/, '');
            while (t !== '' && parseInt(t, 10) > 10) t = t.slice(0, -1);
            return t;
        };
        let contador = 0;
        const conLlave = function (lista) { return lista.map(function (f) { return { k: ++contador, nombre: f.nombre, puntaje: f.puntaje }; }); };

        return {
            SUMA: 10,
            MAXIMO: {{ \App\Services\CriteriosEvaluacionService::MAXIMO_CRITERIOS }}, // máximo de criterios por bloque
            filas: conLlave(filas),
            errores: errores,
            guardados: guardados,
            enviando: false,

            // Errores de cada campo: primero el del servidor (hasta que se edita el renglón) y luego lo que resulta de revisar lo escrito.
            errorNombre(fila, i) {
                if (this.errores[i] && this.errores[i].nombre) return this.errores[i].nombre;
                return texto(fila.nombre) === '' ? 'Escribe el nombre del criterio.' : '';
            },
            errorPuntaje(fila, i) {
                if (this.errores[i] && this.errores[i].puntaje) return this.errores[i].puntaje;
                const t = texto(fila.puntaje);
                if (t === '') return 'Escribe el puntaje.';
                if (!/^\d+$/.test(t)) return 'El puntaje debe ser un número entero, sin decimales.';
                const n = parseInt(t, 10);
                return n < 1 || n > 10 ? 'El puntaje debe estar entre 1 y 10.' : '';
            },
            limpiarError(i) { if (this.errores[i]) this.errores[i] = {}; },
            // Al escribir o pegar en el puntaje: deja en el campo solo lo que vale (nada fuera de 1 a 10).
            filtrarPuntaje(fila, evento) {
                const limpio = soloPuntaje(evento.target.value);
                evento.target.value = limpio;
                fila.puntaje = limpio;
            },

            // Total de puntos: solo suman los puntajes enteros escritos.
            get total() {
                return this.filas.reduce(function (suma, f) { return /^\d+$/.test(texto(f.puntaje)) ? suma + parseInt(texto(f.puntaje), 10) : suma; }, 0);
            },
            get estadoTotal() { return this.total === this.SUMA ? 'ok' : (this.total > this.SUMA ? 'pasa' : 'falta'); },
            get mensajeTotal() {
                const d = Math.abs(this.total - this.SUMA);
                const puntos = d === 1 ? '1 punto' : d + ' puntos';
                if (this.estadoTotal === 'ok') return 'Los criterios suman 10 puntos.';
                return this.estadoTotal === 'pasa' ? 'Te pasas por ' + puntos + '.' : 'Faltan ' + puntos + '.';
            },
            get hayErrores() {
                return this.filas.some((f, i) => this.errorNombre(f, i) !== '' || this.errorPuntaje(f, i) !== '');
            },
            // Solo se puede guardar con al menos un criterio, sin errores y con el total en 10.
            get puedeGuardar() { return this.filas.length > 0 && this.filas.length <= this.MAXIMO && !this.hayErrores && this.total === this.SUMA && !this.enviando; },
            get hayCambios() { return clave(this.filas) !== clave(this.guardados); },

            agregar() { if (this.filas.length >= this.MAXIMO) return; this.filas.push({ k: ++contador, nombre: '', puntaje: '1' }); },
            quitar(i) { this.filas.splice(i, 1); this.errores = {}; },
            // Botones − y +: solo actúan si el puntaje es un entero.
            cambiar(fila, delta) {
                const t = texto(fila.puntaje);
                if (/^\d+$/.test(t)) fila.puntaje = String(Math.min(10, Math.max(1, parseInt(t, 10) + delta)));
            },
            descartar() { this.filas = conLlave(this.guardados.map(function (f) { return { nombre: f.nombre, puntaje: f.puntaje }; })); this.errores = {}; },

            init() {
                window.addEventListener('beforeunload', (evento) => {
                    if (this.hayCambios && !this.enviando) { evento.preventDefault(); evento.returnValue = ''; }
                });
            },
        };
    };
</script>
