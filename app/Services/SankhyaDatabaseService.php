<?php

namespace App\Services;

use App\Models\ParametroSistema;
use App\Models\Produto;
use App\Models\Parceiro;
use App\Models\User;
use App\Models\TabelaPreco;
use App\Models\TabelaPrecoItem;
use App\Models\CondicaoPagamento;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class SankhyaDatabaseService
{
    protected ?\PDO $pdo = null;

    /**
     * Establish direct PDO connection to Sankhya's Oracle database.
     * Includes a Circuit Breaker (60s) to prevent blocking user requests when Oracle is offline or failing.
     *
     * @param bool $force Bypass circuit breaker (e.g. manual connection test)
     * @return \PDO
     * @throws \Exception
     */
    public function connect(bool $force = false): \PDO
    {
        if ($this->pdo && !$force) {
            return $this->pdo;
        }

        // Circuit Breaker: se falhou recentemente, não espera novo timeout a cada requisição
        if (!$force && ($cachedErr = Cache::get('sankhya_oracle_circuit_open'))) {
            throw new \Exception("Conexão com o Oracle temporariamente suspensa por falha recente (circuit-breaker 120s): {$cachedErr}");
        }

        $tipo = ParametroSistema::getVal('SANKHYA_CONN_TIPO', 'DIRETO');
        $port = ParametroSistema::getVal('SANKHYA_DB_PORT', '1521');
        $serviceName = ParametroSistema::getVal('SANKHYA_DB_NAME', 'XE');
        $user = ParametroSistema::getVal('SANKHYA_DB_USER', 'sankhya');
        $encryptedPass = ParametroSistema::getVal('SANKHYA_DB_PASS');

        // Resolve Host: if SSH tunnel mode, connect to localhost (127.0.0.1)
        if ($tipo === 'SSH_TUNNEL') {
            $host = '127.0.0.1';
        } else {
            $host = ParametroSistema::getVal('SANKHYA_DB_HOST', '127.0.0.1');
        }

        // Decrypt password
        $password = '';
        if ($encryptedPass) {
            try {
                $password = Crypt::decryptString($encryptedPass);
            } catch (\Exception $e) {
                Log::error("Sankhya Service - Failed to decrypt Oracle password: " . $e->getMessage());
                throw new \Exception("Erro de segurança: Não foi possível descriptografar a senha do banco do Sankhya.");
            }
        }

        if (empty($host) || empty($user) || empty($serviceName)) {
            throw new \Exception("Configurações do banco Sankhya incompletas no painel de Parâmetros.");
        }

        // Oracle PDO DSN format com timeouts TCP e de conexao explicitos para nao prender workers PHP-FPM
        $tns = "(DESCRIPTION=(CONNECT_TIMEOUT=3)(TRANSPORT_CONNECT_TIMEOUT=3)(RETRY_COUNT=0)(ADDRESS=(PROTOCOL=TCP)(HOST={$host})(PORT={$port}))(CONNECT_DATA=(SERVICE_NAME={$serviceName})))";
        $dsn = "oci:dbname={$tns};charset=UTF8";

        try {
            $this->pdo = new \PDO($dsn, $user, $password, [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                \PDO::ATTR_TIMEOUT => 3, // Timeout fast
            ]);
            Cache::forget('sankhya_oracle_circuit_open');
        } catch (\PDOException $e) {
            Log::error("Sankhya Service - Connection failed: " . $e->getMessage());
            $rawMsg = $e->getMessage();
            Cache::put('sankhya_oracle_circuit_open', $rawMsg, 120);

            if (str_contains($rawMsg, 'ORA-01017')) {
                throw new \Exception("Falha de autenticação no Oracle (ORA-01017: Usuário ou senha inválidos). O servidor Oracle foi alcançado com sucesso, mas rejeitou o login. Verifique o campo 'Usuário do Banco' e digite a senha correta no campo 'Senha do Banco' nesta tela antes de testar ou sincronizar.");
            }
            if (str_contains($rawMsg, 'ORA-12170') || str_contains($rawMsg, 'ORA-12541') || str_contains($rawMsg, 'ORA-12543')) {
                throw new \Exception("Não foi possível alcançar o servidor Oracle ({$host}:{$port}). Verifique se o Host/IP e a Porta estão corretos e se a máquina permite conexões.");
            }
            if (str_contains($rawMsg, 'ORA-12514') || str_contains($rawMsg, 'ORA-12505')) {
                throw new \Exception("Serviço ou SID Oracle '{$serviceName}' não foi encontrado no servidor ({$host}). Verifique o 'Nome do Serviço / SID Oracle'.");
            }
            throw new \Exception("Falha na conexão com o banco Oracle do Sankhya: " . $rawMsg);
        }

        return $this->pdo;
    }

    /**
     * Test Oracle connectivity.
     *
     * @param bool $force Bypass circuit breaker
     * @return array
     */
    public function testConnection(bool $force = true): array
    {
        try {
            if ($force) {
                Cache::forget('sankhya_oracle_circuit_open');
                $this->pdo = null;
            }
            $conn = $this->connect($force);
            $stmt = $conn->query("SELECT 1 FROM DUAL");
            $result = $stmt->fetch();
            if ($result) {
                Cache::forget('sankhya_oracle_circuit_open');
                return ['success' => true, 'message' => 'Conexão efetuada com sucesso ao Oracle (Sankhya).'];
            }
            return ['success' => false, 'message' => 'Retorno inválido da consulta de teste do Oracle.'];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * SQL string for fetching Products with technical attributes, NCM, weight, and variable cost.
     */
    /**
     * SQL string for fetching Products with technical attributes, NCM, weight, and variable cost.
     */
    protected function getProductBaseSql(bool $withPrefix = true): string
    {
        $prefix = $withPrefix ? 'SANKHYA.' : '';
        return "SELECT 
            PRO.CODPROD,
            PRO.DESCRPROD,
            PRO.MARCA,
            PRO.AD_BASE              AS BASE,
            PRO.AD_BASECV            AS BASE_LOJAVIRTUAL,
            PRO.AD_DESCLONGALV       AS DESC_LONGA,
            PRO.AD_DESCTECNICALV     AS DESC_TECNICA,
            PRO.AD_DESCRICAOINT      AS DESC_INTERNA,
            PRO.NOMEPRDLV            AS DES_LOJAVIRTUAL,
            PRO.AD_INDICACAO         AS INDICADO,
            PRO.AD_PRATIVO           AS PRICP_ATIVO,
            PRO.AD_APLICACAO || ' ' || PRO.AD_TIPOMED AS APLICACAO,
            PRO.PESOBRUTO, 
            PRO.PESOLIQ              AS PESOLIQ,
            PRO.MARGLUCRO, 
            PRO.NCM,
            PRO.ATIVO,
            (SELECT MAX(CUS.CUSVARIAVEL) KEEP (DENSE_RANK LAST ORDER BY CUS.DTATUAL) 
               FROM {$prefix}TGFCUS CUS 
              WHERE CUS.CODPROD = PRO.CODPROD) AS CUSTO_VARIAVEL
        FROM {$prefix}TGFPRO PRO";
    }

    /**
     * Fetch all active products from Sankhya Oracle with fallback queries.
     */
    public function fetchProducts(): array
    {
        $conn = $this->connect();

        // 1. Full query with SANKHYA. prefix
        try {
            $sql = $this->getProductBaseSql(true) . " WHERE PRO.ATIVO = 'S' AND PRO.USOPROD <> 'I'";
            return $conn->query($sql)->fetchAll();
        } catch (\PDOException $e1) {
            Log::warning("Sankhya Service - fetchProducts Attempt 1 (SANKHYA. prefix) failed: " . $e1->getMessage());
        }

        // 2. Full query without SANKHYA. prefix
        try {
            $sql = $this->getProductBaseSql(false) . " WHERE PRO.ATIVO = 'S' AND PRO.USOPROD <> 'I'";
            return $conn->query($sql)->fetchAll();
        } catch (\PDOException $e2) {
            Log::warning("Sankhya Service - fetchProducts Attempt 2 (no prefix) failed: " . $e2->getMessage());
        }

        // 3. Basic standard columns with SANKHYA. prefix
        try {
            $sql = "SELECT CODPROD, DESCRPROD, MARCA, PESOBRUTO, PESOLIQ, MARGLUCRO, NCM, ATIVO FROM SANKHYA.TGFPRO WHERE ATIVO = 'S' AND USOPROD <> 'I'";
            return $conn->query($sql)->fetchAll();
        } catch (\PDOException $e3) {
            Log::warning("Sankhya Service - fetchProducts Attempt 3 (basic SANKHYA.) failed: " . $e3->getMessage());
        }

        // 4. Basic standard columns without prefix
        $sql = "SELECT CODPROD, DESCRPROD, MARCA, PESOBRUTO, PESOLIQ, MARGLUCRO, NCM, ATIVO FROM TGFPRO WHERE ATIVO = 'S' AND USOPROD <> 'I'";
        return $conn->query($sql)->fetchAll();
    }

    /**
     * Save/update a local Produto model record from an Oracle result row.
     */
    /**
     * Clean and ensure UTF-8 encoding for database string fields.
     */
    protected function cleanStr($val): ?string
    {
        if ($val === null) return null;
        $str = (string)$val;
        if (!mb_check_encoding($str, 'UTF-8')) {
            $str = mb_convert_encoding($str, 'UTF-8', ['Windows-1252', 'ISO-8859-1']);
        }
        return trim($str);
    }

    public function saveProductFromRow(array $row): Produto
    {
        $descricao = $this->cleanStr($row['DESCRPROD'] ?? $row['descrprod'] ?? $row['DESC_INTERNA'] ?? $row['desc_interna'] ?? '');

        return Produto::updateOrCreate(
            ['codigo_sankhya' => (string)($row['CODPROD'] ?? $row['codprod'])],
            [
                'descricao'         => $descricao,
                'marca'             => $this->cleanStr($row['MARCA'] ?? $row['marca'] ?? null),
                'base'              => $this->cleanStr($row['BASE'] ?? $row['base'] ?? null),
                'base_loja_virtual' => $this->cleanStr($row['BASE_LOJAVIRTUAL'] ?? $row['base_lojavirtual'] ?? null),
                'descricao_longa'   => $this->cleanStr($row['DESC_LONGA'] ?? $row['desc_longa'] ?? null),
                'descricao_tecnica' => $this->cleanStr($row['DESC_TECNICA'] ?? $row['desc_tecnica'] ?? null),
                'descricao_interna' => $this->cleanStr($row['DESC_INTERNA'] ?? $row['desc_interna'] ?? null),
                'nome_loja_virtual' => $this->cleanStr($row['DES_LOJAVIRTUAL'] ?? $row['des_lojavirtual'] ?? null),
                'indicacao'         => $this->cleanStr($row['INDICADO'] ?? $row['indicado'] ?? null),
                'principio_ativo'   => $this->cleanStr($row['PRICP_ATIVO'] ?? $row['pricp_ativo'] ?? null),
                'aplicacao'         => $this->cleanStr($row['APLICACAO'] ?? $row['aplicacao'] ?? null),
                'peso_bruto'        => isset($row['PESOBRUTO']) ? (float)$row['PESOBRUTO'] : null,
                'peso_liquido'      => isset($row['PESOLIQ']) ? (float)$row['PESOLIQ'] : null,
                'margem_lucro'      => isset($row['MARGLUCRO']) ? (float)$row['MARGLUCRO'] : null,
                'custo_variavel'    => isset($row['CUSTO_VARIAVEL']) ? (float)$row['CUSTO_VARIAVEL'] : null,
                'ncm'               => $this->cleanStr($row['NCM'] ?? $row['ncm'] ?? null),
                'unidade'           => 'UN',
                'ativo'             => ($row['ATIVO'] ?? 'S') === 'S',
            ]
        );
    }

    /**
     * Sync single Product on demand.
     */
    public function syncProductByCode(string $code): ?Produto
    {
        try {
            $conn = $this->connect();
            try {
                $sql = $this->getProductBaseSql(true) . " WHERE PRO.CODPROD = :code";
                $stmt = $conn->prepare($sql);
                $stmt->execute(['code' => $code]);
                $row = $stmt->fetch();
            } catch (\PDOException $e1) {
                $sql = $this->getProductBaseSql(false) . " WHERE PRO.CODPROD = :code";
                $stmt = $conn->prepare($sql);
                $stmt->execute(['code' => $code]);
                $row = $stmt->fetch();
            }

            if (!$row) {
                return null;
            }

            return $this->saveProductFromRow($row);
        } catch (\Exception $e) {
            Log::error("Sankhya Service - Failed to sync product {$code}: " . $e->getMessage());
            return null;
        }
    }

    /**
     * SQL string for fetching Partners joined with TSIEND, TSIBAI, TSICID and multi-sellers.
     */
    /**
     * SQL string for fetching Partners joined with TSIEND, TSIBAI, TSICID and multi-sellers.
     */
    protected function getPartnerBaseSql(bool $withPrefix = true, string $codTabSelect = 'REG.CODTAB AS CODTAB_REGIAO, PAR.CODTAB AS CODTAB_PARC'): string
    {
        $prefix = $withPrefix ? 'SANKHYA.' : '';
        return "SELECT 
            PAR.CODPARC,
            PAR.CODVEND               AS VENDEDOR_1,
            PAR.AD_AGLUTINA           AS VENDEDOR_2,
            PAR.AD_AGLUTINA2          AS VENDEDOR_3,
            PAR.AD_AGLUTINA3          AS VENDEDOR_4,
            PAR.AD_AGLUTINA4          AS VENDEDOR_5,
            PAR.AD_VENDTLMKT          AS VENDEDOR_6,
            PAR.NOMEPARC              AS NOME_FANTASIA,
            PAR.RAZAOSOCIAL,
            PAR.CGC_CPF,
            PAR.IDENTINSCESTAD        AS INSCRICAO_ESTADUAL,
            PAR.TIPPESSOA,
            PAR.CODREG                AS REGIAO_ID,
            PAR.AD_CARTLIVRE          AS CARTEIRA_LIVRE,
            {$codTabSelect},
            PAR.NUMEND                AS NUMERO,
            PAR.CEP,
            PAR.TELEFONE,
            PAR.EMAIL,
            PAR.OBSERVACOES,
            END.NOMEEND               AS LOGRADOURO,
            BAI.NOMEBAI               AS BAIRRO,
            CID.NOMECID               AS CIDADE,
            COALESCE(UFS.UF, TO_CHAR(CID.UF)) AS UF
        FROM {$prefix}TGFPAR PAR
        LEFT JOIN {$prefix}TSIREG REG ON PAR.CODREG = REG.CODREG
        LEFT JOIN {$prefix}TSIEND END ON PAR.CODEND = END.CODEND
        LEFT JOIN {$prefix}TSIBAI BAI ON PAR.CODBAI = BAI.CODBAI
        LEFT JOIN {$prefix}TSICID CID ON PAR.CODCID = CID.CODCID
        LEFT JOIN {$prefix}TSIUFS UFS ON CID.UF = UFS.CODUF";
    }

    /**
     * Fetch all active clients (partners) from Sankhya Oracle with fallback queries.
     */
    public function fetchPartners(): array
    {
        $conn = $this->connect();

        $strategies = [
            ['prefix' => true,  'col' => 'REG.CODTAB AS CODTAB_REGIAO, PAR.CODTAB AS CODTAB_PARC', 'desc' => 'TSIREG.CODTAB + TGFPAR.CODTAB (prefix)'],
            ['prefix' => false, 'col' => 'REG.CODTAB AS CODTAB_REGIAO, PAR.CODTAB AS CODTAB_PARC', 'desc' => 'TSIREG.CODTAB + TGFPAR.CODTAB (no prefix)'],
            ['prefix' => true,  'col' => 'REG.AD_CODTAB AS CODTAB_REGIAO, PAR.CODTAB AS CODTAB_PARC', 'desc' => 'TSIREG.AD_CODTAB + TGFPAR.CODTAB (prefix)'],
            ['prefix' => false, 'col' => 'REG.AD_CODTAB AS CODTAB_REGIAO, PAR.CODTAB AS CODTAB_PARC', 'desc' => 'TSIREG.AD_CODTAB + TGFPAR.CODTAB (no prefix)'],
            ['prefix' => true,  'col' => 'PAR.CODTAB AS CODTAB_PARC, NULL AS CODTAB_REGIAO', 'desc' => 'TGFPAR.CODTAB only (prefix)'],
            ['prefix' => false, 'col' => 'PAR.CODTAB AS CODTAB_PARC, NULL AS CODTAB_REGIAO', 'desc' => 'TGFPAR.CODTAB only (no prefix)'],
        ];

        $cachedIdx = Cache::get('sankhya_fetch_partners_strategy_idx');
        $orderedIndices = array_keys($strategies);
        if ($cachedIdx !== null && isset($strategies[$cachedIdx])) {
            $orderedIndices = array_unique(array_merge([$cachedIdx], $orderedIndices));
        }

        foreach ($orderedIndices as $idx) {
            $strat = $strategies[$idx];
            try {
                $sql = $this->getPartnerBaseSql($strat['prefix'], $strat['col']) . " WHERE PAR.CLIENTE = 'S' AND PAR.ATIVO = 'S'";
                $rows = $conn->query($sql)->fetchAll();
                Cache::put('sankhya_fetch_partners_strategy_idx', $idx, now()->addDays(7));
                return $rows;
            } catch (\PDOException $e) {
                if ($cachedIdx === $idx) {
                    Cache::forget('sankhya_fetch_partners_strategy_idx');
                }
                Log::warning("Sankhya Service - fetchPartners [{$strat['desc']}] failed: " . $e->getMessage());
            }
        }

        // Intermediary fallback: TGFPAR + TSIREG (com vendedores e carteira livre)
        $sellerCols = "PAR.CODPARC, PAR.CODVEND AS VENDEDOR_1, PAR.AD_AGLUTINA AS VENDEDOR_2, PAR.AD_AGLUTINA2 AS VENDEDOR_3, PAR.AD_AGLUTINA3 AS VENDEDOR_4, PAR.AD_AGLUTINA4 AS VENDEDOR_5, PAR.AD_VENDTLMKT AS VENDEDOR_6, PAR.AD_CARTLIVRE AS CARTEIRA_LIVRE, PAR.NOMEPARC AS NOME_FANTASIA, PAR.RAZAOSOCIAL, PAR.CGC_CPF, PAR.TELEFONE, PAR.EMAIL, PAR.ATIVO, PAR.CODREG AS REGIAO_ID, REG.CODTAB AS CODTAB_REGIAO";
        try {
            $sql = "SELECT {$sellerCols} FROM SANKHYA.TGFPAR PAR LEFT JOIN SANKHYA.TSIREG REG ON PAR.CODREG = REG.CODREG WHERE PAR.CLIENTE = 'S' AND PAR.ATIVO = 'S'";
            return $conn->query($sql)->fetchAll();
        } catch (\PDOException $eDirect) {
            try {
                $sql = "SELECT {$sellerCols} FROM TGFPAR PAR LEFT JOIN TSIREG REG ON PAR.CODREG = REG.CODREG WHERE PAR.CLIENTE = 'S' AND PAR.ATIVO = 'S'";
                return $conn->query($sql)->fetchAll();
            } catch (\PDOException $eDirect2) {
                Log::warning("Sankhya Service - fetchPartners intermediary TSIREG fallback failed: " . $eDirect2->getMessage());
            }
        }

        // Minimal fallback
        try {
            $sql = "SELECT CODPARC, CODVEND AS VENDEDOR_1, AD_AGLUTINA AS VENDEDOR_2, AD_AGLUTINA2 AS VENDEDOR_3, AD_AGLUTINA3 AS VENDEDOR_4, AD_AGLUTINA4 AS VENDEDOR_5, AD_VENDTLMKT AS VENDEDOR_6, AD_CARTLIVRE AS CARTEIRA_LIVRE, NOMEPARC AS NOME_FANTASIA, RAZAOSOCIAL, CGC_CPF, TELEFONE, EMAIL, ATIVO FROM SANKHYA.TGFPAR WHERE CLIENTE = 'S' AND ATIVO = 'S'";
            return $conn->query($sql)->fetchAll();
        } catch (\PDOException $e3) {
            Log::warning("Sankhya Service - fetchPartners Attempt basic with prefix failed: " . $e3->getMessage());
        }

        try {
            $sql = "SELECT CODPARC, CODVEND AS VENDEDOR_1, AD_AGLUTINA AS VENDEDOR_2, AD_AGLUTINA2 AS VENDEDOR_3, AD_AGLUTINA3 AS VENDEDOR_4, AD_AGLUTINA4 AS VENDEDOR_5, AD_VENDTLMKT AS VENDEDOR_6, AD_CARTLIVRE AS CARTEIRA_LIVRE, NOMEPARC AS NOME_FANTASIA, RAZAOSOCIAL, CGC_CPF, TELEFONE, EMAIL, ATIVO FROM TGFPAR WHERE CLIENTE = 'S' AND ATIVO = 'S'";
            return $conn->query($sql)->fetchAll();
        } catch (\PDOException $e4) {
            Log::warning("Sankhya Service - fetchPartners Attempt basic no prefix failed: " . $e4->getMessage());
        }

        $sql = "SELECT CODPARC, CODVEND AS VENDEDOR_1, AD_AGLUTINA AS VENDEDOR_2, AD_AGLUTINA2 AS VENDEDOR_3, AD_AGLUTINA3 AS VENDEDOR_4, AD_AGLUTINA4 AS VENDEDOR_5, AD_VENDTLMKT AS VENDEDOR_6, AD_CARTLIVRE AS CARTEIRA_LIVRE, NOMEPARC AS NOME_FANTASIA, RAZAOSOCIAL, CGC_CPF, TELEFONE, EMAIL, ATIVO FROM TGFPAR WHERE CLIENTE = 'S' AND ATIVO = 'S'";
        return $conn->query($sql)->fetchAll();
    }

    /**
     * Fetch all active representatives (sellers) from Sankhya Oracle with fallbacks.
     */
    public function fetchRepresentatives(): array
    {
        $conn = $this->connect();

        try {
            return $conn->query("SELECT CODVEND, APELIDO, EMAIL, TIPVEND, AD_TELEFONE AS TELEFONE FROM SANKHYA.TGFVEN WHERE TRIM(UPPER(ATIVO)) = 'S' AND TRIM(UPPER(AD_ATVCOT)) = 'S'")->fetchAll();
        } catch (\PDOException $e1) {
            try {
                return $conn->query("SELECT CODVEND, APELIDO, EMAIL, TIPVEND, AD_TELEFONE AS TELEFONE FROM TGFVEN WHERE TRIM(UPPER(ATIVO)) = 'S' AND TRIM(UPPER(AD_ATVCOT)) = 'S'")->fetchAll();
            } catch (\PDOException $e2) {
                try {
                    return $conn->query("SELECT CODVEND, APELIDO, EMAIL, TIPVEND FROM SANKHYA.TGFVEN WHERE TRIM(UPPER(ATIVO)) = 'S' AND TRIM(UPPER(AD_ATVCOT)) = 'S'")->fetchAll();
                } catch (\PDOException $e3) {
                    try {
                        return $conn->query("SELECT CODVEND, APELIDO, EMAIL, TIPVEND FROM TGFVEN WHERE TRIM(UPPER(ATIVO)) = 'S' AND TRIM(UPPER(AD_ATVCOT)) = 'S'")->fetchAll();
                    } catch (\PDOException $e4) {
                        return $conn->query("SELECT CODVEND, APELIDO, EMAIL FROM SANKHYA.TGFVEN WHERE TRIM(UPPER(ATIVO)) = 'S' AND TRIM(UPPER(AD_ATVCOT)) = 'S'")->fetchAll();
                    }
                }
            }
        }
    }

    protected static ?array $parceirosTableColumns = null;

    /**
     * Garante que colunas críticas adicionadas por migrations existam na tabela parceiros.
     */
    public function ensurePartnerColumnsExist(): void
    {
        static $ensured = false;
        if ($ensured) return;
        $ensured = true;

        try {
            if (!Schema::hasColumn('parceiros', 'vendedor_6_codigo')) {
                Schema::table('parceiros', function (\Illuminate\Database\Schema\Blueprint $table) {
                    $table->string('vendedor_6_codigo', 50)->nullable()->index();
                });
            }
        } catch (\Throwable $t) {
            Log::warning("Não foi possível auto-criar vendedor_6_codigo: " . $t->getMessage());
        }

        try {
            if (!Schema::hasColumn('parceiros', 'carteira_livre')) {
                Schema::table('parceiros', function (\Illuminate\Database\Schema\Blueprint $table) {
                    $table->boolean('carteira_livre')->default(false)->index();
                });
            }
        } catch (\Throwable $t) {
            Log::warning("Não foi possível auto-criar carteira_livre: " . $t->getMessage());
        }

        try {
            if (!Schema::hasColumn('parceiros', 'codigo_tabela_preco')) {
                Schema::table('parceiros', function (\Illuminate\Database\Schema\Blueprint $table) {
                    $table->string('codigo_tabela_preco', 50)->nullable()->index();
                });
            }
        } catch (\Throwable $t) {
            Log::warning("Não foi possível auto-criar codigo_tabela_preco: " . $t->getMessage());
        }
    }

    /**
     * Retorna a lista real de colunas existentes na tabela parceiros.
     */
    public function getParceirosColumns(): array
    {
        if (static::$parceirosTableColumns === null) {
            $this->ensurePartnerColumnsExist();
            try {
                static::$parceirosTableColumns = Schema::getColumnListing('parceiros');
            } catch (\Throwable $t) {
                static::$parceirosTableColumns = [];
            }
        }
        return static::$parceirosTableColumns;
    }

    /**
     * Save/update a local Parceiro model record from an Oracle result row.
     */
    public function savePartnerFromRow(array $row): Parceiro
    {
        $cleanCnpj = preg_replace('/[^0-9]/', '', $row['CGC_CPF'] ?? $row['cgc_cpf'] ?? '');
        $cleanCep = preg_replace('/[^0-9]/', '', $row['CEP'] ?? $row['cep'] ?? '');

        $logradouro = $this->cleanStr($row['LOGRADOURO'] ?? $row['logradouro'] ?? null);
        $numero = $this->cleanStr($row['NUMERO'] ?? $row['numero'] ?? null);
        $bairro = $this->cleanStr($row['BAIRRO'] ?? $row['bairro'] ?? null);
        $cidade = $this->cleanStr($row['CIDADE'] ?? $row['cidade'] ?? null);
        $uf = \App\Models\Parceiro::normalizeUf($row['UF'] ?? $row['uf'] ?? null, $cidade);

        $razaoSocial = $this->cleanStr($row['RAZAOSOCIAL'] ?? $row['razaosocial'] ?? $row['NOME_FANTASIA'] ?? $row['NOMEPARC'] ?? '');
        $nomeFantasia = $this->cleanStr($row['NOME_FANTASIA'] ?? $row['nome_fantasia'] ?? $row['NOMEPARC'] ?? '');

        if (!\App\Services\PartnerImportService::isValidPartnerName($razaoSocial)) {
            if (\App\Services\PartnerImportService::isValidPartnerName($nomeFantasia)) {
                $razaoSocial = $nomeFantasia;
            } elseif (!empty($row['NOMEPARC']) && \App\Services\PartnerImportService::isValidPartnerName($row['NOMEPARC'])) {
                $razaoSocial = trim((string)$row['NOMEPARC']);
            } else {
                $codFallback = trim((string)($row['CODPARC'] ?? $row['codparc'] ?? ''));
                $razaoSocial = !empty($razaoSocial) ? $razaoSocial : "Cliente #{$codFallback}";
            }
        }

        $enderecoConcatenado = implode(' - ', array_filter([
            trim(($logradouro ?: '') . ($numero ? ', ' . $numero : '')),
            $bairro,
            trim(($cidade ?: '') . ($uf ? '/' . $uf : '')),
        ]));

        $rawCodTabRegiao = $row['CODTAB_REGIAO'] ?? $row['codtab_regiao'] ?? null;
        $rawCodTabParc = $row['CODTAB_PARC'] ?? $row['codtab_parc'] ?? $row['CODTAB'] ?? $row['codtab'] ?? null;
        $resolvedCodTab = ($rawCodTabRegiao !== null && trim((string)$rawCodTabRegiao) !== '')
            ? trim((string)$rawCodTabRegiao)
            : (($rawCodTabParc !== null && trim((string)$rawCodTabParc) !== '') ? trim((string)$rawCodTabParc) : null);

        $cleanVendor = function ($val) {
            if ($val === null || $val === '') return null;
            $str = trim((string)$val);
            if ($str === '' || $str === '0' || $str === '00' || $str === '000') return null;
            return $str;
        };

        $vend1 = $cleanVendor($row['VENDEDOR_1'] ?? $row['vendedor_1'] ?? $row['CODVEND'] ?? $row['codvend'] ?? null);
        $vend2 = $cleanVendor($row['VENDEDOR_2'] ?? $row['vendedor_2'] ?? $row['AD_AGLUTINA'] ?? $row['ad_aglutina'] ?? null);
        $vend3 = $cleanVendor($row['VENDEDOR_3'] ?? $row['vendedor_3'] ?? $row['AD_AGLUTINA2'] ?? $row['ad_aglutina2'] ?? null);
        $vend4 = $cleanVendor($row['VENDEDOR_4'] ?? $row['vendedor_4'] ?? $row['AD_AGLUTINA3'] ?? $row['ad_aglutina3'] ?? null);
        $vend5 = $cleanVendor($row['VENDEDOR_5'] ?? $row['vendedor_5'] ?? $row['AD_AGLUTINA4'] ?? $row['ad_aglutina4'] ?? null);
        $vend6 = $cleanVendor($row['VENDEDOR_6'] ?? $row['vendedor_6'] ?? $row['AD_VENDTLMKT'] ?? $row['ad_vendtlmkt'] ?? null);

        $attributes = [
            'razao_social'        => $razaoSocial,
            'nome_fantasia'       => $nomeFantasia ?: $razaoSocial,
            'cnpj'                => $cleanCnpj ?: null,
            'inscricao_estadual'  => $this->cleanStr($row['INSCRICAO_ESTADUAL'] ?? $row['inscricao_estadual'] ?? null),
            'tipo_pessoa'         => $this->cleanStr($row['TIPPESSOA'] ?? $row['tippessoa'] ?? null),
            'codigo_regiao'       => isset($row['REGIAO_ID']) ? (string)$row['REGIAO_ID'] : (isset($row['regiao_id']) ? (string)$row['regiao_id'] : null),
            'codigo_tabela_preco' => $resolvedCodTab,
            'carteira_livre'      => (isset($row['CARTEIRA_LIVRE']) && strtoupper(trim((string)$row['CARTEIRA_LIVRE'])) === 'S')
                || (isset($row['carteira_livre']) && (strtoupper(trim((string)$row['carteira_livre'])) === 'S' || $row['carteira_livre'] === true || $row['carteira_livre'] === 1 || $row['carteira_livre'] === '1'))
                || (isset($row['AD_CARTLIVRE']) && strtoupper(trim((string)$row['AD_CARTLIVRE'])) === 'S')
                || (isset($row['ad_cartlivre']) && strtoupper(trim((string)$row['ad_cartlivre'])) === 'S'),
            'vendedor_1_codigo'   => $vend1,
            'vendedor_2_codigo'   => $vend2,
            'vendedor_3_codigo'   => $vend3,
            'vendedor_4_codigo'   => $vend4,
            'vendedor_5_codigo'   => $vend5,
            'vendedor_6_codigo'   => $vend6,
            'telefone'            => $this->cleanStr($row['TELEFONE'] ?? $row['telefone'] ?? null),
            'email'               => $this->cleanStr($row['EMAIL'] ?? $row['email'] ?? null),
            'endereco'            => $enderecoConcatenado ?: null,
            'logradouro'          => $logradouro,
            'numero'              => $numero,
            'bairro'              => $bairro,
            'cidade'              => $cidade,
            'uf'                  => $uf,
            'cep'                 => $cleanCep ?: null,
            'observacoes'         => $this->cleanStr($row['OBSERVACOES'] ?? $row['observacoes'] ?? null),
            'ativo'               => true,
        ];

        // Filtra para garantir que apenas colunas que realmente existem na tabela sejam inseridas/atualizadas
        $existingCols = $this->getParceirosColumns();
        if (!empty($existingCols)) {
            $attributes = array_intersect_key($attributes, array_flip($existingCols));
        }

        return Parceiro::updateOrCreate(
            ['codigo_sankhya' => (string)($row['CODPARC'] ?? $row['codparc'])],
            $attributes
        );
    }

    /**
     * Reprocess existing local partners to normalize numeric UFs and concatenated addresses.
     */
    public function reprocessExistingPartnersUf(): int
    {
        $updated = 0;
        $partners = Parceiro::all();
        foreach ($partners as $partner) {
            $normalizedUf = Parceiro::normalizeUf($partner->uf, $partner->cidade);
            $needsUpdate = false;

            if ($partner->uf !== $normalizedUf) {
                $partner->uf = $normalizedUf;
                $needsUpdate = true;
            }

            if ($partner->cidade && strtoupper(trim($partner->cidade)) === 'UBERLANDIA' && $partner->uf !== 'MG') {
                $partner->uf = 'MG';
                $needsUpdate = true;
            }

            // Fix addresses with '/2' or '- 2'
            if (!empty($partner->endereco) && (strpos($partner->endereco, '/2') !== false || strpos($partner->endereco, '- 2') !== false)) {
                $partner->endereco = preg_replace('/(\b[A-Za-zÀ-ÿ\s]+)[\/\-]\s*2\b/i', '$1/MG', $partner->endereco);
                $needsUpdate = true;
            }

            if ($needsUpdate) {
                $partner->save();
                $updated++;
            }
        }
        return $updated;
    }

    /**
     * Busca diretamente a tabela de preços (CODTAB) da região vinculada ao parceiro na TSIREG.
     * Consulta estritamente focada em TGFPAR.CODREG = TSIREG.CODREG para máxima confiabilidade.
     */
    public function fetchRegionPriceTableForPartner(string $codParc): ?string
    {
        try {
            $conn = $this->connect();
            
            $queries = [
                "SELECT REG.CODTAB FROM SANKHYA.TGFPAR PAR JOIN SANKHYA.TSIREG REG ON PAR.CODREG = REG.CODREG WHERE PAR.CODPARC = :code",
                "SELECT REG.CODTAB FROM TGFPAR PAR JOIN TSIREG REG ON PAR.CODREG = REG.CODREG WHERE PAR.CODPARC = :code",
                "SELECT CODTAB FROM SANKHYA.TSIREG WHERE CODREG = (SELECT CODREG FROM SANKHYA.TGFPAR WHERE CODPARC = :code)",
                "SELECT CODTAB FROM TSIREG WHERE CODREG = (SELECT CODREG FROM TGFPAR WHERE CODPARC = :code)",
                // Fallback para REG.AD_CODTAB
                "SELECT REG.AD_CODTAB FROM SANKHYA.TGFPAR PAR JOIN SANKHYA.TSIREG REG ON PAR.CODREG = REG.CODREG WHERE PAR.CODPARC = :code",
                "SELECT REG.AD_CODTAB FROM TGFPAR PAR JOIN TSIREG REG ON PAR.CODREG = REG.CODREG WHERE PAR.CODPARC = :code",
            ];

            foreach ($queries as $sql) {
                try {
                    $stmt = $conn->prepare($sql);
                    $stmt->execute(['code' => $codParc]);
                    $val = $stmt->fetchColumn();
                    if ($val !== false && $val !== null && trim((string)$val) !== '') {
                        return trim((string)$val);
                    }
                } catch (\Throwable $e) {
                    // Tenta a próxima consulta
                }
            }

            return null;
        } catch (\Throwable $e) {
            Log::error("Sankhya Service - Failed to fetch TSIREG.CODTAB for partner {$codParc}: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Sincroniza em massa a tabela de preços (CODTAB) da região (TSIREG) para todos os parceiros.
     */
    public function syncAllPartnerRegionTables(): int
    {
        $conn = $this->connect();
        $queries = [
            "SELECT PAR.CODPARC, REG.CODTAB, PAR.CODREG FROM SANKHYA.TGFPAR PAR JOIN SANKHYA.TSIREG REG ON PAR.CODREG = REG.CODREG WHERE REG.CODTAB IS NOT NULL",
            "SELECT PAR.CODPARC, REG.CODTAB, PAR.CODREG FROM TGFPAR PAR JOIN TSIREG REG ON PAR.CODREG = REG.CODREG WHERE REG.CODTAB IS NOT NULL",
        ];

        $cachedRegIdx = Cache::get('sankhya_region_tables_strategy_idx');
        $orderedRegIndices = array_keys($queries);
        if ($cachedRegIdx !== null && isset($queries[$cachedRegIdx])) {
            $orderedRegIndices = array_unique(array_merge([$cachedRegIdx], $orderedRegIndices));
        }

        $rows = [];
        foreach ($orderedRegIndices as $idx) {
            $sql = $queries[$idx];
            try {
                $rows = $conn->query($sql)->fetchAll();
                if (!empty($rows)) {
                    Cache::put('sankhya_region_tables_strategy_idx', $idx, now()->addDays(7));
                    break;
                }
            } catch (\Throwable $e) {
                if ($cachedRegIdx === $idx) {
                    Cache::forget('sankhya_region_tables_strategy_idx');
                }
                Log::warning("syncAllPartnerRegionTables query failed: " . $e->getMessage());
            }
        }

        $count = 0;
        foreach ($rows as $row) {
            $codParc = (string)($row['CODPARC'] ?? $row['codparc']);
            $codTab = trim((string)($row['CODTAB'] ?? $row['codtab']));
            $codReg = isset($row['CODREG']) ? (string)$row['CODREG'] : (isset($row['codreg']) ? (string)$row['codreg'] : null);
            if ($codParc !== '' && $codTab !== '') {
                Parceiro::where('codigo_sankhya', $codParc)->update([
                    'codigo_tabela_preco' => $codTab,
                    'codigo_regiao' => $codReg,
                ]);
                $count++;
            }
        }
        return $count;
    }

    /**
     * Sincroniza em massa o status de Carteira Livre (AD_CARTLIVRE) para todos os parceiros.
     */
    public function syncAllPartnerCarteiraLivre(): int
    {
        $conn = $this->connect();
        $queries = [
            "SELECT CODPARC, AD_CARTLIVRE FROM SANKHYA.TGFPAR WHERE CLIENTE = 'S'",
            "SELECT CODPARC, AD_CARTLIVRE FROM TGFPAR WHERE CLIENTE = 'S'",
            "SELECT CODPARC, AD_CARTLIVRE FROM SANKHYA.TGFPAR",
            "SELECT CODPARC, AD_CARTLIVRE FROM TGFPAR",
        ];

        $rows = [];
        foreach ($queries as $sql) {
            try {
                $rows = $conn->query($sql)->fetchAll();
                if (!empty($rows)) break;
            } catch (\Throwable $e) {
                // Tenta próxima query
            }
        }

        if (empty($rows)) {
            return 0;
        }

        $livres = [];
        $naoLivres = [];

        foreach ($rows as $r) {
            $cod = trim((string)($r['CODPARC'] ?? $r['codparc'] ?? ''));
            if ($cod === '') continue;

            $val = strtoupper(trim((string)($r['AD_CARTLIVRE'] ?? $r['ad_cartlivre'] ?? '')));
            if ($val === 'S') {
                $livres[] = $cod;
                if (is_numeric($cod)) {
                    $livres[] = (string)((int)$cod);
                }
            } else {
                $naoLivres[] = $cod;
                if (is_numeric($cod)) {
                    $naoLivres[] = (string)((int)$cod);
                }
            }
        }

        $count = 0;
        if (!empty($livres)) {
            $chunks = array_chunk(array_values(array_unique($livres)), 500);
            foreach ($chunks as $chunk) {
                $count += Parceiro::whereIn('codigo_sankhya', $chunk)
                    ->where(function($q) {
                        $q->where('carteira_livre', false)->orWhereNull('carteira_livre');
                    })
                    ->update(['carteira_livre' => true]);
            }
        }

        if (!empty($naoLivres)) {
            $chunksN = array_chunk(array_values(array_unique($naoLivres)), 500);
            foreach ($chunksN as $chunk) {
                Parceiro::whereIn('codigo_sankhya', $chunk)
                    ->where('carteira_livre', true)
                    ->update(['carteira_livre' => false]);
            }
        }

        return $count;
    }

    /**
     * Sincroniza em massa e de forma ultrarrápida as carteiras de vendedores (Vendedores 1 a 6 e Carteira Livre)
     * diretamente da tabela TGFPAR do Sankhya para os clientes locais.
     *
     * @param string|null $specificCodParc Código Sankhya de um cliente específico (opcional)
     * @return array
     */
    public function syncAllPartnerSellers(?string $specificCodParc = null): array
    {
        // Garante que a coluna vendedor_6_codigo existe na tabela parceiros
        if (!\Illuminate\Support\Facades\Schema::hasColumn('parceiros', 'vendedor_6_codigo')) {
            try {
                \Illuminate\Support\Facades\Schema::table('parceiros', function (\Illuminate\Database\Schema\Blueprint $table) {
                    $table->string('vendedor_6_codigo', 50)->nullable()->after('vendedor_5_codigo')->index();
                });
            } catch (\Throwable $eCol) {
                Log::warning("Não foi possível criar vendedor_6_codigo automaticamente: " . $eCol->getMessage());
            }
        }

        $conn = $this->connect();
        
        $sellerSelectCols = "PAR.CODPARC, 
            PAR.CODVEND          AS VENDEDOR_1, 
            PAR.AD_AGLUTINA      AS VENDEDOR_2, 
            PAR.AD_AGLUTINA2     AS VENDEDOR_3, 
            PAR.AD_AGLUTINA3     AS VENDEDOR_4, 
            PAR.AD_AGLUTINA4     AS VENDEDOR_5, 
            PAR.AD_VENDTLMKT     AS VENDEDOR_6, 
            PAR.AD_CARTLIVRE     AS CARTEIRA_LIVRE";

        $whereClause = "WHERE PAR.CLIENTE = 'S'";
        $params = [];
        if (!empty($specificCodParc)) {
            $whereClause .= " AND PAR.CODPARC = :codparc";
            $params['codparc'] = trim((string)$specificCodParc);
        }

        $queries = [
            "SELECT {$sellerSelectCols} FROM SANKHYA.TGFPAR PAR {$whereClause}",
            "SELECT {$sellerSelectCols} FROM TGFPAR PAR {$whereClause}",
            // Fallback sem AD_VENDTLMKT se a coluna customizada não existir
            "SELECT PAR.CODPARC, PAR.CODVEND AS VENDEDOR_1, PAR.AD_AGLUTINA AS VENDEDOR_2, PAR.AD_AGLUTINA2 AS VENDEDOR_3, PAR.AD_AGLUTINA3 AS VENDEDOR_4, PAR.AD_AGLUTINA4 AS VENDEDOR_5, NULL AS VENDEDOR_6, PAR.AD_CARTLIVRE AS CARTEIRA_LIVRE FROM SANKHYA.TGFPAR PAR {$whereClause}",
            "SELECT PAR.CODPARC, PAR.CODVEND AS VENDEDOR_1, PAR.AD_AGLUTINA AS VENDEDOR_2, PAR.AD_AGLUTINA2 AS VENDEDOR_3, PAR.AD_AGLUTINA3 AS VENDEDOR_4, PAR.AD_AGLUTINA4 AS VENDEDOR_5, NULL AS VENDEDOR_6, PAR.AD_CARTLIVRE AS CARTEIRA_LIVRE FROM TGFPAR PAR {$whereClause}",
            // Fallback básico TGFPAR
            "SELECT PAR.CODPARC, PAR.CODVEND AS VENDEDOR_1, NULL AS VENDEDOR_2, NULL AS VENDEDOR_3, NULL AS VENDEDOR_4, NULL AS VENDEDOR_5, NULL AS VENDEDOR_6, NULL AS CARTEIRA_LIVRE FROM TGFPAR PAR {$whereClause}",
        ];

        $rows = [];
        $lastError = null;
        foreach ($queries as $sql) {
            try {
                if (!empty($params)) {
                    $stmt = $conn->prepare($sql);
                    $stmt->execute($params);
                    $rows = $stmt->fetchAll();
                } else {
                    $rows = $conn->query($sql)->fetchAll();
                }
                if ($rows !== false && count($rows) > 0) {
                    break;
                }
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
            }
        }

        if (empty($rows)) {
            return [
                'success' => false,
                'count' => 0,
                'total_oracle' => 0,
                'error' => $lastError ?: 'Nenhum registro de cliente retornado pelo Sankhya.',
            ];
        }

        $cleanVendor = function ($val) {
            if ($val === null || $val === '') return null;
            $str = trim((string)$val);
            if ($str === '' || $str === '0' || $str === '00' || $str === '000') return null;
            return $str;
        };

        $totalUpdated = 0;
        $chunks = array_chunk($rows, 250);

        foreach ($chunks as $chunk) {
            DB::beginTransaction();
            try {
                foreach ($chunk as $r) {
                    $codParc = trim((string)($r['CODPARC'] ?? $r['codparc'] ?? ''));
                    if ($codParc === '') continue;

                    $v1 = $cleanVendor($r['VENDEDOR_1'] ?? $r['vendedor_1'] ?? $r['CODVEND'] ?? $r['codvend'] ?? null);
                    $v2 = $cleanVendor($r['VENDEDOR_2'] ?? $r['vendedor_2'] ?? $r['AD_AGLUTINA'] ?? $r['ad_aglutina'] ?? null);
                    $v3 = $cleanVendor($r['VENDEDOR_3'] ?? $r['vendedor_3'] ?? $r['AD_AGLUTINA2'] ?? $r['ad_aglutina2'] ?? null);
                    $v4 = $cleanVendor($r['VENDEDOR_4'] ?? $r['vendedor_4'] ?? $r['AD_AGLUTINA3'] ?? $r['ad_aglutina3'] ?? null);
                    $v5 = $cleanVendor($r['VENDEDOR_5'] ?? $r['vendedor_5'] ?? $r['AD_AGLUTINA4'] ?? $r['ad_aglutina4'] ?? null);
                    $v6 = $cleanVendor($r['VENDEDOR_6'] ?? $r['vendedor_6'] ?? $r['AD_VENDTLMKT'] ?? $r['ad_vendtlmkt'] ?? null);

                    $rawCart = $r['CARTEIRA_LIVRE'] ?? $r['carteira_livre'] ?? $r['AD_CARTLIVRE'] ?? $r['ad_cartlivre'] ?? null;
                    $cartLivre = ($rawCart !== null && strtoupper(trim((string)$rawCart)) === 'S');

                    $updateData = [
                        'vendedor_1_codigo' => $v1,
                        'vendedor_2_codigo' => $v2,
                        'vendedor_3_codigo' => $v3,
                        'vendedor_4_codigo' => $v4,
                        'vendedor_5_codigo' => $v5,
                        'vendedor_6_codigo' => $v6,
                        'carteira_livre'    => $cartLivre,
                    ];

                    $existingCols = $this->getParceirosColumns();
                    if (!empty($existingCols)) {
                        $updateData = array_intersect_key($updateData, array_flip($existingCols));
                    }

                    $affected = Parceiro::where('codigo_sankhya', $codParc)->update($updateData);
                    if ($affected) {
                        $totalUpdated++;
                    }
                }
                DB::commit();
            } catch (\Throwable $eChunk) {
                DB::rollBack();
                Log::warning("Sankhya Database Service - syncAllPartnerSellers chunk error: " . $eChunk->getMessage());
            }
        }

        return [
            'success' => true,
            'count' => $totalUpdated,
            'total_oracle' => count($rows),
            'amostra' => array_slice($rows, 0, 5),
        ];
    }

    /**
     * Sincroniza diretamente o campo AD_VENDTLMKT (Vendedor Telemarketing / Vendedor 6) de todos os clientes do Sankhya.
     *
     * @return array
     */
    public function syncAllPartnerTelemarketing(): array
    {
        // Garante que a coluna vendedor_6_codigo existe na tabela parceiros
        if (!\Illuminate\Support\Facades\Schema::hasColumn('parceiros', 'vendedor_6_codigo')) {
            try {
                \Illuminate\Support\Facades\Schema::table('parceiros', function (\Illuminate\Database\Schema\Blueprint $table) {
                    $table->string('vendedor_6_codigo', 50)->nullable()->after('vendedor_5_codigo')->index();
                });
            } catch (\Throwable $eCol) {
                Log::warning("Não foi possível criar vendedor_6_codigo automaticamente: " . $eCol->getMessage());
            }
        }

        $conn = $this->connect();
        $queries = [
            "SELECT CODPARC, AD_VENDTLMKT FROM SANKHYA.TGFPAR WHERE AD_VENDTLMKT IS NOT NULL",
            "SELECT CODPARC, AD_VENDTLMKT FROM TGFPAR WHERE AD_VENDTLMKT IS NOT NULL",
            "SELECT CODPARC, AD_VENDTLMKT FROM SANKHYA.TGFPAR",
            "SELECT CODPARC, AD_VENDTLMKT FROM TGFPAR",
        ];

        $rows = [];
        $lastError = null;
        foreach ($queries as $sql) {
            try {
                $rows = $conn->query($sql)->fetchAll();
                if (!empty($rows)) break;
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
            }
        }

        if (empty($rows)) {
            // Diagnóstico de colunas na TGFPAR do Oracle
            $colunasSugeridas = [];
            try {
                $stmtCols = $conn->query("SELECT COLUMN_NAME FROM ALL_TAB_COLUMNS WHERE TABLE_NAME = 'TGFPAR' AND (COLUMN_NAME LIKE '%TLMKT%' OR COLUMN_NAME LIKE '%TELE%' OR COLUMN_NAME LIKE '%VEND%')");
                $colunasSugeridas = $stmtCols->fetchAll(\PDO::FETCH_COLUMN);
            } catch (\Throwable $eCols) {
                // Ignore
            }

            return [
                'success' => false,
                'count' => 0,
                'total_oracle' => 0,
                'error' => $lastError,
                'sugestoes' => $colunasSugeridas,
            ];
        }

        $count = 0;
        foreach ($rows as $r) {
            $codParc = trim((string)($r['CODPARC'] ?? $r['codparc'] ?? ''));
            $codVend = trim((string)($r['AD_VENDTLMKT'] ?? $r['ad_vendtlmkt'] ?? ''));

            if ($codParc !== '' && $codVend !== '') {
                $affected = Parceiro::where('codigo_sankhya', $codParc)
                    ->update(['vendedor_6_codigo' => $codVend]);
                if ($affected) {
                    $count++;
                }
            }
        }

        return [
            'success' => true,
            'count' => $count,
            'total_oracle' => count($rows),
            'amostra' => array_slice($rows, 0, 5),
        ];
    }

    /**
     * Sync single Partner (Client) on demand.
     */
    public function syncPartnerByCode(string $code): ?Parceiro
    {
        try {
            $conn = $this->connect();
            $strategies = [
                ['prefix' => true,  'col' => 'REG.CODTAB AS CODTAB_REGIAO, PAR.CODTAB AS CODTAB_PARC'],
                ['prefix' => false, 'col' => 'REG.CODTAB AS CODTAB_REGIAO, PAR.CODTAB AS CODTAB_PARC'],
                ['prefix' => true,  'col' => 'REG.AD_CODTAB AS CODTAB_REGIAO, PAR.CODTAB AS CODTAB_PARC'],
                ['prefix' => false, 'col' => 'REG.AD_CODTAB AS CODTAB_REGIAO, PAR.CODTAB AS CODTAB_PARC'],
                ['prefix' => true,  'col' => 'PAR.CODTAB AS CODTAB_PARC, NULL AS CODTAB_REGIAO'],
                ['prefix' => false, 'col' => 'PAR.CODTAB AS CODTAB_PARC, NULL AS CODTAB_REGIAO'],
            ];

            $partner = null;
            foreach ($strategies as $strat) {
                try {
                    $sql = $this->getPartnerBaseSql($strat['prefix'], $strat['col']) . " WHERE PAR.CODPARC = :code";
                    $stmt = $conn->prepare($sql);
                    $stmt->execute(['code' => $code]);
                    $row = $stmt->fetch();
                    if ($row) {
                        $partner = $this->savePartnerFromRow($row);
                        break;
                    }
                } catch (\Throwable $e) {
                    // Try next strategy
                }
            }

            // Garantia direta: consulta TSIREG.CODTAB via SQL dedicado
            $directTab = $this->fetchRegionPriceTableForPartner($code);
            if (!empty($directTab)) {
                $pModel = $partner ?: Parceiro::where('codigo_sankhya', $code)->first();
                if ($pModel) {
                    $pModel->update(['codigo_tabela_preco' => $directTab]);
                    $pModel->refresh();
                    return $pModel;
                }
            }

            return $partner;
        } catch (\Exception $e) {
            Log::error("Sankhya Service - Failed to sync partner {$code}: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Sync all active partners from Sankhya in bulk.
     */
    public function syncAllPartners(): int
    {
        try {
            $rows = $this->fetchPartners();
            $count = 0;
            foreach ($rows as $row) {
                $this->savePartnerFromRow($row);
                $count++;
            }
            return $count;
        } catch (\Exception $e) {
            Log::error("Sankhya Service - Failed bulk partner sync: " . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Fetch all price table records from Sankhya's VGF_PRECOAPP View.
     */
    public function fetchPriceTablesFromView(): array
    {
        $conn = $this->connect();
        try {
            $stmt = $conn->query("SELECT 
                CODPROD,
                CODTAB,
                NOMETAB,
                MARGLUCRO,
                MARGMIN,
                VLRMIN,
                CUSVAR,
                VLRPAD,
                VLRVENDA_TAB
              FROM SANKHYA.VGF_PRECOAPP");
            return $stmt->fetchAll();
        } catch (\PDOException $e) {
            $stmt = $conn->query("SELECT 
                CODPROD,
                CODTAB,
                NOMETAB,
                MARGLUCRO,
                MARGMIN,
                VLRMIN,
                CUSVAR,
                VLRPAD,
                VLRVENDA_TAB
              FROM VGF_PRECOAPP");
            return $stmt->fetchAll();
        }
    }

    /**
     * Bulk save/sync price tables and items from Oracle VGF_PRECOAPP view rows.
     * Utilizes chunked upsert for maximum performance (500 items per query instead of individual queries).
     */
    public function savePriceTablesFromViewRows(array $rows): int
    {
        if (empty($rows)) {
            return 0;
        }

        // Pré-carrega produtos em memória indexando por variações de código
        $productsMap = [];
        foreach (Produto::select(['id', 'codigo_sankhya'])->get() as $p) {
            $c = trim((string)$p->codigo_sankhya);
            if ($c !== '') {
                $productsMap[$c] = $p->id;
                if (is_numeric($c)) {
                    $productsMap[(string)((int)$c)] = $p->id;
                }
            }
        }

        // Pré-carrega ou cria cabeçalhos de tabelas de preço
        $tablesMap = [];
        foreach (TabelaPreco::all() as $t) {
            $cod = trim((string)$t->codigo_sankhya);
            $tablesMap[$cod] = $t->id;
            if (is_numeric($cod)) {
                $tablesMap[(string)((int)$cod)] = $t->id;
            }
        }

        $now = now()->toDateTimeString();
        $batch = [];
        $count = 0;

        foreach ($rows as $row) {
            $codTabRaw = trim((string)($row['CODTAB'] ?? $row['codtab'] ?? ''));
            $codProdRaw = trim((string)($row['CODPROD'] ?? $row['codprod'] ?? ''));

            if ($codTabRaw === '' || $codProdRaw === '') {
                continue;
            }

            // Garante que o cabeçalho da tabela de preço exista
            if (!isset($tablesMap[$codTabRaw])) {
                $nomeTab = trim((string)($row['NOMETAB'] ?? $row['nometab'] ?? ('Tabela ' . $codTabRaw)));
                $tabela = TabelaPreco::updateOrCreate(
                    ['codigo_sankhya' => $codTabRaw],
                    [
                        'nome_tabela' => $nomeTab ?: ('Tabela ' . $codTabRaw),
                        'ativa'       => true,
                    ]
                );
                $tablesMap[$codTabRaw] = $tabela->id;
                if (is_numeric($codTabRaw)) {
                    $tablesMap[(string)((int)$codTabRaw)] = $tabela->id;
                }
            }

            $tabelaId = $tablesMap[$codTabRaw];
            $produtoId = $productsMap[$codProdRaw] ?? (is_numeric($codProdRaw) ? ($productsMap[(string)((int)$codProdRaw)] ?? null) : null);

            $precoVenda = round((float)($row['VLRVENDA_TAB'] ?? $row['vlrvenda_tab'] ?? 0), 2);
            $precoPadrao = round((float)($row['VLRPAD'] ?? $row['vlrpad'] ?? $precoVenda), 2);
            $precoMinimo = round((float)($row['VLRMIN'] ?? $row['vlrmin'] ?? 0), 2);
            $margemLucro = round((float)($row['MARGLUCRO'] ?? $row['marglucro'] ?? 0), 2);
            $margemMinima = round((float)($row['MARGMIN'] ?? $row['margmin'] ?? 0), 2);
            $custoVariavel = round((float)($row['CUSVAR'] ?? $row['cusvar'] ?? 0), 2);

            $batch[] = [
                'tabela_preco_id'        => $tabelaId,
                'codigo_sankhya_tabela'  => $codTabRaw,
                'produto_id'             => $produtoId,
                'codigo_sankhya_produto' => $codProdRaw,
                'preco_venda'            => $precoVenda,
                'preco_padrao'           => $precoPadrao,
                'preco_minimo'           => $precoMinimo,
                'margem_lucro'           => $margemLucro,
                'margem_minima'          => $margemMinima,
                'custo_variavel'         => $custoVariavel,
                'created_at'             => $now,
                'updated_at'             => $now,
            ];

            if (count($batch) >= 500) {
                TabelaPrecoItem::upsert(
                    $batch,
                    ['tabela_preco_id', 'codigo_sankhya_produto'],
                    ['codigo_sankhya_tabela', 'produto_id', 'preco_venda', 'preco_padrao', 'preco_minimo', 'margem_lucro', 'margem_minima', 'custo_variavel', 'updated_at']
                );
                $count += count($batch);
                $batch = [];
            }
        }

        if (!empty($batch)) {
            TabelaPrecoItem::upsert(
                $batch,
                ['tabela_preco_id', 'codigo_sankhya_produto'],
                ['codigo_sankhya_tabela', 'produto_id', 'preco_venda', 'preco_padrao', 'preco_minimo', 'margem_lucro', 'margem_minima', 'custo_variavel', 'updated_at']
            );
            $count += count($batch);
        }

        return $count;
    }

    /**
     * Sync all price tables from Sankhya VGF_PRECOAPP view.
     */
    public function syncAllPriceTables(): int
    {
        try {
            $rows = $this->fetchPriceTablesFromView();
            return $this->savePriceTablesFromViewRows($rows);
        } catch (\Exception $e) {
            Log::error("Sankhya Service - Failed price tables sync: " . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Fetch all payment conditions / negotiation types from Sankhya's TIPONEG_APP / VGF_TIPONEG_APP view.
     */
    public function fetchPaymentConditionsFromView(): array
    {
        $conn = $this->connect();
        $viewsToTry = [
            "SANKHYA.TIPONEG_APP",
            "TIPONEG_APP",
            "SANKHYA.VGF_TIPONEG_APP",
            "VGF_TIPONEG_APP",
            "SANKHYA.TGFTPV",
            "TGFTPV",
        ];

        foreach ($viewsToTry as $viewName) {
            try {
                $stmt = $conn->prepare("SELECT * FROM {$viewName}");
                $stmt->execute();
                $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
                if (!empty($rows)) {
                    Log::info("Sankhya Service - Found " . count($rows) . " payment condition rows from view {$viewName}.");
                    return $rows;
                }
            } catch (\Throwable $e) {
                // Try next view name
            }
        }

        Log::warning("Sankhya Service - Failed to query payment conditions from TIPONEG_APP, VGF_TIPONEG_APP, or TGFTPV.");
        return [];
    }

    /**
     * Bulk save/sync payment conditions from Oracle TIPONEG_APP view rows.
     */
    public function savePaymentConditionsFromViewRows(array $rows): int
    {
        $count = 0;
        foreach ($rows as $row) {
            $r = array_change_key_case($row, CASE_UPPER);
            $codTipVenda = (string)($r['CODTIPVENDA'] ?? $r['COD_TIP_VENDA'] ?? $r['CODIGO'] ?? '');
            if (empty($codTipVenda)) {
                continue;
            }
            $descricao = trim((string)($r['DESCRTIPVENDA'] ?? $r['DESCRICAO'] ?? ('Condição ' . $codTipVenda)));

            CondicaoPagamento::updateOrCreate(
                ['codigo_sankhya' => $codTipVenda],
                [
                    'descricao'    => $descricao,
                    'venda_minima' => (float)($r['VENDAMIN'] ?? $r['VENDA_MIN'] ?? 0),
                    'venda_maxima' => (float)($r['VENDAMAX'] ?? $r['VENDA_MAX'] ?? 0),
                    'ativa'        => true,
                ]
            );
            $count++;
        }
        return $count;
    }

    /**
     * Sync all payment conditions from Sankhya TIPONEG_APP view.
     */
    public function syncAllPaymentConditions(): int
    {
        try {
            $rows = $this->fetchPaymentConditionsFromView();
            return $this->savePaymentConditionsFromViewRows($rows);
        } catch (\Exception $e) {
            Log::error("Sankhya Service - Failed payment conditions sync: " . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Save/update a local User representative record from an Oracle TGFVEN row.
     */
    public function saveRepresentativeFromRow(array $row): User
    {
        $codVend = (string)($row['CODVEND'] ?? $row['codvend']);
        $apelido = $row['APELIDO'] ?? $row['apelido'] ?? ('Vendedor ' . $codVend);
        $email = $row['EMAIL'] ?? $row['email'] ?? ('vendedor' . $codVend . '@zecotacao.com.br');
        $telefone = $row['TELEFONE'] ?? $row['telefone'] ?? $row['AD_TELEFONE'] ?? $row['ad_telefone'] ?? null;
        $tipVend = strtoupper(trim((string)($row['TIPVEND'] ?? $row['tipvend'] ?? '')));
        $tipoVendedor = ($tipVend === 'V') ? 'interno' : 'externo';

        $user = User::where('codigo_sankhya', $codVend)
            ->orWhere('codigo_sankhya', (string)((int)$codVend))
            ->orWhere(function ($q) use ($email) {
                if (!empty($email) && !str_ends_with($email, '@zecotacao.com.br')) {
                    $q->where('email', $email);
                }
            })
            ->first();

        if ($user) {
            $user->update([
                'nome' => $apelido,
                'email' => $email,
                'codigo_sankhya' => $codVend,
                'telefone' => $telefone ?: $user->telefone,
                'tipo_vendedor' => !empty($tipVend) ? $tipoVendedor : ($user->tipo_vendedor ?: 'externo'),
                'ativo' => true,
            ]);
            return $user;
        }

        return User::create([
            'nome' => $apelido,
            'papel' => 'representante',
            'tipo_vendedor' => $tipoVendedor,
            'email' => $email,
            'telefone' => $telefone,
            'senha_hash' => bcrypt(\Illuminate\Support\Str::random(16)),
            'codigo_sankhya' => $codVend,
            'ativo' => true,
        ]);
    }

    /**
     * Sync single Representative on demand.
     */
    public function syncRepresentativeByCode(string $code): ?User
    {
        try {
            $conn = $this->connect();
            $stmt = $conn->prepare("SELECT CODVEND, APELIDO, EMAIL, TIPVEND, AD_TELEFONE AS TELEFONE FROM SANKHYA.TGFVEN WHERE CODVEND = :code");
            $stmt->execute(['code' => $code]);
            $row = $stmt->fetch();

            if (!$row) {
                return null;
            }

            return $this->saveRepresentativeFromRow($row);
        } catch (\Exception $e) {
            Log::error("Sankhya Service - Failed to sync representative {$code}: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Fetch product expiration dates from Sankhya VGF_VALIDADEAPP view.
     *
     * @param array|null $codProds Optional array of CODPROD to filter
     * @return array
     */
    public function fetchValidadesFromView(?array $codProds = null): array
    {
        $conn = $this->connect();

        $where = '';
        $params = [];
        if (!empty($codProds)) {
            $sanitized = array_slice(array_values(array_unique(array_filter(array_map('intval', $codProds)))), 0, 1000);
            if (!empty($sanitized)) {
                $inPlaceholders = [];
                foreach ($sanitized as $idx => $cod) {
                    $ph = ":cp_{$idx}";
                    $inPlaceholders[] = $ph;
                    $params[$ph] = $cod;
                }
                $where = " WHERE CODPROD IN (" . implode(',', $inPlaceholders) . ")";
            }
        }

        // 1. Tenta SELECT * para trazer todas as colunas existentes na view (CODPROD, DTVAL, ESTOQUE, ESTDISP, SALDO, etc.)
        $queries = [
            "SELECT * FROM SANKHYA.VGF_VALIDADEAPP" . $where,
            "SELECT * FROM VGF_VALIDADEAPP" . $where,
            "SELECT CODPROD, DTVAL, ESTOQUE FROM SANKHYA.VGF_VALIDADEAPP" . $where,
            "SELECT CODPROD, DTVAL, ESTOQUE FROM VGF_VALIDADEAPP" . $where,
            "SELECT CODPROD, DTVAL, ESTDISP AS ESTOQUE FROM SANKHYA.VGF_VALIDADEAPP" . $where,
            "SELECT CODPROD, DTVAL, ESTDISP AS ESTOQUE FROM VGF_VALIDADEAPP" . $where,
            "SELECT CODPROD, DTVAL, SALDO AS ESTOQUE FROM SANKHYA.VGF_VALIDADEAPP" . $where,
            "SELECT CODPROD, DTVAL, SALDO AS ESTOQUE FROM VGF_VALIDADEAPP" . $where,
            "SELECT CODPROD, DTVAL FROM SANKHYA.VGF_VALIDADEAPP" . $where,
            "SELECT CODPROD, DTVAL FROM VGF_VALIDADEAPP" . $where,
        ];

        foreach ($queries as $sql) {
            try {
                $stmt = $conn->prepare($sql);
                $stmt->execute($params);
                $rows = $stmt->fetchAll();
                if (!empty($rows)) {
                    $firstKeys = array_keys($rows[0]);
                    Log::info("Sankhya Service - fetchValidadesFromView: sucesso com [{$sql}]. Total de linhas: " . count($rows) . ". Colunas: " . implode(', ', $firstKeys));
                    return $rows;
                }
            } catch (\PDOException $e) {
                Log::warning("Sankhya Service - Tentativa query [{$sql}] falhou: " . $e->getMessage());
            }
        }

        return [];
    }

    /**
     * Bulk save/sync product validade_proxima and estoque from VGF_VALIDADEAPP view rows.
     *
     * @param array $rows
     * @param array|null $stats Optional reference to receive counts: ['total', 'validade', 'estoque']
     * @return int
     */
    public function saveValidadesFromViewRows(array $rows, ?array &$stats = null): int
    {
        $hasValCol = Produto::hasValidadeProximaColumn();
        $hasEstCol = Produto::hasEstoqueColumn();

        $stats = [
            'total' => 0,
            'validade' => 0,
            'estoque' => 0,
        ];

        if (!$hasValCol && !$hasEstCol) {
            return 0;
        }

        $count = 0;
        $countValidade = 0;
        $countEstoque = 0;

        foreach ($rows as $row) {
            $codProd = (string)($row['CODPROD'] ?? $row['codprod'] ?? $row['CodProd'] ?? '');
            if (empty($codProd)) {
                continue;
            }

            $dtValRaw = $row['DTVAL'] ?? $row['dtval'] ?? $row['DtVal'] ?? null;
            
            // Busca o valor de estoque em todas as variações conhecidas
            $estoqueRaw = $row['ESTOQUE'] ?? $row['estoque'] ?? $row['Estoque']
                ?? $row['ESTDISP'] ?? $row['estdisp'] ?? $row['EstDisp']
                ?? $row['EST_DISP'] ?? $row['est_disp']
                ?? $row['SALDO'] ?? $row['saldo'] ?? $row['Saldo']
                ?? $row['SALDODISP'] ?? $row['saldodisp']
                ?? $row['QTDESTOQUE'] ?? $row['qtdestoque']
                ?? $row['QTD_ESTOQUE'] ?? $row['qtd_estoque']
                ?? $row['ESTATUAL'] ?? $row['estatual']
                ?? $row['ESTOQUE_ATUAL'] ?? $row['estoque_atual']
                ?? $row['DISPONIVEL'] ?? $row['disponivel']
                ?? $row['QTD'] ?? $row['qtd']
                ?? null;

            // Se ainda não encontrou, busca dinamicamente qualquer chave que contenha EST, SALDO ou DISP
            if ($estoqueRaw === null) {
                foreach ($row as $k => $v) {
                    $upperK = strtoupper((string)$k);
                    if ($upperK !== 'CODPROD' && $upperK !== 'DTVAL' && (str_contains($upperK, 'EST') || str_contains($upperK, 'SALDO') || str_contains($upperK, 'DISP'))) {
                        $estoqueRaw = $v;
                        break;
                    }
                }
            }

            $updateData = [];

            if ($hasValCol && !empty($dtValRaw)) {
                try {
                    $updateData['validade_proxima'] = \Carbon\Carbon::parse($dtValRaw)->format('Y-m-d');
                    $countValidade++;
                } catch (\Exception $e) {
                    // skip parse error
                }
            }

            if ($hasEstCol && $estoqueRaw !== null && $estoqueRaw !== '') {
                $cleanEst = is_numeric($estoqueRaw) ? (float)$estoqueRaw : (float)str_replace(',', '.', (string)$estoqueRaw);
                $updateData['estoque'] = round($cleanEst, 2);
                $countEstoque++;
            }

            if (!empty($updateData)) {
                $updated = Produto::where('codigo_sankhya', $codProd)
                    ->update($updateData);
                if ($updated) {
                    $count++;
                }
            }
        }

        $stats['total'] = $count;
        $stats['validade'] = $countValidade;
        $stats['estoque'] = $countEstoque;

        return $count;
    }

    /**
     * Busca estoque dos produtos direto da tabela nativa TGFEST ou view dedicada do Sankhya.
     */
    public function fetchEstoqueFromSankhyaTable(): array
    {
        $conn = $this->connect();

        $queries = [
            // Views customizadas comuns
            "SELECT CODPROD, ESTOQUE FROM SANKHYA.VGF_ESTOQUEAPP",
            "SELECT CODPROD, ESTOQUE FROM VGF_ESTOQUEAPP",
            "SELECT CODPROD, ESTOQUE FROM SANKHYA.VGF_ESTOQUE",
            "SELECT CODPROD, ESTOQUE FROM VGF_ESTOQUE",
            // Tabela oficial do Sankhya (TGFEST) agrupada por produto (disponível = estoque - reservado)
            "SELECT CODPROD, SUM(ESTOQUE - NVL(RESERVADO, 0)) AS ESTOQUE FROM SANKHYA.TGFEST GROUP BY CODPROD",
            "SELECT CODPROD, SUM(ESTOQUE - NVL(RESERVADO, 0)) AS ESTOQUE FROM TGFEST GROUP BY CODPROD",
            "SELECT CODPROD, SUM(ESTOQUE) AS ESTOQUE FROM SANKHYA.TGFEST GROUP BY CODPROD",
            "SELECT CODPROD, SUM(ESTOQUE) AS ESTOQUE FROM TGFEST GROUP BY CODPROD",
        ];

        foreach ($queries as $sql) {
            try {
                $stmt = $conn->query($sql);
                $rows = $stmt->fetchAll();
                if (!empty($rows)) {
                    Log::info("Sankhya Service - fetchEstoqueFromSankhyaTable: sucesso com [{$sql}]. Total de produtos com estoque: " . count($rows));
                    return $rows;
                }
            } catch (\PDOException $e) {
                Log::warning("Sankhya Service - fetchEstoqueFromSankhyaTable tentativa [{$sql}] falhou: " . $e->getMessage());
            }
        }

        return [];
    }

    /**
     * Salva o saldo de estoque dos produtos a partir das linhas retornadas da TGFEST / view de estoque.
     */
    public function saveEstoqueRows(array $rows): int
    {
        $hasEstCol = Produto::hasEstoqueColumn();
        if (!$hasEstCol) {
            return 0;
        }

        $count = 0;
        foreach ($rows as $row) {
            $codProd = (string)($row['CODPROD'] ?? $row['codprod'] ?? $row['CodProd'] ?? '');
            if (empty($codProd)) {
                continue;
            }

            $estoqueRaw = $row['ESTOQUE'] ?? $row['estoque'] ?? $row['Estoque']
                ?? $row['ESTDISP'] ?? $row['estdisp']
                ?? $row['SALDO'] ?? $row['saldo']
                ?? null;

            if ($estoqueRaw === null) {
                continue;
            }

            $cleanEst = is_numeric($estoqueRaw) ? (float)$estoqueRaw : (float)str_replace(',', '.', (string)$estoqueRaw);

            $updated = Produto::where('codigo_sankhya', $codProd)
                ->update(['estoque' => round($cleanEst, 2)]);

            if ($updated) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Sync all product expiration dates from Sankhya VGF_VALIDADEAPP view.
     *
     * @return int
     */
    public function syncAllProductValidades(): int
    {
        try {
            $rows = $this->fetchValidadesFromView();
            $stats = [];
            $count = $this->saveValidadesFromViewRows($rows, $stats);
            if (($stats['estoque'] ?? 0) === 0) {
                $estoqueRows = $this->fetchEstoqueFromSankhyaTable();
                if (!empty($estoqueRows)) {
                    $count += $this->saveEstoqueRows($estoqueRows);
                }
            }
            return $count;
        } catch (\Exception $e) {
            Log::error("Sankhya Service - Failed product validades sync: " . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Fetch product campaigns from Sankhya VGF_CAMPANHA_APP view.
     *
     * @param array|null $codProds Optional array of CODPROD to filter
     * @return array
     */
    public function fetchCampanhasFromView(?array $codProds = null): array
    {
        $conn = $this->connect();

        $where = '';
        $params = [];
        if (!empty($codProds)) {
            $sanitized = array_slice(array_values(array_unique(array_filter(array_map('intval', $codProds)))), 0, 1000);
            if (!empty($sanitized)) {
                $inPlaceholders = [];
                foreach ($sanitized as $idx => $cod) {
                    $ph = ":cp_{$idx}";
                    $inPlaceholders[] = $ph;
                    $params[$ph] = $cod;
                }
                $where = " WHERE CODPROD IN (" . implode(',', $inPlaceholders) . ")";
            }
        }

        try {
            $stmt = $conn->prepare("SELECT CODPROD, CAMPANHA FROM SANKHYA.VGF_CAMPANHA_APP" . $where);
            $stmt->execute($params);
            return $stmt->fetchAll();
        } catch (\PDOException $e) {
            try {
                $stmt = $conn->prepare("SELECT CODPROD, CAMPANHA FROM VGF_CAMPANHA_APP" . $where);
                $stmt->execute($params);
                return $stmt->fetchAll();
            } catch (\PDOException $e2) {
                Log::warning("Sankhya Service - Failed to query VGF_CAMPANHA_APP: " . $e2->getMessage());
                return [];
            }
        }
    }

    /**
     * Bulk save/sync product campaigns from VGF_CAMPANHA_APP view rows.
     *
     * @param array $rows
     * @param bool $resetMissing Whether to clear campaigns on products not present in the rows
     * @return int
     */
    public function saveCampanhasFromViewRows(array $rows, bool $resetMissing = false): int
    {
        if (!Produto::hasCampanhaColumn()) {
            return 0;
        }

        $activeCodProds = [];
        $count = 0;

        foreach ($rows as $row) {
            $codProd = (string)($row['CODPROD'] ?? $row['codprod'] ?? $row['CodProd'] ?? '');
            $campanhaRaw = (string)($row['CAMPANHA'] ?? $row['campanha'] ?? $row['Campanha'] ?? '');

            if (empty($codProd) || trim($campanhaRaw) === '') {
                continue;
            }

            $activeCodProds[] = $codProd;
            $updated = Produto::where('codigo_sankhya', $codProd)
                ->update(['campanha' => trim($campanhaRaw)]);
            if ($updated) {
                $count++;
            }
        }

        // If performing full sync, clear campaign for products that are no longer in the active campaign view
        if ($resetMissing && !empty($activeCodProds)) {
            Produto::whereNotNull('campanha')
                ->whereNotIn('codigo_sankhya', $activeCodProds)
                ->update(['campanha' => null]);
        } elseif ($resetMissing && empty($activeCodProds) && !empty($rows)) {
            Produto::whereNotNull('campanha')->update(['campanha' => null]);
        }

        return $count;
    }

    /**
     * Sync all product campaigns from Sankhya VGF_CAMPANHA_APP view.
     *
     * @return int
     */
    public function syncAllCampanhas(): int
    {
        try {
            $rows = $this->fetchCampanhasFromView();
            return $this->saveCampanhasFromViewRows($rows, true);
        } catch (\Exception $e) {
            Log::error("Sankhya Service - Failed product campanhas sync: " . $e->getMessage());
            throw $e;
        }
    }
}
