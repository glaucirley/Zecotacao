<?php

namespace App\Services\AiAssistant;

class MockOrderExtractor implements AiOrderExtractorInterface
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

        if ($tipoEntrada !== 'texto') {
            return [
                'success' => false,
                'provedor' => 'simulado',
                'modelo' => 'simulado-local',
                'acao' => 'adicionar',
                'resumo_assistente' => 'O modo simulado interpreta pedidos em texto. As entradas de Foto/PDF e Áudio serão ativadas nas Entregas 2 e 3.',
                'itens' => [],
                'tokens_in' => 0,
                'tokens_out' => 0,
                'latencia_ms' => (int) round((microtime(true) - $t0) * 1000),
                'raw_json' => null,
                'error' => 'Entrada não suportada no modo simulado na Entrega 1.',
            ];
        }

        $rawLines = preg_split('/[\r\n;]+/', trim($texto)) ?: [];
        $itens = [];
        $acaoGeral = 'adicionar';

        foreach ($rawLines as $line) {
            $orig = trim((string) $line);
            if ($orig === '' || mb_strlen($orig, 'UTF-8') < 2) {
                continue;
            }

            // Ignora saudações puras
            if (preg_match('/^(oi|ol[áa]|bom dia|boa tarde|boa noite|segue pedido|por favor|obrigad[oa])[!.,\s]*$/iu', $orig)) {
                continue;
            }

            $operacao = 'adicionar';
            $clean = $orig;
            if (preg_match('/^(?:remover?|tirar|excluir|retirar)\s+/iu', $clean)) {
                $operacao = 'remover';
                $acaoGeral = 'remover';
                $clean = preg_replace('/^(?:remover?|tirar|excluir|retirar)\s+/iu', '', $clean);
            } elseif (preg_match('/^(?:mudar|alterar|trocar)\s+(?:a\s+)?(?:qtd|quantidade)\s+(?:do|da|de)?\s*/iu', $clean)) {
                $operacao = 'atualizar';
                $acaoGeral = 'atualizar';
                $clean = preg_replace('/^(?:mudar|alterar|trocar)\s+(?:a\s+)?(?:qtd|quantidade)\s+(?:do|da|de)?\s*/iu', '', $clean);
            }

            // Remove marcadores de lista no início (-, *, •)
            $clean = preg_replace('/^[\-\*\•]+\s*/u', '', trim((string) $clean));

            // Extrai código citado explicitamente: "cod 88001", "código: 3147", "#88001"
            $codigoCitado = null;
            if (preg_match('/(?:c[oó]d(?:igo)?\.?\s*[:#]?\s*|#)(\d{2,10})\b/iu', $clean, $mCod)) {
                $codigoCitado = $mCod[1];
                $clean = trim(str_replace($mCod[0], ' ', $clean));
            }

            // Extrai quantidade & unidade
            $qtd = 1;
            $unidade = null;

            // Padrão 0: somente quantidade restante após remover código (ex.: "2 cod 88001")
            if ($codigoCitado !== null && preg_match('/^(\d+)\s*(un|und|unid|cx|fr|l|lt|kg|pct|sc)?$/iu', $clean, $mOnlyQtd)) {
                $qtd = max(1, (int) $mOnlyQtd[1]);
                $unidade = !empty($mOnlyQtd[2]) ? strtoupper(substr($mOnlyQtd[2], 0, 2)) : null;
                $clean = '';
            }
            // Padrão 1: "5 un de ...", "10 cx ...", "5x ...", "5 ..."
            elseif (preg_match('/^(\d+(?:[.,]\d+)?)\s*(?:x\s*)?(un|und|unid|unidades?|cx|caixas?|fr|frascos?|l|lt|lts|litros?|kg|pct|pacotes?|sc|sacos?|gl|gal[ãa]o|pc|p[cç]s?|disp|displays?)?\b\s*(?:de\s+|x\s+)?(.+)$/iu', $clean, $mQtd)) {
                // Evitar confundir medida no início (ex: "50ml ...")
                $possibleUnit = strtolower((string) ($mQtd[2] ?? ''));
                $rest = trim((string) ($mQtd[3] ?? ''));
                if (!in_array($possibleUnit, ['ml', 'g', 'mg', 'cm', 'mm'], true) && $rest !== '') {
                    $qtd = max(1, (int) round((float) str_replace(',', '.', $mQtd[1])));
                    $unidade = $possibleUnit !== '' ? strtoupper(substr($possibleUnit, 0, 2)) : null;
                    $clean = $rest;
                }
            } elseif (preg_match('/^(.+?)\s*(?:x|qtd\.?\s*[:=]?|\-\s*qtd\s*[:=]?|para)\s*(\d+)\s*(un|und|cx|fr|lt?|kg|pct|sc)?\s*$/iu', $clean, $mEnd)) {
                $qtd = max(1, (int) $mEnd[2]);
                $unidade = !empty($mEnd[3]) ? strtoupper(substr($mEnd[3], 0, 2)) : null;
                $clean = trim($mEnd[1]);
            } elseif (preg_match('/^(.+?)\s+(\d{1,4})\s*$/u', $clean, $mTrail)) {
                $qtdCandidate = (int) $mTrail[2];
                if ($qtdCandidate > 0 && $qtdCandidate < 5000 && !preg_match('/(?:ml|mg|kg|lt|l|g|cm|mm)\s*$/iu', $mTrail[1])) {
                    $qtd = $qtdCandidate;
                    $clean = trim($mTrail[1]);
                }
            }

            // Extrai medida (50ml, 500ml, 1l, 10kg, 20ml, 0,5l, etc.)
            $medidaCitada = null;
            if (preg_match('/\b(\d+(?:[.,]\d+)?\s*(?:ml|mg|kg|gr|g|lt|l))\b/iu', $clean, $mMed)) {
                $medidaCitada = strtolower(str_replace([' ', ','], ['', '.'], $mMed[1]));
            }

            $clean = trim(preg_replace('/\s{2,}/', ' ', $clean));
            $clean = trim($clean, " \t\n\r\0\x0B-,.:");

            if ($clean === '' && $codigoCitado === null) {
                continue;
            }

            $itens[] = [
                'linha_original' => $orig,
                'termo_produto' => $clean !== '' ? $clean : "Código {$codigoCitado}",
                'codigo_citado' => $codigoCitado,
                'marca_citada' => null,
                'medida_citada' => $medidaCitada,
                'quantidade' => $qtd,
                'unidade' => $unidade,
                'operacao' => $operacao,
            ];
        }

        $count = count($itens);
        $resumo = $count > 0
            ? "Modo simulado: interpretei {$count} " . ($count === 1 ? 'item' : 'itens') . " do texto enviado. Confira as correspondências do catálogo ao lado."
            : 'Não consegui identificar itens de produto nesta mensagem. Tente enviar um item por linha (ex.: "5 aerocid prata 500ml").';

        return [
            'success' => true,
            'provedor' => 'simulado',
            'modelo' => 'simulado-local',
            'acao' => $acaoGeral,
            'resumo_assistente' => $resumo,
            'itens' => $itens,
            'tokens_in' => 0,
            'tokens_out' => 0,
            'latencia_ms' => max(1, (int) round((microtime(true) - $t0) * 1000)),
            'raw_json' => [
                'acao' => $acaoGeral,
                'resumo_assistente' => $resumo,
                'itens' => $itens,
            ],
            'error' => null,
        ];
    }

    public function testConnection(string $modelo, string $apiKey): array
    {
        return [
            'success' => true,
            'message' => 'Modo Simulado local ativo e pronto para testes (nenhuma API Key necessária).',
            'latencia_ms' => 1,
        ];
    }
}
