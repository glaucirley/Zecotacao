<?php

namespace App\Console\Commands;

use App\Models\ParametroSistema;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;

class HomologSanitizarCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'homolog:sanitizar {--dry-run : Apenas exibe o que seria sanitizado sem alterar o banco}';

    /**
     * The console command description.
     */
    protected $description = 'Remove/substitui credenciais Sankhya e webhooks sensíveis em ambiente de homologação.';

    /**
     * Chaves fixas de conexão Sankhya que devem ser sanitizadas.
     */
    private const SANKHYA_KEYS = [
        'SANKHYA_DB_HOST' => '127.0.0.1',
        'SANKHYA_DB_PORT' => '1521',
        'SANKHYA_DB_NAME' => 'XE',
        'SANKHYA_DB_USER' => 'homolog_desativado',
        'SANKHYA_DB_PASS' => '__ENCRYPT_PASS__',
        'SANKHYA_SSH_HOST' => '',
        'SANKHYA_SSH_USER' => '',
    ];

    /**
     * Termos que identificam parâmetros de webhooks/integrações sensíveis.
     */
    private const SENSITIVE_PATTERNS = [
        'WEBHOOK',
        'N8N',
        'WHATSAPP',
        'TOKEN',
        'API_KEY',
    ];

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('BLOQUEADO: Este comando nunca pode ser executado com APP_ENV=production.');
            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $parametros = ParametroSistema::all();
        $alvos = [];

        foreach ($parametros as $param) {
            $chaveUpper = strtoupper($param->chave);

            if (array_key_exists($chaveUpper, self::SANKHYA_KEYS)) {
                $novoValor = self::SANKHYA_KEYS[$chaveUpper] === '__ENCRYPT_PASS__'
                    ? ($dryRun ? '[SENHA CRIPTOGRAFADA PLACEHOLDER]' : Crypt::encryptString('homolog_desativado'))
                    : self::SANKHYA_KEYS[$chaveUpper];

                $alvos[] = [
                    'param' => $param,
                    'motivo' => 'Conexão Sankhya',
                    'novo_valor' => $novoValor,
                    'exibir_valor' => self::SANKHYA_KEYS[$chaveUpper] === '__ENCRYPT_PASS__'
                        ? '[CRIPTOGRAFADO]'
                        : ($novoValor === '' ? '(vazio)' : $novoValor),
                ];
                continue;
            }

            foreach (self::SENSITIVE_PATTERNS as $pattern) {
                if (str_contains($chaveUpper, $pattern)) {
                    $alvos[] = [
                        'param' => $param,
                        'motivo' => "Padrão {$pattern}",
                        'novo_valor' => '',
                        'exibir_valor' => '(vazio)',
                    ];
                    break;
                }
            }
        }

        if (empty($alvos)) {
            $this->info('Nenhum parâmetro sensível encontrado para sanitizar.');
            return self::SUCCESS;
        }

        $rows = array_map(static function (array $item) {
            return [
                $item['param']->chave,
                $item['motivo'],
                $item['exibir_valor'],
            ];
        }, $alvos);

        $this->table(['Chave', 'Motivo', 'Novo Valor'], $rows);

        if ($dryRun) {
            $this->warn('Modo --dry-run ativo: nenhuma alteração foi gravada no banco.');
            return self::SUCCESS;
        }

        foreach ($alvos as $item) {
            $item['param']->update(['valor' => $item['novo_valor']]);
        }

        $this->info(count($alvos) . ' parâmetro(s) sanitizado(s) com sucesso.');
        return self::SUCCESS;
    }
}
