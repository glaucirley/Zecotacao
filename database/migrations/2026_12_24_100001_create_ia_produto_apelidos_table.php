<?php

use App\Models\ParametroSistema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ia_produto_apelidos')) {
            Schema::create('ia_produto_apelidos', function (Blueprint $table) {
                $table->id();
                $table->string('termo_normalizado', 180)->index();
                $table->string('termo_original', 255);
                $table->unsignedBigInteger('produto_id')->index();
                $table->unsignedBigInteger('parceiro_id')->nullable()->index();
                $table->string('escopo_chave', 40); // 'global' | 'parceiro:{id}'
                $table->string('origem', 20)->default('AUTO'); // AUTO | MANUAL
                $table->unsignedInteger('vezes_confirmado')->default(1);
                $table->unsignedBigInteger('ultimo_usuario_id')->nullable();
                $table->timestamp('ultimo_uso_em')->nullable();
                $table->boolean('ativo')->default(true);
                $table->timestamps();

                $table->unique(['termo_normalizado', 'produto_id', 'escopo_chave'], 'uq_ia_apelido_termo_prod_escopo');
                $table->index(['termo_normalizado', 'ativo'], 'idx_ia_apelido_lookup');
            });
        }

        if (Schema::hasTable('parametros_sistema')) {
            $defaults = [
                [
                    'chave' => 'ASSISTENTE_IA_APELIDOS_ATIVO',
                    'valor' => 'true',
                    'descricao' => 'Habilita o Dicionário de Apelidos do Assistente de IA (aprendizado automático e manual)',
                    'tipo' => 'booleano',
                    'editavel_por' => 'administrador',
                ],
                [
                    'chave' => 'ASSISTENTE_IA_APELIDOS_MIN_CONFIRMACOES',
                    'valor' => '2',
                    'descricao' => 'Quantidade mínima de confirmações globais para o dicionário resolver um termo automaticamente',
                    'tipo' => 'numero',
                    'editavel_por' => 'administrador',
                ],
                [
                    'chave' => 'ASSISTENTE_IA_APELIDOS_MODO',
                    'valor' => 'INTELIGENTE_VARIACAO',
                    'descricao' => 'Comportamento do dicionário de apelidos com variações/gramaturas (INTELIGENTE_VARIACAO, AUTO_COM_TROCA, SOMENTE_SUGESTAO)',
                    'tipo' => 'texto',
                    'editavel_por' => 'administrador',
                ],
            ];

            foreach ($defaults as $param) {
                ParametroSistema::firstOrCreate(['chave' => $param['chave']], $param);
            }
        }
    }

    public function down(): void
    {
        // Migration estritamente aditiva.
    }
};
