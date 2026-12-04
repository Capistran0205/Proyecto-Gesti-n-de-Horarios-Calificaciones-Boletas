<?php

// Edificios o zonas del plantel que se pueden elegir al registrar o modificar un aula (lista desplegable "Edificio o zona").
// Para agregar una zona nueva basta con escribirla aquí. Máximo 20 caracteres cada una (es el límite de la columna salon.edificio).
// Si en la base de datos ya hay aulas en un edificio que no está en esta lista, también aparece en la lista desplegable (ver Salon::edificios()).
return [
    'Edificio A',
    'Edificio B',
    'Edificio C',
    'Talleres',
];
