<?php

namespace App\Services\Precadastro;

use App\Models\Notificacao;
use App\Models\ParametroSistema;
use App\Models\Parceiro;
use App\Models\ParceiroPrecadastro;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SankhyaPartnerIntegrationService
{
    public const MODO_SIMULADO = 'SIMULADO';
    public const MODO_ORACLE_PROCEDURE = 'ORACLE_PROCEDURE';
    public const MODO_MANUAL = 'MANUAL';

    public const VALID_MODES = [
        self::MODO_SIMULADO,
        self::MODO_ORACLE_PROCEDURE,
        self::MODO_MANUAL,
    ];

    public function getModo(): string
    {
        $modo = strtoupper(trim((string) ParametroSistema::getVal('PRECADASTRO_SANKHYA_MODO', self::MODO_SIMULADO)));
        return in_array($modo, self::VALID_MODES, true) ? $modo : self::MODO_SIMULADO;
    }

    public function getProcedureName(): string
    {
        $proc = trim((string) ParametroSistema::getVal('PRECADASTRO_SANKHYA_PROCEDURE', 'AD_STP_ZC_INSERE_PARCEIRO'));
        return $proc !== '' ? $proc : 'AD_STP_ZC_INSERE_PARCEIRO';
    }

    public function getConfigPublica(): array
    {
        $encryptedPass = (string) ParametroSistema::getVal('SANKHYA_WRITE_DB_PASS', '');
        return [
            'sankhya_modo' => $this->getModo(),
            'sankhya_procedure' => $this->getProcedureName(),
            'write_host' => (string) ParametroSistema::getVal('SANKHYA_WRITE_DB_HOST', ''),
            'write_port' => (string) ParametroSistema::getVal('SANKHYA_WRITE_DB_PORT', ''),
            'write_db_name' => (string) ParametroSistema::getVal('SANKHYA_WRITE_DB_NAME', ''),
            'write_user' => (string) ParametroSistema::getVal('SANKHYA_WRITE_DB_USER', ''),
            'write_pass_configurada' => $encryptedPass !== '',
            'sql_script_path' => 'docs/sankhya/AD_STP_ZC_INSERE_PARCEIRO.sql',
        ];
    }

    public function connectWrite(?array $overrides = null): \PDO
    {
        $tipo = (string) ParametroSistema::getVal('SANKHYA_CONN_TIPO', 'DIRETO');
        $overrideHost = trim((string) ($overrides['write_host'] ?? ''));
        $overridePort = trim((string) ($overrides['write_port'] ?? ''));
        $overrideName = trim((string) ($overrides['write_db_name'] ?? ''));
        $overrideUser = trim((string) ($overrides['write_user'] ?? ''));
        $overridePass = (string) ($overrides['write_pass'] ?? '');

        if ($tipo === 'SSH_TUNNEL' && $overrideHost === '') {
            $host = '127.0.0.1';
        } else {
            $host = $overrideHost !== ''
                ? $overrideHost
                : (trim((string) ParametroSistema::getVal('SANKHYA_WRITE_DB_HOST', '')) ?: trim((string) ParametroSistema::getVal('SANKHYA_DB_HOST', '')));
        }

        $port = $overridePort !== ''
            ? $overridePort
            : (trim((string) ParametroSistema::getVal('SANKHYA_WRITE_DB_PORT', '')) ?: trim((string) ParametroSistema::getVal('SANKHYA_DB_PORT', '1521')));

        $serviceName = $overrideName !== ''
            ? $overrideName
            : (trim((string) ParametroSistema::getVal('SANKHYA_WRITE_DB_NAME', '')) ?: trim((string) ParametroSistema::getVal('SANKHYA_DB_NAME', '')));

        $user = $overrideUser !== ''
            ? $overrideUser
            : trim((string) ParametroSistema::getVal('SANKHYA_WRITE_DB_USER', ''));

        if ($overridePass !== '') {
            $password = $overridePass;
        } else {
            $encryptedPass = (string) ParametroSistema::getVal('SANKHYA_WRITE_DB_PASS', '');
            $password = '';
            if ($encryptedPass !== '') {
                try {
                    $password = Crypt::decryptString($encryptedPass);
                } catch (\Throwable $e) {
                    Log::error('SankhyaPartnerIntegrationService: falha ao descriptografar SANKHYA_WRITE_DB_PASS: ' . $e->getMessage());
                    throw new \RuntimeException('Não foi possível descriptografar a senha da conexão de escrita do Sankhya.');
                }
            }
        }

        if ($host === '' || $serviceName === '' || $user === '' || $password === '') {
            throw new \RuntimeException('Configuração da conexão Oracle de escrita incompleta. Informe usuário, senha, host e serviço/SID (ex.: ZECOTACAO_INT).');
        }

        if (!extension_loaded('pdo_oci')) {
            throw new \RuntimeException('A extensão PHP pdo_oci não está disponível neste ambiente.');
        }

        $tns = "(DESCRIPTION=(CONNECT_TIMEOUT=5)(TRANSPORT_CONNECT_TIMEOUT=5)(RETRY_COUNT=0)(ADDRESS=(PROTOCOL=TCP)(HOST={$host})(PORT={$port}))(CONNECT_DATA=(SERVICE_NAME={$serviceName})))";
        $dsn = "oci:dbname={$tns};charset=UTF8";

        try {
            return new \PDO($dsn, $user, $password, [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                \PDO::ATTR_TIMEOUT => 10,
            ]);
        } catch (\PDOException $e) {
            throw new \RuntimeException("Falha ao conectar no Oracle de escrita ({$host}:{$port}/{$serviceName}): " . $e->getMessage(), 0, $e);
        }
    }

    public function testWriteConnection(?array $overrides = null): array
    {
        $t0 = microtime(true);
        try {
            $procRaw = trim((string) ($overrides['sankhya_procedure'] ?? '')) ?: $this->getProcedureName();
            if (!preg_match('/^[A-Z0-9_$.]+$/i', $procRaw)) {
                return ['success' => false, 'message' => 'Nome de procedure inválido.'];
            }

            $pdo = $this->connectWrite($overrides);
            $pdo->query('SELECT 1 FROM DUAL')->fetch();

            $parts = explode('.', strtoupper($procRaw));
            $objName = end($parts);
            $owner = count($parts) > 1 ? $parts[0] : null;

            if ($owner) {
                $stmt = $pdo->prepare("SELECT OWNER, OBJECT_NAME, STATUS FROM ALL_OBJECTS WHERE OBJECT_TYPE = 'PROCEDURE' AND OWNER = :owner AND OBJECT_NAME = :name AND ROWNUM = 1");
                $stmt->execute([':owner' => $owner, ':name' => $objName]);
            } else {
                $stmt = $pdo->prepare("SELECT OWNER, OBJECT_NAME, STATUS FROM ALL_OBJECTS WHERE OBJECT_TYPE = 'PROCEDURE' AND OBJECT_NAME = :name AND ROWNUM = 1");
                $stmt->execute([':name' => $objName]);
            }
            $row = $stmt->fetch();
            $lat = (int) round((microtime(true) - $t0) * 1000);

            if (!$row) {
                return [
                    'success' => false,
                    'message' => "Conexão Oracle de escrita OK ({$lat}ms), mas a procedure '{$procRaw}' não foi encontrada ou o usuário não possui GRANT EXECUTE.",
                    'latencia_ms' => $lat,
                ];
            }

            $status = strtoupper((string) ($row['STATUS'] ?? 'UNKNOWN'));
            if ($status !== 'VALID') {
                return [
                    'success' => false,
                    'message' => "Conexão Oracle OK, mas a procedure {$row['OWNER']}.{$row['OBJECT_NAME']} está com status {$status}. Recompile-a no Oracle.",
                    'latencia_ms' => $lat,
                ];
            }

            return [
                'success' => true,
                'message' => "Conexão Oracle de escrita OK em {$lat}ms! Procedure {$row['OWNER']}.{$row['OBJECT_NAME']} localizada e válida (nenhum dado gravado).",
                'latencia_ms' => $lat,
                'procedure' => "{$row['OWNER']}.{$row['OBJECT_NAME']}",
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    public function buildProcedurePayload(ParceiroPrecadastro $p): array
    {
        $docLimpo = preg_replace('/\D+/', '', (string) $p->cpf_cnpj);
        $cepLimpo = preg_replace('/\D+/', '', (string) $p->cep);
        $telLimpo = preg_replace('/\D+/', '', (string) ($p->telefone ?: $p->whatsapp));
        $isPj = $p->tipo_pessoa === ParceiroPrecadastro::TIPO_PJ;
        $isProdutor = $p->tipo_pessoa === ParceiroPrecadastro::TIPO_PRODUTOR_RURAL;

        return [
            'p_tippessoa' => $isPj ? 'J' : 'F',
            'p_cgc_cpf' => $docLimpo,
            'p_razaosocial' => mb_substr(trim((string) $p->razao_social), 0, 100, 'UTF-8'),
            'p_nomeparc' => mb_substr(trim((string) ($p->nome_fantasia ?: $p->razao_social)), 0, 100, 'UTF-8'),
            'p_identinscestad' => mb_substr(trim((string) ($p->inscricao_estadual ?: 'ISENTO')), 0, 30, 'UTF-8'),
            'p_email' => mb_substr(strtolower(trim((string) $p->email)), 0, 80, 'UTF-8'),
            'p_telefone' => substr($telLimpo, 0, 13),
            'p_cep' => substr($cepLimpo, 0, 8),
            'p_logradouro' => mb_substr(trim((string) $p->logradouro), 0, 60, 'UTF-8'),
            'p_numend' => mb_substr(trim((string) ($p->numero ?: 'S/N')), 0, 6, 'UTF-8'),
            'p_complemento' => mb_substr(trim((string) $p->complemento), 0, 30, 'UTF-8'),
            'p_bairro' => mb_substr(trim((string) $p->bairro), 0, 50, 'UTF-8'),
            'p_cidade' => mb_substr(trim((string) $p->cidade), 0, 50, 'UTF-8'),
            'p_uf' => strtoupper(substr(trim((string) $p->uf), 0, 2)),
            'p_codibge' => preg_replace('/\D+/', '', (string) $p->codigo_ibge),
            'p_codreg' => is_numeric($p->codreg) ? (int) $p->codreg : 0,
            'p_codtab' => is_numeric($p->codtab) ? (int) $p->codtab : null,
            'p_codtipparc' => is_numeric($p->codtipparc) ? (int) $p->codtipparc : 0,
            'p_classificms' => strtoupper(substr(trim((string) ($p->classificms ?: 'C')), 0, 1)),
            'p_limcred' => (float) ($p->limcred ?? 0),
            'p_bloquear' => $p->bloquear ? 'S' : 'N',
            'p_codvend' => is_numeric($p->codvend) ? (int) $p->codvend : 0,
            'p_produtor_rural' => $isProdutor ? 'S' : 'N',
        ];
    }

    public function integrar(ParceiroPrecadastro $precadastro, ?int $usuarioId = null, ?string $modoOverride = null): array
    {
        if ($precadastro->status === ParceiroPrecadastro::STATUS_INTEGRADO && !empty($precadastro->codigo_sankhya_gerado)) {
            return [
                'success' => true,
                'already_integrated' => true,
                'codparc' => (string) $precadastro->codigo_sankhya_gerado,
                'message' => "Parceiro já integrado com CODPARC #{$precadastro->codigo_sankhya_gerado}.",
                'data' => $precadastro->fresh(['parceiro', 'aprovador:id,nome']),
            ];
        }

        $modo = $modoOverride && in_array(strtoupper($modoOverride), self::VALID_MODES, true)
            ? strtoupper($modoOverride)
            : $this->getModo();

        if ($modo === self::MODO_MANUAL) {
            return [
                'success' => true,
                'manual' => true,
                'message' => 'Modo manual ativo: pré-cadastro aprovado aguardando vínculo do CODPARC.',
                'data' => $precadastro->fresh(['aprovador:id,nome']),
            ];
        }

        $payload = $this->buildProcedurePayload($precadastro);
        $precadastro->update([
            'tentativas_integracao' => ((int) $precadastro->tentativas_integracao) + 1,
            'ultima_tentativa_integracao_em' => now(),
            'integracao_payload_json' => $payload,
            'integracao_modo' => $modo,
        ]);

        try {
            if ($modo === self::MODO_SIMULADO) {
                $codparcSim = (string) (990000 + (int) $precadastro->id);
                $updated = $this->concluirIntegracao($precadastro, $codparcSim, self::MODO_SIMULADO, false, $usuarioId);
                return [
                    'success' => true,
                    'simulated' => true,
                    'codparc' => $codparcSim,
                    'message' => "Integração concluída em MODO SIMULADO! CODPARC #{$codparcSim} gerado e cliente liberado para cotar.",
                    'data' => $updated,
                ];
            }

            // MODO ORACLE_PROCEDURE
            $procName = $this->getProcedureName();
            if (!preg_match('/^[A-Z0-9_$.]+$/i', $procName)) {
                throw new \RuntimeException("Nome de procedure Oracle inválido: '{$procName}'.");
            }

            $pdo = $this->connectWrite();
            $sql = "BEGIN {$procName}(
                :p_tippessoa, :p_cgc_cpf, :p_razaosocial, :p_nomeparc, :p_identinscestad,
                :p_email, :p_telefone, :p_cep, :p_logradouro, :p_numend, :p_complemento,
                :p_bairro, :p_cidade, :p_uf, :p_codibge, :p_codreg, :p_codtab,
                :p_codtipparc, :p_classificms, :p_limcred, :p_bloquear, :p_codvend,
                :p_produtor_rural, :p_codparc_out, :p_ja_existia_out, :p_erro_out
            ); END;";

            $stmt = $pdo->prepare($sql);
            foreach ($payload as $param => $value) {
                $stmt->bindValue(':' . $param, $value);
            }

            $codparcOut = str_repeat(' ', 32);
            $jaExistiaOut = str_repeat(' ', 8);
            $erroOut = str_repeat(' ', 1500);

            $stmt->bindParam(':p_codparc_out', $codparcOut, \PDO::PARAM_STR | \PDO::PARAM_INPUT_OUTPUT, 32);
            $stmt->bindParam(':p_ja_existia_out', $jaExistiaOut, \PDO::PARAM_STR | \PDO::PARAM_INPUT_OUTPUT, 8);
            $stmt->bindParam(':p_erro_out', $erroOut, \PDO::PARAM_STR | \PDO::PARAM_INPUT_OUTPUT, 1500);
            $stmt->execute();

            $erro = trim((string) $erroOut);
            $codparc = preg_replace('/\D+/', '', trim((string) $codparcOut));
            $jaExistia = strtoupper(trim((string) $jaExistiaOut)) === 'S';

            if ($erro !== '') {
                throw new \RuntimeException("Procedure Sankhya retornou erro: {$erro}");
            }
            if ($codparc === '' || (int) $codparc <= 0) {
                throw new \RuntimeException('Procedure Sankhya executou, mas não retornou um CODPARC válido.');
            }

            $updated = $this->concluirIntegracao($precadastro, $codparc, self::MODO_ORACLE_PROCEDURE, $jaExistia, $usuarioId);
            $existTxt = $jaExistia ? ' (parceiro já existia no Sankhya — vínculo reaproveitado)' : '';

            return [
                'success' => true,
                'codparc' => $codparc,
                'ja_existia' => $jaExistia,
                'message' => "Parceiro integrado ao Sankhya com sucesso! CODPARC #{$codparc}{$existTxt}.",
                'data' => $updated,
            ];
        } catch (\Throwable $e) {
            $msg = mb_substr(trim($e->getMessage()) ?: 'Erro desconhecido na integração com o Sankhya.', 0, 2000, 'UTF-8');
            Log::error("SankhyaPartnerIntegrationService::integrar falhou para pré-cadastro #{$precadastro->id}: {$msg}", [
                'modo' => $modo,
                'tentativa' => $precadastro->tentativas_integracao,
            ]);

            $statusAnterior = $precadastro->status;
            $precadastro->update([
                'status' => ParceiroPrecadastro::STATUS_ERRO_INTEGRACAO,
                'erro_integracao_msg' => $msg,
                'integracao_modo' => $modo,
            ]);

            $precadastro->registrarHistorico(
                'ERRO_INTEGRACAO_SANKHYA',
                $statusAnterior,
                ParceiroPrecadastro::STATUS_ERRO_INTEGRACAO,
                $usuarioId,
                'INTEGRACAO',
                "Falha ao integrar no Sankhya ({$modo}): {$msg}"
            );

            $notifyUserId = $precadastro->aprovado_por_id ?: $usuarioId;
            if ($notifyUserId) {
                Notificacao::create([
                    'usuario_id' => $notifyUserId,
                    'titulo' => 'Erro ao integrar parceiro no Sankhya',
                    'mensagem' => "Pré-cadastro #{$precadastro->id} ({$precadastro->razao_social}): {$msg}",
                    'link' => "/aprovacoes-parceiros/{$precadastro->id}",
                    'lida' => false,
                ]);
            }

            return [
                'success' => false,
                'message' => $msg,
                'data' => $precadastro->fresh(['parceiro', 'aprovador:id,nome']),
            ];
        }
    }

    public function vincularCodparcManual(
        ParceiroPrecadastro $precadastro,
        string $codparc,
        int $usuarioId,
        ?string $obs = null
    ): ParceiroPrecadastro {
        $codLimpo = trim($codparc);
        if (!preg_match('/^\d{1,12}$/', $codLimpo)) {
            throw new \InvalidArgumentException('Informe um CODPARC numérico válido (até 12 dígitos).');
        }

        return $this->concluirIntegracao($precadastro, $codLimpo, 'MANUAL_CODPARC', false, $usuarioId, $obs);
    }

    protected function concluirIntegracao(
        ParceiroPrecadastro $precadastro,
        string $codparc,
        string $modo,
        bool $jaExistia,
        ?int $usuarioId = null,
        ?string $obs = null
    ): ParceiroPrecadastro {
        $statusAnterior = $precadastro->status;

        DB::transaction(function () use ($precadastro, $codparc, $modo, $jaExistia, $usuarioId, $obs, $statusAnterior) {
            $parceiro = $this->syncLocalPartner($precadastro, $codparc);

            $precadastro->update([
                'status' => ParceiroPrecadastro::STATUS_INTEGRADO,
                'codigo_sankhya_gerado' => $codparc,
                'parceiro_id' => $parceiro->id,
                'integracao_modo' => $modo,
                'integrado_em' => now(),
                'erro_integracao_msg' => null,
            ]);

            $detalhe = match ($modo) {
                self::MODO_SIMULADO => "Integrado em modo SIMULADO com CODPARC #{$codparc} (parceiro local #{$parceiro->id} sincronizado).",
                'MANUAL_CODPARC' => "CODPARC #{$codparc} vinculado manualmente" . ($obs ? ": {$obs}" : '.') . " Parceiro local #{$parceiro->id} liberado para cotar.",
                default => "Integrado no Sankhya via procedure com CODPARC #{$codparc}" . ($jaExistia ? ' (já existia na TGFPAR)' : '') . ". Parceiro local #{$parceiro->id} liberado para cotar.",
            };

            $precadastro->registrarHistorico(
                'INTEGRADO_SANKHYA',
                $statusAnterior,
                ParceiroPrecadastro::STATUS_INTEGRADO,
                $usuarioId,
                'INTEGRACAO',
                $detalhe,
                ['codparc' => $codparc, 'parceiro_id' => $parceiro->id, 'modo' => $modo, 'ja_existia' => $jaExistia]
            );

            if ($precadastro->criado_por_id) {
                Notificacao::create([
                    'usuario_id' => $precadastro->criado_por_id,
                    'titulo' => 'Cliente integrado e liberado para cotar!',
                    'mensagem' => "{$precadastro->razao_social} agora possui CODPARC #{$codparc} e já pode receber cotações.",
                    'link' => '/precadastros',
                    'lida' => false,
                ]);
            }
        });

        return $precadastro->fresh(['parceiro', 'aprovador:id,nome']);
    }

    protected function syncLocalPartner(ParceiroPrecadastro $p, string $codparc): Parceiro
    {
        $docLimpo = preg_replace('/\D+/', '', (string) $p->cpf_cnpj);

        $existing = Parceiro::where('codigo_sankhya', $codparc)->first();
        if (!$existing && $docLimpo !== '') {
            $existing = Parceiro::whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(cnpj, '.', ''), '-', ''), '/', ''), ' ', '') = ?", [$docLimpo])->first();
        }

        $data = [
            'codigo_sankhya' => $codparc,
            'razao_social' => $p->razao_social,
            'nome_fantasia' => $p->nome_fantasia ?: $p->razao_social,
            'cnpj' => $docLimpo ?: $p->cpf_cnpj,
            'inscricao_estadual' => $p->inscricao_estadual,
            'tipo_pessoa' => $p->tipo_pessoa === ParceiroPrecadastro::TIPO_PJ ? 'J' : 'F',
            'codigo_regiao' => $p->codreg,
            'codigo_tabela_preco' => $p->codtab,
            'vendedor_1_codigo' => $p->codvend,
            'telefone' => $p->telefone ?: $p->whatsapp,
            'email' => $p->email,
            'logradouro' => $p->logradouro,
            'numero' => $p->numero,
            'bairro' => $p->bairro,
            'cidade' => $p->cidade,
            'uf' => $p->uf,
            'cep' => preg_replace('/\D+/', '', (string) $p->cep),
            'ativo' => !$p->bloquear,
        ];

        if ($existing) {
            $existing->update($data);
            return $existing;
        }

        return Parceiro::create($data);
    }
}
