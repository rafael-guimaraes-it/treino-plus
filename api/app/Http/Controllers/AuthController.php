<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Enums\TrainerStatus;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Login por SESSÃO (cookie httpOnly), não por token.
 *
 * - O cookie httpOnly não pode ser lido por JavaScript: um script injetado na
 *   página não consegue roubar a sessão. Um token no localStorage, sim.
 * - Front e API ficam na mesma origem (proxy do Vite no dev; mesmo domínio no deploy),
 *   então o cookie vai sozinho e não há CORS para configurar.
 * - CSRF: o Laravel 13 confere o cabeçalho Sec-Fetch-Site (que o navegador manda e
 *   uma página de outro site não consegue forjar) e, de reserva, o token XSRF.
 */
class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:80',
            'email' => 'required|string|email|max:120|unique:users,email',
            'password' => 'required|string|min:8|confirmed',
            // Quem se cadastra como personal fica PENDENTE até alguém aprovar.
            'role' => ['sometimes', Rule::enum(Role::class)],
        ], [
            // Mensagens em português: estas aparecem direto na tela de cadastro.
            'name.required' => 'Informe seu nome.',
            'email.required' => 'Informe seu e-mail.',
            'email.email' => 'E-mail inválido.',
            'email.unique' => 'Já existe uma conta com esse e-mail.',
            'password.required' => 'Crie uma senha.',
            'password.min' => 'A senha precisa ter pelo menos 8 caracteres.',
            'password.confirmed' => 'As senhas não conferem.',
        ]);

        $personal = ($data['role'] ?? null) === Role::Trainer->value;

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'], // vira hash pelo cast 'hashed' do model
            'role' => $personal ? Role::Trainer : Role::Student,
        ]);

        if ($personal) {
            // Sem código de convite até ser aprovado: ninguém consegue se vincular antes disso.
            $user->forceFill(['personal_status' => TrainerStatus::Pending])->save();
        }

        Auth::login($user);
        $request->session()->regenerate(); // nova sessão ao logar: evita fixação de sessão

        return response()->json(self::dados($user), 201);
    }

    public function login(Request $request): JsonResponse
    {
        $credenciais = $request->validate([
            'email' => 'required|string|email',
            'password' => 'required|string',
        ], [
            'email.required' => 'Informe seu e-mail.',
            'email.email' => 'E-mail inválido.',
            'password.required' => 'Informe sua senha.',
        ]);

        if (! Auth::attempt($credenciais, remember: true)) {
            // Mesma mensagem para e-mail inexistente e senha errada:
            // não revela quais e-mails têm conta.
            throw ValidationException::withMessages(['email' => 'E-mail ou senha incorretos.']);
        }

        $request->session()->regenerate();

        return response()->json(self::dados($request->user()));
    }

    public function logout(Request $request): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(self::dados($request->user()));
    }

    /** O que o front sabe de quem está logado. Público para o ContaController reaproveitar. */
    public static function dados(User $user): array
    {
        $user->loadMissing('personal');

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            // Personal: situação do cadastro e o código que ele passa aos alunos (só se aprovado).
            'trainer_status' => $user->isPersonal() ? $user->personal_status : null,
            'invite_code' => $user->isApprovedPersonal() ? $user->invite_code : null,
            // Aluno: quem é o personal dele.
            'trainer' => $user->personal
                ? ['id' => $user->personal->id, 'name' => $user->personal->name]
                : null,
        ];
    }
}
