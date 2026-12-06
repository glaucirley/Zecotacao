<?php

namespace App\Services\Precadastro\Credito;

use App\Models\Parceiro;
use App\Models\ParceiroPrecadastro;
use App\Services\Precadastro\ConsultaDocumentoService;
use Carbon\Carbon;

class GratuitoCreditProvider implements CreditProviderInterface
{
    public function __construct(protected ConsultaDocumentoService $consultaService)
    {
    }

    public function getDriverName(): string
    {
        return 'GRATUITO';
    }

    public function analisar(ParceiroPrecadastro $precadastro): array
    {
        $precadastro->loadMissing(['documentos', 'ultimoAceite']);

        if ($precadastro->tipo_pessoa === ParceiroPrecadastro::TIPO_PJ) {
            return $this->analisarPessoaJuridica($precadastro);
        }

        return $this->analisarPessoaFisicaOuRural($precadastro);
    }

    protected function analisarPessoaJuridica(ParceiroPrecadastro $precadastro): array
    {
        $snapshot = is_array($precadastro->snapshot_receita) ? $precadastro->snapshot_receita : [];

        // Se ainda não temos dados de abertura/capital no snapshot, tenta enriquecer gratuitamente via Receita
        if (empty($snapshot) || (!array_key_exists('data_inicio_atividade', $snapshot) && !array_key_exists('capital_social', $snapshot))) {
            $receita = $this->consultaService->consultarCnpjReceita($precadastro->cpf_cnpj, false);
            if ($receita) {
                $snapshot = $receita;
                $precadastro->update([
                    'snapshot_receita' => $receita,
                    'fonte_dados' => 'RECEITA',
                ]);
            }
        }

        $score = 60;
        $fatores = [];

        $situacao = strtoupper(trim((string) ($snapshot['situacao_cadastral'] ?? '')));
        $situacaoInativa = $situacao !== '' && !str_contains($situacao, 'ATIVA');

        if ($situacao !== '') {
            if (!$situacaoInativa) {
                $score += 15;
                $fatores[] = [
                    'tipo' => 'positivo',
                    'titulo' => 'CNPJ com situação ATIVA na Receita Federal',
                    'detalhe' => "Situação cadastral informada: {$situacao}.",
                ];
            } else {
                $score -= 55;
                $fatores[] = [
                    'tipo' => 'negativo',
                    'titulo' => "CNPJ não está ATIVO ({$situacao})",
                    'detalhe' => $snapshot['motivo_situacao_cadastral'] ?: 'Restrição cadastral grave na Receita Federal.',
                ];
            }
        } else {
            $score -= 10;
            $fatores[] = [
                'tipo' => 'atencao',
                'titulo' => 'Sem retorno automático da Receita Federal',
                'detalhe' => 'Análise realizada apenas com os dados e documentos enviados no pré-cadastro.',
            ];
        }

        $dataAbertura = $snapshot['data_inicio_atividade'] ?? null;
        $idadeMeses = null;
        if ($dataAbertura) {
            try {
                $dt = Carbon::parse($dataAbertura);
                $idadeMeses = max(0, (int) $dt->diffInMonths(now()));
                if ($idadeMeses >= 60) {
                    $score += 15;
                    $fatores[] = [
                        'tipo' => 'positivo',
                        'titulo' => 'Empresa consolidada (+5 anos)',
                        'detalhe' => "Aberta em {$dt->format('d/m/Y')} ({$idadeMeses} meses de atividade).",
                    ];
                } elseif ($idadeMeses >= 24) {
                    $score += 10;
                    $fatores[] = [
                        'tipo' => 'positivo',
                        'titulo' => 'Tempo de mercado intermediário (2 a 5 anos)',
                        'detalhe' => "Aberta em {$dt->format('d/m/Y')} ({$idadeMeses} meses).",
                    ];
                } elseif ($idadeMeses >= 12) {
                    $score += 5;
                    $fatores[] = [
                        'tipo' => 'info',
                        'titulo' => 'Empresa entre 1 e 2 anos de abertura',
                        'detalhe' => "Aberta em {$dt->format('d/m/Y')} ({$idadeMeses} meses).",
                    ];
                } elseif ($idadeMeses >= 6) {
                    $score -= 10;
                    $fatores[] = [
                        'tipo' => 'atencao',
                        'titulo' => 'Empresa recente (6 a 11 meses)',
                        'detalhe' => "Aberta em {$dt->format('d/m/Y')}. Recomenda-se limite conservador inicial.",
                    ];
                } else {
                    $score -= 20;
                    $fatores[] = [
                        'tipo' => 'negativo',
                        'titulo' => 'Empresa recém-aberta (< 6 meses)',
                        'detalhe' => "Aberta em {$dt->format('d/m/Y')}. Maior risco de inadimplência inicial.",
                    ];
                }
            } catch (\Throwable $e) {
                $dataAbertura = null;
            }
        }

        $capital = isset($snapshot['capital_social']) ? (float) $snapshot['capital_social'] : null;
        if ($capital !== null) {
            $capFmt = number_format($capital, 2, ',', '.');
            if ($capital >= 500000) {
                $score += 10;
                $fatores[] = ['tipo' => 'positivo', 'titulo' => "Capital social elevado (R$ {$capFmt})", 'detalhe' => 'Boa capacidade patrimonial declarada.'];
            } elseif ($capital >= 100000) {
                $score += 6;
                $fatores[] = ['tipo' => 'positivo', 'titulo' => "Capital social consistente (R$ {$capFmt})", 'detalhe' => 'Compatível com limite comercial padrão.'];
            } elseif ($capital >= 20000) {
                $score += 3;
                $fatores[] = ['tipo' => 'info', 'titulo' => "Capital social moderado (R$ {$capFmt})", 'detalhe' => 'Sugere operação comercial com limite acompanhado.'];
            } elseif ($capital > 0 && $capital < 5000) {
                $score -= 5;
                $fatores[] = ['tipo' => 'atencao', 'titulo' => "Capital social baixo (R$ {$capFmt})", 'detalhe' => 'Avaliar pedidos à vista antes de liberar faturamento a prazo.'];
            }
        }

        $porte = strtoupper(trim((string) ($snapshot['porte'] ?? '')));
        $simples = isset($snapshot['opcao_pelo_simples']) ? (bool) $snapshot['opcao_pelo_simples'] : null;
        $mei = isset($snapshot['opcao_pelo_mei']) ? (bool) $snapshot['opcao_pelo_mei'] : null;

        if ($mei === true || str_contains($porte, 'MICROEMPREENDEDOR')) {
            $score -= 8;
            $fatores[] = ['tipo' => 'atencao', 'titulo' => 'Enquadramento MEI', 'detalhe' => 'Limite legal anual reduzido; recomenda-se crédito conservador.'];
        } elseif ($porte !== '' && (str_contains($porte, 'EPP') || str_contains($porte, 'PEQUENO') || str_contains($porte, 'DEMAIS'))) {
            $score += 4;
            $fatores[] = ['tipo' => 'positivo', 'titulo' => "Porte {$porte}", 'detalhe' => 'Estrutura empresarial compatível com vendas B2B.'];
        }

        // Cruzamento de grupo econômico (mesma raiz de 8 dígitos do CNPJ na tabela local parceiros)
        $raiz = substr(ConsultaDocumentoService::limparDocumento($precadastro->cpf_cnpj), 0, 8);
        $grupoEcon = [];
        if (strlen($raiz) === 8) {
            $irmas = Parceiro::whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(cnpj, ''), '.', ''), '-', ''), '/', ''), ' ', '') LIKE ?", [$raiz . '%'])
                ->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(cnpj, ''), '.', ''), '-', ''), '/', ''), ' ', '') != ?", [$precadastro->cpf_cnpj])
                ->limit(10)
                ->get(['id', 'codigo_sankhya', 'razao_social', 'cnpj', 'ativo']);

            foreach ($irmas as $irma) {
                $grupoEcon[] = [
                    'id' => $irma->id,
                    'codigo_sankhya' => $irma->codigo_sankhya,
                    'razao_social' => $irma->razao_social,
                    'cnpj' => $irma->cnpj,
                    'ativo' => (bool) $irma->ativo,
                ];
            }

            if (!empty($grupoEcon)) {
                $temAtiva = collect($grupoEcon)->contains(fn ($g) => $g['ativo']);
                if ($temAtiva) {
                    $score += 5;
                    $fatores[] = [
                        'tipo' => 'positivo',
                        'titulo' => count($grupoEcon) . ' empresa(s) do mesmo grupo econômico na base',
                        'detalhe' => 'Existe matriz/filial ativa no Zé Cotação para referência comercial.',
                    ];
                } else {
                    $fatores[] = [
                        'tipo' => 'atencao',
                        'titulo' => 'Matriz/filial inativa encontrada na base local',
                        'detalhe' => 'Verificar motivo da inativação do grupo econômico antes de liberar crédito.',
                    ];
                }
            }
        }

        // Documentos obrigatórios + Antifraude
        $this->aplicarDocumentosEAntifraude($precadastro, $score, $fatores);

        $score = max(0, min(100, $score));
        if ($situacaoInativa || $score < 30) {
            $faixa = 'CRITICO';
            $recomendacao = 'BLOQUEAR_REVISAR';
            $sugestaoLimcred = 0.0;
        } elseif ($score < 50) {
            $faixa = 'ALTO';
            $recomendacao = 'SOMENTE_A_VISTA';
            $sugestaoLimcred = 0.0;
        } elseif ($score < 75) {
            $faixa = 'MODERADO';
            $recomendacao = 'LIMITE_CONSERVADOR';
            $sugestaoLimcred = $capital ? round(min(max($capital * 0.05, 1500), 10000), 2) : 2000.0;
        } else {
            $faixa = 'BAIXO';
            $recomendacao = 'CREDITO_PADRAO';
            $sugestaoLimcred = $capital ? round(min(max($capital * 0.10, 5000), 30000), 2) : 5000.0;
        }

        $fatores[] = [
            'tipo' => 'info',
            'titulo' => 'Análise gratuita cadastral (sem birô pago)',
            'detalhe' => 'Esta análise avalia Receita Federal, grupo econômico local, documentos e antifraude. Não inclui consultas pagas de negativações Serasa/SPC.',
        ];

        $qsaDetalhado = $snapshot['qsa_detalhado'] ?? [];
        $qtdSocios = is_array($qsaDetalhado) && count($qsaDetalhado) > 0
            ? count($qsaDetalhado)
            : (is_array($snapshot['qsa'] ?? null) ? count($snapshot['qsa']) : 0);

        return [
            'driver' => $this->getDriverName(),
            'provedor' => $snapshot['provedor'] ?? 'Interno + Receita',
            'score' => $score,
            'score_maximo' => 100,
            'faixa_risco' => $faixa,
            'recomendacao' => $recomendacao,
            'sugestao_limcred' => $sugestaoLimcred,
            'situacao_receita' => $situacao ?: null,
            'data_abertura' => $dataAbertura,
            'idade_meses' => $idadeMeses,
            'capital_social' => $capital,
            'porte' => $porte ?: null,
            'simples_nacional' => $simples,
            'mei' => $mei,
            'qtd_socios' => $qtdSocios,
            'qtd_pendencias' => 0,
            'valor_pendencias' => 0.0,
            'grupo_economico_json' => $grupoEcon,
            'fatores_json' => $fatores,
            'payload_bruto' => $snapshot,
        ];
    }

    protected function analisarPessoaFisicaOuRural(ParceiroPrecadastro $precadastro): array
    {
        $score = 55;
        $fatores = [];

        if ($precadastro->tipo_pessoa === ParceiroPrecadastro::TIPO_PRODUTOR_RURAL) {
            if (!empty($precadastro->inscricao_estadual)) {
                $score += 10;
                $fatores[] = [
                    'tipo' => 'positivo',
                    'titulo' => 'Produtor Rural com Inscrição Estadual/CAR informada',
                    'detalhe' => "Registro informado: {$precadastro->inscricao_estadual}.",
                ];
            } else {
                $score -= 10;
                $fatores[] = [
                    'tipo' => 'atencao',
                    'titulo' => 'Inscrição Estadual / CAR não preenchida no cadastro',
                    'detalhe' => 'Conferir o documento anexado para validar a inscrição estadual.',
                ];
            }
        }

        if (!empty($precadastro->cep) && !empty($precadastro->whatsapp) && !empty($precadastro->email)) {
            $score += 5;
            $fatores[] = [
                'tipo' => 'positivo',
                'titulo' => 'Dados de contato e endereço completos',
                'detalhe' => 'WhatsApp, e-mail e CEP preenchidos.',
            ];
        }

        $this->aplicarDocumentosEAntifraude($precadastro, $score, $fatores, true);

        $score = max(0, min(100, $score));
        if ($score < 35) {
            $faixa = 'CRITICO';
            $recomendacao = 'BLOQUEAR_REVISAR';
            $sugestaoLimcred = 0.0;
        } elseif ($score < 50) {
            $faixa = 'ALTO';
            $recomendacao = 'SOMENTE_A_VISTA';
            $sugestaoLimcred = 0.0;
        } elseif ($score < 75) {
            $faixa = 'MODERADO';
            $recomendacao = 'LIMITE_CONSERVADOR';
            $sugestaoLimcred = 1000.0;
        } else {
            $faixa = 'BAIXO';
            $recomendacao = 'LIMITE_CONSERVADOR';
            $sugestaoLimcred = 3000.0;
        }

        $fatores[] = [
            'tipo' => 'info',
            'titulo' => 'Análise gratuita em CPF não consulta negativações externas',
            'detalhe' => 'Para consultar score/pendências Serasa ou SPC em CPF/Produtor Rural, habilite um birô de crédito pago em Parâmetros.',
        ];

        return [
            'driver' => $this->getDriverName(),
            'provedor' => 'Interno (Cadastral + Antifraude)',
            'score' => $score,
            'score_maximo' => 100,
            'faixa_risco' => $faixa,
            'recomendacao' => $recomendacao,
            'sugestao_limcred' => $sugestaoLimcred,
            'situacao_receita' => null,
            'data_abertura' => null,
            'idade_meses' => null,
            'capital_social' => null,
            'porte' => $precadastro->tipo_pessoa === ParceiroPrecadastro::TIPO_PRODUTOR_RURAL ? 'PRODUTOR RURAL' : 'PESSOA FÍSICA',
            'simples_nacional' => null,
            'mei' => null,
            'qtd_socios' => 0,
            'qtd_pendencias' => 0,
            'valor_pendencias' => 0.0,
            'grupo_economico_json' => [],
            'fatores_json' => $fatores,
            'payload_bruto' => null,
        ];
    }

    protected function aplicarDocumentosEAntifraude(ParceiroPrecadastro $precadastro, int &$score, array &$fatores, bool $bonusPf = false): void
    {
        $docsConfig = $this->consultaService->getDocumentosConfig($precadastro->tipo_pessoa);
        $tiposEnviados = $precadastro->documentos->pluck('tipo_documento')->unique()->all();
        $faltantes = [];
        foreach ($docsConfig as $conf) {
            if (!empty($conf['obrigatorio']) && !in_array($conf['codigo'], $tiposEnviados, true)) {
                $faltantes[] = $conf['label'];
            }
        }

        if (empty($faltantes)) {
            $score += $bonusPf ? 15 : 5;
            $fatores[] = [
                'tipo' => 'positivo',
                'titulo' => 'Documentação obrigatória completa',
                'detalhe' => count($precadastro->documentos) . ' documento(s) anexado(s) e conferíveis.',
            ];
        } else {
            $score -= 10;
            $fatores[] = [
                'tipo' => 'atencao',
                'titulo' => 'Documentação obrigatória pendente',
                'detalhe' => 'Faltam: ' . implode(', ', $faltantes) . '.',
            ];
        }

        $aceite = $precadastro->ultimoAceite;
        if ($aceite) {
            if ($aceite->nivel_alerta === 'ALTO') {
                $score -= $bonusPf ? 25 : 20;
                $fatores[] = [
                    'tipo' => 'negativo',
                    'titulo' => 'Risco Antifraude ALTO no aceite',
                    'detalhe' => 'Redução de score até confirmação telefônica e revisão manual.',
                ];
            } elseif ($aceite->nivel_alerta === 'MEDIO') {
                $score -= $bonusPf ? 8 : 5;
                $fatores[] = [
                    'tipo' => 'atencao',
                    'titulo' => 'Alerta Antifraude MÉDIO no aceite',
                    'detalhe' => 'Verificar alertas de localização/IP antes da aprovação.',
                ];
            } elseif ($aceite->distancia_km !== null && $aceite->distancia_km <= 10) {
                $score += $bonusPf ? 10 : 3;
                $fatores[] = [
                    'tipo' => 'positivo',
                    'titulo' => "GPS do cliente compatível com o endereço ({$aceite->distancia_km} km)",
                    'detalhe' => 'Reforça a autenticidade da solicitação.',
                ];
            }
        }
    }
}
