<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\SankhyaDatabaseService;
use App\Models\Parceiro;

class SyncPartnerSellersCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sankhya:sync-vendedores 
                            {--codparc= : Código Sankhya de um cliente específico para sincronizar}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sincroniza em massa e rapidamente as carteiras de vendedores (Vendedores 1 a 6 e Carteira Livre) da TGFPAR do Sankhya para os clientes';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $specificCod = $this->option('codparc');
        if (!empty($specificCod)) {
            $this->info("Iniciando sincronização de vendedores do cliente Sankhya #{$specificCod}...");
        } else {
            $this->info("Iniciando sincronização em massa de carteiras de vendedores da TGFPAR (Sankhya)...");
        }

        try {
            $db = resolve(SankhyaDatabaseService::class);
            $result = $db->syncAllPartnerSellers($specificCod);

            if ($result['success']) {
                \Illuminate\Support\Facades\Cache::increment('partners_cache_version');
                $this->info("✓ Sincronização concluída com sucesso!");
                $this->info("  Total de registros analisados no Oracle: {$result['total_oracle']}");
                $this->info("  Total de clientes atualizados no Zé Cotação: {$result['count']}");

                if (!empty($result['amostra'])) {
                    $this->line("\nAmostra dos primeiros dados recebidos do Sankhya:");
                    foreach ($result['amostra'] as $item) {
                        $p = $item['CODPARC'] ?? $item['codparc'] ?? '?';
                        $v1 = $item['VENDEDOR_1'] ?? $item['vendedor_1'] ?? '-';
                        $v2 = $item['VENDEDOR_2'] ?? $item['vendedor_2'] ?? '-';
                        $v6 = $item['VENDEDOR_6'] ?? $item['vendedor_6'] ?? '-';
                        $cl = $item['CARTEIRA_LIVRE'] ?? $item['carteira_livre'] ?? 'N';
                        $this->line("  - Cliente #{$p} | V1: {$v1} | V2: {$v2} | V6(TLMKT): {$v6} | Carteira Livre: {$cl}");
                    }
                }

                $totalParceiros = Parceiro::count();
                $totalComVendedor = Parceiro::where(function ($q) {
                    $q->whereNotNull('vendedor_1_codigo')->where('vendedor_1_codigo', '!=', '')
                      ->orWhereNotNull('vendedor_2_codigo')->where('vendedor_2_codigo', '!=', '')
                      ->orWhereNotNull('vendedor_3_codigo')->where('vendedor_3_codigo', '!=', '')
                      ->orWhereNotNull('vendedor_4_codigo')->where('vendedor_4_codigo', '!=', '')
                      ->orWhereNotNull('vendedor_5_codigo')->where('vendedor_5_codigo', '!=', '')
                      ->orWhereNotNull('vendedor_6_codigo')->where('vendedor_6_codigo', '!=', '');
                })->count();
                $totalCarteiraLivre = Parceiro::where('carteira_livre', true)->count();

                $this->newLine();
                $this->info("=== Status Atual da Base de Clientes ===");
                $this->info("  Total de Clientes Cadastrados: {$totalParceiros}");
                $this->info("  Clientes com Vendedor(es) Vinculado(s): {$totalComVendedor}");
                $this->info("  Clientes com Carteira Livre (AD_CARTLIVRE): {$totalCarteiraLivre}");

                return Command::SUCCESS;
            }

            $this->error("Falha ao sincronizar vendedores do Oracle:");
            $this->error($result['error'] ?? 'Erro desconhecido');
            return Command::FAILURE;

        } catch (\Throwable $e) {
            $this->error("Exceção durante a execução: " . $e->getMessage());
            return Command::FAILURE;
        }
    }
}
