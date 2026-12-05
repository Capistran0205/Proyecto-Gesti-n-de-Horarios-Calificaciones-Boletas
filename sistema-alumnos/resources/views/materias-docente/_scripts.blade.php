{{-- Programa pequeño (Alpine) que hace funcionar la pantalla donde se eligen las materias de un docente. Lo usan "Mi perfil académico" (docente), "Materias del docente" (administrador)
     y el bloque opcional del alta de docente. Se declara como función global para poder usarla en x-data sin recompilar los assets (igual que periodoFormulario y aulaFormulario). --}}
<script>
    // Configuración que recibe (la arma _selector.blade.php):
    //   modo        'docente' | 'admin' | 'alta'
    //   catalogo    materias activas: id, clave, nombre, semestre, tipo, tipo_texto, tipo_clase, area, horas, su_area
    //   elegidas    ids que ya tiene elegidos (en el alta, los que se hayan confirmado antes)
    //   bloqueadas  { id_materia: { clave, nombre, grupos[] } } con clases en el periodo vigente: no se pueden quitar
    //   pendientes  { agregar[], quitar[] } cambios que se habían marcado antes de que el servidor rechazara el guardado
    //   porPagina   filas por página (15)
    window.materiasDocente = function (config) {
        // Quita acentos y mayúsculas para que la búsqueda encuentre "Cálculo" al escribir "calculo"
        const limpiar = function (texto) {
            return String(texto || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
        };
        // "1°A", "1°A y 1°B" o "1°A, 1°B y 1°C"
        const unir = function (lista) {
            if (lista.length <= 1) return lista.join('');
            return lista.slice(0, -1).join(', ') + ' y ' + lista[lista.length - 1];
        };
        const plural = function (n, uno, varios) { return n + ' ' + (n === 1 ? uno : varios); };

        const ids = config.catalogo.map(function (m) { return m.id; });
        const original = config.elegidas.filter(function (id) { return ids.includes(id); });
        const bloqueadas = config.bloqueadas || {};

        // Cambios pendientes que regresaron del servidor: se vuelven a marcar (sin tocar las que tienen clases)
        let seleccion = original.slice();
        ((config.pendientes && config.pendientes.agregar) || []).forEach(function (id) {
            id = Number(id);
            if (ids.includes(id) && !seleccion.includes(id)) seleccion.push(id);
        });
        ((config.pendientes && config.pendientes.quitar) || []).forEach(function (id) {
            id = Number(id);
            if (!bloqueadas[id]) seleccion = seleccion.filter(function (x) { return x !== id; });
        });

        return {
            modo: config.modo,
            catalogo: config.catalogo,
            original: original,       // lo que está guardado (en el alta, lo último que se confirmó)
            seleccion: seleccion,     // lo que está marcado ahora
            bloqueadas: bloqueadas,
            porPagina: config.porPagina || 15,
            buscar: '', semestre: '', tipo: '', mostrar: 'todas', pagina: 1,
            confirmando: false,       // ventana "¿Quitar materias de la lista?"
            enviando: false,

            init() {
                // Al cambiar cualquier filtro se vuelve a la primera página
                ['buscar', 'semestre', 'tipo', 'mostrar'].forEach((campo) => this.$watch(campo, () => { this.pagina = 1; }));
            },

            // ---- Estado de cada materia ----
            estaMarcada(id) { return this.seleccion.includes(id); },
            tieneClases(id) { return !!this.bloqueadas[id]; },
            // 'bloqueada' | 'agregara' | 'quitara' | 'elegida' | ''
            estadoDe(id) {
                const antes = this.original.includes(id), ahora = this.seleccion.includes(id);
                if (this.estaBloqueada(id)) return 'bloqueada';
                if (!antes && ahora) return 'agregara';
                if (antes && !ahora) return 'quitara';
                return ahora ? 'elegida' : '';
            },
            textoBloqueo(id) {
                const b = this.bloqueadas[id];
                return b ? 'No se puede quitar: tiene clases en ' + unir(b.grupos) + '.' : '';
            },
            // Solo una materia YA elegida y con clases en el periodo vigente queda bloqueada (una no elegida siempre se puede elegir)
            estaBloqueada(id) { return this.original.includes(id) && this.tieneClases(id); },
            alternar(id) {
                if (this.estaBloqueada(id)) return;
                this.seleccion = this.estaMarcada(id) ? this.seleccion.filter(function (x) { return x !== id; }) : this.seleccion.concat([id]);
            },

            // ---- Cambios por guardar ----
            get agregar() { return this.seleccion.filter((id) => !this.original.includes(id)); },
            get quitar() { return this.original.filter((id) => !this.seleccion.includes(id)); },
            get hayCambios() { return this.agregar.length > 0 || this.quitar.length > 0; },
            get totalElegidas() { return this.seleccion.length; },
            get resumen() {
                const partes = [];
                if (this.agregar.length) partes.push('agregas ' + plural(this.agregar.length, 'materia', 'materias'));
                if (this.quitar.length) partes.push('quitas ' + plural(this.quitar.length, 'materia', 'materias'));
                return partes.length ? 'Cambios sin guardar: ' + partes.join(' y ') + '.' : 'No hay cambios por guardar.';
            },
            etiqueta(id) {
                const m = this.catalogo.find(function (x) { return x.id === id; });
                return m ? m.clave + ' · ' + m.nombre : '';
            },
            get materiasMarcadas() { return this.catalogo.filter((m) => this.seleccion.includes(m.id)); },
            descartar() { this.seleccion = this.original.slice(); },

            // ---- Filtros y paginación (en el navegador: así los cambios se conservan al cambiar de página) ----
            get filtradas() {
                const texto = limpiar(this.buscar);
                return this.catalogo.filter((m) => {
                    if (texto && !limpiar(m.clave + ' ' + m.nombre).includes(texto)) return false;
                    if (this.semestre !== '' && m.semestre !== Number(this.semestre)) return false;
                    if (this.tipo !== '' && m.tipo !== Number(this.tipo)) return false;
                    if (this.mostrar === 'elegidas' && !this.estaMarcada(m.id)) return false;
                    if (this.mostrar === 'sin' && this.estaMarcada(m.id)) return false;
                    return true;
                });
            },
            get hayFiltros() { return this.buscar !== '' || this.semestre !== '' || this.tipo !== '' || this.mostrar !== 'todas'; },
            quitarFiltros() { this.buscar = ''; this.semestre = ''; this.tipo = ''; this.mostrar = 'todas'; },
            get totalPaginas() { return Math.max(1, Math.ceil(this.filtradas.length / this.porPagina)); },
            get visibles() {
                const desde = (Math.min(this.pagina, this.totalPaginas) - 1) * this.porPagina;
                return this.filtradas.slice(desde, desde + this.porPagina);
            },
            get desde() { return this.filtradas.length ? (Math.min(this.pagina, this.totalPaginas) - 1) * this.porPagina + 1 : 0; },
            get hasta() { return Math.min(this.filtradas.length, this.desde + this.porPagina - 1); },
            irA(numero) { this.pagina = Math.min(Math.max(1, numero), this.totalPaginas); },

            // ---- Guardar ----
            // Solo al quitar se pide confirmación; si solo se agrega, se guarda directo
            guardar() {
                if (!this.hayCambios || this.enviando) return;
                if (this.quitar.length > 0) { this.confirmando = true; return; }
                this.enviar();
            },
            enviar() {
                this.confirmando = false;
                this.enviando = true;
                // Los campos ocultos (agregar[] y quitar[]) ya están dibujados con el estado actual
                this.$nextTick(() => this.$refs.formulario.submit());
            },
            // En el alta no se guarda en el servidor: se confirma la selección y el formulario la recibe por evento
            confirmarSeleccion() {
                this.original = this.seleccion.slice();
                this.$dispatch('materias-elegidas', { ids: this.original.slice() });
            },
            cancelarSeleccion() {
                this.descartar();
                this.$dispatch('materias-canceladas');
            },
        };
    };
</script>
