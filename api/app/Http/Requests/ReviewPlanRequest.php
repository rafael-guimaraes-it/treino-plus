<?php

namespace App\Http\Requests;

/** O rascunho que vai para a opinião da IA: mesmo formato da edição, sem a versão (nada é gravado). */
class ReviewPlanRequest extends UpdatePlanRequest
{
    public function rules(): array
    {
        $regras = parent::rules();
        unset($regras['version']);

        return $regras;
    }
}
