<?php

namespace App\Services\Precadastro;

use App\Models\ParametroSistema;
use App\Models\Parceiro;
use App\Models\ParceiroPrecadastro;
use App\Services\SankhyaDatabaseService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ConsultaDocumentoService
{
    public const DEFAULT_DOCS_CONFIG = [
        'PJ' => [
            ['codigo' => 'cartao_cnpj_contrato', 'label' => 'Cartão CNPJ ou Contrato Social', 'obrigatorio' => true],
            ['codigo' => 'documento_responsavel', 'label' => 'RG ou CNH do Sócio / Responsável', 'obrigatorio' => true],
            ['codigo' => 'comprovante_endereco', 'label' => 'Comprovante de Endereço Atualizado', 'obrigatorio' => true],
            ['codigo' => 'outro', 'label' => 'Outro Documento Complementar', 'obrigatorio' => false],
        ],
        'PF' => [
            ['codigo' => 'documento_identidade', 'label' => 'RG ou CNH (Frente e Verso)', 'obrigatorio' => true],
            ['codigo' => 'comprovante_endereco', 'label' => 'Comprovante de Endereço Atualizado', 'obrigatorio' => true],
            ['codigo' => 'outro', 'label' => 'Outro Documento Complementar', 'obrigatorio' => false],
        ],
        'PRODUTOR_RURAL' => [
            ['codigo' => 'documento_identidade', 'label' => 'RG ou CNH do Produtor Rural', 'obrigatorio' => true],
            ['codigo' => 'comprovante_endereco', 'label' => 'Comprovante de Endereço / Propriedade', 'obrigatorio' => true],
            ['codigo' => 'inscricao_estadual_car', 'label' => 'Comprovante de Inscrição Estadual ou CAR', 'obrigatorio' => true],
            ['codigo' => 'outro', 'label' => 'Outro Documento Complementar', 'obrigatorio' => false],
        ],
    ];

    public static function limparDocumento(?string $doc): string
    {
        return preg_replace('/\D/', '', (string) $doc);
    }

    public static function validarCpf(string $cpf): bool
    {
        $cpf = self::limparDocumento($cpf);
        if (strlen($cpf) !== 11 || preg_match('/^(\d)\1{10}$/', $cpf)) {
            return false;
        }

        for ($t = 9; $t < 11; $t++) {
            $d = 0;
            for ($c = 0; $c < $t; $c++) {
                $d += (int) $cpf[$c] * (($t + 1) - $c);
            }
            $d = ((10 * $d) % 11) % 10;
            if ((int) $cpf[$c] !== $d) {
                return false;
            }
        }

        return true;
    }

    public static function validarCnpj(string $cnpj): bool
    {
        $cnpj = self::limparDocumento($cnpj);
        if (strlen($cnpj) !== 14 || preg_match('/^(\d)\1{13}$/', $cnpj)) {
            return false;
        }

        $calcDigit = static function (string $base, array $weights): int {
            $sum = 0;
            foreach ($weights as $i => $w) {
                $sum += (int) $base[$i] * $w;
            }
            $mod = $sum % 11;
            return $mod < 2 ? 0 : 11 - $mod;
        };

        $d1 = $calcDigit(substr($cnpj, 0, 12), [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);
        $d2 = $calcDigit(substr($cnpj, 0, 13), [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);

        return ((int) $cnpj[12] === $d1) && ((int) $cnpj[13] === $d2);
    }

    public function getDocumentosConfig(?string $tipoPessoa = null): array
    {
        $raw = ParametroSistema::getVal('PRECADASTRO_DOCS_CONFIG');
        $decoded = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : null);
        $config = is_array($decoded) ? array_replace(self::DEFAULT_DOCS_CONFIG, $decoded) : self::DEFAULT_DOCS_CONFIG;

        if ($tipoPessoa !== null) {
            return $config[$tipoPessoa] ?? $config['PF'];
        }

        return $config;
    }

    public function consultarDocumento(string $docRaw): array
    {
        $doc = self::limparDocumento($docRaw);
        $isCnpj = strlen($doc) === 14;
        $isCpf = strlen($doc) === 11;

        if (!$isCnpj && !$isCpf) {
            return [
                'valido' => false,
                'erro' => 'Informe um CPF (11 dígitos) ou CNPJ (14 dígitos) válido.',
            ];
        }

        if ($isCpf && !self::validarCpf($doc)) {
            return [
                'valido' => false,
                'erro' => 'CPF inválido. Verifique os dígitos informados.',
            ];
        }

        if ($isCnpj && !self::validarCnpj($doc)) {
            return [
                'valido' => false,
                'erro' => 'CNPJ inválido. Verifique os dígitos informados.',
            ];
        }

        // 1. Checa duplicidade local na tabela parceiros
        $parceiroLocal = Parceiro::whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(cnpj, ''), '.', ''), '-', ''), '/', ''), ' ', '') = ?", [$doc])
            ->first(['id', 'codigo_sankhya', 'razao_social', 'ativo']);

        // 2. Checa pré-cadastro em aberto/aprovado
        $precadastroAtivo = ParceiroPrecadastro::where('cpf_cnpj', $doc)
            ->whereNotIn('status', [
                ParceiroPrecadastro::STATUS_RECUSADO,
                ParceiroPrecadastro::STATUS_CANCELADO,
                ParceiroPrecadastro::STATUS_EXPIRADO,
            ])
            ->latest('id')
            ->first(['id', 'razao_social', 'status', 'criado_por_id']);

        // 3. Checa opcionalmente no Sankhya Oracle (sem falhar caso Oracle esteja offline em homologação)
        $parceiroSankhya = null;
        try {
            $sankhya = app(SankhyaDatabaseService::class);
            $pdo = $sankhya->connect();
            $sql = "SELECT CODPARC, NOMEPARC, ATIVO FROM TGFPAR WHERE REGEXP_REPLACE(CGC_CPF, '[^0-9]', '') = :doc FETCH FIRST 1 ROWS ONLY";
            try {
                $stmt = $pdo->prepare($sql);
                $stmt->execute([':doc' => $doc]);
                $row = $stmt->fetch();
            } catch (\Throwable $e) {
                $stmt = $pdo->prepare("SELECT CODPARC, NOMEPARC, ATIVO FROM SANKHYA.TGFPAR WHERE REGEXP_REPLACE(CGC_CPF, '[^0-9]', '') = :doc FETCH FIRST 1 ROWS ONLY");
                $stmt->execute([':doc' => $doc]);
                $row = $stmt->fetch();
            }
            if ($row) {
                $parceiroSankhya = [
                    'codigo_sankhya' => $row['CODPARC'] ?? $row['codparc'] ?? null,
                    'razao_social' => $row['NOMEPARC'] ?? $row['nomeparc'] ?? null,
                    'ativo' => ($row['ATIVO'] ?? $row['ativo'] ?? 'S') === 'S',
                ];
            }
        } catch (\Throwable $e) {
            // Oracle indisponível ou não configurado em homologação: segue sem bloquear
        }

        $duplicidade = null;
        if ($parceiroLocal) {
            $duplicidade = [
                'origem' => 'PARCEIROS_LOCAL',
                'mensagem' => "Cliente já cadastrado no Zé Cotação (Cód. Sankhya: {$parceiroLocal->codigo_sankhya} — {$parceiroLocal->razao_social}).",
                'parceiro' => $parceiroLocal,
            ];
        } elseif ($parceiroSankhya) {
            $duplicidade = [
                'origem' => 'SANKHYA',
                'mensagem' => "Parceiro já existente no Sankhya (CODPARC {$parceiroSankhya['codigo_sankhya']} — {$parceiroSankhya['razao_social']}).",
                'parceiro' => $parceiroSankhya,
            ];
        } elseif ($precadastroAtivo) {
            $duplicidade = [
                'origem' => 'PRECADASTRO',
                'mensagem' => "Já existe um pré-cadastro em andamento (#{$precadastroAtivo->id} — Status: {$precadastroAtivo->status}).",
                'precadastro' => $precadastroAtivo,
            ];
        }

        if ($isCpf) {
            return [
                'valido' => true,
                'tipo_documento' => 'CPF',
                'tipo_pessoa_sugerido' => ParceiroPrecadastro::TIPO_PF,
                'cpf_cnpj' => $doc,
                'fonte_dados' => 'MANUAL',
                'duplicado' => $duplicidade !== null,
                'duplicidade' => $duplicidade,
                'dados' => null,
                'aviso' => 'CPF não possui consulta pública automática na Receita. Preencha os dados manualmente e anexe os documentos obrigatórios.',
            ];
        }

        // CNPJ: consulta Receita Federal com fallback e cache 24h
        $receita = $this->consultarCnpjReceita($doc);

        return [
            'valido' => true,
            'tipo_documento' => 'CNPJ',
            'tipo_pessoa_sugerido' => ParceiroPrecadastro::TIPO_PJ,
            'cpf_cnpj' => $doc,
            'fonte_dados' => $receita ? 'RECEITA' : 'MANUAL',
            'duplicado' => $duplicidade !== null,
            'duplicidade' => $duplicidade,
            'dados' => $receita,
            'aviso' => $receita ? null : 'Não foi possível consultar a Receita Federal agora. Você pode preencher manualmente.',
        ];
    }

    public function consultarCnpjReceita(string $cnpj, bool $forceRefresh = false): ?array
    {
        $cnpj = self::limparDocumento($cnpj);
        $cacheKey = "receita_cnpj_v2_{$cnpj}";
        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, now()->addHours(24), function () use ($cnpj) {
            // Provedor 1: BrasilAPI
            try {
                $resp = Http::timeout(4)->acceptJson()->get("https://brasilapi.com.br/api/cnpj/v1/{$cnpj}");
                if ($resp->successful()) {
                    $d = $resp->json();
                    if (!empty($d['razao_social'])) {
                        $dataAbertura = null;
                        if (!empty($d['data_inicio_atividade']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $d['data_inicio_atividade'])) {
                            $dataAbertura = (string) $d['data_inicio_atividade'];
                        }
                        return [
                            'provedor' => 'BrasilAPI',
                            'razao_social' => $d['razao_social'] ?? '',
                            'nome_fantasia' => $d['nome_fantasia'] ?: ($d['razao_social'] ?? ''),
                            'situacao_cadastral' => $d['descricao_situacao_cadastral'] ?? '',
                            'motivo_situacao_cadastral' => $d['descricao_motivo_situacao_cadastral'] ?? '',
                            'data_inicio_atividade' => $dataAbertura,
                            'capital_social' => self::normalizarValorMonetario($d['capital_social'] ?? null),
                            'porte' => $d['porte'] ?? ($d['descricao_porte'] ?? ''),
                            'natureza_juridica' => $d['natureza_juridica'] ?? '',
                            'opcao_pelo_simples' => isset($d['opcao_pelo_simples']) ? (bool) $d['opcao_pelo_simples'] : null,
                            'opcao_pelo_mei' => isset($d['opcao_pelo_mei']) ? (bool) $d['opcao_pelo_mei'] : null,
                            'cnae_principal' => $d['cnae_fiscal_descricao'] ?? '',
                            'cep' => self::limparDocumento($d['cep'] ?? ''),
                            'logradouro' => trim(($d['descricao_tipo_de_logradouro'] ?? '') . ' ' . ($d['logradouro'] ?? '')),
                            'numero' => $d['numero'] ?? '',
                            'complemento' => $d['complemento'] ?? '',
                            'bairro' => $d['bairro'] ?? '',
                            'cidade' => $d['municipio'] ?? '',
                            'uf' => strtoupper((string) ($d['uf'] ?? '')),
                            'codigo_ibge' => (string) ($d['codigo_municipio_ibge'] ?? ''),
                            'telefone' => $d['ddd_telefone_1'] ?? '',
                            'email' => $d['email'] ?? '',
                            'qsa' => array_map(static fn ($s) => $s['nome_socio'] ?? '', $d['qsa'] ?? []),
                            'qsa_detalhado' => array_values(array_map(static fn ($s) => [
                                'nome' => $s['nome_socio'] ?? '',
                                'qualificacao' => $s['qualificacao_socio'] ?? '',
                            ], $d['qsa'] ?? [])),
                        ];
                    }
                }
            } catch (\Throwable $e) {
                Log::info("BrasilAPI falhou para CNPJ {$cnpj}: " . $e->getMessage());
            }

            // Provedor 2 (Fallback): ReceitaWS
            try {
                $resp = Http::timeout(4)->acceptJson()->get("https://receitaws.com.br/v1/cnpj/{$cnpj}");
                if ($resp->successful()) {
                    $d = $resp->json();
                    if (($d['status'] ?? '') === 'OK' && !empty($d['nome'])) {
                        $dataAbertura = null;
                        if (!empty($d['abertura'])) {
                            try {
                                $dataAbertura = \Carbon\Carbon::createFromFormat('d/m/Y', (string) $d['abertura'])->format('Y-m-d');
                            } catch (\Throwable $t) {}
                        }
                        return [
                            'provedor' => 'ReceitaWS',
                            'razao_social' => $d['nome'] ?? '',
                            'nome_fantasia' => ($d['fantasia'] ?? '') ?: ($d['nome'] ?? ''),
                            'situacao_cadastral' => $d['situacao'] ?? '',
                            'motivo_situacao_cadastral' => $d['motivo_situacao'] ?? '',
                            'data_inicio_atividade' => $dataAbertura,
                            'capital_social' => self::normalizarValorMonetario($d['capital_social'] ?? null),
                            'porte' => $d['porte'] ?? '',
                            'natureza_juridica' => $d['natureza_juridica'] ?? '',
                            'opcao_pelo_simples' => isset($d['simples']['optante']) ? (bool) $d['simples']['optante'] : null,
                            'opcao_pelo_mei' => isset($d['simei']['optante']) ? (bool) $d['simei']['optante'] : null,
                            'cnae_principal' => $d['atividade_principal'][0]['text'] ?? '',
                            'cep' => self::limparDocumento($d['cep'] ?? ''),
                            'logradouro' => $d['logradouro'] ?? '',
                            'numero' => $d['numero'] ?? '',
                            'complemento' => $d['complemento'] ?? '',
                            'bairro' => $d['bairro'] ?? '',
                            'cidade' => $d['municipio'] ?? '',
                            'uf' => strtoupper((string) ($d['uf'] ?? '')),
                            'codigo_ibge' => '',
                            'telefone' => $d['telefone'] ?? '',
                            'email' => $d['email'] ?? '',
                            'qsa' => array_map(static fn ($s) => $s['nome'] ?? '', $d['qsa'] ?? []),
                            'qsa_detalhado' => array_values(array_map(static fn ($s) => [
                                'nome' => $s['nome'] ?? '',
                                'qualificacao' => $s['qual'] ?? '',
                            ], $d['qsa'] ?? [])),
                        ];
                    }
                }
            } catch (\Throwable $e) {
                Log::info("ReceitaWS falhou para CNPJ {$cnpj}: " . $e->getMessage());
            }

            return null;
        });
    }

    public static function normalizarValorMonetario(mixed $val): ?float
    {
        if ($val === null || $val === '') {
            return null;
        }
        if (is_int($val) || is_float($val)) {
            return round((float) $val, 2);
        }
        $str = trim((string) $val);
        if (str_contains($str, ',')) {
            $str = str_replace('.', '', $str);
            $str = str_replace(',', '.', $str);
        }
        $num = preg_replace('/[^0-9.\-]/', '', $str);
        return is_numeric($num) ? round((float) $num, 2) : null;
    }

    public function consultarCep(string $cepRaw): array
    {
        $cep = self::limparDocumento($cepRaw);
        if (strlen($cep) !== 8) {
            return ['sucesso' => false, 'erro' => 'CEP deve conter 8 dígitos.'];
        }

        $data = Cache::remember("viacep_{$cep}", now()->addHours(24), function () use ($cep) {
            try {
                $resp = Http::timeout(4)->acceptJson()->get("https://viacep.com.br/ws/{$cep}/json/");
                if ($resp->successful()) {
                    $json = $resp->json();
                    if (empty($json['erro'])) {
                        return [
                            'cep' => $cep,
                            'logradouro' => $json['logradouro'] ?? '',
                            'complemento' => $json['complemento'] ?? '',
                            'bairro' => $json['bairro'] ?? '',
                            'cidade' => $json['localidade'] ?? '',
                            'uf' => strtoupper((string) ($json['uf'] ?? '')),
                            'codigo_ibge' => (string) ($json['ibge'] ?? ''),
                        ];
                    }
                }
            } catch (\Throwable $e) {
                Log::info("ViaCEP falhou para {$cep}: " . $e->getMessage());
            }
            return null;
        });

        if (!$data) {
            return ['sucesso' => false, 'erro' => 'CEP não encontrado ou serviço temporariamente indisponível.'];
        }

        return ['sucesso' => true, 'dados' => $data];
    }
}
