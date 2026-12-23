<?php

namespace App\Services\AiAssistant;

use Illuminate\Support\Facades\Http;

class OpenAiOrderExtractor implements AiOrderExtractorInterface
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
        $modelo = trim($modelo) ?: 'gpt-4o-mini';

        if (trim($apiKey) === '') {
            return $this->errorResult($modelo, 'API Key da OpenAI não configurada em Parâmetros > Assistente de IA.', $t0);
        }

        $hasMedia = !empty($anexo['base64']) && !empty($anexo['mime']);
        if ($hasMedia && $tipoEntrada === 'pdf') {
            $filename = !empty($anexo['nome_original']) ? basename((string) $anexo['nome_original']) : 'pedido.pdf';
            $userContent = [
                ['type' => 'text', 'text' => AiOrderPromptBuilder::buildMediaUserPrompt($tipoEntrada, $texto, $contextoAtual)],
                [
                    'type' => 'file',
                    'file' => [
                        'filename' => $filename,
                        'file_data' => 'data:application/pdf;base64,' . $anexo['base64'],
                    ],
                ],
            ];
        } elseif ($hasMedia && $tipoEntrada === 'foto') {
            $userContent = [
                ['type' => 'text', 'text' => AiOrderPromptBuilder::buildMediaUserPrompt($tipoEntrada, $texto, $contextoAtual)],
                [
                    'type' => 'image_url',
                    'image_url' => [
                        'url' => 'data:' . $anexo['mime'] . ';base64,' . $anexo['base64'],
                    ],
                ],
            ];
        } else {
            $userContent = AiOrderPromptBuilder::buildUserPrompt($texto, $contextoAtual);
        }

        try {
            $response = Http::timeout($hasMedia ? 45 : 25)
                ->withToken($apiKey)
                ->post('https://api.openai.com/v1/chat/completions', [
                    'model' => $modelo,
                    'temperature' => 0.1,
                    'response_format' => ['type' => 'json_object'],
                    'messages' => [
                        ['role' => 'system', 'content' => AiOrderPromptBuilder::buildSystemPrompt()],
                        ['role' => 'user', 'content' => $userContent],
                    ],
                ]);

            if (!$response->successful()) {
                $errBody = $response->json('error.message') ?? ('HTTP ' . $response->status());
                return $this->errorResult($modelo, "Falha na API da OpenAI: {$errBody}", $t0);
            }

            $json = $response->json();
            $rawText = (string) ($json['choices'][0]['message']['content'] ?? '');
            $parsed = AiOrderPromptBuilder::parseJsonResponse($rawText);

            if (!$parsed) {
                return $this->errorResult($modelo, 'A resposta da OpenAI não veio em JSON válido.', $t0);
            }

            return [
                'success' => true,
                'provedor' => 'openai',
                'modelo' => $modelo,
                'acao' => $parsed['acao'],
                'resumo_assistente' => $parsed['resumo_assistente'],
                'itens' => $parsed['itens'],
                'tokens_in' => (int) ($json['usage']['prompt_tokens'] ?? 0),
                'tokens_out' => (int) ($json['usage']['completion_tokens'] ?? 0),
                'latencia_ms' => (int) round((microtime(true) - $t0) * 1000),
                'raw_json' => $parsed,
                'error' => null,
            ];
        } catch (\Throwable $e) {
            return $this->errorResult($modelo, 'Erro ao conectar com a OpenAI: ' . $e->getMessage(), $t0);
        }
    }

    public function testConnection(string $modelo, string $apiKey): array
    {
        $t0 = microtime(true);
        $modelo = trim($modelo) ?: 'gpt-4o-mini';

        if (trim($apiKey) === '') {
            return ['success' => false, 'message' => 'Informe uma API Key da OpenAI para testar.'];
        }

        try {
            $response = Http::timeout(15)
                ->withToken($apiKey)
                ->post('https://api.openai.com/v1/chat/completions', [
                    'model' => $modelo,
                    'max_tokens' => 10,
                    'messages' => [['role' => 'user', 'content' => 'Responda apenas: OK']],
                ]);

            $lat = (int) round((microtime(true) - $t0) * 1000);
            if ($response->successful()) {
                return [
                    'success' => true,
                    'message' => "Conexão com OpenAI ({$modelo}) OK em {$lat}ms.",
                    'latencia_ms' => $lat,
                ];
            }

            $err = $response->json('error.message') ?? ('HTTP ' . $response->status());
            return ['success' => false, 'message' => "OpenAI recusou a conexão: {$err}", 'latencia_ms' => $lat];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Erro de rede ao testar OpenAI: ' . $e->getMessage()];
        }
    }

    private function errorResult(string $modelo, string $message, float $t0): array
    {
        return [
            'success' => false,
            'provedor' => 'openai',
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
