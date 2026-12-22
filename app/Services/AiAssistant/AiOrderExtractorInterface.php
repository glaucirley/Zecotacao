<?php

namespace App\Services\AiAssistant;

interface AiOrderExtractorInterface
{
    /**
     * Interpreta uma entrada de pedido do representante e devolve estrutura padronizada.
     *
     * @param string $tipoEntrada 'texto' | 'foto' | 'pdf' | 'audio'
     * @param string $texto Texto enviado pelo representante
     * @param array|null $anexo Reservado para Entregas 2 e 3 (['path' => ..., 'mime' => ..., 'base64' => ...])
     * @param string $modelo Nome do modelo configurado
     * @param string $apiKey Chave de API descriptografada (vazia no modo simulado)
     * @param array $contextoAtual Itens atuais em conferência para comandos incrementais
     * @return array{
     *   success: bool,
     *   provedor: string,
     *   modelo: string,
     *   acao: string,
     *   resumo_assistente: string,
     *   itens: array,
     *   tokens_in: int,
     *   tokens_out: int,
     *   latencia_ms: int,
     *   raw_json: array|null,
     *   error: string|null
     * }
     */
    public function extract(
        string $tipoEntrada,
        string $texto,
        ?array $anexo,
        string $modelo,
        string $apiKey,
        array $contextoAtual = []
    ): array;

    /**
     * Testa conectividade e credenciais do provedor configurado.
     *
     * @return array{success: bool, message: string, latencia_ms?: int}
     */
    public function testConnection(string $modelo, string $apiKey): array;
}
