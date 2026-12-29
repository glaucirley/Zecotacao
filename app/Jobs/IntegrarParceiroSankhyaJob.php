<?php

namespace App\Jobs;

use App\Models\ParceiroPrecadastro;
use App\Services\Precadastro\SankhyaPartnerIntegrationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class IntegrarParceiroSankhyaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public array $backoff = [15, 60, 180];
    public int $timeout = 30;

    public function __construct(
        public int $precadastroId,
        public ?int $usuarioId = null
    ) {
    }

    public function handle(SankhyaPartnerIntegrationService $service): void
    {
        $precadastro = ParceiroPrecadastro::find($this->precadastroId);
        if (!$precadastro) {
            return;
        }

        if ($precadastro->status === ParceiroPrecadastro::STATUS_INTEGRADO && !empty($precadastro->codigo_sankhya_gerado)) {
            return;
        }

        $result = $service->integrar($precadastro, $this->usuarioId);

        if (empty($result['success']) && $service->getModo() === SankhyaPartnerIntegrationService::MODO_ORACLE_PROCEDURE) {
            $msg = (string) ($result['message'] ?? 'Erro transitório ao integrar no Sankhya.');
            $isPermanent = str_contains($msg, 'CPF/CNPJ inválido')
                || str_contains($msg, 'Cidade não localizada')
                || str_contains($msg, 'incompleta');

            if (!$isPermanent && $this->attempts() < $this->tries) {
                throw new \RuntimeException($msg);
            }
        }
    }
}
