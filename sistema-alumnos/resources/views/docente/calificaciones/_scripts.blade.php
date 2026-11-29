{{-- Lógica Alpine de la captura de calificaciones. Función global para usarla en x-data sin recompilar los assets.
     Los valores se validan otra vez en el servidor (GuardarCalificacionesRequest); aquí solo se da respuesta inmediata. --}}
<script>
    window.capturaCalificaciones = function (inicial, valores, errores) {
        const texto = function (valor) { return String(valor === null || valor === undefined ? '' : valor).trim(); };

        return {
            inicial: inicial,      // lo guardado en la base
            valores: valores,      // lo que hay en pantalla
            errores: errores,      // errores que devolvió el servidor, hasta que se edita el campo
            enviando: false,

            vacio(valor) { return texto(valor) === ''; },

            // Mismas reglas y orden que el servidor: número, rango 5 a 10 y un solo decimal
            errorLocal(valor) {
                const t = texto(valor);
                if (t === '') return '';
                if (!/^[+-]?(\d+\.?\d*|\.\d+)$/.test(t)) return 'Escribe solo números, con punto para el decimal.';
                const n = parseFloat(t);
                if (n < 5 || n > 10) return 'El valor debe estar entre 5 y 10.';
                if (!/^\d{1,2}(\.\d)?$/.test(t)) return 'Usa un solo decimal, por ejemplo 8.1.';
                return '';
            },

            mensaje(id) { return this.errores[id] || this.errorLocal(this.valores[id]); },

            // 'error', 'vacio', 'bajo' (menor a 6) u 'ok'
            estado(id) {
                if (this.mensaje(id)) return 'error';
                if (this.vacio(this.valores[id])) return 'vacio';
                return parseFloat(texto(this.valores[id])) < 6 ? 'bajo' : 'ok';
            },

            get capturadas() { return Object.keys(this.valores).filter((id) => !this.vacio(this.valores[id])).length; },
            get noAprobatorias() { return Object.keys(this.valores).filter((id) => this.estado(id) === 'bajo').length; },
            get hayCambios() { return Object.keys(this.valores).some((id) => texto(this.valores[id]) !== texto(this.inicial[id])); },

            // Avisa si se sale de la página con cambios sin guardar
            init() {
                window.addEventListener('beforeunload', (evento) => {
                    if (this.hayCambios && !this.enviando) {
                        evento.preventDefault();
                        evento.returnValue = '';
                    }
                });
            },
        };
    };
</script>
