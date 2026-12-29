<?php

namespace App\Services\AiAssistant;

use App\Models\CotacaoItem;
use App\Models\Parceiro;
use App\Models\Produto;
use App\Models\TabelaPrecoItem;
use App\Models\User;
use App\Services\RestricaoComercialService;
use Illuminate\Support\Str;

class AiCatalogMatcherService
{
    public const STATUS_ENCONTRADO = 'ENCONTRADO';
    public const STATUS_DUVIDA = 'DUVIDA';
    public const STATUS_BLOQUEADO = 'BLOQUEADO';
    public const STATUS_NAO_ENCONTRADO = 'NAO_ENCONTRADO';

    protected RestricaoComercialService $restricaoService;
    protected AiAliasDictionaryService $aliasService;

    public function __construct(
        RestricaoComercialService $restricaoService,
        AiAliasDictionaryService $aliasService
    ) {
        $this->restricaoService = $restricaoService;
        $this->aliasService = $aliasService;
    }

    /**
     * Resolve uma lista de itens extraídos pela IA contra catálogo, tabela de preços e restrições Sankhya.
     *
     * @return array{items: array, restricoes_verificadas: bool}
     */
    public function matchItems(array $extractedItems, Parceiro $parceiro, User $user): array
    {
        $codTabRegiao = trim((string) ($parceiro->codigo_tabela_preco ?? ''));
        $tabVariations = $this->resolveTabVariations($codTabRegiao);
        $acrescimoUnit = CotacaoItem::getAcrescimoUnitarioAtivo();

        $codVend = trim((string) ($user->codigo_sankhya ?: $parceiro->vendedor_1_codigo ?: ''));
        $codParc = trim((string) ($parceiro->codigo_sankhya ?? ''));

        $restrictedMap = [];
        $restricoesVerificadas = false;
        if ($codVend !== '' && $codParc !== '') {
            try {
                $batch = $this->restricaoService->produtosRestritos($codVend, $codParc, 'ZC');
                if (is_array($batch)) {
                    $restricoesVerificadas = true;
                    foreach ($batch as $row) {
                        $cp = trim((string) ($row['CODPROD'] ?? $row['codprod'] ?? ''));
                        if ($cp !== '') {
                            $restrictedMap[$cp] = trim((string) ($row['MSG_VENDEDOR'] ?? $row['msg_vendedor'] ?? 'Produto bloqueado por restrição comercial.'));
                        }
                    }
                }
            } catch (\Throwable $e) {
                $restricoesVerificadas = false;
            }
        }

        $matched = [];
        foreach ($extractedItems as $rawItem) {
            $termo = trim((string) ($rawItem['termo_produto'] ?? ''));
            $codCitado = !empty($rawItem['codigo_citado']) ? trim((string) $rawItem['codigo_citado']) : null;
            $medidaCitada = !empty($rawItem['medida_citada']) ? $this->normalizeMeasure((string) $rawItem['medida_citada']) : $this->extractMeasure($termo);
            $qtd = max(1, (int) ($rawItem['quantidade'] ?? 1));
            $operacao = (string) ($rawItem['operacao'] ?? 'adicionar');

            $candidates = $this->findCandidates($termo, $codCitado, $rawItem['marca_citada'] ?? null);

            $aliasInfo = ($codCitado === null)
                ? $this->aliasService->lookupForTerm($termo, $parceiro->id)
                : [
                    'auto_product_id' => null,
                    'auto_label' => null,
                    'auto_origin' => null,
                    'mode' => AiAliasDictionaryService::MODE_INTELIGENTE_VARIACAO,
                    'all_product_ids' => [],
                    'boost_by_product_id' => [],
                ];

            if (!empty($aliasInfo['all_product_ids'])) {
                $existingIds = $candidates->pluck('id')->all();
                $missingIds = array_values(array_diff($aliasInfo['all_product_ids'], $existingIds));
                if (!empty($missingIds)) {
                    $aliasProducts = Produto::where('ativo', true)->whereIn('id', $missingIds)->get();
                    $candidates = $candidates->concat($aliasProducts)->unique('id')->values();
                }
            }

            // Busca variações/gramaturas irmãs do produto aprendido quando o pedido veio SEM medida
            $siblingProductIds = [];
            if ($aliasInfo['auto_product_id'] !== null && ($medidaCitada === null || $medidaCitada === '')) {
                $baseProd = $candidates->firstWhere('id', (int) $aliasInfo['auto_product_id']);
                if ($baseProd) {
                    $siblings = $this->findSiblingVariations($baseProd);
                    if ($siblings->isNotEmpty()) {
                        $siblingProductIds = $siblings->pluck('id')->map(fn($id) => (int) $id)->all();
                        $candidates = $candidates->concat($siblings)->unique('id')->values();
                    }
                }
            }
            $siblingLookup = array_flip($siblingProductIds);

            if ($candidates->isEmpty()) {
                $matched[] = [
                    'uid' => (string) Str::uuid(),
                    'operacao' => $operacao,
                    'linha_original' => (string) ($rawItem['linha_original'] ?? $termo),
                    'termo_produto' => $termo,
                    'qtd' => $qtd,
                    'status' => self::STATUS_NAO_ENCONTRADO,
                    'motivo' => 'Nenhum produto correspondente encontrado no catálogo ativo.',
                    'produto_selecionado' => null,
                    'opcoes' => [],
                    'preco_unit_proposto' => null,
                ];
                continue;
            }

            // Carrega preços da região em lote para os candidatos
            $priceMaps = $this->loadPricesForProducts($candidates, $tabVariations);

            // Pontua candidatos
            $scored = [];
            foreach ($candidates as $prod) {
                $scoreInfo = $this->scoreProduct($prod, $termo, $codCitado, $medidaCitada, $rawItem['marca_citada'] ?? null);
                $aliasMeta = $aliasInfo['boost_by_product_id'][$prod->id] ?? null;
                $isSibling = isset($siblingLookup[(int) $prod->id]);

                if ($aliasMeta === null && !$isSibling && $scoreInfo['score'] < 30) {
                    continue;
                }

                $finalScore = $scoreInfo['score'];
                $finalConflito = $scoreInfo['conflito_medida'];
                if ($aliasMeta !== null) {
                    $finalScore = min(99, max(62, $scoreInfo['score'] + $aliasMeta['bonus']));
                    $finalConflito = false;
                }

                $formatted = $this->formatCandidate(
                    $prod,
                    $codTabRegiao,
                    $priceMaps,
                    $acrescimoUnit,
                    $restrictedMap,
                    $finalScore,
                    $finalConflito
                );
                $formatted['raw_score'] = $scoreInfo['score'];
                $formatted['is_sibling_variation'] = $isSibling;
                if ($aliasMeta !== null) {
                    $formatted['origem_apelido'] = $aliasMeta['label'];
                    $formatted['apelido_confirmacoes'] = $aliasMeta['vezes'];
                    $formatted['apelido_prioridade'] = $aliasMeta['priority'];
                } else {
                    $formatted['origem_apelido'] = null;
                    $formatted['apelido_confirmacoes'] = 0;
                    $formatted['apelido_prioridade'] = 0;
                }
                $scored[] = $formatted;
            }

            $autoAliasProdId = $aliasInfo['auto_product_id'];
            usort($scored, function ($a, $b) use ($autoAliasProdId) {
                $aAuto = ($autoAliasProdId !== null && (int) $a['produto_id'] === (int) $autoAliasProdId) ? 1 : 0;
                $bAuto = ($autoAliasProdId !== null && (int) $b['produto_id'] === (int) $autoAliasProdId) ? 1 : 0;
                if ($aAuto !== $bAuto) {
                    return $bAuto <=> $aAuto;
                }
                if (($a['apelido_prioridade'] ?? 0) !== ($b['apelido_prioridade'] ?? 0)) {
                    return ($b['apelido_prioridade'] ?? 0) <=> ($a['apelido_prioridade'] ?? 0);
                }
                return $b['score'] <=> $a['score'];
            });
            $topOptions = array_slice($scored, 0, 5);

            if (empty($topOptions)) {
                $matched[] = [
                    'uid' => (string) Str::uuid(),
                    'operacao' => $operacao,
                    'linha_original' => (string) ($rawItem['linha_original'] ?? $termo),
                    'termo_produto' => $termo,
                    'qtd' => $qtd,
                    'status' => self::STATUS_NAO_ENCONTRADO,
                    'motivo' => 'Nenhum produto suficientemente parecido encontrado no catálogo.',
                    'produto_selecionado' => null,
                    'opcoes' => [],
                    'preco_unit_proposto' => null,
                ];
                continue;
            }

            $best = $topOptions[0];
            $secondScore = isset($topOptions[1]) ? (int) $topOptions[1]['score'] : 0;
            $isExactCode = ($codCitado !== null && ltrim((string) $best['codigo_sankhya'], '0') === ltrim($codCitado, '0'));
            $aliasMode = $aliasInfo['mode'] ?? AiAliasDictionaryService::MODE_INTELIGENTE_VARIACAO;
            $resolvedByAlias = ($autoAliasProdId !== null && (int) $best['produto_id'] === (int) $autoAliasProdId);
            $hasCompetingAliases = count($aliasInfo['boost_by_product_id']) >= 2 && !$resolvedByAlias;
            $hasAutoAliasOnlyInSuggestionMode = (
                $aliasMode === AiAliasDictionaryService::MODE_SOMENTE_SUGESTAO
                && !empty($aliasInfo['boost_by_product_id'])
                && $autoAliasProdId === null
            );

            $hasCatalogVariations = false;
            if (
                $resolvedByAlias
                && ($aliasInfo['auto_origin'] ?? 'AUTO') === 'AUTO'
                && ($medidaCitada === null || $medidaCitada === '')
            ) {
                foreach ($scored as $cand) {
                    if ((int) $cand['produto_id'] === (int) $best['produto_id']) {
                        continue;
                    }
                    if (($cand['raw_score'] ?? 0) >= 30 || !empty($cand['is_sibling_variation'])) {
                        $hasCatalogVariations = true;
                        break;
                    }
                }
            }

            $blockedByVariationRule = (
                $aliasMode === AiAliasDictionaryService::MODE_INTELIGENTE_VARIACAO
                && $hasCatalogVariations
                && !$isExactCode
            );

            if ($blockedByVariationRule) {
                $resolvedByAlias = false;
                $isHighConfidence = false;
            } elseif (($hasCompetingAliases || $hasAutoAliasOnlyInSuggestionMode) && !$isExactCode) {
                $isHighConfidence = false;
            } else {
                $isHighConfidence = $isExactCode || $resolvedByAlias || ($best['score'] >= 82 && ($best['score'] - $secondScore) >= 12 && !$best['conflito_medida']);
            }

            if ($isHighConfidence) {
                if (!empty($best['bloqueado_restricao'])) {
                    $matched[] = [
                        'uid' => (string) Str::uuid(),
                        'operacao' => $operacao,
                        'linha_original' => (string) ($rawItem['linha_original'] ?? $termo),
                        'termo_produto' => $termo,
                        'qtd' => $qtd,
                        'status' => self::STATUS_BLOQUEADO,
                        'motivo' => $best['motivo_indisponivel'] ?: 'Produto bloqueado por restrição comercial.',
                        'produto_selecionado' => $best,
                        'opcoes' => array_slice($topOptions, 1, 4),
                        'preco_unit_proposto' => null,
                        'resolvido_por_apelido' => $resolvedByAlias,
                        'origem_apelido' => $resolvedByAlias ? $aliasInfo['auto_label'] : null,
                    ];
                } elseif (!$best['cotavel_na_regiao']) {
                    $matched[] = [
                        'uid' => (string) Str::uuid(),
                        'operacao' => $operacao,
                        'linha_original' => (string) ($rawItem['linha_original'] ?? $termo),
                        'termo_produto' => $termo,
                        'qtd' => $qtd,
                        'status' => self::STATUS_BLOQUEADO,
                        'motivo' => $best['motivo_indisponivel'] ?: 'Produto indisponível na tabela de preços da região.',
                        'produto_selecionado' => $best,
                        'opcoes' => array_slice($topOptions, 1, 4),
                        'preco_unit_proposto' => null,
                        'resolvido_por_apelido' => $resolvedByAlias,
                        'origem_apelido' => $resolvedByAlias ? $aliasInfo['auto_label'] : null,
                    ];
                } else {
                    $matched[] = [
                        'uid' => (string) Str::uuid(),
                        'operacao' => $operacao,
                        'linha_original' => (string) ($rawItem['linha_original'] ?? $termo),
                        'termo_produto' => $termo,
                        'qtd' => $qtd,
                        'status' => self::STATUS_ENCONTRADO,
                        'motivo' => null,
                        'produto_selecionado' => $best,
                        'opcoes' => $topOptions,
                        'preco_unit_proposto' => $best['preco_inicial'],
                        'resolvido_por_apelido' => $resolvedByAlias,
                        'origem_apelido' => $resolvedByAlias ? $aliasInfo['auto_label'] : null,
                    ];
                }
            } else {
                $motivo = $blockedByVariationRule
                    ? 'Existem outras variações/apresentações no catálogo. Destaquei a opção mais usada no topo — confirme ou escolha outra.'
                    : ($hasAutoAliasOnlyInSuggestionMode
                        ? 'Modo somente sugestão: destaquei a opção mais usada no topo. Confirme com 1 clique ou escolha outra variação.'
                        : ($hasCompetingAliases
                            ? 'Este termo já foi associado a mais de um produto. As opções mais usadas estão no topo — escolha a correta.'
                            : ($best['conflito_medida']
                                ? 'Encontrei opções parecidas, mas a medida/apresentação pode divergir. Escolha a opção correta.'
                                : 'Mais de uma opção parecida no catálogo. Escolha qual produto deseja cotar.')));

                $matched[] = [
                    'uid' => (string) Str::uuid(),
                    'operacao' => $operacao,
                    'linha_original' => (string) ($rawItem['linha_original'] ?? $termo),
                    'termo_produto' => $termo,
                    'qtd' => $qtd,
                    'status' => self::STATUS_DUVIDA,
                    'motivo' => $motivo,
                    'produto_selecionado' => null,
                    'opcoes' => $topOptions,
                    'preco_unit_proposto' => null,
                    'resolvido_por_apelido' => false,
                    'origem_apelido' => null,
                ];
            }
        }

        return [
            'items' => $matched,
            'restricoes_verificadas' => $restricoesVerificadas,
        ];
    }

    /**
     * Hidrata um produto escolhido manualmente pelo representante (preço, estoque, restrição).
     */
    public function hydrateSelectedProduct(
        int $produtoId,
        Parceiro $parceiro,
        User $user,
        int $qtd = 1,
        ?float $precoProposto = null
    ): array {
        $prod = Produto::where('id', $produtoId)->where('ativo', true)->firstOrFail();
        $codTabRegiao = trim((string) ($parceiro->codigo_tabela_preco ?? ''));
        $tabVariations = $this->resolveTabVariations($codTabRegiao);
        $acrescimoUnit = CotacaoItem::getAcrescimoUnitarioAtivo();

        $restrictedMap = [];
        $codVend = trim((string) ($user->codigo_sankhya ?: $parceiro->vendedor_1_codigo ?: ''));
        $codParc = trim((string) ($parceiro->codigo_sankhya ?? ''));
        if ($codVend !== '' && $codParc !== '' && !empty($prod->codigo_sankhya)) {
            try {
                $batch = $this->restricaoService->produtosRestritos($codVend, $codParc, 'ZC');
                if (is_array($batch)) {
                    foreach ($batch as $row) {
                        $cp = trim((string) ($row['CODPROD'] ?? $row['codprod'] ?? ''));
                        if ($cp !== '') {
                            $restrictedMap[$cp] = trim((string) ($row['MSG_VENDEDOR'] ?? $row['msg_vendedor'] ?? 'Produto bloqueado por restrição comercial.'));
                        }
                    }
                }
            } catch (\Throwable $e) {
                // Mantém conferência em modo offline caso Oracle não responda em homologação
            }
        }

        $priceMaps = $this->loadPricesForProducts(collect([$prod]), $tabVariations);
        $formatted = $this->formatCandidate($prod, $codTabRegiao, $priceMaps, $acrescimoUnit, $restrictedMap, 100, false);

        if (!empty($formatted['bloqueado_restricao']) || !$formatted['cotavel_na_regiao']) {
            return [
                'status' => self::STATUS_BLOQUEADO,
                'motivo' => $formatted['motivo_indisponivel'] ?: 'Produto indisponível para este cliente.',
                'produto_selecionado' => $formatted,
                'preco_unit_proposto' => null,
            ];
        }

        $finalProp = ($precoProposto !== null && $precoProposto > 0)
            ? round($precoProposto, 2)
            : $formatted['preco_inicial'];

        return [
            'status' => self::STATUS_ENCONTRADO,
            'motivo' => null,
            'produto_selecionado' => $formatted,
            'preco_unit_proposto' => $finalProp,
        ];
    }

    protected function findSiblingVariations(Produto $baseProd)
    {
        $norm = $this->normalize((string) $baseProd->descricao);
        $parts = preg_split('/\s+/', $norm) ?: [];
        $stop = ['de', 'da', 'do', 'das', 'dos', 'com', 'para', 'por', 'em', 'no', 'na', 'un', 'und', 'cx', 'fr', 'pct', 'pc', 'sc', 'spray', 'liq', 'liquido', 'inj', 'injetavel', 'comp', 'completa', 'po'];
        $alphaTokens = [];
        foreach ($parts as $p) {
            if (strlen($p) < 3) continue;
            if (in_array($p, $stop, true)) continue;
            if (!preg_match('/^[a-z]+$/', $p)) continue; // ignora números, códigos e medidas (ex.: 12x400ml, 500ml, 1l)
            $alphaTokens[] = $p;
            if (count($alphaTokens) >= 2) break;
        }

        if (count($alphaTokens) < 2) {
            return collect();
        }

        return Produto::where('ativo', true)
            ->where('id', '!=', $baseProd->id)
            ->where('descricao', 'like', '%' . $alphaTokens[0] . '%')
            ->where('descricao', 'like', '%' . $alphaTokens[1] . '%')
            ->limit(8)
            ->get();
    }

    protected function findCandidates(string $termo, ?string $codCitado, ?string $marcaCitada)
    {
        if ($codCitado !== null && $codCitado !== '') {
            $codes = array_values(array_unique([$codCitado, (string) ((int) $codCitado)]));
            $byCode = Produto::where('ativo', true)->whereIn('codigo_sankhya', $codes)->get();
            if ($byCode->isNotEmpty()) {
                return $byCode;
            }
        }

        $tokens = $this->tokenize($termo . ' ' . ($marcaCitada ?? ''));
        if (empty($tokens)) {
            return collect();
        }

        // Busca ampla por tokens relevantes (no máximo 6 tokens)
        $searchTokens = array_slice($tokens, 0, 6);
        $query = Produto::where('ativo', true)->where(function ($q) use ($searchTokens) {
            foreach ($searchTokens as $tk) {
                $like = '%' . $tk . '%';
                $q->orWhere('descricao', 'like', $like)
                  ->orWhere('marca', 'like', $like)
                  ->orWhere('principio_ativo', 'like', $like)
                  ->orWhere('aplicacao', 'like', $like)
                  ->orWhere('descricao_interna', 'like', $like)
                  ->orWhere('nome_loja_virtual', 'like', $like);
            }
        });

        return $query->limit(60)->get();
    }

    protected function scoreProduct(
        Produto $prod,
        string $termo,
        ?string $codCitado,
        ?string $medidaCitada,
        ?string $marcaCitada
    ): array {
        $prodCode = trim((string) ($prod->codigo_sankhya ?? ''));
        if ($codCitado !== null && $codCitado !== '' && ltrim($prodCode, '0') === ltrim($codCitado, '0')) {
            return ['score' => 100, 'conflito_medida' => false];
        }

        $normTermo = $this->normalize($termo);
        $normDesc = $this->normalize($prod->descricao);
        $normMarca = $this->normalize($prod->marca ?? '');
        $haystack = $this->normalize(implode(' ', array_filter([
            $prod->descricao,
            $prod->marca,
            $prod->principio_ativo,
            $prod->aplicacao,
            $prod->descricao_interna,
            $prod->nome_loja_virtual,
        ])));

        if ($normTermo === $normDesc) {
            return ['score' => 98, 'conflito_medida' => false];
        }

        $tokens = $this->tokenize($termo);
        if (empty($tokens)) {
            return ['score' => 0, 'conflito_medida' => false];
        }

        $hits = 0;
        $descHits = 0;
        foreach ($tokens as $tk) {
            if (str_contains($normDesc, $tk)) {
                $hits++;
                $descHits++;
            } elseif (str_contains($haystack, $tk)) {
                $hits += 0.7;
            }
        }

        $ratio = $hits / count($tokens);
        $score = (int) round($ratio * 78);

        if ($descHits === count($tokens)) {
            $score += 12;
        }

        // Bônus por substring contígua
        if (mb_strlen($normTermo, 'UTF-8') >= 5 && str_contains($normDesc, $normTermo)) {
            $score += 14;
        }

        // Bônus por marca citada
        if ($marcaCitada !== null && trim($marcaCitada) !== '') {
            $mNorm = $this->normalize($marcaCitada);
            if ($mNorm !== '' && (str_contains($normMarca, $mNorm) || str_contains($normDesc, $mNorm))) {
                $score += 10;
            }
        }

        // Comparação de medida/volume (evita trocar 50ml por 500ml!)
        $conflitoMedida = false;
        if ($medidaCitada !== null && $medidaCitada !== '') {
            $prodMedida = $this->extractMeasure($prod->descricao);
            if ($prodMedida !== null) {
                if ($this->measuresMatch($medidaCitada, $prodMedida)) {
                    $score += 10;
                } else {
                    $conflitoMedida = true;
                    $score = max(35, $score - 22);
                }
            } else {
                $conflitoMedida = true;
                $score = max(35, $score - 10);
            }
        }

        return [
            'score' => max(0, min(99, $score)),
            'conflito_medida' => $conflitoMedida,
        ];
    }

    protected function formatCandidate(
        Produto $prod,
        string $codTabRegiao,
        array $priceMaps,
        float $acrescimoUnit,
        array $restrictedMap,
        int $score,
        bool $conflitoMedida
    ): array {
        $codProd = trim((string) ($prod->codigo_sankhya ?? ''));
        $bloqueadoMsg = $restrictedMap[$codProd] ?? null;

        $priceItem = $priceMaps['by_id'][$prod->id] ?? ($priceMaps['by_code'][$codProd] ?? null);
        $cotavel = false;
        $precoSugerido = null;
        $precoMinimo = null;
        $precoInicial = null;
        $motivo = null;

        if ($bloqueadoMsg !== null) {
            $motivo = $bloqueadoMsg;
        } elseif ($codTabRegiao === '') {
            $motivo = 'Região do cliente sem tabela de preços vinculada.';
        } elseif (!$priceItem || (float) $priceItem->preco_venda <= 0) {
            $motivo = "Sem preço na tabela '{$codTabRegiao}' da região do cliente.";
        } else {
            $baseSug = round((float) $priceItem->preco_venda, 2);
            $baseMin = (float) $priceItem->preco_minimo > 0
                ? round((float) $priceItem->preco_minimo, 2)
                : round((float) $priceItem->preco_venda * 0.90, 2);
            $precoSugerido = CotacaoItem::aplicarAcrescimoUnitario($baseSug, $acrescimoUnit);
            $precoMinimo = CotacaoItem::aplicarAcrescimoUnitario($baseMin, $acrescimoUnit);
            $precoInicial = $precoMinimo > 0 ? $precoMinimo : $precoSugerido;
            $cotavel = true;
        }

        return [
            'produto_id' => $prod->id,
            'codigo_sankhya' => $codProd,
            'descricao' => (string) $prod->descricao,
            'marca' => $prod->marca,
            'unidade' => (string) ($prod->unidade ?: 'UN'),
            'estoque' => $prod->estoque !== null ? (float) $prod->estoque : null,
            'estoque_formatado' => $prod->estoque_formatado ?? null,
            'validade_formatada' => $prod->validade_formatada ?? null,
            'preco_sugerido' => $precoSugerido,
            'preco_minimo' => $precoMinimo,
            'preco_inicial' => $precoInicial,
            'cotavel_na_regiao' => $cotavel,
            'bloqueado_restricao' => $bloqueadoMsg !== null,
            'motivo_indisponivel' => $motivo,
            'score' => $score,
            'conflito_medida' => $conflitoMedida,
        ];
    }

    protected function loadPricesForProducts($products, array $tabVariations): array
    {
        $byId = [];
        $byCode = [];

        if (empty($tabVariations) || $products->isEmpty()) {
            return ['by_id' => $byId, 'by_code' => $byCode];
        }

        $ids = $products->pluck('id')->filter()->unique()->values()->all();
        $codes = $products->pluck('codigo_sankhya')->filter()->unique()->values()->all();

        $priceItems = TabelaPrecoItem::whereIn('codigo_sankhya_tabela', $tabVariations)
            ->where(function ($q) use ($ids, $codes) {
                $q->whereIn('produto_id', $ids)
                  ->orWhereIn('codigo_sankhya_produto', $codes);
            })->get();

        foreach ($priceItems as $pi) {
            if (!empty($pi->produto_id) && !isset($byId[$pi->produto_id])) {
                $byId[$pi->produto_id] = $pi;
            }
            $pc = trim((string) ($pi->codigo_sankhya_produto ?? ''));
            if ($pc !== '' && !isset($byCode[$pc])) {
                $byCode[$pc] = $pi;
            }
        }

        return ['by_id' => $byId, 'by_code' => $byCode];
    }

    protected function resolveTabVariations(string $codTabRegiao): array
    {
        if ($codTabRegiao === '') {
            return [];
        }

        return array_values(array_unique(array_filter([
            $codTabRegiao,
            is_numeric($codTabRegiao) ? (string) ((int) $codTabRegiao) : null,
            is_numeric($codTabRegiao) ? str_pad((string) ((int) $codTabRegiao), 2, '0', STR_PAD_LEFT) : null,
            is_numeric($codTabRegiao) ? str_pad((string) ((int) $codTabRegiao), 3, '0', STR_PAD_LEFT) : null,
            is_numeric($codTabRegiao) ? str_pad((string) ((int) $codTabRegiao), 4, '0', STR_PAD_LEFT) : null,
        ])));
    }

    protected function normalize(string $text): string
    {
        $text = Str::ascii(mb_strtolower(trim($text), 'UTF-8'));
        $text = preg_replace('/[^a-z0-9\s\.]/', ' ', $text);
        return trim(preg_replace('/\s+/', ' ', (string) $text));
    }

    protected function tokenize(string $text): array
    {
        $stop = ['de', 'da', 'do', 'das', 'dos', 'com', 'para', 'por', 'em', 'no', 'na', 'um', 'uma', 'un', 'und', 'cx', 'fr', 'pct', 'pc', 'sc'];
        $norm = $this->normalize($text);
        $parts = preg_split('/\s+/', $norm) ?: [];
        $tokens = [];
        foreach ($parts as $p) {
            if (strlen($p) < 2) {
                continue;
            }
            if (in_array($p, $stop, true)) {
                continue;
            }
            $tokens[] = $p;
        }
        return array_values(array_unique($tokens));
    }

    protected function extractMeasure(string $text): ?string
    {
        if (preg_match('/(?:\b|\d+\s*[xX]\s*)(\d+(?:[.,]\d+)?\s*(?:ml|mg|kg|gr|g|lt|l))\b/iu', $text, $m)) {
            return $this->normalizeMeasure($m[1]);
        }
        return null;
    }

    protected function normalizeMeasure(string $m): string
    {
        $clean = strtolower(str_replace([' ', ','], ['', '.'], trim($m)));
        $clean = preg_replace('/lt$/', 'l', $clean);
        $clean = preg_replace('/gr$/', 'g', $clean);

        // Converte para unidade base (ml ou g) para comparar 0.5l == 500ml, 1l == 1000ml, 1kg == 1000g
        if (preg_match('/^(\d+(?:\.\d+)?)(ml|l|mg|g|kg)$/', $clean, $parts)) {
            $num = (float) $parts[1];
            $unit = $parts[2];
            return match ($unit) {
                'l' => ((string) round($num * 1000)) . 'ml',
                'kg' => ((string) round($num * 1000)) . 'g',
                default => ((string) round($num, 2)) . $unit,
            };
        }

        return $clean;
    }

    protected function measuresMatch(string $a, string $b): bool
    {
        return $this->normalizeMeasure($a) === $this->normalizeMeasure($b);
    }
}
