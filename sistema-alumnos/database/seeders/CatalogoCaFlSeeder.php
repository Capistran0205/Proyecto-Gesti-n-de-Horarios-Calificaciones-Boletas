<?php

namespace Database\Seeders;

use App\Models\AreaDisciplinar;
use App\Models\Materia;
use App\Models\OpcionCaFl;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Catálogo de CA y FL (Plan 13, RN-CAFL-15; fuente: planes/catalogo_ca_fl.md).
 * - 13 opciones de CA y 11 de FL.
 * - Una materia por opción y semestre: CA en 1.º y 2.º (2 h), FL de 3.º a 6.º (7 h). Clave CA-<código>-<semestre> o FL-<código>-<semestre>.
 * - Las materias de CA que se imparten por grupo, como tronco común (RN-CAFL-08).
 * Se puede ejecutar más de una vez: no duplica opciones ni materias (si la opción ya tiene materia en ese semestre, la deja como está).
 */
class CatalogoCaFlSeeder extends Seeder
{
    // Horas a la semana de las materias de cada tipo de opción
    private const HORAS = [
        OpcionCaFl::TIPO_CA => 2,
        OpcionCaFl::TIPO_FL => 7,
    ];

    // Opción => código del plantel (las de CA sin código usan uno corto propio; varonil y femenil se distinguen con V/F)
    private const OPCIONES = [
        OpcionCaFl::TIPO_CA => [
            'Artes plásticas' => 'AC03',
            'Bandas marciales' => 'AC04',
            'Creación literaria' => 'AC07',
            'Danza' => 'AC10',
            'Música' => 'AC11',
            'Fútbol varonil' => 'FUV',
            'Fútbol femenil' => 'FUF',
            'Tochito bandera' => 'TOB',
            'Taekwondo' => 'TKD',
            'Básquetbol varonil' => 'DR03V',
            'Básquetbol femenil' => 'DR03F',
            'Voleibol varonil' => 'DR12V',
            'Voleibol femenil' => 'DR12F',
        ],
        OpcionCaFl::TIPO_FL => [
            'Administración' => '01',
            'Comunicación' => '04',
            'Contabilidad' => '05',
            'Dibujo arquitectónico y de construcción' => '07',
            'Diseño gráfico' => '08',
            'Interpretación y traducción del idioma inglés' => '13',
            'Laboratorista clínico' => '15',
            'Mecánica dental' => '18',
            'Tecnologías de la información y la comunicación' => '24',
            'Tramitación aduanal' => '25',
            'Turismo' => '26',
        ],
    ];

    // Materias de CA que se imparten por grupo: tronco común, sin opción (RN-CAFL-08). Clave => [nombre, semestre, horas]
    private const MATERIAS_DE_GRUPO = [
        'PYCC-1' => ['Práctica y colaboración ciudadana', 1, 2],
        'EPS-3' => ['Educación para la salud', 3, 2],
        'AD-3' => ['Activación deportiva', 3, 1],
        'EIESYG-5' => ['Educación integral en sexualidad y género', 5, 2],
        'AD-5' => ['Activación deportiva', 5, 1],
    ];

    public function run(): void
    {
        DB::transaction(function () {
            $areas = [
                OpcionCaFl::TIPO_CA => AreaDisciplinar::firstOrCreate(['descripcion' => 'Currículum ampliado'])->id,
                OpcionCaFl::TIPO_FL => AreaDisciplinar::firstOrCreate(['descripcion' => 'Formación para el Trabajo'])->id,
            ];

            foreach (self::OPCIONES as $tipo => $opciones) {
                $siglas = OpcionCaFl::SIGLAS[$tipo];

                foreach ($opciones as $nombre => $codigo) {
                    $opcion = OpcionCaFl::firstOrCreate(['tipo' => $tipo, 'nombre' => $nombre]);

                    foreach (OpcionCaFl::SEMESTRES[$tipo] as $semestre) {
                        // Una materia por opción y semestre: si ya existe (por ejemplo, DANZA de 1.º), no se toca
                        Materia::firstOrCreate(
                            ['id_opcion' => $opcion->id, 'semestre' => $semestre],
                            [
                                'tipo' => $tipo,
                                'nombre' => $nombre,
                                'clave' => "{$siglas}-{$codigo}-{$semestre}",
                                'horas_semana' => self::HORAS[$tipo],
                                'id_area_disciplinar' => $areas[$tipo],
                                'estado' => Materia::ESTADO_ACTIVA,
                            ]
                        );
                    }
                }
            }

            foreach (self::MATERIAS_DE_GRUPO as $clave => [$nombre, $semestre, $horas]) {
                Materia::firstOrCreate(
                    ['clave' => $clave],
                    [
                        'tipo' => Materia::TIPO_TRONCO_COMUN,
                        'nombre' => $nombre,
                        'semestre' => $semestre,
                        'horas_semana' => $horas,
                        'id_area_disciplinar' => $areas[OpcionCaFl::TIPO_CA],
                        'estado' => Materia::ESTADO_ACTIVA,
                    ]
                );
            }
        });
    }
}
