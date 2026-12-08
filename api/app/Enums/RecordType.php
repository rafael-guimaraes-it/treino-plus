<?php

namespace App\Enums;

/** Tipos de recorde pessoal. */
enum RecordType: string
{
    case Load = 'load';    // maior carga
    case E1rm = 'e1rm';    // mais força estimada (1RM de Epley): mais reps com a mesma carga
    case Reps = 'reps';    // mais reps sem carga (peso do corpo)
}
