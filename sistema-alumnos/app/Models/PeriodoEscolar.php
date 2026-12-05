<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Clase para representar el PeriodoEscolar dentro del sistema y el acceso a datos del Docker
// Periodo escolar: cada semestre del ciclo (por ejemplo, Enero2026-Julio2026 o Ene26-Jul26). Los grupos y los horarios pertenecen a un periodo.
// Los periodos no se eliminan: solo se registran y se editan.
class PeriodoEscolar extends Model
{
    // Constante con los meses del año: sirve para escribir el nombre del periodo (Enero2026-Julio2026) y para dar formato a las fechas
    public const MESES = [
        'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
        'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre',
    ];

    // Estado de un periodo según la fecha de hoy: todavía no empieza, está en curso o ya terminó.
    // No se guarda en la base de datos: se calcula con las fechas.
    public const ESTADO_PROXIMO = 'proximo';
    public const ESTADO_VIGENTE = 'vigente';
    public const ESTADO_CONCLUIDO = 'concluido';

    // Texto de cada estado para mostrarlo en pantalla
    public const ESTADOS = [
        self::ESTADO_PROXIMO => 'Próximo',
        self::ESTADO_VIGENTE => 'Vigente',
        self::ESTADO_CONCLUIDO => 'Concluido',
    ];

    protected $table = 'periodo_escolar'; // Tabla de la base de datos donde se guardan los periodos

    // Esta tabla no guarda fecha de registro ni de modificación
    public $timestamps = false;

    // Datos que se pueden llenar al registrar o modificar un periodo: el nombre y las fechas de inicio y de fin.
    // El número de identificación (id) lo asigna la base de datos. La base exige que la fecha de fin sea posterior a la de inicio y que el nombre no se repita.
    protected $fillable = ['nombre', 'fecha_inicio', 'fecha_fin'];

    // Las fechas se leen como fechas (no como texto), para poder compararlas y darles formato
    protected function casts(): array
    {
        return [
            'fecha_inicio' => 'date',
            'fecha_fin' => 'date',
        ];
    }

    // Meses que se pueden escribir en el nombre del periodo: el nombre completo (Enero) o sus tres primeras letras (Ene).
    // Primero van los nombres completos, para que "Enero" no se confunda con "Ene" al revisar el formato.
    public static function mesesParaNombre(): array
    {
        return array_merge(self::MESES, array_map(fn ($mes) => mb_substr($mes, 0, 3), self::MESES));
    }

    // Formatos válidos del nombre del periodo (sin espacios y con los meses con inicial mayúscula):
    //   - Mes y año de cada lado del guion: el mes completo o sus 3 primeras letras, y el año con 4 dígitos o con los 2 últimos.
    //     Ejemplos: Enero2026-Julio2026, Ene26-Jul26, Agosto26-Enero27, Ago2026-Ene2027.
    //   - Solo los 2 últimos dígitos de cada año. Ejemplos: 26-26, 26-27.
    public static function regexNombre(): string
    {
        // Junta los meses en una lista de opciones (Enero o Febrero o ... o Ene o Feb...) y define el año (4 dígitos o 2)
        $meses = implode('|', self::mesesParaNombre());
        $anio = '(?:[0-9]{4}|[0-9]{2})';

        // Formato completo: mes y año, un guion, otro mes y otro año; o bien dos años de 2 dígitos separados por un guion
        return "/^(?:(?:{$meses}){$anio}-(?:{$meses}){$anio}|[0-9]{2}-[0-9]{2})$/";
    }

    // Grupos que pertenecen a este periodo
    public function grupos(): HasMany
    {
        return $this->hasMany(Grupo::class, 'id_periodo');
    }

    // Estado del periodo según la fecha de hoy: "proximo" (todavía no empieza), "concluido" (ya terminó) o "vigente" (hoy está dentro de sus fechas).
    // Se usa así: $periodo->estado
    public function getEstadoAttribute(): string
    {
        $hoy = now()->toDateString();

        return match (true) {
            $this->fecha_inicio->toDateString() > $hoy => self::ESTADO_PROXIMO,
            $this->fecha_fin->toDateString() < $hoy => self::ESTADO_CONCLUIDO,
            default => self::ESTADO_VIGENTE,
        };
    }

    // Estado escrito para mostrarlo en pantalla: "Próximo", "Vigente" o "Concluido". Se usa así: $periodo->estado_texto
    public function getEstadoTextoAttribute(): string
    {
        return self::ESTADOS[$this->estado];
    }

    // Fecha en formato corto, por ejemplo "17 ago 2026" (día, tres letras del mes en minúscula y año)
    public static function fechaCorta(\DateTimeInterface $fecha): string
    {
        $mes = mb_strtolower(mb_substr(self::MESES[(int) $fecha->format('n') - 1], 0, 3));

        return ((int) $fecha->format('j')) . " {$mes} " . $fecha->format('Y');
    }

    // Fechas del periodo en formato corto, por ejemplo "17 ago 2026 – 22 ene 2027". Se usa así: $periodo->rango_texto
    public function getRangoTextoAttribute(): string
    {
        return self::fechaCorta($this->fecha_inicio) . ' – ' . self::fechaCorta($this->fecha_fin);
    }

    // Rango corto para encabezados: "Ago 2026 – Ene 2027"
    public function getRangoCortoAttribute(): string
    {
        // Tres primeras letras del mes + año
        $corto = fn ($fecha) => mb_substr(self::MESES[$fecha->month - 1], 0, 3) . ' ' . $fecha->year;

        return $corto($this->fecha_inicio) . ' – ' . $corto($this->fecha_fin);
    }

    // Periodo en curso: solo el que contiene la fecha de hoy. Si hoy no cae en ningún periodo (por ejemplo, entre dos semestres), devuelve null.
    // A diferencia de vigente(), no usa el periodo más reciente como respaldo.
    public static function enCurso(): ?self
    {
        $hoy = now()->toDateString();

        return self::where('fecha_inicio', '<=', $hoy)->where('fecha_fin', '>=', $hoy)->first();
    }

    // Periodo vigente: el que contiene la fecha de hoy. Si no hay (p. ej. entre
    // periodos), el de fecha de inicio más reciente, que puede ser uno futuro
    public static function vigente(): ?self
    {
        // Fecha de hoy
        $hoy = now()->toDateString();

        // Primero busca el periodo que incluye la fecha de hoy.
        // Si no hay ninguno, toma el que empezó más recientemente (que podría ser uno que todavía no comienza).
        return self::where('fecha_inicio', '<=', $hoy)
            ->where('fecha_fin', '>=', $hoy)
            ->first()
            ?? self::orderByDesc('fecha_inicio')->first();
    }

    // Cuánta información depende de este periodo: sus grupos, las clases de sus horarios y las calificaciones capturadas.
    // Sirve para advertir, antes de modificar el periodo, a cuántas cosas puede afectar el cambio.
    // Devuelve ['grupos' => n, 'clases' => n (de grupos y de ofertas), 'calificaciones' => n, 'ofertas' => n (de CA/FL, Plan 13)].
    public function dependencias(): array
    {
        return [
            'grupos' => Grupo::delPeriodo($this->id)->count(),
            'clases' => DetalleHorarioGrupo::delPeriodo($this->id)->count(),
            'calificaciones' => CalificacionAlumno::where('id_periodo', $this->id)->count(),
            'ofertas' => OfertaMateria::delPeriodo($this->id)->count(),
        ];
    }

    // Filtro para encontrar los periodos que se cruzan con un rango de fechas (comparten al menos un día, contando el primero y el último).
    // Sirve para no permitir dos periodos que se empalmen. Se usa así: PeriodoEscolar::traslapados($inicio, $fin)
    public function scopeTraslapados(Builder $consulta, string $inicio, string $fin): Builder
    {
        // Dos rangos se cruzan cuando cada uno empieza antes de que el otro termine
        return $consulta->where('fecha_inicio', '<=', $fin)->where('fecha_fin', '>=', $inicio);
    }
}
