<?php

namespace App\Console\Commands;

use App\Models\ParceiroConvite;
use App\Models\ParceiroPrecadastro;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExpirarPrecadastrosCommand extends Command
{
    protected $signature = 'precadastros:expirar';

    protected $description = 'Expira convites vencidos após 7 dias e marca pré-cadastros aguardando cliente como EXPIRADO.';

    public function handle(): int
    {
        $expirados = 0;

        $candidatos = ParceiroPrecadastro::whereIn('status', [
            ParceiroPrecadastro::STATUS_AGUARDANDO_CLIENTE,
            ParceiroPrecadastro::STATUS_PENDENTE_CLIENTE,
        ])->get();

        foreach ($candidatos as $precadastro) {
            $temConviteValido = ParceiroConvite::where('precadastro_id', $precadastro->id)
                ->whereNull('revogado_em')
                ->whereNull('usado_em')
                ->where('expira_em', '>', now())
                ->exists();

            if ($temConviteValido) {
                continue;
            }

            $jaTeveConvite = ParceiroConvite::where('precadastro_id', $precadastro->id)->exists();
            if (!$jaTeveConvite) {
                continue;
            }

            DB::transaction(function () use ($precadastro, &$expirados) {
                $anterior = $precadastro->status;
                $precadastro->update(['status' => ParceiroPrecadastro::STATUS_EXPIRADO]);
                $precadastro->registrarHistorico(
                    'EXPIRADO_AUTOMATICAMENTE',
                    $anterior,
                    ParceiroPrecadastro::STATUS_EXPIRADO,
                    null,
                    'SISTEMA',
                    'Pré-cadastro expirado automaticamente após vencimento do convite (7 dias).'
                );
                $expirados++;
            });
        }

        $this->info("Pré-cadastros expirados: {$expirados}.");
        return self::SUCCESS;
    }
}
