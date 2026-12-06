<?php

use App\Models\ParametroSistema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('parceiro_analises_credito')) {
            Schema::create('parceiro_analises_credito', function (Blueprint $table) {
                $table->id();
                $table->foreignId('precadastro_id')->constrained('parceiro_precadastros')->cascadeOnDelete();
                $table->string('driver', 30)->default('GRATUITO');
                $table->string('provedor', 80)->nullable();
                $table->unsignedSmallInteger('score')->nullable();
                $table->unsignedSmallInteger('score_maximo')->default(100);
                $table->string('faixa_risco', 20)->default('MODERADO')->index(); // BAIXO, MODERADO, ALTO, CRITICO
                $table->string('recomendacao', 40)->default('LIMITE_CONSERVADOR'); // CREDITO_PADRAO, LIMITE_CONSERVADOR, SOMENTE_A_VISTA, BLOQUEAR_REVISAR
                $table->decimal('sugestao_limcred', 15, 2)->nullable();
                $table->string('situacao_receita', 60)->nullable();
                $table->date('data_abertura')->nullable();
                $table->unsignedInteger('idade_meses')->nullable();
                $table->decimal('capital_social', 15, 2)->nullable();
                $table->string('porte', 60)->nullable();
                $table->boolean('simples_nacional')->nullable();
                $table->boolean('mei')->nullable();
                $table->unsignedSmallInteger('qtd_socios')->default(0);
                $table->unsignedInteger('qtd_pendencias')->default(0);
                $table->decimal('valor_pendencias', 15, 2)->default(0);
                $table->json('grupo_economico_json')->nullable();
                $table->json('fatores_json')->nullable();
                $table->json('payload_bruto')->nullable();
                $table->foreignId('solicitado_por_id')->nullable()->constrained('usuarios')->nullOnDelete();
                $table->timestamp('valido_ate')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('parametros_sistema')) {
            ParametroSistema::firstOrCreate(
                ['chave' => 'PRECADASTRO_CREDITO_DRIVER'],
                [
                    'valor' => 'GRATUITO',
                    'descricao' => 'Driver de análise de crédito no pré-cadastro (GRATUITO; extensível para birôs como SERASA, BOAVISTA, SPC, ASSERTIVA)',
                    'tipo' => 'texto',
                    'editavel_por' => 'administrador',
                ]
            );

            $termo = ParametroSistema::where('chave', 'TERMO_CADASTRO_TEXTO')->first();
            if ($termo && is_string($termo->valor) && !str_contains(mb_strtolower($termo->valor), 'proteção ao crédito')) {
                $termo->update([
                    'valor' => rtrim($termo->valor) . "\n\nAutorizo ainda a consulta de informações cadastrais e de crédito junto a bancos de dados públicos e órgãos de proteção ao crédito (como Serasa, SPC, Boa Vista e similares) para fins exclusivos de análise de risco e concessão de limite comercial.",
                ]);
            }
        }
    }

    public function down(): void
    {
        // Migration estritamente aditiva.
    }
};
