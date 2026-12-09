<?php

namespace App\Exceptions\Ai;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Falha ao falar com a IA. Cada subclasse é um motivo diferente, com a sua mensagem
 * para o usuário, o seu status HTTP e o seu nível de log.
 *
 * Por que não um catch (\Throwable) genérico: ele também pegaria bug do NOSSO código
 * (um TypeError, uma variável errada) e mostraria "a IA falhou". O bug ficaria
 * escondido atrás de uma mensagem plausível. Capturando só AiException, bug continua
 * sendo 500 e aparece no log como bug.
 *
 * getMessage() é o detalhe técnico (vai para o log, pode ter o corpo da resposta do Gemini);
 * userMessage() é o que a tela mostra. Os dois nunca se misturam.
 */
abstract class AiException extends RuntimeException
{
    abstract public function userMessage(): string;

    abstract public function status(): int;

    /** Nível do log: cota e instabilidade são "warning" (esperado); configuração errada é "error". */
    protected function logLevel(): string
    {
        return 'warning';
    }

    /** O Laravel chama isto para registrar a exceção (no lugar do log padrão). */
    public function report(): void
    {
        Log::log($this->logLevel(), class_basename($this).': '.$this->getMessage());
    }

    /** O Laravel chama isto quando a exceção chega até o fim sem ser capturada. */
    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->userMessage()], $this->status());
    }
}
