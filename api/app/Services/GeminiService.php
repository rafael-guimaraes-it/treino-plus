<?php

namespace App\Services;

use App\Exceptions\Ai\AiException;
use App\Exceptions\Ai\AiInvalidResponse;
use App\Exceptions\Ai\AiMisconfigured;
use App\Exceptions\Ai\AiQuotaExceeded;
use App\Exceptions\Ai\AiUnavailable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

class GeminiService
{
    /**
     * Envia um prompt ao Gemini e devolve a resposta já decodificada como array.
     * Força o modelo a responder em JSON (responseMimeType).
     *
     * Retry APENAS em 503 (sobrecarga momentânea). NÃO tenta de novo em 429:
     * 429 é estouro de cota diária — repetir só desperdiça requisição.
     *
     * Cada falha vira uma exceção própria (app/Exceptions/Ai): quem chama decide o que
     * fazer com cada motivo, e a tela mostra uma mensagem que diz o que aconteceu.
     *
     * @throws AiException
     */
    public function generateJson(string $prompt): array
    {
        $key = config('services.gemini.key');
        $model = config('services.gemini.model');

        if (! $key) {
            throw new AiMisconfigured('GEMINI_API_KEY não configurada no .env');
        }

        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";

        $payload = [
            'contents' => [
                ['parts' => [['text' => $prompt]]],
            ],
            'generationConfig' => [
                'responseMimeType' => 'application/json',
                'temperature' => 0.7,
            ],
        ];

        $maxTentativas = 2; // 1 tentativa + 1 retry, só para 503
        $response = null;

        for ($tentativa = 1; $tentativa <= $maxTentativas; $tentativa++) {
            try {
                $response = Http::timeout(60)
                    ->withHeaders(['x-goog-api-key' => $key])
                    ->post($url, $payload);
            } catch (ConnectionException $e) {
                // Timeout ou sem conexão: o Gemini nem respondeu.
                throw new AiUnavailable('Sem resposta do Gemini: '.$e->getMessage(), previous: $e);
            }

            // Só 503 (sobrecarga temporária) vale a pena repetir.
            if ($response->status() === 503 && $tentativa < $maxTentativas) {
                // Sleep do Laravel em vez de usleep(): nos testes, Sleep::fake()
                // pula a espera e ainda deixa conferir que ela aconteceu.
                Sleep::for(2)->seconds();

                continue;
            }

            break;
        }

        if ($response->failed()) {
            $detalhe = 'Gemini respondeu '.$response->status().': '.$response->body();

            throw match (true) {
                $response->status() === 429 => new AiQuotaExceeded($detalhe),
                $response->serverError() => new AiUnavailable($detalhe),
                // 400/401/403/404: chave inválida, modelo inexistente... é configuração nossa.
                default => new AiMisconfigured($detalhe),
            };
        }

        $text = data_get($response->json(), 'candidates.0.content.parts.0.text');

        if (! $text) {
            throw new AiInvalidResponse('Resposta do Gemini sem conteúdo: '.$response->body());
        }

        $decoded = json_decode($text, true);

        // is_array: um JSON válido como "5" ou "\"ok\"" também não serve.
        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded)) {
            throw new AiInvalidResponse('Gemini não retornou um objeto JSON: '.$text);
        }

        return $decoded;
    }
}
