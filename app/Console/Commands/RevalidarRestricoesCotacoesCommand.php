<?php

namespace App\Console\Commands;

use App\Models\Cotacao;
use App\Services\RestricaoComercialService;
use Illuminate\Console\Command;

class RevalidarRestricoesCotacoesCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'cotacoes:revalidar-restricoes
                            {--days=7 : Quantidade de dias recentes para analisar}
                            {--cotacao= : Número específico da cotação (ex: COT-2026-000120)}
                            {--apply : Aplica o bloqueio (restricao_efeito=B) e recálculo de totais nas cotações ainda não faturadas}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Audita e revalida restrições comerciais (AD_EXCMARCA / AD_EXCPRODUTO) em cotações recentes sem excluir dados';

    /**
     * Execute the console command.
     */
    public function handle(RestricaoComercialService $restricaoService): int
    {
        $days = max(1, (int)$this->option('days'));
        $cotacaoNum = trim((string)$this->option('cotacao'));
        $apply = (bool)$this->option('apply');

        $editableStatuses = ['EM_CRIACAO', 'RASCUNHO', 'AGUARDANDO_GESTOR', 'COM_DIRETOR', 'APROVADA'];
        $ignoredStatuses = ['CANCELADA', 'PERDIDA', 'EXPIRADA'];

        $query = Cotacao::with(['parceiro', 'representante', 'itens.produto'])
            ->whereNotIn('status', $ignoredStatuses)
            ->orderByDesc('id');

        if ($cotacaoNum !== '') {
            $query->where('numero', $cotacaoNum);
        } else {
            $query->where('created_at', '>=', now()->subDays($days));
        }

        $quotes = $query->get();

        if ($quotes->isEmpty()) {
            $this->info('Nenhuma cotação encontrada para os critérios informados.');
            return self::SUCCESS;
        }

        $this->info(sprintf(
            'Analisando %d cotação(ões) (%s)...',
            $quotes->count(),
            $apply ? 'MODO APLICAR' : 'MODO SIMULAÇÃO / SOMENTE LEITURA'
        ));

        $affectedQuotes = 0;
        $updatedQuotes = 0;
        $lockedQuotesToReview = 0;

        foreach ($quotes as $quote) {
            $codVend = trim((string)($quote->representante?->codigo_sankhya ?: $quote->parceiro?->vendedor_1_codigo ?: ''));
            $codParc = trim((string)($quote->parceiro?->codigo_sankhya ?? ''));
            if ($codVend === '' || $codParc === '') {
                continue;
            }

            $canal = ($quote->origem === 'whatsapp_ia') ? 'N8N' : 'ZC';
            $foundRestricted = [];

            foreach ($quote->itens as $item) {
                if ($item->nao_encontrado && empty($item->produto_id)) {
                    continue;
                }
                $codProd = trim((string)($item->produto?->codigo_sankhya ?? ''));
                if ($codProd === '') {
                    continue;
                }

                $res = $restricaoService->validarItem($codVend, $codParc, $codProd, $canal);
                if (!empty($res['sucesso_consulta']) && ($res['efeito'] ?? 'L') === 'B') {
                    $foundRestricted[] = [
                        'codprod' => $codProd,
                        'descricao' => $item->produto?->descricao ?? $item->descricao_original ?? '-',
                        'fonte' => $res['fonte'] ?? 'RESTRICAO',
                        'msg' => $res['msg_vendedor'] ?? 'Restrito comercialmente',
                        'ja_marcado' => ($item->restricao_efeito === 'B'),
                    ];
                }
            }

            if (empty($foundRestricted)) {
                continue;
            }

            $affectedQuotes++;
            $this->newLine();
            $this->warn(sprintf(
                '[%s] Status: %s | Cliente: %s (%s) | Vendedor: %s',
                $quote->numero,
                $quote->status,
                $quote->parceiro?->razao_social ?? '-',
                $codParc,
                $quote->representante?->nome ?? $codVend
            ));

            foreach ($foundRestricted as $r) {
                $flag = $r['ja_marcado'] ? 'já marcado' : 'ESTAVA LIBERADO';
                $this->line("  - {$r['codprod']} | {$r['descricao']} | {$r['fonte']} ({$flag}): {$r['msg']}");
            }

            if ($apply) {
                if (in_array($quote->status, $editableStatuses, true)) {
                    $restricaoService->validarCotacao($quote, $canal);
                    $updatedQuotes++;
                    $this->info("  -> Atualizada: itens marcados com restrição e totais recalculados.");
                } else {
                    $lockedQuotesToReview++;
                    $this->error("  -> Não alterada automaticamente (status {$quote->status} já finalizado/faturado). Revisar manualmente.");
                }
            }
        }

        $this->newLine();
        $this->info("Resumo: {$affectedQuotes} cotação(ões) com itens restritos encontrada(s).");
        if ($apply) {
            $this->info("Atualizadas automaticamente: {$updatedQuotes}.");
            if ($lockedQuotesToReview > 0) {
                $this->warn("Já finalizadas/faturadas (revisão manual): {$lockedQuotesToReview}.");
            }
        } elseif ($affectedQuotes > 0) {
            $this->comment('Para aplicar a correção nas cotações ainda não faturadas, execute novamente com --apply.');
        }

        return self::SUCCESS;
    }
}
