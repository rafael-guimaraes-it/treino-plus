<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Enums\TrainerStatus;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Vínculo aluno ↔ personal: sempre por iniciativa do aluno, que confere com quem antes de confirmar. */
class ContaController extends Controller
{
    /**
     * Passo 1 do vínculo: o aluno digita o código e vê COM QUEM vai compartilhar os dados
     * (o nome), sem vincular ainda. Evita entregar os dados a alguém que se passou
     * por personal ("digita esse código aqui") sem saber quem é.
     */
    public function conferirPersonal(Request $request): JsonResponse
    {
        $personal = $this->personalDoCodigo($request);

        // Só o nome: o código é público (o personal espalha), o e-mail dele não precisa ser.
        return response()->json(['name' => $personal->name]);
    }

    /** Passo 2: o aluno confirmou. O personal passa a ver e editar os planos dele. */
    public function vincularPersonal(Request $request): JsonResponse
    {
        $personal = $this->personalDoCodigo($request);

        $request->user()->forceFill(['personal_id' => $personal->id])->save();

        return response()->json(AuthController::dados($request->user()->refresh()));
    }

    /** Valida o código e devolve o personal APROVADO dono dele. */
    private function personalDoCodigo(Request $request): User
    {
        $data = $request->validate(['code' => 'required|string|max:12'], [
            'code.required' => 'Digite o código do seu personal.',
        ]);

        if ($request->user()->isPersonal()) {
            throw ValidationException::withMessages(['code' => 'Contas de personal não se vinculam a outro personal.']);
        }

        // Aceita com espaço, hífen ou minúsculas: "k7pm-3q" = "K7PM3Q".
        $codigo = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $data['code']));

        $personal = User::where('role', Role::Trainer)
            ->where('personal_status', TrainerStatus::Approved)
            ->where('invite_code', $codigo)
            ->first();

        if (! $personal) {
            throw ValidationException::withMessages(['code' => 'Código não encontrado. Confira com seu personal.']);
        }

        return $personal;
    }

    /** Aluno se desvincula: o personal deixa de ver os dados dele na hora. */
    public function desvincularPersonal(Request $request): JsonResponse
    {
        $request->user()->forceFill(['personal_id' => null])->save();

        return response()->json(AuthController::dados($request->user()->refresh()));
    }

    /** Personal troca o código (ex.: vazou). Quem já entrou continua vinculado. */
    public function novoCodigo(Request $request): JsonResponse
    {
        abort_unless($request->user()->isApprovedPersonal(), 404);
        $request->user()->regenerateInviteCode();

        return response()->json(AuthController::dados($request->user()));
    }
}
