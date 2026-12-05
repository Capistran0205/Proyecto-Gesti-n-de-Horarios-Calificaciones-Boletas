<?php

namespace App\Services;

use App\Models\DetalleHorarioGrupo;
use App\Models\Docente;
use App\Models\Grupo;
use App\Models\Materia;
use App\Models\OfertaMateria;
use App\Models\OpcionCaFl;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Ofertas de CA/FL de un periodo (Plan 13): abrirlas, cambiar su docente y los avisos del listado del administrador.
 * El cupo inicial es 40; solo el SuperUsuario lo amplía (etapa C).
 */
class OfertaMateriaService
{
    public function __construct(
        private InscripcionAutomaticaService $inscripcion,
        private ValidadorHorario $validador,
    ) {
    }

    // Materias de CA/FL activas que todavía no tienen oferta en el periodo, con su opción, ordenadas por tipo, semestre y nombre
    public function materiasSinOferta(int $idPeriodo): Collection
    {
        return Materia::deOpciones()
            ->activas()
            ->whereDoesntHave('ofertas', fn (Builder $q) => $q->where('id_periodo', $idPeriodo))
            ->with('opcion')
            ->orderBy('tipo')
            ->orderBy('semestre')
            ->orderBy('nombre')
            ->get();
    }

    // Docentes activos que pueden dar la materia (la tienen elegida y vigente), ordenados por nombre
    public function docentesDeLaMateria(int $idMateria): Collection
    {
        return Docente::with('usuario')
            ->whereHas('materias', fn (Builder $q) => $q->where('materia.id', $idMateria))
            ->whereHas('usuario', fn (Builder $q) => $q->activos())
            ->get()
            ->sortBy(fn (Docente $docente) => $docente->usuario->nombre_completo)
            ->values();
    }

    /**
     * Abre la oferta (cupo 40) e inscribe en ella a los alumnos que ya tienen esa opción, en una sola transacción.
     * Los datos llegan validados por el Form Request. Devuelve ['oferta' => OfertaMateria, 'inscritos' => n].
     */
    public function abrir(int $idPeriodo, int $idMateria, int $idDocente): array
    {
        return DB::transaction(function () use ($idPeriodo, $idMateria, $idDocente) {
            $oferta = OfertaMateria::create([
                'id_periodo' => $idPeriodo,
                'id_materia' => $idMateria,
                'id_docente' => $idDocente,
                'capacidad_max' => OfertaMateria::CAPACIDAD_INICIAL,
            ]);

            $inscritos = $this->inscripcion->inscribirEnOferta($oferta->load('materia'));

            return ['oferta' => $oferta, 'inscritos' => $inscritos];
        });
    }

    /**
     * Cambia el docente de la oferta. Sus clases cambian con él (FK con ON UPDATE CASCADE), así que antes se revisa que el docente nuevo
     * esté activo, tenga la materia, esté disponible y libre en cada clase y no rebase el límite de tiempo completo.
     * Devuelve [] si se cambió, o la lista de motivos por los que no (no se cambia nada).
     */
    public function cambiarDocente(OfertaMateria $oferta, int $idDocente): array
    {
        return DB::transaction(function () use ($oferta, $idDocente) {
            // Mismo orden de bloqueos que la captura: primero la oferta y luego el docente
            $oferta = OfertaMateria::with('materia')->lockForUpdate()->findOrFail($oferta->id);
            $docente = Docente::with('usuario')->lockForUpdate()->find($idDocente);

            if (! $docente || $docente->usuario->estado !== User::ESTADO_ACTIVO) {
                return ['El docente seleccionado no existe o está dado de baja.'];
            }

            if ($docente->id_docente === $oferta->id_docente) {
                return [];
            }

            if (! $docente->materias()->where('materia.id', $oferta->id_materia)->exists()) {
                return ["El docente {$docente->usuario->nombre_completo} no tiene registrada la materia {$oferta->materia->nombre}."];
            }

            $motivos = [];
            $clases = DetalleHorarioGrupo::deLaOferta($oferta->id)->orderBy('dia_semana')->orderBy('bloque')->get();

            foreach ($clases as $clase) {
                $motivos[] = $this->validador->docenteDisponible($docente, $clase->dia_semana, $clase->bloque);
                $motivos[] = $this->validador->choqueDeDocente($docente, $oferta->id_periodo, $clase->dia_semana, $clase->bloque, $clase->id);
            }

            if ($clases->isNotEmpty()) {
                $motivos[] = $this->validador->limiteTiempoCompleto($docente, $oferta->materia, $oferta->id_periodo, null);
            }

            $motivos = array_values(array_unique(array_filter($motivos)));
            if ($motivos !== []) {
                return $motivos;
            }

            $oferta->update(['id_docente' => $docente->id_docente]);

            return [];
        });
    }

    /**
     * Cambia el cupo de la oferta (solo lo usa el SuperUsuario, RN-CAFL-07). Con la oferta bloqueada revisa que el periodo no haya
     * terminado y que el cupo no sea menor a los alumnos ya inscritos (ni a 1) ni pase del tope de la base de datos.
     * Devuelve ['ok' => bool, 'mensaje' => texto de error o ''] ; si no es ok, no se cambió nada.
     */
    public function cambiarCupo(OfertaMateria $oferta, int $cupo): array
    {
        return DB::transaction(function () use ($oferta, $cupo) {
            $oferta = OfertaMateria::with('periodo')->lockForUpdate()->findOrFail($oferta->id);

            if (! $oferta->permiteEditarHorario()) {
                return ['ok' => false, 'mensaje' => "El periodo {$oferta->periodo->nombre} ya terminó: el cupo de la oferta no se puede modificar."];
            }

            $inscritos = $oferta->totalInscritos();

            if ($cupo < max(1, $inscritos)) {
                return ['ok' => false, 'mensaje' => "El cupo no puede ser menor a los alumnos ya inscritos ({$inscritos}) ni a 1."];
            }

            if ($cupo > OfertaMateria::CAPACIDAD_MAXIMA_BD) {
                return ['ok' => false, 'mensaje' => 'El cupo no puede pasar de ' . OfertaMateria::CAPACIDAD_MAXIMA_BD . ' alumnos.'];
            }

            $oferta->update(['capacidad_max' => $cupo]);

            return ['ok' => true, 'mensaje' => ''];
        });
    }

    /**
     * Avisos del listado de ofertas del periodo (no bloquean nada). Cada aviso es un texto.
     * - RN-CAFL-05: alumnos con una opción que no tiene oferta abierta en su semestre.
     * - RN-CAFL-06: ofertas con más inscritos que su cupo (por la inscripción automática).
     * - RN-CAFL-16: semestres donde los lugares libres no alcanzan para los alumnos que todavía no eligen.
     * - RN-CAFL-17: grupos con clases dentro del bloque reservado (sus alumnos chocarían con la opción).
     */
    public function avisos(int $idPeriodo): array
    {
        return array_merge(
            $this->opcionesSinOferta($idPeriodo),
            $this->ofertasConSobrecupo($idPeriodo),
            $this->lugaresInsuficientes($idPeriodo),
            $this->gruposEnBloqueReservado($idPeriodo),
        );
    }

    // Alumnos activos con opción cuya materia del semestre no tiene oferta en el periodo
    private function opcionesSinOferta(int $idPeriodo): array
    {
        $avisos = [];

        foreach ([OpcionCaFl::TIPO_CA => 'id_opcion_ca', OpcionCaFl::TIPO_FL => 'id_opcion_fl'] as $tipo => $columna) {
            $filas = DB::table('alumno as a')
                ->join('usuario as u', 'u.id', '=', 'a.id_alumno')
                ->join('opcion_ca_fl as o', 'o.id', '=', "a.{$columna}")
                ->leftJoin('materia as m', fn ($j) => $j->on('m.id_opcion', '=', 'o.id')->on('m.semestre', '=', 'a.semestre'))
                ->leftJoin('oferta_materia as om', fn ($j) => $j->on('om.id_materia', '=', 'm.id')->where('om.id_periodo', $idPeriodo))
                ->where('u.estado', User::ESTADO_ACTIVO)
                ->whereIn('a.semestre', OpcionCaFl::SEMESTRES[$tipo])
                ->whereNull('om.id')
                ->groupBy('o.nombre', 'a.semestre', 'm.id')
                ->orderBy('a.semestre')
                ->orderBy('o.nombre')
                ->get(['o.nombre', 'a.semestre', 'm.id as id_materia', DB::raw('count(*) as alumnos')]);

            foreach ($filas as $fila) {
                $siglas = OpcionCaFl::SIGLAS[$tipo];
                $avisos[] = "{$fila->alumnos} " . ($fila->alumnos == 1 ? 'alumno' : 'alumnos') . " de {$fila->semestre}.º con {$siglas} {$fila->nombre}: "
                    . ($fila->id_materia ? 'no hay oferta abierta en este periodo.' : "la opción no tiene materia registrada para {$fila->semestre}.º semestre.");
            }
        }

        return $avisos;
    }

    // Ofertas con más inscritos que su cupo
    private function ofertasConSobrecupo(int $idPeriodo): array
    {
        return OfertaMateria::delPeriodo($idPeriodo)->conInscritos()->with('materia.opcion')->get()
            ->filter(fn (OfertaMateria $oferta) => $oferta->sobrecupo() > 0)
            ->map(fn (OfertaMateria $oferta) => "La oferta de {$oferta->materia->opcion->siglas} {$oferta->materia->opcion->nombre} ({$oferta->materia->semestre}.º) "
                . "tiene {$oferta->totalInscritos()} inscritos y su cupo es de {$oferta->capacidad_max}.")
            ->values()
            ->all();
    }

    // En el semestre donde se elige cada tipo (CA en 1.º, FL en 3.º), ¿alcanzan los lugares para los alumnos que aún no eligen?
    private function lugaresInsuficientes(int $idPeriodo): array
    {
        $avisos = [];

        foreach ([OpcionCaFl::TIPO_CA => 'id_opcion_ca', OpcionCaFl::TIPO_FL => 'id_opcion_fl'] as $tipo => $columna) {
            $semestre = OpcionCaFl::SEMESTRES[$tipo][0];

            $sinOpcion = DB::table('alumno as a')
                ->join('usuario as u', 'u.id', '=', 'a.id_alumno')
                ->where('u.estado', User::ESTADO_ACTIVO)
                ->where('a.semestre', $semestre)
                ->whereNull("a.{$columna}")
                ->count();

            if ($sinOpcion === 0) {
                continue;
            }

            $lugares = OfertaMateria::delPeriodo($idPeriodo)
                ->whereHas('materia', fn (Builder $q) => $q->where('tipo', $tipo)->where('semestre', $semestre))
                ->conInscritos()
                ->get()
                ->sum(fn (OfertaMateria $oferta) => $oferta->lugaresDisponibles());

            if ($lugares < $sinOpcion) {
                $siglas = OpcionCaFl::SIGLAS[$tipo];
                $avisos[] = "{$sinOpcion} alumnos de {$semestre}.º todavía no eligen {$siglas} y solo hay {$lugares} lugares libres en las ofertas abiertas.";
            }
        }

        return $avisos;
    }

    // Grupos del periodo con clases dentro del bloque reservado de su semestre (de antes de la reserva)
    private function gruposEnBloqueReservado(int $idPeriodo): array
    {
        $avisos = [];

        $grupos = Grupo::delPeriodo($idPeriodo)->ordenados()->get()
            ->filter(fn (Grupo $grupo) => $grupo->celdasReservadas() !== []);

        foreach ($grupos as $grupo) {
            $enBloque = DetalleHorarioGrupo::delGrupo($grupo->id)->get(['dia_semana', 'bloque'])
                ->filter(fn ($clase) => in_array([$clase->dia_semana, $clase->bloque], $grupo->celdasReservadas(), true))
                ->count();

            if ($enBloque > 0) {
                $avisos[] = "El grupo {$grupo->nombre_grupo} tiene {$enBloque} " . ($enBloque === 1 ? 'clase' : 'clases')
                    . ' dentro del bloque reservado para CA/FL: muévelas para que sus alumnos no choquen con su opción.';
            }
        }

        return $avisos;
    }
}
