<?php

namespace App\Services\AiAssistant;

class AiOrderPromptBuilder
{
    public static function buildSystemPrompt(): string
    {
        return <<<'PROMPT'
Você é o extrator de pedidos comerciais do sistema Zé Cotação (distribuidora veterinária e agropecuária).
Sua ÚNICA tarefa é interpretar o pedido do representante e devolver JSON estrito.
NUNCA invente preços, descontos, códigos de produto ou aprovação comercial.

Regras:
1. Extraia cada item mencionado em uma entrada separada no array "itens".
2. Identifique a quantidade numérica (default 1 quando não informada), unidade (UN, CX, FR, L, KG, etc. se citada), marca e medida (ex: 50ml, 500ml, 1L, 10kg).
3. Se o representante citar explicitamente um código numérico (ex: "cód 3147" ou "#88001"), preencha "codigo_citado" apenas com os dígitos.
4. Detecte a intenção da mensagem:
   - "adicionar" (padrão): adicionar/cotar itens
   - "atualizar": alterar quantidade de um item já na lista
   - "remover": retirar um item da lista
5. Retorne EXCLUSIVAMENTE um objeto JSON válido neste formato exato:
{
  "acao": "adicionar",
  "resumo_assistente": "Resumo curto em português do que foi entendido",
  "itens": [
    {
      "linha_original": "trecho original do pedido",
      "termo_produto": "nome limpo do produto sem quantidade",
      "codigo_citado": null,
      "marca_citada": null,
      "medida_citada": null,
      "quantidade": 1,
      "unidade": null,
      "operacao": "adicionar"
    }
  ]
}
PROMPT;
    }

    public static function buildUserPrompt(string $texto, array $contextoAtual = []): string
    {
        $partes = [];
        if (!empty($contextoAtual)) {
            $resumoItens = array_map(function ($it) {
                $cod = $it['produto_selecionado']['codigo_sankhya'] ?? 'S/C';
                $desc = $it['produto_selecionado']['descricao'] ?? ($it['termo_produto'] ?? '');
                $qtd = $it['qtd'] ?? 1;
                return "- [{$cod}] {$desc} (qtd: {$qtd})";
            }, array_slice($contextoAtual, 0, 30));
            $partes[] = "Itens atualmente na lista de conferência:\n" . implode("\n", $resumoItens);
        }

        $partes[] = "Mensagem do representante:\n" . trim($texto);

        return implode("\n\n", $partes);
    }

    public static function buildMediaUserPrompt(string $tipoEntrada, string $textoOpcional = '', array $contextoAtual = []): string
    {
        $partes = [];
        if (!empty($contextoAtual)) {
            $resumoItens = array_map(function ($it) {
                $cod = $it['produto_selecionado']['codigo_sankhya'] ?? 'S/C';
                $desc = $it['produto_selecionado']['descricao'] ?? ($it['termo_produto'] ?? '');
                $qtd = $it['qtd'] ?? 1;
                return "- [{$cod}] {$desc} (qtd: {$qtd})";
            }, array_slice($contextoAtual, 0, 30));
            $partes[] = "Itens atualmente na lista de conferência:\n" . implode("\n", $resumoItens);
        }

        if (strtolower($tipoEntrada) === 'pdf') {
            $partes[] = "Analise o documento PDF anexado (tabela de pedido, cotação, orçamento ou lista de compras) e extraia TODOS os itens de produto com suas respectivas quantidades, unidades, medidas, marcas e códigos quando presentes.\nIgnore cabeçalhos, rodapés, CNPJ, endereços, totais financeiros, condições de pagamento e informações fiscais.";
        } else {
            $partes[] = "Analise a imagem anexada (foto de lista manuscrita, print de WhatsApp, tabela ou pedido impresso) e extraia TODOS os itens de produto com suas respectivas quantidades, unidades, medidas, marcas e códigos quando presentes.\nIgnore cabeçalhos, rodapés, horários de mensagem, nomes de contato, totais financeiros e informações fiscais. Se algum item manuscrito estiver parcialmente ilegível, transcreva da melhor forma possível em \"termo_produto\" e mantenha \"linha_original\".";
        }

        $obs = trim($textoOpcional);
        if ($obs !== '') {
            $partes[] = "Instrução ou legenda adicional do representante:\n" . $obs;
        }

        return implode("\n\n", $partes);
    }

    public static function parseJsonResponse(string $rawText): ?array
    {
        $clean = trim($rawText);
        if ($clean === '') {
            return null;
        }

        // Remove cercas markdown ```json ... ```
        $clean = preg_replace('/^```(?:json)?\s*/i', '', $clean);
        $clean = preg_replace('/\s*```$/', '', $clean);
        $clean = trim((string) $clean);

        $decoded = json_decode($clean, true);
        if (is_array($decoded)) {
            return self::normalizeSchema($decoded);
        }

        // Fallback: tentar recortar do primeiro { até o último }
        $first = strpos($clean, '{');
        $last = strrpos($clean, '}');
        if ($first !== false && $last !== false && $last > $first) {
            $slice = substr($clean, $first, $last - $first + 1);
            $decoded = json_decode($slice, true);
            if (is_array($decoded)) {
                return self::normalizeSchema($decoded);
            }
        }

        return null;
    }

    public static function normalizeSchema(array $data): array
    {
        $itensRaw = is_array($data['itens'] ?? null) ? $data['itens'] : [];
        $acaoGeral = in_array(($data['acao'] ?? 'adicionar'), ['adicionar', 'atualizar', 'remover'], true)
            ? $data['acao']
            : 'adicionar';

        $itens = [];
        foreach ($itensRaw as $item) {
            if (!is_array($item)) {
                continue;
            }
            $termo = trim((string) ($item['termo_produto'] ?? $item['linha_original'] ?? ''));
            $cod = preg_replace('/\D+/', '', (string) ($item['codigo_citado'] ?? ''));
            if ($termo === '' && $cod === '') {
                continue;
            }
            $qtd = (int) round((float) str_replace(',', '.', (string) ($item['quantidade'] ?? 1)));
            $operacao = in_array(($item['operacao'] ?? $acaoGeral), ['adicionar', 'atualizar', 'remover'], true)
                ? ($item['operacao'] ?? $acaoGeral)
                : $acaoGeral;

            $itens[] = [
                'linha_original' => trim((string) ($item['linha_original'] ?? $termo)),
                'termo_produto' => $termo !== '' ? $termo : "Código {$cod}",
                'codigo_citado' => $cod !== '' ? $cod : null,
                'marca_citada' => !empty($item['marca_citada']) ? trim((string) $item['marca_citada']) : null,
                'medida_citada' => !empty($item['medida_citada']) ? trim((string) $item['medida_citada']) : null,
                'quantidade' => max(1, $qtd),
                'unidade' => !empty($item['unidade']) ? strtoupper(trim((string) $item['unidade'])) : null,
                'operacao' => $operacao,
            ];
        }

        return [
            'acao' => $acaoGeral,
            'resumo_assistente' => trim((string) ($data['resumo_assistente'] ?? 'Itens extraídos do pedido.')),
            'itens' => $itens,
        ];
    }
}
