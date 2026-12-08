<?php

namespace App\Http\Controllers;

use App\Enums\Equipment;
use App\Enums\Goal;
use App\Enums\Level;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * As opções do formulário de novo treino, com o texto que aparece na tela.
 * A fonte é o enum: a mesma lista valida a entrada (Rule::enum) e preenche o formulário.
 * Antes, front e back tinham cada um a sua cópia, e nada impedia as duas de divergirem.
 */
class OptionsController extends Controller
{
    public function index(): JsonResponse
    {
        return JsonResource::make([
            'goals' => Goal::options(),
            'levels' => Level::options(),
            'equipment' => Equipment::options(),
        ])->response();
    }
}
