<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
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

        $user = User::create($data); // senha vira hash pelo cast 'hashed' do model

        Auth::login($user);
        $request->session()->regenerate(); // nova sessão ao logar: evita fixação de sessão

        return response()->json($this->dados($user), 201);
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

        return response()->json($this->dados($request->user()));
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
        return response()->json($this->dados($request->user()));
    }

    private function dados(User $user): array
    {
        return ['id' => $user->id, 'nome' => $user->name, 'email' => $user->email];
    }
}
