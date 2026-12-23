<?php

namespace App\Services\AiAssistant;

use Illuminate\Support\Facades\Http;

class ClaudeOrderExtractor implements AiOrderExtractorInterface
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
        $modelo = trim($modelo) ?: 'claude-sonnet-4-5';

        if ($tipoEntrada === 'audio') {
            return $this->errorResult($modelo, 'A API da Anthropic (Claude) não suporta áudio bruto diretamente. Selecione Gemini, OpenAI ou Simulado para Áudio.', $t0);
        }

        if (trim($apiKey) === '') {
            return $this->errorResult($modelo, 'API Key da Anthropic (Claude) não configurada em Parâmetros > Assistente de IA.', $t0);
        }

        $hasMedia = !empty($anexo['base64']) && !empty($anexo['mime']);
        if ($hasMedia && $tipoEntrada === 'pdf') {
            $userContent = [
                [
                    'type' => 'document',
                    'source' => [
                        'type' => 'base64',
                        'media_type' => 'application/pdf',
                        'data' => $anexo['base64'],
                    ],
                ],
                ['type' => 'text', 'text' => AiOrderPromptBuilder::buildMediaUserPrompt($tipoEntrada, $texto, $contextoAtual)],
            ];
        } elseif ($hasMedia && $tipoEntrada === 'foto') {
            $userContent = [
                [
                    'type' => 'image',
                    'source' => [
                        'type' => 'base64',
                        'media_type' => $anexo['mime'],
                        'data' => $anexo['base64'],
                    ],
                ],
                ['type' => 'text', 'text' => AiOrderPromptBuilder::buildMediaUserPrompt($tipoEntrada, $texto, $contextoAtual)],
            ];
        } else {
            $userContent = AiOrderPromptBuilder::buildUserPrompt($texto, $contextoAtual);
        }

        try {
            $response = Http::timeout($hasMedia ? 45 : 25)
                ->withHeaders([
                    'x-api-key' => $apiKey,
                    'anthropic-version' => '2023-06-01',
                ])
                ->post('https://api.anthropic.com/v1/messages', [
                    'model' => $modelo,
                    'max_tokens' => 2048,
                    'temperature' => 0.1,
                    'system' => AiOrderPromptBuilder::buildSystemPrompt(),
                    'messages' => [
                        ['role' => 'user', 'content' => $userContent],
                    ],
                ]);

            if (!$response->successful()) {
                $errBody = $response->json('error.message') ?? ('HTTP ' . $response->status());
                return $this->errorResult($modelo, "Falha na API do Claude: {$errBody}", $t0);
            }

            $json = $response->json();
            $rawText = (string) ($json['content'][0]['text'] ?? '');
            $parsed = AiOrderPromptBuilder::parseJsonResponse($rawText);

            if (!$parsed) {
                return $this->errorResult($modelo, 'A resposta do Claude não veio em JSON válido.', $t0);
            }

            return [
                'success' => true,
                'provedor' => 'claude',
                'modelo' => $modelo,
                'acao' => $parsed['acao'],
                'resumo_assistente' => $parsed['resumo_assistente'],
                'itens' => $parsed['itens'],
                'tokens_in' => (int) ($json['usage']['input_tokens'] ?? 0),
                'tokens_out' => (int) ($json['usage']['output_tokens'] ?? 0),
                'latencia_ms' => (int) round((microtime(true) - $t0) * 1000),
                'raw_json' => $parsed,
                'error' => null,
            ];
        } catch (\Throwable $e) {
            return $this->errorResult($modelo, 'Erro ao conectar com a Anthropic (Claude): ' . $e->getMessage(), $t0);
        }
    }

    public function testConnection(string $modelo, string $apiKey): array
    {
        $t0 = microtime(true);
        $modelo = trim($modelo) ?: 'claude-sonnet-4-5';

        if (trim($apiKey) === '') {
            return ['success' => false, 'message' => 'Informe uma API Key da Anthropic (Claude) para testar.'];
        }

        try {
            $response = Http::timeout(15)
                ->withHeaders([
                    'x-api-key' => $apiKey,
                    'anthropic-version' => '2023-06-01',
                ])
                ->post('https://api.anthropic.com/v1/messages', [
                    'model' => $modelo,
                    'max_tokens' => 10,
                    'messages' => [['role' => 'user', 'content' => 'Responda apenas: OK']],
                ]);

            $lat = (int) round((microtime(true) - $t0) * 1000);
            if ($response->successful()) {
                return [
                    'success' => true,
                    'message' => "Conexão com Claude ({$modelo}) OK em {$lat}ms.",
                    'latencia_ms' => $lat,
                ];
            }

            $err = $response->json('error.message') ?? ('HTTP ' . $response->status());
            return ['success' => false, 'message' => "Claude recusou a conexão: {$err}", 'latencia_ms' => $lat];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Erro de rede ao testar Claude: ' . $e->getMessage()];
        }
    }

    private function errorResult(string $modelo, string $message, float $t0): array
    {
        return [
            'success' => false,
            'provedor' => 'claude',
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
