{{-- Lógica de los formularios de aulas (hecha con Alpine). Es una función global para poder usarla en la pantalla sin recompilar los archivos de estilos y scripts.
     La usan "Registrar aula" (modo crear: solo evita enviar el formulario dos veces) y "Editar aula" (modo editar: detecta los cambios y arma la ventana de confirmación).
     Todo se vuelve a revisar en el servidor (StoreSalonRequest y UpdateSalonRequest); aquí solo se da respuesta inmediata a quien captura.
     Datos que recibe: modo, clases (cuántas clases de horario usan el aula; solo al editar), original (lo guardado; solo al editar) e inicial (lo que se muestra en los campos). --}}
<script>
    window.aulaFormulario = function (c) {
        const plural = function (n, uno, varios) { return n + ' ' + (n === 1 ? uno : varios); };
        const TIPOS = { '1': 'Normal', '2': 'Especial' };

        return {
            // Lo que hay escrito o elegido en los campos
            edificio: c.inicial.edificio,
            descripcion: c.inicial.descripcion,
            tipo: c.inicial.tipo,
            // Para evitar que se mande dos veces el formulario
            enviando: false,
            // Ventana de confirmación al editar: se abre al pulsar Guardar y "confirmado" deja pasar el envío real
            confirmando: false,
            confirmado: false,

            // --- Solo al editar ---

            // Hay algo distinto de lo guardado (el botón Guardar solo se activa si es así)
            get hayCambios() {
                return this.edificio !== c.original.edificio
                    || this.descripcion.trim() !== c.original.descripcion
                    || this.tipo !== c.original.tipo;
            },

            // Cambió el edificio o la descripción (es decir, cómo se llama el aula en los horarios)
            get cambiaNombre() {
                return this.edificio !== c.original.edificio || this.descripcion.trim() !== c.original.descripcion;
            },

            // Lista de lo que cambió, para la ventana de confirmación: "Edificio: Edificio A → Edificio B"
            get cambios() {
                const lista = [];
                if (this.edificio !== c.original.edificio) lista.push('Edificio: ' + c.original.edificio + ' → ' + (this.edificio || 'sin edificio'));
                if (this.descripcion.trim() !== c.original.descripcion) lista.push('Descripción: ' + c.original.descripcion + ' → ' + (this.descripcion.trim() || 'sin descripción'));
                if (this.tipo !== c.original.tipo) lista.push('Tipo: ' + TIPOS[c.original.tipo] + ' → ' + (TIPOS[this.tipo] || 'sin tipo'));
                return lista;
            },

            // Qué pasa con las clases que ya usan el aula (solo si hay alguna)
            get consecuencias() {
                if (c.clases === 0) return [];
                const lineas = [];
                if (this.cambiaNombre) {
                    lineas.push(c.clases === 1
                        ? 'La clase que ya usa esta aula la mostrará con el nombre nuevo.'
                        : 'Las ' + c.clases + ' clases que ya usan esta aula la mostrarán con el nombre nuevo.');
                }
                if (this.tipo !== c.original.tipo) lineas.push('Las clases que ya usan el aula no se mueven de aula.');
                return lineas;
            },

            // Al editar un aula que ya está en horarios, el envío primero abre la ventana de confirmación; al confirmar, ya sí se manda.
            // Al registrar, o al editar un aula sin clases, el formulario se manda directo.
            alEnviar(evento) {
                if (c.modo !== 'editar' || c.clases === 0 || this.confirmado) { this.enviando = true; return; }
                evento.preventDefault();
                if (this.hayCambios) this.confirmando = true;
            },
        };
    };
</script>
