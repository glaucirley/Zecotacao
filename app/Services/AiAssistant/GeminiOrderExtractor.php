<?php

namespace App\Services\AiAssistant;

use Illuminate\Support\Facades\Http;

class GeminiOrderExtractor implements AiOrderExtractorInterface
{
    public function extract(
        string $tipoEntrada,
        string $texto,
        ?array $anexo,
        string $modelo,
        string $apiKey,
        array $contextoAtual = []
    ): array {
        $t0 = microtime(true);
        $modelo = trim($modelo) ?: 'gemini-3.5-flash-lite';

        if (trim($apiKey) === '') {
            return $this->errorResult($modelo, 'API Key do Google Gemini não configurada em Parâmetros > Assistente de IA.', $t0);
        }

        $hasMedia = !empty($anexo['base64']) && !empty($anexo['mime']);
        $userParts = [];
        if ($hasMedia) {
            $userParts[] = ['text' => AiOrderPromptBuilder::buildMediaUserPrompt($tipoEntrada, $texto, $contextoAtual)];
            $userParts[] = [
                'inline_data' => [
                    'mime_type' => $anexo['mime'],
                    'data' => $anexo['base64'],
                ],
            ];
        } else {
            $userParts[] = ['text' => AiOrderPromptBuilder::buildUserPrompt($texto, $contextoAtual)];
        }

        $url = "https://generativelanguage.googleapis.com/v1beta/models/" . urlencode($modelo) . ":generateContent";
        $payload = [
            'systemInstruction' => [
                'parts' => [['text' => AiOrderPromptBuilder::buildSystemPrompt()]],
            ],
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => $userParts,
                ],
            ],
            'generationConfig' => [
                'temperature' => 0.1,
                'responseMimeType' => 'application/json',
            ],
        ];

        try {
            $response = Http::timeout($hasMedia ? 45 : 25)
                ->withHeaders(['x-goog-api-key' => $apiKey])
                ->post($url, $payload);

            if (!$response->successful()) {
                $errBody = $response->json('error.message') ?? ('HTTP ' . $response->status());
                return $this->errorResult($modelo, "Falha na API do Gemini: {$errBody}", $t0);
            }

            $json = $response->json();
            $rawText = (string) ($json['candidates'][0]['content']['parts'][0]['text'] ?? '');
            $parsed = AiOrderPromptBuilder::parseJsonResponse($rawText);

            if (!$parsed) {
                return $this->errorResult($modelo, 'A resposta do Gemini não veio em JSON válido.', $t0);
            }

            return [
                'success' => true,
                'provedor' => 'gemini',
                'modelo' => $modelo,
                'acao' => $parsed['acao'],
                'resumo_assistente' => $parsed['resumo_assistente'],
                'itens' => $parsed['itens'],
                'tokens_in' => (int) ($json['usageMetadata']['promptTokenCount'] ?? 0),
                'tokens_out' => (int) ($json['usageMetadata']['candidatesTokenCount'] ?? 0),
                'latencia_ms' => (int) round((microtime(true) - $t0) * 1000),
                'raw_json' => $parsed,
                'error' => null,
            ];
        } catch (\Throwable $e) {
            return $this->errorResult($modelo, 'Erro ao conectar com o Google Gemini: ' . $e->getMessage(), $t0);
        }
    }

    public function testConnection(string $modelo, string $apiKey): array
    {
        $t0 = microtime(true);
        $modelo = trim($modelo) ?: 'gemini-3.5-flash-lite';

        if (trim($apiKey) === '') {
            return ['success' => false, 'message' => 'Informe uma API Key do Google Gemini para testar.'];
        }

        try {
            $url = "https://generativelanguage.googleapis.com/v1beta/models/" . urlencode($modelo) . ":generateContent";
            $response = Http::timeout(15)
                ->withHeaders(['x-goog-api-key' => $apiKey])
                ->post($url, [
                    'contents' => [['role' => 'user', 'parts' => [['text' => 'Responda apenas: OK']]]],
                ]);

            $lat = (int) round((microtime(true) - $t0) * 1000);
            if ($response->successful()) {
                return [
                    'success' => true,
                    'message' => "Conexão com Google Gemini ({$modelo}) OK em {$lat}ms.",
                    'latencia_ms' => $lat,
                ];
            }

            $err = $response->json('error.message') ?? ('HTTP ' . $response->status());
            return ['success' => false, 'message' => "Gemini recusou a conexão: {$err}", 'latencia_ms' => $lat];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Erro de rede ao testar Gemini: ' . $e->getMessage()];
        }
    }

    private function errorResult(string $modelo, string $message, float $t0): array
    {
        return [
            'success' => false,
            'provedor' => 'gemini',
            'modelo' => $modelo,
            'acao' => 'adicionar',
            'resumo_assistente' => $message,
            'itens' => [],
            'tokens_in' => 0,
            'tokens_out' => 0,
            'latencia_ms' => (int) round((microtime(true) - $t0) * 1000),
            'raw_json' => null,
            'error' => $message,
        ];
    }
}
