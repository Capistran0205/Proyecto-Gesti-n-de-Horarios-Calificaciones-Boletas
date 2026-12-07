{{-- Lógica de la captura por criterio (Alpine, función global para usarla sin recompilar). Todo se vuelve a revisar en el servidor
     (CapturaCalificacionesService); aquí solo se da respuesta inmediata. Las cuentas se hacen en décimas enteras (4.5 = 45) para evitar errores de decimales.
     criterios: [{id, nombre, max}]; inicial y valores: { alumno: { criterio: 'x.x' } } (lo guardado y lo que se ve); errores: { alumno: mensaje } del servidor;
     bloqueado: verdadero si el bloque ya tiene calificaciones (sus criterios ya están bloqueados y no hace falta avisar). --}}
<script>
    window.capturaPorCriterio = function (criterios, inicial, valores, errores, bloqueado) {
        const texto = function (valor) { return String(valor === null || valor === undefined ? '' : valor).trim(); };
        const decimas = function (valor) { return Math.round(parseFloat(valor) * 10); };
        const formato = /^\d{1,2}(\.\d)?$/;

        return {
            criterios: criterios,
            inicial: inicial,
            valores: valores,
            errores: errores,
            bloqueado: bloqueado,
            enviando: false,
            confirmando: false, // ventana "Se bloquearán los criterios del bloque N"

            punto(id, cid) { return texto((this.valores[id] || {})[cid]); },
            escritos(id) { return this.criterios.filter((c) => this.punto(id, c.id) !== ''); },
            vacia(id) { return this.escritos(id).length === 0; },

            // Primer problema de la fila, en el mismo orden que el servidor: falta un criterio, no es número, más de un decimal o pasa del máximo.
            // Una fila vacía no es un error (alumno sin capturar todavía).
            errorLocal(id) {
                if (this.vacia(id)) return '';
                for (const c of this.criterios) {
                    const t = this.punto(id, c.id);
                    if (t === '') return 'Falta «' + c.nombre + '»: escribe 0 si no obtuvo puntos.';
                    if (!/^[+-]?(\d+\.?\d*|\.\d+)$/.test(t)) return '«' + c.nombre + '»: escribe solo números, con punto para el decimal.';
                    if (!formato.test(t)) return '«' + c.nombre + '»: usa un solo decimal, por ejemplo 4.5.';
                    if (parseFloat(t) > c.max) return 'El máximo de «' + c.nombre + '» es ' + c.max + '.';
                }
                return '';
            },
            mensaje(id) { return this.errores[id] || this.errorLocal(id); },

            // Una celda se marca en rojo si lo escrito en ella no vale, o si está vacía mientras otra de su fila tiene algo.
            celdaInvalida(id, c) {
                const t = this.punto(id, c.id);
                if (t === '') return !this.vacia(id);
                return !/^[+-]?(\d+\.?\d*|\.\d+)$/.test(t) || !formato.test(t) || parseFloat(t) > c.max;
            },

            // Suma de la fila y calificación del bloque (la suma, pero nunca menor a 5), solo si la fila está bien llena.
            sumaDecimas(id) { return this.criterios.reduce((s, c) => s + decimas(this.punto(id, c.id)), 0); },
            suma(id) { return this.vacia(id) || this.mensaje(id) ? '—' : (this.sumaDecimas(id) / 10).toFixed(1); },
            calificacion(id) { return this.vacia(id) || this.mensaje(id) ? '—' : (Math.max(50, this.sumaDecimas(id)) / 10).toFixed(1); },

            // Estado de la fila: error, vacio, piso (suma menor a 5, se asigna 5), bajo (5 a 5.9), ok (6 o más).
            estado(id) {
                if (this.mensaje(id)) return 'error';
                if (this.vacia(id)) return 'vacio';
                const s = this.sumaDecimas(id);
                if (s < 50) return 'piso';
                return s < 60 ? 'bajo' : 'ok';
            },

            ids() { return Object.keys(this.valores); },
            get capturadas() { return this.ids().filter((id) => ['piso', 'bajo', 'ok'].includes(this.estado(id))).length; },
            get noAprobatorias() { return this.ids().filter((id) => ['piso', 'bajo'].includes(this.estado(id))).length; },
            get conPiso() { return this.ids().filter((id) => this.estado(id) === 'piso').length; },
            get hayErrores() { return this.ids().some((id) => this.estado(id) === 'error'); },
            get hayCambios() {
                return this.ids().some((id) => this.criterios.some((c) => this.punto(id, c.id) !== texto((this.inicial[id] || {})[c.id])));
            },

            // Al guardar la primera calificación de un bloque se pide confirmar que sus criterios se bloquearán; si ya estaba bloqueado, se envía directo.
            intentarGuardar(formulario) {
                if (this.bloqueado) { this.enviando = true; formulario.submit(); } else { this.confirmando = true; }
            },

            init() {
                window.addEventListener('beforeunload', (evento) => {
                    if (this.hayCambios && !this.enviando) { evento.preventDefault(); evento.returnValue = ''; }
                });
            },
        };
    };
</script>
