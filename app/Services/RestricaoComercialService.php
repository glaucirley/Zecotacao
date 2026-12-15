<?php

namespace App\Services;

use App\Models\Cotacao;
use App\Models\CotacaoItem;
use App\Models\CotacaoHistorico;
use App\Models\Parceiro;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class RestricaoComercialService
{
    protected SankhyaDatabaseService $sankhyaDb;

    public function __construct(SankhyaDatabaseService $sankhyaDb)
    {
        $this->sankhyaDb = $sankhyaDb;
    }

    /**
     * Retorna uma mensagem amigável e orientada à ação para falhas de comunicação
     * com o Oracle Sankhya durante a validação de restrições comerciais.
     */
    public static function mensagemErroConexao(?string $erroDetalhado = null): string
    {
        $texto = mb_strtolower(trim((string) $erroDetalhado), 'UTF-8');

        if (
            $texto !== '' && (
                str_contains($texto, 'ora-01017') ||
                str_contains($texto, 'autenticação') ||
                str_contains($texto, 'autenticacao') ||
                str_contains($texto, 'descriptografar') ||
                str_contains($texto, 'configurações do banco sankhya incompletas')
            )
        ) {
            return 'Falha de autenticação na comunicação com o Sankhya ao validar as restrições comerciais. Acione o administrador/TI para verificar as credenciais da integração em Parâmetros do Sistema.';
        }

        if (
            $texto === '' ||
            str_contains($texto, 'circuit-breaker') ||
            str_contains($texto, 'temporariamente suspensa') ||
            str_contains($texto, 'ora-12170') ||
            str_contains($texto, 'ora-12541') ||
            str_contains($texto, 'ora-12543') ||
            str_contains($texto, 'timeout') ||
            str_contains($texto, 'não foi possível alcançar') ||
            str_contains($texto, 'nao foi possivel alcancar')
        ) {
            return 'Instabilidade temporária na comunicação com o Sankhya ao validar as restrições comerciais. Aguarde cerca de 2 minutos e tente novamente. Se o problema persistir, acione o suporte/TI para verificar a conexão com o servidor Sankhya.';
        }

        return 'O Sankhya não conseguiu responder à validação de restrições comerciais no momento. Aguarde alguns instantes e tente novamente; se persistir, acione o suporte/TI.';
    }

    /**
     * Chave de cache para produtos restritos por par vendedor + cliente + canal.
     */
    public function getCacheKey(string $codVend, string $codParc, string $canal = 'ZC'): string
    {
        return "restricoes:" . trim($codVend) . ":" . trim($codParc) . ":" . trim($canal);
    }

    /**
     * Retorna a lista de produtos restritos para um determinado vendedor e cliente.
     * Resultado é mantido em cache por 2 horas (7200s).
     *
     * @param string $codVend Código Sankhya do Vendedor
     * @param string $codParc Código Sankhya do Parceiro (Cliente)
     * @param string $canal Canal de consulta (default 'ZC')
     * @return array|null Array de itens ou NULL caso a consulta falhe
     */
    public function produtosRestritos(string $codVend, string $codParc, string $canal = 'ZC'): ?array
    {
        $codVend = trim($codVend);
        $codParc = trim($codParc);
        $canal = trim($canal) ?: 'ZC';

        if (empty($codVend) || empty($codParc)) {
            return [];
        }

        $cacheKey = $this->getCacheKey($codVend, $codParc, $canal);

        if (Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                return $cached;
            }
        }

        $t0 = microtime(true);
        try {
            $conn = $this->sankhyaDb->connect();
            $sql = "SELECT CODPROD, FONTE, MSG_VENDEDOR FROM TABLE(AD_PKG_ZC_REGRAS.PRODUTOS_RESTRITOS(:v, :p, :canal))";
            $rows = null;
            try {
                $stmt = $conn->prepare($sql);
                $stmt->execute([
                    ':v' => (string)$codVend,
                    ':p' => (string)$codParc,
                    ':canal' => (string)$canal,
                ]);
                $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            } catch (\PDOException $e1) {
                $sqlPrefix = "SELECT CODPROD, FONTE, MSG_VENDEDOR FROM TABLE(SANKHYA.AD_PKG_ZC_REGRAS.PRODUTOS_RESTRITOS(:v, :p, :canal))";
                $stmt = $conn->prepare($sqlPrefix);
                $stmt->execute([
                    ':v' => (string)$codVend,
                    ':p' => (string)$codParc,
                    ':canal' => (string)$canal,
                ]);
                $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            }

            $rows = $rows ?: [];
            $elapsed = round(microtime(true) - $t0, 3);
            $count = count($rows);
            Log::info("RestricaoComercialService::produtosRestritos [Oracle AD_PKG_ZC_REGRAS.PRODUTOS_RESTRITOS] VEND={$codVend}, PARC={$codParc}, CANAL={$canal} finalizado em {$elapsed}s (retornou {$count} restrições).");

            Cache::put($cacheKey, $rows, 7200);

            return $rows;
        } catch (\Throwable $e) {
            $elapsed = round(microtime(true) - $t0, 3);
            Log::warning("RestricaoComercialService::produtosRestritos falhou após {$elapsed}s para VEND={$codVend}, PARC={$codParc}: " . $e->getMessage());
            // Nunca gravar array vazio no cache em caso de falha do Oracle para evitar falso-negativo nas validações seguintes
            return null; // Retorna null indicando falha na consulta em lote para forçar fallback / bloqueio seguro
        }
    }

    /**
     * Retorna apenas os códigos dos produtos restritos (array simples de strings)
     * para filtragem no catálogo e na busca de produtos.
     */
    public function codigosProdutosRestritos(string|int|null $codVend, string|int|null $codParc, string $canal = 'ZC'): array
    {
        if (empty($codVend) || empty($codParc)) {
            return [];
        }
        $list = $this->produtosRestritos((string)$codVend, (string)$codParc, $canal) ?: [];
        $codes = [];
        foreach ($list as $item) {
            $cod = (string)($item['CODPROD'] ?? $item['codprod'] ?? '');
            if ($cod !== '') {
                $codes[] = $cod;
            }
        }
        return array_values(array_unique($codes));
    }

    /**
     * Valida um produto individual para um vendedor e parceiro.
     *
     * @param string $codVend Código Sankhya do vendedor
     * @param string $codParc Código Sankhya do cliente
     * @param string $codProd Código Sankhya do produto
     * @param string $canal 'ZC' | 'N8N'
     * @return array ['efeito' => 'L'|'B', 'fonte' => string|null, 'msg_vendedor' => string|null, 'msg_cliente' => string|null, 'sucesso_consulta' => bool]
     */
    public function validarItem(string $codVend, string $codParc, string $codProd, string $canal = 'ZC'): array
    {
        $codVend = trim($codVend);
        $codParc = trim($codParc);
        $codProd = trim($codProd);
        $canal = trim($canal) ?: 'ZC';

        $defaultLiberado = [
            'efeito' => 'L',
            'fonte' => null,
            'msg_vendedor' => null,
            'msg_cliente' => null,
            'sucesso_consulta' => true,
        ];

        if (empty($codVend) || empty($codParc) || empty($codProd)) {
            return $defaultLiberado;
        }

        $itemCacheKey = "restricao_item:{$codVend}:{$codParc}:{$codProd}:{$canal}";
        if (Cache::has($itemCacheKey)) {
            $cached = Cache::get($itemCacheKey);
            if (is_array($cached)) {
                return $cached;
            }
        }

        try {
            $conn = $this->sankhyaDb->connect();

            // 1. Tenta function AD_PKG_ZC_REGRAS.VALIDA via SELECT ... FROM DUAL (mais estável e compatível)
            try {
                $sqlFunc = "SELECT AD_PKG_ZC_REGRAS.VALIDA(:v, :p, :prod, :canal) AS RET FROM DUAL";
                try {
                    $stmtFunc = $conn->prepare($sqlFunc);
                    $stmtFunc->execute([
                        ':v' => (string)$codVend,
                        ':p' => (string)$codParc,
                        ':prod' => (string)$codProd,
                        ':canal' => (string)$canal,
                    ]);
                    $row = $stmtFunc->fetch(\PDO::FETCH_ASSOC);
                } catch (\PDOException $eF1) {
                    $sqlFuncPrefix = "SELECT SANKHYA.AD_PKG_ZC_REGRAS.VALIDA(:v, :p, :prod, :canal) AS RET FROM DUAL";
                    $stmtFunc = $conn->prepare($sqlFuncPrefix);
                    $stmtFunc->execute([
                        ':v' => (string)$codVend,
                        ':p' => (string)$codParc,
                        ':prod' => (string)$codProd,
                        ':canal' => (string)$canal,
                    ]);
                    $row = $stmtFunc->fetch(\PDO::FETCH_ASSOC);
                }

                if ($row && isset($row['RET'])) {
                    $parts = explode('|', (string)$row['RET']);
                    $efeito = trim($parts[0] ?? 'L') ?: 'L';
                    $fonte = trim($parts[1] ?? '') ?: null;
                    $msgVendedor = trim($parts[3] ?? '') ?: null;
                    $msgCliente = trim($parts[4] ?? '') ?: ($efeito === 'B' ? 'Produto indisponível para o seu cadastro.' : null);

                    $retRes = [
                        'efeito' => $efeito,
                        'fonte' => $fonte,
                        'msg_vendedor' => $msgVendedor,
                        'msg_cliente' => $msgCliente,
                        'sucesso_consulta' => true,
                    ];
                    Cache::put($itemCacheKey, $retRes, 3600);
                    return $retRes;
                }
            } catch (\Throwable $eFunc) {
                // 2. Se a function falhar, tenta procedure com parâmetros de saída
                $sqlProc = "BEGIN AD_PKG_ZC_REGRAS.VALIDA_ITEM(:v, :p, :prod, :canal, :efeito, :fonte, :msgv, :msgc); END;";
                try {
                    $stmt = $conn->prepare($sqlProc);
                    $efeito = 'L';
                    $fonte = '';
                    $msgVendedor = '';
                    $msgCliente = '';

                    $stmt->bindParam(':v', $codVend);
                    $stmt->bindParam(':p', $codParc);
                    $stmt->bindParam(':prod', $codProd);
                    $stmt->bindParam(':canal', $canal);
                    $stmt->bindParam(':efeito', $efeito, \PDO::PARAM_STR | \PDO::PARAM_INPUT_OUTPUT, 4);
                    $stmt->bindParam(':fonte', $fonte, \PDO::PARAM_STR | \PDO::PARAM_INPUT_OUTPUT, 50);
                    $stmt->bindParam(':msgv', $msgVendedor, \PDO::PARAM_STR | \PDO::PARAM_INPUT_OUTPUT, 500);
                    $stmt->bindParam(':msgc', $msgCliente, \PDO::PARAM_STR | \PDO::PARAM_INPUT_OUTPUT, 500);

                    $stmt->execute();

                    $efeito = trim((string)$efeito) ?: 'L';
                    $retRes = [
                        'efeito' => $efeito,
                        'fonte' => trim((string)$fonte) ?: null,
                        'msg_vendedor' => trim((string)$msgVendedor) ?: null,
                        'msg_cliente' => trim((string)$msgCliente) ?: ($efeito === 'B' ? 'Produto indisponível para o seu cadastro.' : null),
                        'sucesso_consulta' => true,
                    ];
                    Cache::put($itemCacheKey, $retRes, 3600);
                    return $retRes;
                } catch (\PDOException $eP1) {
                    $sqlProcPrefix = "BEGIN SANKHYA.AD_PKG_ZC_REGRAS.VALIDA_ITEM(:v, :p, :prod, :canal, :efeito, :fonte, :msgv, :msgc); END;";
                    $stmt = $conn->prepare($sqlProcPrefix);
                    $efeito = 'L';
                    $fonte = '';
                    $msgVendedor = '';
                    $msgCliente = '';

                    $stmt->bindParam(':v', $codVend);
                    $stmt->bindParam(':p', $codParc);
                    $stmt->bindParam(':prod', $codProd);
                    $stmt->bindParam(':canal', $canal);
                    $stmt->bindParam(':efeito', $efeito, \PDO::PARAM_STR | \PDO::PARAM_INPUT_OUTPUT, 4);
                    $stmt->bindParam(':fonte', $fonte, \PDO::PARAM_STR | \PDO::PARAM_INPUT_OUTPUT, 50);
                    $stmt->bindParam(':msgv', $msgVendedor, \PDO::PARAM_STR | \PDO::PARAM_INPUT_OUTPUT, 500);
                    $stmt->bindParam(':msgc', $msgCliente, \PDO::PARAM_STR | \PDO::PARAM_INPUT_OUTPUT, 500);

                    $stmt->execute();

                    $efeito = trim((string)$efeito) ?: 'L';
                    $retRes = [
                        'efeito' => $efeito,
                        'fonte' => trim((string)$fonte) ?: null,
                        'msg_vendedor' => trim((string)$msgVendedor) ?: null,
                        'msg_cliente' => trim((string)$msgCliente) ?: ($efeito === 'B' ? 'Produto indisponível para o seu cadastro.' : null),
                        'sucesso_consulta' => true,
                    ];
                    Cache::put($itemCacheKey, $retRes, 3600);
                    return $retRes;
                }
            }
        } catch (\Throwable $e) {
            Log::error("RestricaoComercialService::validarItem falhou: " . $e->getMessage());
            return [
                'efeito' => null,
                'fonte' => null,
                'msg_vendedor' => 'Erro ao consultar restrições no Oracle: ' . $e->getMessage(),
                'msg_cliente' => null,
                'erro_tecnico' => $e->getMessage(),
                'mensagem_usuario' => self::mensagemErroConexao($e->getMessage()),
                'sucesso_consulta' => false,
            ];
        }

        return $defaultLiberado;
    }

    /**
     * Valida todos os itens de uma cotação e atualiza os campos de restrição no banco.
     *
     * @param Cotacao $quote
     * @param string $canal
     * @return array [
     *   'sucesso' => bool,
     *   'erro_conexao' => bool,
     *   'bloqueados' => array,
     *   'total_bloqueados' => int,
     *   'mensagem' => string|null
     * ]
     */
    public function validarCotacao(Cotacao $quote, string $canal = 'ZC'): array
    {
        $quote->loadMissing(['parceiro', 'representante', 'itens.produto']);

        $codVend = trim((string)($quote->representante?->codigo_sankhya ?? ''));
        if (empty($codVend)) {
            $codVend = trim((string)($quote->parceiro?->vendedor_1_codigo ?? ''));
        }

        $codParc = trim((string)($quote->parceiro?->codigo_sankhya ?? ''));

        if (empty($codVend)) {
            return [
                'sucesso' => false,
                'erro_conexao' => false,
                'bloqueados' => [],
                'total_bloqueados' => 0,
                'mensagem' => 'Cadastro do vendedor sem código Sankhya. As regras por vendedor não teriam como ser conferidas.',
            ];
        }

        if (empty($codParc)) {
            return [
                'sucesso' => false,
                'erro_conexao' => false,
                'bloqueados' => [],
                'total_bloqueados' => 0,
                'mensagem' => 'Cliente sem código Sankhya cadastrado.',
            ];
        }

        $bloqueados = [];
        $houveFalhaConexao = false;
        $ultimoErroConexao = null;

        // Otimização de Performance: Consulta lote de restrições em 1 única query (ou direto do cache de 2 horas)
        $batchMap = null;
        try {
            $batchList = $this->produtosRestritos($codVend, $codParc, $canal);
            if ($batchList !== null) {
                $batchMap = [];
                foreach ($batchList as $r) {
                    $cProd = (string)($r['CODPROD'] ?? $r['codprod'] ?? '');
                    if ($cProd !== '') {
                        $batchMap[$cProd] = [
                            'efeito' => 'B',
                            'fonte' => $r['FONTE'] ?? $r['fonte'] ?? 'RESTRICAO_COMERCIAL',
                            'msg_vendedor' => $r['MSG_VENDEDOR'] ?? $r['msg_vendedor'] ?? 'Produto restrito comercialmente para este cliente.',
                            'msg_cliente' => $r['MSG_CLIENTE'] ?? $r['msg_cliente'] ?? 'Produto indisponível para o seu cadastro.',
                            'sucesso_consulta' => true,
                        ];
                    }
                }
            }
        } catch (\Throwable $eBatch) {
            Log::warning("RestricaoComercialService::validarCotacao - Falha ao carregar lote de restrições, usando fallback: " . $eBatch->getMessage());
            $batchMap = null;
        }

        foreach ($quote->itens as $item) {
            // Ignora item que ainda não possui produto vinculado (não encontrado)
            if ($item->nao_encontrado && empty($item->produto_id)) {
                continue;
            }

            $codProd = (string)($item->produto?->codigo_sankhya ?? '');
            if (empty($codProd)) {
                continue;
            }

            if ($batchMap !== null && isset($batchMap[$codProd])) {
                // Fast-path positivo: produto consta explicitamente no lote de restrições
                $res = $batchMap[$codProd];
            } else {
                // Validação obrigatória via Oracle VALIDA/VALIDA_ITEM (com cache de 1h por item)
                // Garante que regras por marca (AD_EXCMARCA), produto (AD_EXCPRODUTO) e vendedor sejam sempre conferidas
                $res = $this->validarItem($codVend, $codParc, $codProd, $canal);
            }

            if (!$res['sucesso_consulta']) {
                $houveFalhaConexao = true;
                $ultimoErroConexao = $res['erro_tecnico'] ?? $res['msg_vendedor'] ?? $ultimoErroConexao;
                continue;
            }

            $efeitoAnterior = $item->restricao_efeito;

            $item->restricao_efeito = $res['efeito']; // 'L' ou 'B'
            $item->restricao_fonte = $res['fonte'];
            $item->restricao_msg_vendedor = $res['msg_vendedor'];
            $item->restricao_validada_em = now();
            if (empty($item->restricao_origem)) {
                $item->restricao_origem = ($canal === 'N8N') ? 'N8N' : 'PAINEL';
            }
            if ($res['efeito'] === 'B') {
                // restricao_efeito = 'B' já é a coluna oficial e canônica para bloqueios comerciais.
                // Não alteramos status_item para 'bloqueado' para manter total compatibilidade com o ENUM('pendente', 'aprovado', 'recusado')
                $itemInfo = [
                    'item_id' => $item->id,
                    'codprod' => $codProd,
                    'descricao' => $item->produto?->descricao ?? $item->descricao_original,
                    'fonte' => $res['fonte'],
                    'msg_vendedor' => $res['msg_vendedor'] ?? 'Produto restrito comercialmente para este cliente.',
                ];
                $bloqueados[] = $itemInfo;

                // Se acabou de ser identificado como bloqueado, registrar na trilha de auditoria
                if ($efeitoAnterior !== 'B') {
                    CotacaoHistorico::create([
                        'cotacao_id' => $quote->id,
                        'cotacao_item_id' => $item->id,
                        'evento' => 'ITEM_RESTRITO_IDENTIFICADO',
                        'usuario_id' => auth()->id() ?? $quote->representante_id,
                        'papel' => auth()->user()?->papel ?? 'sistema',
                        'condicao' => "Item '{$itemInfo['descricao']}' (Cód: {$codProd}) marcado como bloqueado por {$res['fonte']}: {$itemInfo['msg_vendedor']}",
                    ]);
                }
            }

            if ($item->isDirty()) {
                $item->save();
            }
        }

        // Recalcula SEMPRE os totais da cotação para que itens com restrição comercial ('B') sejam imediatamente excluídos do total gravado,
        // inclusive se houver falha de conexão no Sankhya para os demais itens
        $quote->recalcularTotais();
        $quote->refresh();

        if ($houveFalhaConexao) {
            $quote->restricoes_validadas = false;
            $quote->save();

            return [
                'sucesso' => false,
                'erro_conexao' => true,
                'bloqueados' => $bloqueados,
                'total_bloqueados' => count($bloqueados),
                'mensagem' => self::mensagemErroConexao($ultimoErroConexao),
            ];
        }

        $quote->restricoes_validadas = true;
        $quote->restricoes_validadas_em = now();
        $quote->save();

        return [
            'sucesso' => empty($bloqueados),
            'erro_conexao' => false,
            'bloqueados' => $bloqueados,
            'total_bloqueados' => count($bloqueados),
            'mensagem' => empty($bloqueados) ? null : 'A cotação possui ' . count($bloqueados) . ' item(ns) bloqueado(s) por restrições comerciais.',
        ];
    }

    /**
     * Registra o bloqueio no log do Oracle via AD_PKG_ZC_REGRAS.GRAVA_LOG
     */
    public function registrarBloqueio($codVend, $codParc, $codProd, $idCotacao, $fonte, $msg, string $canal = 'ZC'): void
    {
        try {
            $conn = $this->sankhyaDb->connect();
            $sql = "BEGIN AD_PKG_ZC_REGRAS.GRAVA_LOG(:canal, :idcot, :v, :p, :prod, :fonte, :msg); END;";
            try {
                $stmt = $conn->prepare($sql);
                $stmt->execute([
                    ':canal' => (string)$canal,
                    ':idcot' => (string)$idCotacao,
                    ':v' => (string)$codVend,
                    ':p' => (string)$codParc,
                    ':prod' => (string)$codProd,
                    ':fonte' => (string)$fonte,
                    ':msg' => (string)$msg,
                ]);
            } catch (\PDOException $e1) {
                $sqlPrefix = "BEGIN SANKHYA.AD_PKG_ZC_REGRAS.GRAVA_LOG(:canal, :idcot, :v, :p, :prod, :fonte, :msg); END;";
                $stmt = $conn->prepare($sqlPrefix);
                $stmt->execute([
                    ':canal' => (string)$canal,
                    ':idcot' => (string)$idCotacao,
                    ':v' => (string)$codVend,
                    ':p' => (string)$codParc,
                    ':prod' => (string)$codProd,
                    ':fonte' => (string)$fonte,
                    ':msg' => (string)$msg,
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning("RestricaoComercialService::registrarBloqueio falhou ao gravar no Oracle: " . $e->getMessage());
        }
    }
}
