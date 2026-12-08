<?php

namespace App\Exceptions;

use RuntimeException;

/** Outra edição do mesmo plano foi salva enquanto esta era feita (controle otimista). */
class PlanVersionConflict extends RuntimeException {}
