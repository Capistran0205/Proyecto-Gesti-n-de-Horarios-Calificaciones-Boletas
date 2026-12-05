<?php

// Turno vespertino único (15:00 a 21:20). Esta tabla se define una sola vez y la usan
// todas las validaciones y vistas de horario (disponibilidad del docente, horarios de grupo, etc.).
return [

    // dia_semana: 1 = lunes ... 5 = viernes
    'dias' => [
        1 => 'Lunes',
        2 => 'Martes',
        3 => 'Miércoles',
        4 => 'Jueves',
        5 => 'Viernes',
    ],

    'dias_cortos' => [
        1 => 'Lun',
        2 => 'Mar',
        3 => 'Mié',
        4 => 'Jue',
        5 => 'Vie',
    ],

    // Bloques de clase de 50 minutos (no son horas del reloj)
    'bloques' => [
        1 => ['inicio' => '15:00', 'fin' => '15:50'],
        2 => ['inicio' => '15:50', 'fin' => '16:40'],
        3 => ['inicio' => '16:40', 'fin' => '17:30'],
        4 => ['inicio' => '17:50', 'fin' => '18:40'],
        5 => ['inicio' => '18:40', 'fin' => '19:30'],
        6 => ['inicio' => '19:40', 'fin' => '20:30'],
        7 => ['inicio' => '20:30', 'fin' => '21:20'],
    ],

    // Descansos entre bloques (no se asignan clases)
    'descansos' => [
        ['despues_del_bloque' => 3, 'inicio' => '17:30', 'fin' => '17:50'],
        ['despues_del_bloque' => 5, 'inicio' => '19:30', 'fin' => '19:40'],
    ],

    // Bloque común reservado para las opciones de CA/FL (Plan 13, RN-CAFL-17), por semestre: [día, bloque].
    // Son las mismas celdas para todos los grupos del semestre (horarios 26-27 del plantel). El horario de grupo
    // no las usa y las clases de las ofertas solo van ahí. Un semestre que no aparece no tiene bloque reservado:
    // sus ofertas van en cualquier celda y se revisa que ningún grupo se quede sin opción (RN-CAFL-16).
    'bloque_opciones' => [
        // 1.º: CA, lunes de 17:50 a 19:30
        1 => [[1, 4], [1, 5]],
        // 3.º: FL (7 h), lunes 17:50, 18:40 y 19:40; martes 15:50 y 16:40; miércoles 15:00 y 15:50
        3 => [[1, 4], [1, 5], [1, 6], [2, 2], [2, 3], [3, 1], [3, 2]],
        // 5.º: FL (7 h), martes 18:40, 19:40 y 20:30; miércoles 17:50 y 18:40; jueves 19:40 y 20:30
        5 => [[2, 5], [2, 6], [2, 7], [3, 4], [3, 5], [4, 6], [4, 7]],
    ],

];
