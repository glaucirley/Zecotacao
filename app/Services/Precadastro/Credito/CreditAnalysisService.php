<?php

namespace App\Services\Precadastro\Credito;

use App\Models\ParametroSistema;
use App\Models\ParceiroAnaliseCredito;
use App\Models\ParceiroPrecadastro;

class CreditAnalysisService
{
    public function __construct(protected GratuitoCreditProvider $gratuitoProvider)
    {
    }

    public function resolveProvider(): CreditProviderInterface
    {
        $driver = strtoupper(trim((string) ParametroSistema::getVal('PRECADASTRO_CREDITO_DRIVER', 'GRATUITO')));

        // Ponto único de extensão futura para drivers pagos (SERASA, BOAVISTA, SPC, ASSERTIVA)
        return match ($driver) {
            default => $this->gratuitoProvider,
        };
    }

    public function executarAnalise(ParceiroPrecadastro $precadastro, ?int $usuarioId = null, bool $forcarNova = false): ParceiroAnaliseCredito
    {
        if (!$forcarNova) {
            $cache = $precadastro->analisesCredito()
                ->where('valido_ate', '>', now())
                ->latest('id')
                ->first();

            if ($cache) {
                return $cache;
            }
        }

        $provider = $this->resolveProvider();
        $dados = $provider->analisar($precadastro);

        $analise = ParceiroAnaliseCredito::create([
            'precadastro_id' => $precadastro->id,
            'driver' => $dados['driver'] ?? $provider->getDriverName(),
            'provedor' => $dados['provedor'] ?? null,
            'score' => $dados['score'] ?? null,
            'score_maximo' => $dados['score_maximo'] ?? 100,
            'faixa_risco' => $dados['faixa_risco'] ?? 'MODERADO',
            'recomendacao' => $dados['recomendacao'] ?? 'LIMITE_CONSERVADOR',
            'sugestao_limcred' => $dados['sugestao_limcred'] ?? null,
            'situacao_receita' => $dados['situacao_receita'] ?? null,
            'data_abertura' => $dados['data_abertura'] ?? null,
            'idade_meses' => $dados['idade_meses'] ?? null,
            'capital_social' => $dados['capital_social'] ?? null,
            'porte' => $dados['porte'] ?? null,
            'simples_nacional' => $dados['simples_nacional'] ?? null,
            'mei' => $dados['mei'] ?? null,
            'qtd_socios' => $dados['qtd_socios'] ?? 0,
            'qtd_pendencias' => $dados['qtd_pendencias'] ?? 0,
            'valor_pendencias' => $dados['valor_pendencias'] ?? 0,
            'grupo_economico_json' => $dados['grupo_economico_json'] ?? [],
            'fatores_json' => $dados['fatores_json'] ?? [],
            'payload_bruto' => $dados['payload_bruto'] ?? null,
            'solicitado_por_id' => $usuarioId,
            'valido_ate' => now()->addDays(15),
        ]);

        $precadastro->registrarHistorico(
            'ANALISE_CREDITO_EXECUTADA',
            $precadastro->status,
            $precadastro->status,
            $usuarioId,
            $usuarioId ? 'USUARIO' : 'SISTEMA',
            "Análise de crédito ({$analise->driver}): Score {$analise->score}/{$analise->score_maximo} — Risco {$analise->faixa_risco}.",
            [
                'analise_id' => $analise->id,
                'score' => $analise->score,
                'faixa_risco' => $analise->faixa_risco,
                'recomendacao' => $analise->recomendacao,
            ]
        );

        return $analise;
    }
}
