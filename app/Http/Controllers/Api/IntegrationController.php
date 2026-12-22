<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Parceiro;
use App\Models\Produto;
use App\Models\Cotacao;
use App\Models\CotacaoItem;
use App\Models\CotacaoHistorico;
use App\Models\ParametroSistema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class IntegrationController extends Controller
{
    public function store(Request $request)
    {
        $rawInput = $request->all();

        \Illuminate\Support\Facades\Log::info("Webhook N8N /cotacoes recebido", [
            'numero' => $rawInput['numero'] ?? null,
            'rep' => $rawInput['representante']['codigo_sankhya'] ?? null,
            'parceiro' => $rawInput['parceiro']['codigo_sankhya'] ?? null,
            'itens_count' => is_array($rawInput['itens'] ?? null) ? count($rawInput['itens']) : 0,
        ]);

        // Pre-process numeric fields to handle PT-BR commas and 3-decimal strings from n8n / Sankhya
        $rawInput['subtotal'] = array_key_exists('subtotal', $rawInput) ? $this->sanitizeFloat($rawInput['subtotal']) : 0.00;
        $rawInput['desconto'] = array_key_exists('desconto', $rawInput) ? $this->sanitizeFloat($rawInput['desconto']) : 0.00;
        $rawInput['total']    = array_key_exists('total', $rawInput)    ? $this->sanitizeFloat($rawInput['total'])    : 0.00;

        if (!isset($rawInput['itens']) || !is_array($rawInput['itens'])) {
            $rawInput['itens'] = [];
        }

        // Merge any root-level unfound items arrays sent by n8n / AI into $rawInput['itens']
        $unfoundRootKeys = ['itens_nao_encontrados', 'produtos_nao_encontrados', 'nao_encontrados', 'itens_pendentes'];
        foreach ($unfoundRootKeys as $rootKey) {
            if (!empty($rawInput[$rootKey]) && is_array($rawInput[$rootKey])) {
                foreach ($rawInput[$rootKey] as $rawUnfound) {
                    if (is_string($rawUnfound) && trim($rawUnfound) !== '') {
                        $rawInput['itens'][] = [
                            'descricao' => trim($rawUnfound),
                            'descricao_original' => trim($rawUnfound),
                            'qtd' => 1,
                            'unidade' => 'UN',
                            'nao_encontrado' => true,
                            'observacao_ia' => 'Item solicitado pelo cliente não encontrado automaticamente pela IA no catálogo.',
                        ];
                    } elseif (is_array($rawUnfound)) {
                        $descOrig = $rawUnfound['descricao_original']
                            ?? $rawUnfound['descricao']
                            ?? $rawUnfound['produto']
                            ?? $rawUnfound['termo_buscado']
                            ?? $rawUnfound['termo']
                            ?? $rawUnfound['nome']
                            ?? $rawUnfound['item']
                            ?? 'Item solicitado pelo cliente';
                        $qtdUnfound = $rawUnfound['qtd'] ?? $rawUnfound['quantidade'] ?? 1;
                        $obsIa = $rawUnfound['observacao_ia']
                            ?? $rawUnfound['observacao']
                            ?? $rawUnfound['motivo']
                            ?? 'Item solicitado pelo cliente não encontrado automaticamente pela IA no catálogo.';

                        $rawInput['itens'][] = array_merge($rawUnfound, [
                            'descricao' => $rawUnfound['descricao'] ?? $descOrig,
                            'descricao_original' => $descOrig,
                            'qtd' => max(1, (int)round($this->sanitizeFloat($qtdUnfound))),
                            'unidade' => $rawUnfound['unidade'] ?? 'UN',
                            'nao_encontrado' => true,
                            'observacao_ia' => $obsIa,
                        ]);
                    }
                }
            }
        }

        // Merge any root-level restricted items arrays sent by n8n into $rawInput['itens']
        $restrictedRootKeys = ['itens_restritos', 'produtos_restritos'];
        foreach ($restrictedRootKeys as $rootKey) {
            if (!empty($rawInput[$rootKey]) && is_array($rawInput[$rootKey])) {
                foreach ($rawInput[$rootKey] as $rawRestricted) {
                    if (is_array($rawRestricted)) {
                        $descRest = $rawRestricted['descricao']
                            ?? $rawRestricted['descricao_original']
                            ?? $rawRestricted['produto']
                            ?? 'Item com restrição comercial';
                        $qtdRest = $rawRestricted['qtd'] ?? $rawRestricted['quantidade'] ?? 1;
                        $motivoRest = $rawRestricted['restricao_msg_vendedor']
                            ?? $rawRestricted['motivo_restricao']
                            ?? $rawRestricted['motivo']
                            ?? $rawRestricted['msg_vendedor']
                            ?? 'Produto restrito para este cliente';
                        $fonteRest = $rawRestricted['restricao_fonte']
                            ?? $rawRestricted['fonte']
                            ?? 'RESTRICAO';

                        $rawInput['itens'][] = array_merge($rawRestricted, [
                            'descricao' => $descRest,
                            'descricao_original' => $descRest,
                            'qtd' => max(1, (int)round($this->sanitizeFloat($qtdRest))),
                            'restricao_efeito' => 'B',
                            'restricao_fonte' => $fonteRest,
                            'restricao_msg_vendedor' => $motivoRest,
                            'restricao_origem' => 'N8N',
                            'restricao_validada_em' => now(),
                        ]);
                    }
                }
            }
        }

        if (isset($rawInput['itens']) && is_array($rawInput['itens'])) {
            foreach ($rawInput['itens'] as $idx => $item) {
                if (!is_array($item)) {
                    continue;
                }

                // Fallback description and quantity fields if AI used alternative keys
                if (empty($item['descricao'])) {
                    $item['descricao'] = $item['descricao_original']
                        ?? $item['produto']
                        ?? $item['nome']
                        ?? $item['termo_buscado']
                        ?? $item['item']
                        ?? 'Item solicitado pelo cliente';
                    $rawInput['itens'][$idx]['descricao'] = $item['descricao'];
                }
                if (!isset($item['qtd']) && isset($item['quantidade'])) {
                    $item['qtd'] = $item['quantidade'];
                }

                $rawCode = trim((string)($item['codigo_sankhya'] ?? ''));
                $isCodeMissing = ($rawCode === '' || $rawCode === '0' || strtolower($rawCode) === 'null' || strtolower($rawCode) === 'n/a' || strtolower($rawCode) === 'nao_encontrado' || str_starts_with($rawCode, 'SEM_CODIGO'));
                $isNaoEncontrado = !empty($item['nao_encontrado'])
                    || !empty($item['item_nao_encontrado'])
                    || !empty($item['produto_nao_encontrado'])
                    || !empty($item['nao_localizado'])
                    || $isCodeMissing;

                $rawDesc = trim((string)($item['descricao_original'] ?? ''));
                if ($rawDesc === '') {
                    $rawDesc = trim((string)($item['descricao_cliente'] ?? $item['texto_cliente'] ?? $item['item_original'] ?? $item['solicitacao'] ?? ''));
                }
                if ($rawDesc === '' && ($isNaoEncontrado || empty($item['codigo_sankhya']))) {
                    $rawDesc = trim((string)($item['descricao'] ?? ''));
                }

                // Fallback inteligente: se descrição veio vazia, tentar extrair de observação enviada pela IA (ex: "Pedido do cliente: 10-bossiodo")
                if ($rawDesc === '' && $isNaoEncontrado) {
                    $obsText = (string)($item['observacao'] ?? $item['motivo'] ?? $item['observacao_ia'] ?? '');
                    if (preg_match('/pedido\s+do\s+cliente:\s*([^\n|]+)/i', $obsText, $m)) {
                        $ext = trim($m[1]);
                        if (preg_match('/^\d+\s*[-xX\/]?\s*(.+)$/', $ext, $sm)) {
                            $ext = trim($sm[1]);
                        }
                        if ($ext !== '') {
                            $rawDesc = $ext;
                        }
                    }
                }

                if ($rawDesc !== '') {
                    $rawInput['itens'][$idx]['descricao_original'] = $rawDesc;
                }

                if ($isNaoEncontrado) {
                    $rawInput['itens'][$idx]['nao_encontrado'] = true;
                    if ($isCodeMissing) {
                        $rawInput['itens'][$idx]['codigo_sankhya'] = 'SEM_CODIGO_' . substr(md5(($rawDesc ?: ($item['descricao'] ?? Str::random(8)))), 0, 8);
                    }
                    if (empty($rawInput['itens'][$idx]['unidade'])) {
                        $rawInput['itens'][$idx]['unidade'] = 'UN';
                    }
                    if (!isset($rawInput['itens'][$idx]['preco_unit_sugerido'])) {
                        $rawInput['itens'][$idx]['preco_unit_sugerido'] = 0.00;
                    }
                    if (!isset($rawInput['itens'][$idx]['preco_minimo'])) {
                        $rawInput['itens'][$idx]['preco_minimo'] = 0.00;
                    }
                    if (!isset($rawInput['itens'][$idx]['preco_unit_proposto'])) {
                        $rawInput['itens'][$idx]['preco_unit_proposto'] = 0.00;
                    }
                    if (!isset($rawInput['itens'][$idx]['subtotal'])) {
                        $rawInput['itens'][$idx]['subtotal'] = 0.00;
                    }
                    if (empty($rawInput['itens'][$idx]['descricao_original'])) {
                        $rawInput['itens'][$idx]['descricao_original'] = $rawDesc ?: ($item['descricao'] ?? 'Item solicitado pelo cliente');
                    }
                    if (empty($rawInput['itens'][$idx]['observacao_ia'])) {
                        $rawInput['itens'][$idx]['observacao_ia'] = $item['observacao'] ?? $item['motivo'] ?? 'Item não identificado automaticamente no catálogo pela IA';
                    }
                }

                $rawInput['itens'][$idx]['qtd'] = isset($item['qtd']) ? max(1, (int)round($this->sanitizeFloat($item['qtd']))) : 1;
                if (array_key_exists('preco_unit_sugerido', $item)) $rawInput['itens'][$idx]['preco_unit_sugerido'] = $this->sanitizeFloat($item['preco_unit_sugerido']);
                if (array_key_exists('preco_minimo', $item))        $rawInput['itens'][$idx]['preco_minimo']        = $this->sanitizeFloat($item['preco_minimo']);
                if (array_key_exists('preco_unit_proposto', $item)) $rawInput['itens'][$idx]['preco_unit_proposto'] = $this->sanitizeFloat($item['preco_unit_proposto']);
                if (array_key_exists('ajuste_percentual', $item))   $rawInput['itens'][$idx]['ajuste_percentual']   = $this->sanitizeFloat($item['ajuste_percentual']);
                if (array_key_exists('subtotal', $item))            $rawInput['itens'][$idx]['subtotal']            = $this->sanitizeFloat($item['subtotal']);
                if (array_key_exists('margem_calculada', $item))    $rawInput['itens'][$idx]['margem_calculada']    = $this->sanitizeFloat($item['margem_calculada']);
                if (array_key_exists('custo', $item))               $rawInput['itens'][$idx]['custo']               = $this->sanitizeFloat($item['custo']);
                if (array_key_exists('imposto', $item))             $rawInput['itens'][$idx]['imposto']             = $this->sanitizeFloat($item['imposto']);
            }
        }

        // 1. Validate incoming payload
        $validator = Validator::make($rawInput, [
            'numero' => 'required|string',
            'data_emissao' => 'nullable|string',
            'validade_horas' => 'nullable|integer',
            'forma_pagamento' => 'nullable|string',
            'prazo_entrega' => 'nullable|string',
            'frete_tipo' => 'nullable|in:CIF,FOB',
            'transportadora' => 'nullable|string',
            'observacao_cliente' => 'nullable|string',
            'observacao_interna' => 'nullable|string',
            'subtotal' => 'nullable|numeric',
            'desconto' => 'nullable|numeric',
            'total' => 'nullable|numeric',
            
            // Representative (Vendedor)
            'representante' => 'required|array',
            'representante.codigo_sankhya' => 'required|string',
            'representante.nome' => 'required|string',
            'representante.email' => 'required|email',
            'representante.telefone' => 'nullable|string',

            // Partner (Cliente)
            'parceiro' => 'required|array',
            'parceiro.codigo_sankhya' => 'required|string',
            'parceiro.razao_social' => 'required|string',
            'parceiro.nome_fantasia' => 'nullable|string',
            'parceiro.cnpj' => 'nullable|string',
            'parceiro.telefone' => 'nullable|string',
            'parceiro.email' => 'nullable|string',
            'parceiro.endereco' => 'nullable|string',
            'parceiro.cidade' => 'nullable|string',
            'parceiro.uf' => 'nullable|string|max:2',
            'parceiro.cep' => 'nullable|string',

            // Items
            'itens' => 'required|array|min:1',
            'itens.*.codigo_sankhya' => 'nullable|string',
            'itens.*.descricao' => 'required|string',
            'itens.*.unidade' => 'nullable|string',
            'itens.*.qtd' => 'required|numeric|min:1',
            'itens.*.preco_unit_sugerido' => 'nullable|numeric',
            'itens.*.preco_minimo' => 'nullable|numeric',
            'itens.*.preco_unit_proposto' => 'nullable|numeric',
            'itens.*.ajuste_percentual' => 'nullable|numeric',
            'itens.*.subtotal' => 'nullable|numeric',
            'itens.*.margem_calculada' => 'nullable|numeric',
            'itens.*.custo' => 'nullable|numeric',
            'itens.*.imposto' => 'nullable|numeric',
            'itens.*.campanha_id' => 'nullable|string',
            'itens.*.mostrar_selo_campanha' => 'nullable|boolean',
            'itens.*.ordem_exibicao' => 'nullable|integer',
            'itens.*.nao_encontrado' => 'nullable|boolean',
            'itens.*.descricao_original' => 'nullable|string|max:500',
            'itens.*.observacao_ia' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            \Illuminate\Support\Facades\Log::warning("Webhook N8N /cotacoes validação falhou (422)", [
                'numero' => $rawInput['numero'] ?? null,
                'errors' => $validator->errors()->toArray(),
            ]);
            return response()->json([
                'error' => 'Validation error',
                'messages' => $validator->errors()
            ], 422);
        }

        $data = $rawInput;

        // Deduplicação defensiva de itens recebidos no payload:
        // Evita que arrays com itens repetidos idênticos sejam gravados em duplicidade
        $seenSignatures = [];
        $deduplicatedItens = [];
        foreach ($data['itens'] as $idx => $it) {
            $code = trim((string)($it['codigo_sankhya'] ?? ''));
            $desc = trim((string)($it['descricao_original'] ?? ($it['descricao'] ?? '')));
            $qtd = (float)($it['qtd'] ?? 1);
            $prop = (float)($it['preco_unit_proposto'] ?? 0);
            $sug = (float)($it['preco_unit_sugerido'] ?? 0);

            $sig = ($code !== '' && !str_starts_with($code, 'SEM_CODIGO'))
                ? "COD:{$code}|Q:{$qtd}|P:{$prop}|S:{$sug}"
                : "DESC:" . mb_strtolower($desc) . "|Q:{$qtd}|P:{$prop}|S:{$sug}";

            if (isset($seenSignatures[$sig])) {
                \Illuminate\Support\Facades\Log::warning("IntegrationController::store - Item idêntico duplicado descartado no payload da cotação {$data['numero']}: {$sig}");
                continue;
            }

            $seenSignatures[$sig] = true;
            $deduplicatedItens[] = $it;
        }
        $data['itens'] = $deduplicatedItens;

        // Trava atômica (Lock) por número da cotação para prevenir concorrência em webhooks simultâneos do N8N
        $lockKey = 'n8n_quote_lock_' . preg_replace('/[^A-Za-z0-9_\-]/', '_', (string)$data['numero']);
        $lock = \Illuminate\Support\Facades\Cache::lock($lockKey, 30);

        try {
            // Aguarda até 15s para obter a trava caso outra requisição desta mesma cotação esteja em execução
            $lock->block(15);
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException $eLock) {
            \Illuminate\Support\Facades\Log::warning("IntegrationController::store - Timeout aguardando lock concorrente para {$data['numero']}");
            return response()->json([
                'error' => 'Conflict',
                'message' => 'Esta cotação já está sendo processada por outra requisição simultânea.'
            ], 409);
        }

        // Idempotência: Se a exata mesma requisição acabou de ser gravada com sucesso nos últimos 60 segundos
        $payloadHash = md5(json_encode($data));
        $idempotencyKey = "n8n_processed_hash_{$data['numero']}";
        if (\Illuminate\Support\Facades\Cache::get($idempotencyKey) === $payloadHash) {
            $existing = Cotacao::where('numero', $data['numero'])->first();
            if ($existing) {
                \Illuminate\Support\Facades\Log::info("IntegrationController::store - Requisição simultânea idêntica ignorada (idempotente) para {$data['numero']}");
                $lock->release();
                return response()->json([
                    'success' => true,
                    'message' => 'Cotação já importada anteriormente com sucesso (idempotente).',
                    'data' => [
                        'id' => $existing->id,
                        'numero' => $existing->numero,
                        'status' => $existing->status,
                        'total' => $existing->total,
                        'url_acesso' => url("/painel-representante"),
                    ]
                ], 200);
            }
        }

        // Check if quote exists and lock status checks
        $lockedStatuses = ['AGUARDANDO_GESTOR', 'COM_DIRETOR', 'APROVADA', 'PDF_GERADO', 'FINALIZADA_COM_PEDIDO', 'FATURADA', 'PERDIDA', 'EXPIRADA'];
        $existingQuote = Cotacao::where('numero', $data['numero'])->first();
        if ($existingQuote && in_array($existingQuote->status, $lockedStatuses)) {
            \Illuminate\Support\Facades\Log::warning("Webhook N8N /cotacoes bloqueada por status (422)", [
                'numero' => $data['numero'],
                'status' => $existingQuote->status,
            ]);
            $lock->release();
            return response()->json([
                'error' => 'Locked quote',
                'message' => "The quote {$data['numero']} is in status {$existingQuote->status} and cannot be modified by integration."
            ], 422);
        }

        try {
            $plainToken = bin2hex(random_bytes(32));
            $resolvedRep = null;

            static $hasRestrCols = null;
            if ($hasRestrCols === null) {
                $hasRestrCols = \Illuminate\Support\Facades\Schema::hasColumn('cotacao_itens', 'restricao_efeito');
            }

            // Pré-aquecimento de entidades via Oracle FORA da transação MySQL (evita segurar lockForUpdate durante I/O de rede)
            $repCodePre = trim((string)($data['representante']['codigo_sankhya'] ?? ''));
            $partnerCodePre = trim((string)($data['parceiro']['codigo_sankhya'] ?? ''));
            if ($repCodePre !== '' && !User::where('codigo_sankhya', $repCodePre)->exists()) {
                try {
                    resolve(\App\Services\SankhyaDatabaseService::class)->syncRepresentativeByCode($repCodePre);
                } catch (\Throwable $e) {}
            }
            if ($partnerCodePre !== '' && !Parceiro::where('codigo_sankhya', $partnerCodePre)->exists()) {
                try {
                    resolve(\App\Services\SankhyaDatabaseService::class)->syncPartnerByCode($partnerCodePre);
                } catch (\Throwable $e) {}
            }

            // Pré-aquecimento do lote de restrições comerciais em cache fora da transação
            if ($hasRestrCols && $repCodePre !== '' && $partnerCodePre !== '') {
                try {
                    app(\App\Services\RestricaoComercialService::class)->produtosRestritos($repCodePre, $partnerCodePre, 'N8N');
                } catch (\Throwable $e) {}
            }

            $quote = DB::transaction(function () use ($data, $plainToken, &$resolvedRep, $request, $lockedStatuses, $hasRestrCols) {
                // Re-consulta com lockForUpdate para segurança máxima de concorrência
                $existingQuote = Cotacao::where('numero', $data['numero'])->lockForUpdate()->first();
                if ($existingQuote && in_array($existingQuote->status, $lockedStatuses)) {
                    throw new \Exception("The quote {$data['numero']} is in status {$existingQuote->status} and cannot be modified by integration.");
                }
                
                // 2. Resolve Representative (Vendedor) with payload auto-provisioning fallback
                $repData = $data['representante'];
                $representative = User::where('codigo_sankhya', $repData['codigo_sankhya'])->first();
                if (!$representative) {
                    try {
                        $sankhyaDb = resolve(\App\Services\SankhyaDatabaseService::class);
                        $representative = $sankhyaDb->syncRepresentativeByCode($repData['codigo_sankhya']);
                    } catch (\Throwable $e) {
                        $representative = null;
                    }

                    if (!$representative) {
                        $representative = User::create([
                            'nome'           => $repData['nome'] ?? ('Vendedor ' . $repData['codigo_sankhya']),
                            'papel'          => 'representante',
                            'email'          => $repData['email'] ?? ('vendedor_' . $repData['codigo_sankhya'] . '@zecotacao.com.br'),
                            'telefone'       => $repData['telefone'] ?? null,
                            'codigo_sankhya' => (string)$repData['codigo_sankhya'],
                            'senha_hash'     => bcrypt(Str::random(16)),
                            'ativo'          => true,
                        ]);
                    }
                } else {
                    $updateRepData = [
                        'nome'  => $repData['nome'] ?? $representative->nome,
                        'email' => $repData['email'] ?? $representative->email,
                    ];
                    if (!empty($repData['telefone'])) {
                        $updateRepData['telefone'] = $repData['telefone'];
                    }
                    $representative->update($updateRepData);
                }
                $resolvedRep = $representative;

                // 3. Resolve Partner (Cliente) with payload auto-provisioning fallback
                $partnerData = $data['parceiro'];
                $partner = Parceiro::where('codigo_sankhya', $partnerData['codigo_sankhya'])->first();

                // Identifica se o payload do n8n já informou carteira livre (AD_CARTLIVRE)
                $payloadCartLivre = $partnerData['carteira_livre'] 
                    ?? $partnerData['ad_cartlivre'] 
                    ?? $partnerData['ad_cart_livre'] 
                    ?? null;
                $hasPayloadCartLivre = ($payloadCartLivre !== null);
                $isPayloadCartLivre = $hasPayloadCartLivre 
                    ? in_array(strtolower((string)$payloadCartLivre), ['s', '1', 'true', 'sim'], true) 
                    : false;

                if (!$partner) {
                    try {
                        $sankhyaDb = resolve(\App\Services\SankhyaDatabaseService::class);
                        $partner = $sankhyaDb->syncPartnerByCode($partnerData['codigo_sankhya']);
                    } catch (\Throwable $e) {
                        $partner = null;
                    }

                    if (!$partner) {
                        if (filter_var(\App\Models\ParametroSistema::getVal('BLOQUEAR_COTACAO_SEM_CODPARC', false), FILTER_VALIDATE_BOOLEAN)) {
                            return response()->json([
                                'error' => 'PARCEIRO_NAO_CADASTRADO',
                                'code' => 'PARCEIRO_NAO_CADASTRADO',
                                'message' => 'Cliente não possui cadastro aprovado com CODPARC válido no Sankhya. Realize o pré-cadastro antes de iniciar uma cotação.',
                                'precadastro_url' => url('/precadastros'),
                            ], 422);
                        }

                        $cleanCnpj = preg_replace('/[^0-9]/', '', $partnerData['cnpj'] ?? '');
                        $cleanCep = preg_replace('/[^0-9]/', '', $partnerData['cep'] ?? '');

                        $partner = Parceiro::create([
                            'codigo_sankhya'    => (string)$partnerData['codigo_sankhya'],
                            'razao_social'      => $partnerData['razao_social'] ?? ('Cliente ' . $partnerData['codigo_sankhya']),
                            'nome_fantasia'     => $partnerData['nome_fantasia'] ?? $partnerData['razao_social'] ?? null,
                            'cnpj'              => $cleanCnpj ?: null,
                            'telefone'          => $partnerData['telefone'] ?? null,
                            'email'             => $partnerData['email'] ?? null,
                            'endereco'          => $partnerData['endereco'] ?? null,
                            'cidade'            => $partnerData['cidade'] ?? null,
                            'uf'                => $partnerData['uf'] ?? null,
                            'cep'               => $cleanCep ?: null,
                            'carteira_livre'    => $isPayloadCartLivre,
                            'vendedor_1_codigo' => (string)$repData['codigo_sankhya'],
                            'ativo'             => true,
                        ]);
                    }
                } else {
                    // Atualiza flag carteira_livre no parceiro caso informada no payload do n8n
                    if ($hasPayloadCartLivre && (bool)$partner->carteira_livre !== $isPayloadCartLivre) {
                        $partner->update(['carteira_livre' => $isPayloadCartLivre]);
                    }
                }

                // 3.1 Validação de Carteira de Clientes (AD_CARTLIVRE) para o Webhook do N8N / WhatsApp
                $restringir = filter_var(\App\Models\ParametroSistema::getVal('RESTRINGIR_CLIENTES_POR_REPRESENTANTE', true), FILTER_VALIDATE_BOOLEAN);
                $isSuperRole = $representative->isAdministrador() || $representative->isDiretor() || $representative->isFaturamento() || $representative->isSuporte() || ($representative->papel === 'suporte');

                if ($restringir && !$isSuperRole) {
                    $pertence = false;

                    if ($representative->isGestor()) {
                        $memberCodes = $representative->equipe ? $representative->equipe->membros()->pluck('codigo_sankhya')->filter()->all() : [];
                        $teamCodes = array_values(array_unique(array_filter(array_merge([$representative->codigo_sankhya], $memberCodes))));
                        if ($partner->carteira_livre) {
                            $pertence = true;
                        } else {
                            foreach ($teamCodes as $tCode) {
                                if ($partner->pertenceAoVendedor($tCode)) {
                                    $pertence = true;
                                    break;
                                }
                            }
                        }
                    } else {
                        $pertence = $partner->pertenceAoVendedor($representative->codigo_sankhya);
                    }

                    // Se não pertenceu no banco local, tenta uma sincronização sob demanda do Sankhya
                    // para garantir que não bloqueamos caso o cliente tenha acabado de ser liberado no ERP
                    if (!$pertence) {
                        try {
                            $sankhyaDb = resolve(\App\Services\SankhyaDatabaseService::class);
                            $refreshedPartner = $sankhyaDb->syncPartnerByCode($partner->codigo_sankhya);
                            if ($refreshedPartner) {
                                $partner = $refreshedPartner;
                                if ($representative->isGestor()) {
                                    if ($partner->carteira_livre) {
                                        $pertence = true;
                                    } else {
                                        foreach ($teamCodes as $tCode) {
                                            if ($partner->pertenceAoVendedor($tCode)) {
                                                $pertence = true;
                                                break;
                                            }
                                        }
                                    }
                                } else {
                                    $pertence = $partner->pertenceAoVendedor($representative->codigo_sankhya);
                                }
                            }
                        } catch (\Throwable $eSync) {
                            // Mantém o estado atual se não conseguir consultar o ERP
                        }
                    }

                    if (!$pertence) {
                        $repNome = $representative->nome ?: ('Vendedor ' . $representative->codigo_sankhya);
                        $clientNome = $partner->nome_fantasia ?: $partner->razao_social;

                        \Illuminate\Support\Facades\Log::warning("Webhook N8N /cotacoes bloqueada por carteira (CLIENTE_FORA_DA_CARTEIRA)", [
                            'numero' => $data['numero'] ?? null,
                            'rep_codigo' => $representative->codigo_sankhya,
                            'parceiro_codigo' => $partner->codigo_sankhya,
                            'carteira_livre' => (bool)$partner->carteira_livre,
                        ]);

                        $httpStatus = (request()->header('X-Allow-Errors-200') || request()->input('allow_200') || (isset($request) && ($request->header('X-Allow-Errors-200') || $request->input('allow_200')))) ? 200 : 403;

                        throw new \Illuminate\Http\Exceptions\HttpResponseException(
                            response()->json([
                                'success' => false,
                                'error' => 'Acesso não autorizado',
                                'code' => 'CLIENTE_FORA_DA_CARTEIRA',
                                'message' => "Não foi possível iniciar a cotação: o cliente '{$clientNome}' (Cód: {$partner->codigo_sankhya}) pertence à carteira exclusiva de outro vendedor e não está classificado como Carteira Livre no Sankhya.",
                                'parceiro' => [
                                    'codigo_sankhya' => $partner->codigo_sankhya,
                                    'razao_social' => $partner->razao_social,
                                    'nome_fantasia' => $partner->nome_fantasia,
                                    'carteira_livre' => (bool)$partner->carteira_livre,
                                ],
                                'representante' => [
                                    'codigo_sankhya' => $representative->codigo_sankhya,
                                    'nome' => $repNome,
                                ],
                            ], $httpStatus)
                        );
                    }
                }

                // 4. Resolve Products: Bulk pre-fetch local products to prevent slow remote queries and 504 Gateway Time-out
                $itemCodes = array_values(array_unique(array_filter(array_map(function ($i) {
                    $code = isset($i['codigo_sankhya']) ? trim((string)$i['codigo_sankhya']) : '';
                    if ($code === '' || $code === '0' || strtolower($code) === 'null' || strtolower($code) === 'n/a' || str_starts_with($code, 'SEM_CODIGO') || !empty($i['nao_encontrado'])) {
                        return null;
                    }
                    return $code;
                }, $data['itens']))));

                $localProducts = !empty($itemCodes)
                    ? Produto::whereIn('codigo_sankhya', $itemCodes)->get()->keyBy('codigo_sankhya')
                    : collect();

                $productIdsMap = [];
                $resolvedProductsCache = [];
                $registeredMissingCodes = [];
                $unfoundItemCodes = [];
                $inactiveItemCodes = [];

                foreach ($data['itens'] as $idx => $item) {
                    $itemCode = trim((string)($item['codigo_sankhya'] ?? ''));
                    $isCodeMissing = ($itemCode === '' || $itemCode === '0' || strtolower($itemCode) === 'null' || strtolower($itemCode) === 'n/a' || str_starts_with($itemCode, 'SEM_CODIGO'));
                    $isUnfound = !empty($item['nao_encontrado']) || $isCodeMissing;
                    $itemKey = $isCodeMissing ? ('UNFOUND_ITEM_' . $idx) : $itemCode;

                    if ($isUnfound) {
                        $unfoundItemCodes[$itemKey] = true;
                        $productIdsMap[$itemKey] = null;

                        $rawDesc = trim((string)($item['descricao_original'] ?? ($item['descricao'] ?? '')));
                        if ($rawDesc !== '' && !isset($registeredMissingCodes[$rawDesc])) {
                            \App\Models\ProdutoNaoEncontrado::registrar(
                                $isCodeMissing ? ('SEM_COD_' . substr(md5($rawDesc), 0, 8)) : $itemCode,
                                $rawDesc,
                                ($partner ? $partner->razao_social : 'Cliente Desconhecido')
                            );
                            $registeredMissingCodes[$rawDesc] = true;
                        }
                        continue;
                    }

                    if (isset($resolvedProductsCache[$itemCode])) {
                        $product = $resolvedProductsCache[$itemCode];
                    } else {
                        $product = $localProducts[$itemCode] ?? null;

                        // A. If not in local DB or explicitly inactive locally, verify in Sankhya
                        if (!$product || $product->ativo === false) {
                            try {
                                $sankhyaDb = resolve(\App\Services\SankhyaDatabaseService::class);
                                $syncedProd = $sankhyaDb->syncProductByCode($itemCode);
                                if ($syncedProd) {
                                    $product = $syncedProd;
                                }
                            } catch (\Throwable $e) {
                                // Keep current state
                            }
                        }

                        // B. Reject inactive/blocked products (ativo === false) from being quoted
                        if ($product && $product->ativo === false) {
                            $inactiveItemCodes[$itemKey] = true;
                            $product = null;
                        } elseif (!$product) {
                            // C. If product does NOT exist anywhere, register in ProdutoNaoEncontrado
                            $unfoundItemCodes[$itemKey] = true;
                            $rawDesc = trim((string)($item['descricao_original'] ?? ($item['descricao'] ?? ('Produto ' . $itemCode))));
                            if (!isset($registeredMissingCodes[$rawDesc])) {
                                \App\Models\ProdutoNaoEncontrado::registrar(
                                    $itemCode,
                                    $rawDesc,
                                    ($partner ? $partner->razao_social : 'Cliente Desconhecido')
                                );
                                $registeredMissingCodes[$rawDesc] = true;
                            }
                        }

                        $resolvedProductsCache[$itemCode] = $product;
                    }

                    $productIdsMap[$itemKey] = $product?->id;
                }

                // 5. Create or Update Quotation
                $validityHours = $data['validade_horas'] ?? (int) ParametroSistema::getVal('VALIDADE_PADRAO_HORAS', 24);
                $emissionDate = !empty($data['data_emissao']) ? \Carbon\Carbon::parse($data['data_emissao']) : now();
                $validityDate = $emissionDate->copy()->addHours($validityHours);

                $hashedToken = hash('sha256', $plainToken);

                if ($existingQuote) {
                    // Update existing
                    $existingQuote->update([
                        'parceiro_id' => $partner->id,
                        'representante_id' => $representative->id,
                        'codigo_tabela_preco' => $partner->codigo_tabela_preco,
                        'status' => 'EM_CRIACAO', // goes back to EM_CRIACAO upon update via webhook
                        'data_emissao' => $emissionDate,
                        'validade_horas' => $validityHours,
                        'data_validade' => $validityDate,
                        'subtotal' => $data['subtotal'] ?? 0.00,
                        'desconto' => $data['desconto'] ?? 0.00,
                        'total' => $data['total'] ?? 0.00,
                        'forma_pagamento' => $data['forma_pagamento'] ?? $existingQuote->forma_pagamento,
                        'prazo_entrega' => $data['prazo_entrega'] ?? $existingQuote->prazo_entrega,
                        'frete_tipo' => $data['frete_tipo'] ?? $existingQuote->frete_tipo,
                        'transportadora' => $data['transportadora'] ?? $existingQuote->transportadora,
                        'observacao_cliente' => $data['observacao_cliente'] ?? $existingQuote->observacao_cliente,
                        'observacao_interna' => $data['observacao_interna'] ?? $existingQuote->observacao_interna,
                        'token_representante' => $hashedToken,
                        'token_acesso_em' => null,
                    ]);
                    $quote = $existingQuote;
                    
                    // Clear old items to recreate them
                    $quote->itens()->delete();
                } else {
                    // Create new
                    $quoteNum = (!empty($data['numero']) && preg_match('/^COT-\d{4}-\d{6}$/', $data['numero']))
                        ? $data['numero']
                        : Cotacao::generateNextNumero();

                    $quote = Cotacao::create([
                        'numero' => $quoteNum,
                        'parceiro_id' => $partner->id,
                        'representante_id' => $representative->id,
                        'codigo_tabela_preco' => $partner->codigo_tabela_preco,
                        'status' => 'EM_CRIACAO',
                        'origem' => $data['origem'] ?? 'whatsapp_ia',
                        'data_emissao' => $emissionDate,
                        'validade_horas' => $validityHours,
                        'data_validade' => $validityDate,
                        'subtotal' => $data['subtotal'] ?? 0.00,
                        'desconto' => $data['desconto'] ?? 0.00,
                        'total' => $data['total'] ?? 0.00,
                        'forma_pagamento' => $data['forma_pagamento'] ?? null,
                        'prazo_entrega' => $data['prazo_entrega'] ?? null,
                        'frete_tipo' => $data['frete_tipo'] ?? 'CIF',
                        'transportadora' => $data['transportadora'] ?? null,
                        'observacao_cliente' => $data['observacao_cliente'] ?? null,
                        'observacao_interna' => $data['observacao_interna'] ?? null,
                        'token_representante' => $hashedToken,
                        'token_acesso_em' => null,
                    ]);
                }

                // 6. Recreate Quote Items
                $unfoundCount = 0;
                $inactiveCount = 0;
                $acrescimoUnit = CotacaoItem::getAcrescimoUnitarioAtivo();
                foreach ($data['itens'] as $idx => $item) {
                    $itemCode = trim((string)($item['codigo_sankhya'] ?? ''));
                    $isCodeMissing = ($itemCode === '' || $itemCode === '0' || strtolower($itemCode) === 'null' || strtolower($itemCode) === 'n/a' || str_starts_with($itemCode, 'SEM_CODIGO'));
                    $itemKey = $isCodeMissing ? ('UNFOUND_ITEM_' . $idx) : $itemCode;

                    $prodId = $productIdsMap[$itemKey] ?? null;
                    $isInactive = isset($inactiveItemCodes[$itemKey]);
                    $isUnfound = empty($prodId) || !empty($item['nao_encontrado']) || $isCodeMissing || isset($unfoundItemCodes[$itemKey]) || $isInactive;
                    if ($isInactive) {
                        $inactiveCount++;
                        $prodId = null;
                    } elseif ($isUnfound) {
                        $unfoundCount++;
                        $prodId = null; // Garantir explicitamente produto_id NULL para itens não encontrados
                    }

                    $qtd = (float)($item['qtd'] ?? 0);
                    $precoSugerido = $isInactive ? 0.00 : (float)($item['preco_unit_sugerido'] ?? 0.00);
                    $precoMinimo = $isInactive ? 0.00 : (float)($item['preco_minimo'] ?? 0.00);
                    $precoProposto = $isInactive ? 0.00 : (float)($item['preco_unit_proposto'] ?? 0.00);
                    $ajustePercentual = $item['ajuste_percentual'] ?? 0.00;

                    if (!$isInactive && !$isUnfound && $acrescimoUnit > 0) {
                        $precoSugerido = CotacaoItem::aplicarAcrescimoUnitario($precoSugerido, $acrescimoUnit);
                        $precoMinimo = CotacaoItem::aplicarAcrescimoUnitario($precoMinimo, $acrescimoUnit);
                        $precoProposto = CotacaoItem::aplicarAcrescimoUnitario($precoProposto, $acrescimoUnit);
                        if ($precoSugerido > 0 && $precoProposto > 0) {
                            $ajustePercentual = round(max(-999.99, min(999.99, (($precoProposto - $precoSugerido) / $precoSugerido) * 100)), 2);
                        }
                    }

                    $itemSubtotal = $isInactive
                        ? 0.00
                        : (($acrescimoUnit > 0 && !$isUnfound)
                            ? ceil(round(round($qtd * ($precoProposto > 0 ? $precoProposto : $precoSugerido), 4) * 100, 2)) / 100
                            : ((isset($item['subtotal']) && (float)$item['subtotal'] > 0)
                                ? (float)$item['subtotal']
                                : ceil(round(round($qtd * ($precoProposto > 0 ? $precoProposto : $precoSugerido), 4) * 100, 2)) / 100));

                    $itemDataToCreate = [
                        'cotacao_id' => $quote->id,
                        'produto_id' => $prodId,
                        'qtd' => $qtd,
                        'preco_unit_sugerido' => $precoSugerido,
                        'preco_minimo' => $precoMinimo,
                        'preco_unit_proposto' => $precoProposto,
                        'ajuste_percentual' => $ajustePercentual,
                        'subtotal' => $itemSubtotal,
                        'status_item' => 'pendente',
                        'margem_calculada' => $item['margem_calculada'] ?? null,
                        'custo' => $item['custo'] ?? null,
                        'imposto' => $item['imposto'] ?? null,
                        'campanha_id' => $item['campanha_id'] ?? null,
                        'mostrar_selo_campanha' => $item['mostrar_selo_campanha'] ?? false,
                        'ordem_exibicao' => $item['ordem_exibicao'] ?? 0,
                        'nao_encontrado' => $isUnfound,
                        'descricao_original' => !empty(trim((string)($item['descricao_original'] ?? '')))
                            ? trim((string)$item['descricao_original'])
                            : (!empty(trim((string)($item['descricao'] ?? ''))) ? trim((string)$item['descricao']) : null),
                        'observacao_ia' => $isInactive
                            ? "Produto '{$itemCode}' está inativo/bloqueado no catálogo e não pode ser cotado."
                            : ($item['observacao_ia'] ?? ($isUnfound ? 'Item não identificado automaticamente no catálogo Sankhya' : null)),
                    ];

                    if ($hasRestrCols) {
                        $itemDataToCreate['restricao_efeito'] = $item['restricao_efeito'] ?? 'L';
                        $itemDataToCreate['restricao_fonte'] = $item['restricao_fonte'] ?? null;
                        $itemDataToCreate['restricao_msg_vendedor'] = $item['restricao_msg_vendedor'] ?? null;
                        $itemDataToCreate['restricao_validada_em'] = !empty($item['restricao_validada_em']) ? $item['restricao_validada_em'] : null;
                        $itemDataToCreate['restricao_origem'] = $item['restricao_origem'] ?? 'N8N';
                    }

                    try {
                        CotacaoItem::create($itemDataToCreate);
                    } catch (\Throwable $eCreate) {
                        $msgErr = $eCreate->getMessage();
                        if (str_contains($msgErr, 'produto_id') && (str_contains($msgErr, 'cannot be null') || str_contains($msgErr, '1048'))) {
                            // Tenta alterar a coluna para NULL imediatamente
                            try {
                                \Illuminate\Support\Facades\DB::statement('SET FOREIGN_KEY_CHECKS=0');
                                \Illuminate\Support\Facades\DB::statement('ALTER TABLE cotacao_itens MODIFY COLUMN produto_id BIGINT UNSIGNED NULL');
                                \Illuminate\Support\Facades\DB::statement('SET FOREIGN_KEY_CHECKS=1');
                                CotacaoItem::create($itemDataToCreate);
                            } catch (\Throwable $eAlter) {
                                \Illuminate\Support\Facades\Log::warning("Não foi possível alterar cotacao_itens.produto_id para NULL: " . $eAlter->getMessage() . ". Usando fallback de produto singleton.");
                                // Fallback seguro: usa um único produto de sistema genérico para nunca bloquear o webhook do N8N
                                $singleton = Produto::firstOrCreate(
                                    ['codigo_sankhya' => 'ITEM_NAO_ENCONTRADO'],
                                    [
                                        'descricao' => 'Item Não Encontrado pelo Catálogo',
                                        'unidade' => 'UN',
                                        'ativo' => false,
                                    ]
                                );
                                $itemDataToCreate['produto_id'] = $singleton->id;
                                CotacaoItem::create($itemDataToCreate);
                            }
                        } else {
                            throw $eCreate;
                        }
                    }
                }

                // 6.1 Validate Commercial Restrictions (AD_EXCPRODUTO e AD_EXCMARCA)
                // Revalida sempre todos os itens com validarCotacao conforme especificação técnica
                $restricaoFalhouConexao = false;
                if ($hasRestrCols) {
                    try {
                        $quote->unsetRelation('itens');
                        $restricaoService = app(\App\Services\RestricaoComercialService::class);
                        $resValidacao = $restricaoService->validarCotacao($quote, 'N8N');
                        if (!empty($resValidacao['erro_conexao'])) {
                            $restricaoFalhouConexao = true;
                        }
                    } catch (\Throwable $e) {
                        $restricaoFalhouConexao = true;
                        $quote->restricoes_validadas = false;
                        $quote->save();
                        \Illuminate\Support\Facades\Log::warning("Falha ao validar restrições comerciais na importação N8N: " . $e->getMessage());
                    }
                }
                $restrictedCount = $hasRestrCols
                    ? $quote->itensRestritos()->count() 
                    : 0;

                // Recalculate quotation totals based on inserted items (excluding blocked items)
                $quote->recalcularTotais();

                // 7. Write Audit Trail (Historico)
                $event = $existingQuote ? 'ATUALIZADA_VIA_INTEGRACAO' : 'CRIADA_VIA_INTEGRACAO';
                $cond = $existingQuote ? 'Cotação atualizada via N8N payload' : 'Cotação importada com sucesso via N8N';
                if ($unfoundCount > 0) {
                    $cond .= " ({$unfoundCount} item(ns) não encontrado(s) pela IA aguardando inclusão manual)";
                }
                if ($inactiveCount > 0) {
                    $cond .= " ({$inactiveCount} produto(s) inativo(s)/bloqueado(s) no catálogo impedido(s) de cotação)";
                }
                if ($restrictedCount > 0) {
                    $cond .= " ({$restrictedCount} item(ns) com restrição comercial não permitido(s) para este cliente)";
                }
                if ($restricaoFalhouConexao) {
                    $cond .= " (Atenção: falha ao consultar restrições no Oracle; validação pendente antes do envio)";
                }
                
                CotacaoHistorico::create([
                    'cotacao_id' => $quote->id,
                    'evento' => $event,
                    'usuario_id' => null,
                    'papel' => 'sistema',
                    'condicao' => $cond,
                ]);

                // Create Notification for Representative
                $notifMsg = "A cotação {$quote->numero} para " . ($partner->razao_social ?? 'Cliente') . " foi criada via WhatsApp e está pronta para edição.";
                if ($unfoundCount > 0) {
                    $notifMsg .= " Atenção: {$unfoundCount} item(ns) solicitado(s) pelo cliente não foram encontrados pela IA e aguardam sua inclusão manual.";
                }
                if ($inactiveCount > 0) {
                    $notifMsg .= " Atenção: {$inactiveCount} item(ns) solicitado(s) estão inativos/bloqueados no catálogo e não foram precificados.";
                }
                if ($restrictedCount > 0) {
                    $notifMsg .= " Atenção: {$restrictedCount} item(ns) possuem restrições comerciais para este cliente e precisam ser removidos antes do envio.";
                }
                if ($restricaoFalhouConexao) {
                    $notifMsg .= " Atenção: não foi possível validar as restrições comerciais no Sankhya na chegada; o sistema revalidará antes do envio.";
                }
                \App\Models\Notificacao::create([
                    'usuario_id' => $representative->id,
                    'titulo' => $restrictedCount > 0 ? '⚠️ Nova Cotação (Itens com restrição comercial)' : ($unfoundCount > 0 ? '⚠️ Nova Cotação (Itens não encontrados pela IA)' : 'Nova Cotação Recebida!'),
                    'mensagem' => $notifMsg,
                    'link' => url("/cotacoes/id/{$quote->id}"),
                    'lida' => false,
                ]);

                return $quote;
            });

            \Illuminate\Support\Facades\Cache::put($idempotencyKey, $payloadHash, 60);

            $repUser = $resolvedRep ?: $quote->representante;

            return response()->json([
                'success' => true,
                'message' => 'Cotação importada com sucesso.',
                'data' => [
                    'id' => $quote->id,
                    'numero' => $quote->numero,
                    'status' => $quote->status,
                    'token' => $plainToken,
                    'url_acesso' => url("/r/{$plainToken}"),
                    'url_representante' => url("/r/{$plainToken}"),
                    'representante' => [
                        'id' => $repUser ? $repUser->id : $quote->representante_id,
                        'nome' => $repUser ? $repUser->nome : null,
                        'email' => $repUser ? $repUser->email : null,
                        'telefone' => $repUser ? $repUser->telefone : null,
                    ]
                ]
            ], 201);

        } catch (\Illuminate\Http\Exceptions\HttpResponseException $e) {
            return $e->getResponse();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Falha ao importar cotação via API/Webhook: " . $e->getMessage(), [
                'exception' => $e,
                'request' => $request->all()
            ]);

            $isNotFound = strpos($e->getMessage(), 'não encontrado') !== false;
            $code = $isNotFound ? 422 : 500;
            $errorCode = $isNotFound ? 'IMPORT_VALIDATION_ERROR' : 'IMPORT_DATABASE_ERROR';

            $message = ($code === 422 || config('app.debug'))
                ? 'Falha ao importar cotação: ' . $e->getMessage()
                : 'Ocorreu um erro interno ao processar a cotação. Os detalhes foram registrados nos logs do servidor.';

            return response()->json([
                'error' => $code === 422 ? 'Erro de validação' : 'Erro interno do servidor',
                'code' => $errorCode,
                'message' => $message,
                'detail' => $e->getMessage(),
            ], $code);
        } finally {
            $lock?->release();
        }
    }

    /**
     * Convert strings with PT-BR comma or 3-decimal period formatting (e.g. "12.000" or "12,000" or "1.234,56") to clean float values.
     */
    private function sanitizeFloat($value, int $decimals = 2): float
    {
        if (is_null($value) || $value === '') {
            return 0.0;
        }
        if (is_int($value) || is_float($value)) {
            return round((float)$value, $decimals);
        }

        $str = trim((string)$value);

        // If string has both thousand '.' and decimal ',' (e.g. "1.234,56" or "1.234,500")
        if (strpos($str, '.') !== false && strpos($str, ',') !== false) {
            $str = str_replace('.', '', $str);
            $str = str_replace(',', '.', $str);
        } elseif (strpos($str, ',') !== false) {
            // Only comma present (e.g. "12,000" or "12,50")
            $str = str_replace(',', '.', $str);
        }

        return round((float)$str, $decimals);
    }

    /**
     * Bulk import/sync partners from N8N.
     */
    public function importPartnersBatch(Request $request, \App\Services\PartnerImportService $importService)
    {
        $raw = $request->input('clientes') ?? $request->input('parceiros') ?? $request->all();

        if (!is_array($raw)) {
            return response()->json([
                'success' => false,
                'message' => 'O payload deve conter uma lista de clientes/parceiros em JSON.'
            ], 422);
        }

        // If payload is wrapped in key or is a direct array
        $rows = isset($raw[0]) ? $raw : (array_values($raw)[0] ?? []);
        if (!is_array($rows) || empty($rows)) {
            $rows = [$raw];
        }

        try {
            $result = $importService->importFromRows($rows);

            return response()->json([
                'success'     => true,
                'message'     => "Lote processado com sucesso: {$result['criados']} novos clientes, {$result['atualizados']} atualizados.",
                'total'       => $result['total'],
                'criados'     => $result['criados'],
                'atualizados' => $result['atualizados'],
                'erros'       => $result['erros'],
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Erro em importPartnersBatch: " . $e->getMessage(), [
                'exception' => $e
            ]);
            return response()->json([
                'success' => false,
                'error'   => 'Erro ao processar lote: ' . $e->getMessage()
            ], 500);
        }
    }
}

