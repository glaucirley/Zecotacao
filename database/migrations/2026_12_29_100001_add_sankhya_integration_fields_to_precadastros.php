<?php

use App\Models\ParametroSistema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('parceiro_precadastros')) {
            Schema::table('parceiro_precadastros', function (Blueprint $table) {
                if (!Schema::hasColumn('parceiro_precadastros', 'integracao_modo')) {
                    $table->string('integracao_modo', 30)->nullable();
                }
                if (!Schema::hasColumn('parceiro_precadastros', 'integrado_em')) {
                    $table->timestamp('integrado_em')->nullable();
                }
                if (!Schema::hasColumn('parceiro_precadastros', 'tentativas_integracao')) {
                    $table->unsignedSmallInteger('tentativas_integracao')->default(0);
                }
                if (!Schema::hasColumn('parceiro_precadastros', 'ultima_tentativa_integracao_em')) {
                    $table->timestamp('ultima_tentativa_integracao_em')->nullable();
                }
                if (!Schema::hasColumn('parceiro_precadastros', 'erro_integracao_msg')) {
                    $table->text('erro_integracao_msg')->nullable();
                }
                if (!Schema::hasColumn('parceiro_precadastros', 'integracao_payload_json')) {
                    $table->longText('integracao_payload_json')->nullable();
                }
            });
        }

        if (Schema::hasTable('parametros_sistema')) {
            $defaults = [
                [
                    'chave' => 'PRECADASTRO_SANKHYA_MODO',
                    'valor' => 'SIMULADO',
                    'descricao' => 'Modo de integração de parceiros aprovados com o Sankhya (SIMULADO, ORACLE_PROCEDURE ou MANUAL)',
                    'tipo' => 'texto',
                    'editavel_por' => 'administrador',
                ],
                [
                    'chave' => 'PRECADASTRO_SANKHYA_PROCEDURE',
                    'valor' => 'AD_STP_ZC_INSERE_PARCEIRO',
                    'descricao' => 'Nome da procedure Oracle utilizada para cadastrar parceiros no Sankhya',
                    'tipo' => 'texto',
                    'editavel_por' => 'administrador',
                ],
                [
                    'chave' => 'SANKHYA_WRITE_DB_HOST',
                    'valor' => '',
                    'descricao' => 'Host Oracle da conexão de escrita (vazio = herda SANKHYA_DB_HOST)',
                    'tipo' => 'texto',
                    'editavel_por' => 'administrador',
                ],
                [
                    'chave' => 'SANKHYA_WRITE_DB_PORT',
                    'valor' => '',
                    'descricao' => 'Porta Oracle da conexão de escrita (vazio = herda SANKHYA_DB_PORT)',
                    'tipo' => 'texto',
                    'editavel_por' => 'administrador',
                ],
                [
                    'chave' => 'SANKHYA_WRITE_DB_NAME',
                    'valor' => '',
                    'descricao' => 'Service Name/SID Oracle da conexão de escrita (vazio = herda SANKHYA_DB_NAME)',
                    'tipo' => 'texto',
                    'editavel_por' => 'administrador',
                ],
                [
                    'chave' => 'SANKHYA_WRITE_DB_USER',
                    'valor' => '',
                    'descricao' => 'Usuário Oracle dedicado de integração (ex.: ZECOTACAO_INT)',
                    'tipo' => 'texto',
                    'editavel_por' => 'administrador',
                ],
                [
                    'chave' => 'SANKHYA_WRITE_DB_PASS',
                    'valor' => '',
                    'descricao' => 'Senha criptografada do usuário Oracle dedicado de integração',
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
