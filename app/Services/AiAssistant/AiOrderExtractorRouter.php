<?php

namespace App\Services\AiAssistant;

use App\Models\ParametroSistema;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

class AiOrderExtractorRouter
{
    public const VALID_PROVIDERS = ['simulado', 'gemini', 'openai', 'claude'];
    public const VALID_TYPES = ['texto', 'foto', 'pdf', 'audio'];

    public function extract(
        string $tipoEntrada,
        string $texto,
        ?array $anexo = null,
        array $contextoAtual = []
    ): array {
        $tipo = strtolower(trim($tipoEntrada));
        if (!in_array($tipo, self::VALID_TYPES, true)) {
            $tipo = 'texto';
        }

        $prefix = 'ASSISTENTE_IA_' . strtoupper($tipo);
        $provedor = strtolower(trim((string) ParametroSistema::getVal("{$prefix}_PROVEDOR", 'simulado')));
        if (!in_array($provedor, self::VALID_PROVIDERS, true)) {
            $provedor = 'simulado';
        }

        $modelo = trim((string) ParametroSistema::getVal("{$prefix}_MODELO", $this->defaultModelFor($provedor)));
        if ($modelo === '') {
            $modelo = $this->defaultModelFor($provedor);
        }

        if ($tipo === 'audio' && $provedor === 'claude') {
            return [
                'success' => false,
                'provedor' => 'claude',
                'modelo' => $modelo,
                'acao' => 'adicionar',
                'resumo_assistente' => 'A API da Anthropic (Claude) não suporta áudio bruto diretamente. Em Parâmetros > Assistente de IA, selecione Gemini, OpenAI ou Simulado para Áudio.',
                'itens' => [],
                'tokens_in' => 0,
                'tokens_out' => 0,
                'latencia_ms' => 0,
                'raw_json' => null,
                'error' => 'Claude não suporta entrada de áudio.',
            ];
        }

        $apiKey = $provedor === 'simulado' ? '' : $this->getDecryptedApiKey($provedor);
        $extractor = $this->resolveAdapter($provedor);

        return $extractor->extract($tipo, $texto, $anexo, $modelo, $apiKey, $contextoAtual);
    }

    public function testProvider(string $provedor, string $modelo, ?string $apiKeyOverride = null): array
    {
        $provedor = strtolower(trim($provedor));
        if (!in_array($provedor, self::VALID_PROVIDERS, true)) {
            return ['success' => false, 'message' => "Provedor '{$provedor}' inválido."];
        }

        $modelo = trim($modelo) ?: $this->defaultModelFor($provedor);
        $apiKey = ($apiKeyOverride !== null && trim($apiKeyOverride) !== '')
            ? trim($apiKeyOverride)
            : ($provedor === 'simulado' ? '' : $this->getDecryptedApiKey($provedor));

        return $this->resolveAdapter($provedor)->testConnection($modelo, $apiKey);
    }

    public function getConfigPublica(): array
    {
        $ativo = filter_var(ParametroSistema::getVal('ASSISTENTE_IA_ATIVO', true), FILTER_VALIDATE_BOOLEAN);
        $limiteDiario = (int) ParametroSistema::getVal('ASSISTENTE_IA_LIMITE_DIARIO_USUARIO', 60);

        $roteamento = [];
        foreach (self::VALID_TYPES as $tipo) {
            $prefix = 'ASSISTENTE_IA_' . strtoupper($tipo);
            $prov = strtolower(trim((string) ParametroSistema::getVal("{$prefix}_PROVEDOR", 'simulado')));
            $mod = trim((string) ParametroSistema::getVal("{$prefix}_MODELO", $this->defaultModelFor($prov)));
            $roteamento[$tipo] = [
                'provedor' => $prov ?: 'simulado',
                'modelo' => $mod ?: $this->defaultModelFor($prov),
            ];
        }

        $apelidosModo = strtoupper(trim((string) ParametroSistema::getVal('ASSISTENTE_IA_APELIDOS_MODO', AiAliasDictionaryService::MODE_INTELIGENTE_VARIACAO)));
        if (!in_array($apelidosModo, AiAliasDictionaryService::VALID_MODES, true)) {
            $apelidosModo = AiAliasDictionaryService::MODE_INTELIGENTE_VARIACAO;
        }

        return [
            'ativo' => $ativo,
            'limite_diario_usuario' => $limiteDiario > 0 ? $limiteDiario : 60,
            'apelidos_ativo' => filter_var(ParametroSistema::getVal('ASSISTENTE_IA_APELIDOS_ATIVO', true), FILTER_VALIDATE_BOOLEAN),
            'apelidos_min_confirmacoes' => max(1, (int) ParametroSistema::getVal('ASSISTENTE_IA_APELIDOS_MIN_CONFIRMACOES', 2)),
            'apelidos_modo' => $apelidosModo,
            'roteamento' => $roteamento,
            'chaves_configuradas' => [
                'gemini' => $this->getDecryptedApiKey('gemini') !== '',
                'openai' => $this->getDecryptedApiKey('openai') !== '',
                'claude' => $this->getDecryptedApiKey('claude') !== '',
            ],
        ];
    }

    public function getDecryptedApiKey(string $provedor): string
    {
        $keyName = match (strtolower($provedor)) {
            'gemini' => 'ASSISTENTE_IA_GEMINI_KEY',
            'openai' => 'ASSISTENTE_IA_OPENAI_KEY',
            'claude' => 'ASSISTENTE_IA_CLAUDE_KEY',
            default => null,
        };

        if (!$keyName) {
            return '';
        }

        $raw = (string) ParametroSistema::getVal($keyName, '');
        if ($raw === '') {
            return '';
        }

        try {
            return Crypt::decryptString($raw);
        } catch (\Throwable $e) {
            Log::warning("AiOrderExtractorRouter: falha ao descriptografar {$keyName}: " . $e->getMessage());
            return '';
        }
    }

    public function resolveAdapter(string $provedor): AiOrderExtractorInterface
    {
        return match (strtolower($provedor)) {
            'gemini' => new GeminiOrderExtractor(),
            'openai' => new OpenAiOrderExtractor(),
            'claude' => new ClaudeOrderExtractor(),
            default => new MockOrderExtractor(),
        };
    }

    private function defaultModelFor(string $provedor): string
    {
        return match (strtolower($provedor)) {
            'gemini' => 'gemini-3.5-flash-lite',
            'openai' => 'gpt-4o-mini',
            'claude' => 'claude-sonnet-4-5',
            default => 'simulado-local',
        };
    }
}
