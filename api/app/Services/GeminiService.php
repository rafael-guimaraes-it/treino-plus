<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use RuntimeException;

class GeminiService
{
    /**
     * Envia um prompt ao Gemini e devolve a resposta já decodificada como array.
     * Força o modelo a responder em JSON (responseMimeType).
     *
     * Retry APENAS em 503 (sobrecarga momentânea). NÃO tenta de novo em 429:
     * 429 é estouro de cota diária — repetir só desperdiça requisição.
     */
    public function generateJson(string $prompt): array
    {
        $key = config('services.gemini.key');
        $model = config('services.gemini.model');

        if (! $key) {
            throw new RuntimeException('GEMINI_API_KEY não configurada no .env');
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
            $response = Http::timeout(60)
                ->withHeaders(['x-goog-api-key' => $key])
                ->post($url, $payload);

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
            throw new RuntimeException(
                'Falha ao chamar o Gemini ('.$response->status().'): '.$response->body()
            );
        }

        $text = data_get($response->json(), 'candidates.0.content.parts.0.text');

        if (! $text) {
            throw new RuntimeException('Resposta do Gemini sem conteúdo: '.$response->body());
        }

        $decoded = json_decode($text, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new RuntimeException('Gemini não retornou JSON válido: '.$text);
        }

        return $decoded;
    }
}
