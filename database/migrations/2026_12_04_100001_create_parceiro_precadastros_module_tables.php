<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('usuarios') && !Schema::hasColumn('usuarios', 'pode_aprovar_cadastro')) {
            Schema::table('usuarios', function (Blueprint $table) {
                $table->boolean('pode_aprovar_cadastro')->default(false)->after('acesso_chat');
            });
        }

        if (!Schema::hasTable('parceiro_precadastros')) {
            Schema::create('parceiro_precadastros', function (Blueprint $table) {
                $table->id();
                $table->string('tipo_pessoa', 20)->index(); // PJ, PF, PRODUTOR_RURAL
                $table->string('cpf_cnpj', 20)->index();
                $table->string('fonte_dados', 20)->default('MANUAL'); // RECEITA, MANUAL
                $table->json('snapshot_receita')->nullable();

                $table->string('razao_social', 255);
                $table->string('nome_fantasia', 255)->nullable();
                $table->string('inscricao_estadual', 50)->nullable();
                $table->string('email', 255)->nullable();
                $table->string('telefone', 50)->nullable();
                $table->string('whatsapp', 50)->nullable();
                $table->string('contato_nome', 150)->nullable();

                $table->string('cep', 12)->nullable();
                $table->string('logradouro', 255)->nullable();
                $table->string('numero', 40)->nullable();
                $table->string('complemento', 120)->nullable();
                $table->string('bairro', 120)->nullable();
                $table->string('cidade', 120)->nullable();
                $table->string('uf', 2)->nullable();
                $table->string('codigo_ibge', 12)->nullable();

                $table->text('observacoes_representante')->nullable();
                $table->text('observacoes_cliente')->nullable();

                // Campos comerciais Sankhya definidos na aprovação
                $table->string('codreg', 30)->nullable();
                $table->string('codtab', 30)->nullable();
                $table->string('codtipparc', 30)->nullable();
                $table->string('classificms', 30)->nullable();
                $table->decimal('limcred', 15, 2)->nullable();
                $table->boolean('bloquear')->default(false);
                $table->string('codvend', 30)->nullable();

                $table->string('status', 30)->default('RASCUNHO')->index();
                $table->foreignId('criado_por_id')->constrained('usuarios');
                $table->foreignId('aprovado_por_id')->nullable()->constrained('usuarios')->nullOnDelete();
                $table->timestamp('aprovado_em')->nullable();
                $table->timestamp('cliente_confirmou_em')->nullable();
                $table->text('motivo_devolucao_recusa')->nullable();

                $table->timestamp('confirmacao_telefonica_em')->nullable();
                $table->text('confirmacao_telefonica_obs')->nullable();
                $table->foreignId('confirmacao_telefonica_por_id')->nullable()->constrained('usuarios')->nullOnDelete();

                $table->foreignId('parceiro_id')->nullable()->constrained('parceiros')->nullOnDelete();
                $table->string('codigo_sankhya_gerado', 50)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('parceiro_convites')) {
            Schema::create('parceiro_convites', function (Blueprint $table) {
                $table->id();
                $table->foreignId('precadastro_id')->constrained('parceiro_precadastros')->cascadeOnDelete();
                $table->string('token_hash', 64)->unique();
                $table->string('canal', 20)->default('whatsapp'); // whatsapp, email, ambos
                $table->string('destino_whatsapp', 50)->nullable();
                $table->string('destino_email', 255)->nullable();
                $table->string('status_envio', 30)->default('PENDENTE'); // PENDENTE, ENVIADO, ERRO
                $table->text('erro_envio')->nullable();
                $table->timestamp('enviado_em')->nullable();
                $table->timestamp('expira_em')->index();
                $table->timestamp('revogado_em')->nullable();
                $table->timestamp('usado_em')->nullable();
                $table->foreignId('criado_por_id')->constrained('usuarios');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('parceiro_otps')) {
            Schema::create('parceiro_otps', function (Blueprint $table) {
                $table->id();
                $table->foreignId('convite_id')->constrained('parceiro_convites')->cascadeOnDelete();
                $table->foreignId('precadastro_id')->constrained('parceiro_precadastros')->cascadeOnDelete();
                $table->string('codigo_hash', 255);
                $table->string('canal', 20)->default('whatsapp');
                $table->string('destino', 255)->nullable();
                $table->unsignedTinyInteger('tentativas')->default(0);
                $table->unsignedTinyInteger('max_tentativas')->default(5);
                $table->timestamp('expira_em')->index();
                $table->timestamp('verificado_em')->nullable();
                $table->string('ip_solicitacao', 45)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('parceiro_aceites')) {
            Schema::create('parceiro_aceites', function (Blueprint $table) {
                $table->id();
                $table->foreignId('precadastro_id')->constrained('parceiro_precadastros')->cascadeOnDelete();
                $table->foreignId('convite_id')->constrained('parceiro_convites')->cascadeOnDelete();
                $table->string('termo_versao', 30);
                $table->string('termo_texto_hash', 64);

                $table->string('ip', 45)->nullable();
                $table->string('isp', 150)->nullable();
                $table->string('ip_cidade', 120)->nullable();
                $table->string('ip_uf', 10)->nullable();
                $table->text('user_agent')->nullable();
                $table->string('fingerprint', 128)->nullable()->index();

                $table->decimal('gps_latitude', 10, 7)->nullable();
                $table->decimal('gps_longitude', 10, 7)->nullable();
                $table->decimal('gps_precisao_m', 10, 2)->nullable();
                $table->decimal('endereco_latitude', 10, 7)->nullable();
                $table->decimal('endereco_longitude', 10, 7)->nullable();
                $table->decimal('distancia_km', 10, 2)->nullable();

                $table->string('nivel_alerta', 20)->default('PENDENTE')->index(); // PENDENTE, OK, INFO, MEDIO, ALTO
                $table->json('alertas_json')->nullable();
                $table->timestamp('enriquecido_em')->nullable();
                $table->timestamp('aceito_em')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('parceiro_documentos')) {
            Schema::create('parceiro_documentos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('precadastro_id')->constrained('parceiro_precadastros')->cascadeOnDelete();
                $table->string('tipo_documento', 60)->index();
                $table->string('rotulo_documento', 120)->nullable();
                $table->string('disco', 30)->default('local');
                $table->string('caminho', 500);
                $table->string('nome_original', 255);
                $table->string('mime_real', 120);
                $table->unsignedBigInteger('tamanho_bytes');
                $table->string('hash_sha256', 64);
                $table->string('enviado_por', 20)->default('CLIENTE'); // CLIENTE, REPRESENTANTE, APROVADOR
                $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('parceiro_precadastro_historico')) {
            Schema::create('parceiro_precadastro_historico', function (Blueprint $table) {
                $table->id();
                $table->foreignId('precadastro_id')->constrained('parceiro_precadastros')->cascadeOnDelete();
                $table->string('evento', 60)->index();
                $table->string('status_anterior', 30)->nullable();
                $table->string('status_novo', 30)->nullable();
                $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->nullOnDelete();
                $table->string('ator_tipo', 20)->default('USUARIO'); // USUARIO, CLIENTE, SISTEMA
                $table->text('descricao')->nullable();
                $table->json('metadados')->nullable();
                $table->string('ip', 45)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('representante_checkins')) {
            Schema::create('representante_checkins', function (Blueprint $table) {
                $table->id();
                $table->foreignId('precadastro_id')->constrained('parceiro_precadastros')->cascadeOnDelete();
                $table->foreignId('usuario_id')->constrained('usuarios')->cascadeOnDelete();
                $table->string('acao', 30)->default('CRIACAO'); // CRIACAO, CONVITE
                $table->string('ip', 45)->nullable();
                $table->text('user_agent')->nullable();
                $table->string('fingerprint', 128)->nullable()->index();
                $table->decimal('gps_latitude', 10, 7)->nullable();
                $table->decimal('gps_longitude', 10, 7)->nullable();
                $table->decimal('gps_precisao_m', 10, 2)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        // Migration estritamente aditiva conforme regra do projeto (sem remoções destrutivas).
    }
};
