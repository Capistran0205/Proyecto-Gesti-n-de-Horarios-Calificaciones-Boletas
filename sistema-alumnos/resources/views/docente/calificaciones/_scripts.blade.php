{{-- Lógica de la pantalla de captura de calificaciones (hecha con Alpine). Es una función global para poder usarla en la pantalla sin recompilar los archivos de estilos y scripts.
     Todo se vuelve a revisar en el servidor (GuardarCalificacionesRequest); aquí solo se da respuesta inmediata a quien captura. --}}
<script>
    // Recibe tres listas cuya llave es el número del alumno: lo que está guardado, lo que se ve en pantalla y los errores que mandó el servidor.
    window.capturaCalificaciones = function (inicial, valores, errores) {
        // Convierte cualquier valor en texto sin espacios en los extremos (un valor nulo o vacío queda como texto vacío).
        const texto = function (valor) { return String(valor === null || valor === undefined ? '' : valor).trim(); };

        return {
            inicial: inicial,      // lo guardado en la base
            valores: valores,      // lo que hay en pantalla
            errores: errores,      // errores que devolvió el servidor, hasta que se edita el campo
            // Es verdadero mientras se envía el formulario: sirve para desactivar el botón y que no se mande dos veces.
            enviando: false,

            // Dice si el campo está vacío (alumno sin capturar todavía).
            vacio(valor) { return texto(valor) === ''; },

            // Revisa lo escrito con las mismas reglas y en el mismo orden que el servidor: que sea un número, que esté entre 5 y 10 y que tenga un solo decimal.
            // Devuelve el aviso que corresponde, o texto vacío si todo está bien (un campo vacío no es un error).
            errorLocal(valor) {
                const t = texto(valor);
                if (t === '') return '';
                if (!/^[+-]?(\d+\.?\d*|\.\d+)$/.test(t)) return 'Escribe solo números, con punto para el decimal.';
                const n = parseFloat(t);
                if (n < 5 || n > 10) return 'El valor debe estar entre 5 y 10.';
                if (!/^\d{1,2}(\.\d)?$/.test(t)) return 'Usa un solo decimal, por ejemplo 8.1.';
                return '';
            },

            // Aviso de la fila: primero el que mandó el servidor y, si no hay, el que resulta de revisar lo escrito en pantalla.
            mensaje(id) { return this.errores[id] || this.errorLocal(this.valores[id]); },

            // Estado de la fila, para elegir su color y su etiqueta: error (algo mal escrito), vacio (sin capturar),
            // bajo (menor a 6, no aprobatoria) u ok (aprobatoria).
            estado(id) {
                if (this.mensaje(id)) return 'error';
                if (this.vacio(this.valores[id])) return 'vacio';
                return parseFloat(texto(this.valores[id])) < 6 ? 'bajo' : 'ok';
            },

            // Datos del resumen: cuántas filas tienen calificación, cuántas son menores a 6 y si hay cambios sin guardar
            // (es decir, si algo de lo que se ve en pantalla es distinto de lo guardado).
            get capturadas() { return Object.keys(this.valores).filter((id) => !this.vacio(this.valores[id])).length; },
            get noAprobatorias() { return Object.keys(this.valores).filter((id) => this.estado(id) === 'bajo').length; },
            get hayCambios() { return Object.keys(this.valores).some((id) => texto(this.valores[id]) !== texto(this.inicial[id])); },

            // Se ejecuta al abrir la pantalla: si la persona intenta salir con cambios sin guardar (cerrar, recargar o cambiar de página),
            // el navegador pregunta antes. Una vez enviado el formulario, ya no avisa.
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
