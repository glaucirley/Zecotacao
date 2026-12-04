<?php

namespace App\Console\Commands;

use App\Models\Notificacao;
use App\Models\ParceiroPrecadastro;
use App\Models\User;
use Illuminate\Console\Command;

class AlertarFilaPrecadastrosCommand extends Command
{
    protected $signature = 'precadastros:alertar-sla';

    protected $description = 'Alerta aprovadores quando houver pré-cadastros confirmados aguardando análise há mais de 24 horas.';

    public function handle(): int
    {
        $pendentes = ParceiroPrecadastro::where('status', ParceiroPrecadastro::STATUS_CLIENTE_CONFIRMOU)
            ->where('cliente_confirmou_em', '<=', now()->subHours(24))
            ->count();

        if ($pendentes === 0) {
            $this->info('Nenhum pré-cadastro com SLA > 24h.');
            return self::SUCCESS;
        }

        $aprovadores = User::where('ativo', true)
            ->where('pode_aprovar_cadastro', true)
            ->pluck('id');

        foreach ($aprovadores as $userId) {
            $jaNotificadoHoje = Notificacao::where('usuario_id', $userId)
                ->where('link', '/aprovacoes-parceiros')
                ->whereDate('created_at', today())
                ->exists();

            if (!$jaNotificadoHoje) {
                Notificacao::create([
                    'usuario_id' => $userId,
                    'titulo' => 'Fila de Cadastro de Parceiros (> 24h)',
                    'mensagem' => "Existem {$pendentes} pré-cadastro(s) confirmado(s) aguardando sua análise há mais de 24 horas.",
                    'link' => '/aprovacoes-parceiros',
                    'lida' => false,
                ]);
            }
        }

        $this->info("Alerta SLA enviado para {$aprovadores->count()} aprovador(es) ({$pendentes} pendente(s)).");
        return self::SUCCESS;
    }
}
