<?php

use App\Models\ParametroSistema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('usuarios') && !Schema::hasColumn('usuarios', 'pode_usar_assistente_ia')) {
            Schema::table('usuarios', function (Blueprint $table) {
                if (Schema::hasColumn('usuarios', 'pode_aprovar_cadastro')) {
                    $table->boolean('pode_usar_assistente_ia')->default(false)->after('pode_aprovar_cadastro');
                } else {
                    $table->boolean('pode_usar_assistente_ia')->default(false);
                }
            });
        }

        if (!Schema::hasTable('ia_cotacao_sessoes')) {
            Schema::create('ia_cotacao_sessoes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('usuario_id')->index();
                $table->unsignedBigInteger('parceiro_id')->nullable()->index();
                $table->unsignedBigInteger('cotacao_id')->nullable()->index();
                $table->string('status', 30)->default('RASCUNHO')->index(); // RASCUNHO | CONVERTIDA | DESCARTADA
                $table->longText('itens_json')->nullable();
                $table->unsignedInteger('total_tokens_in')->default(0);
                $table->unsignedInteger('total_tokens_out')->default(0);
                $table->string('ultimo_provedor', 30)->nullable();
                $table->string('ultimo_modelo', 80)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('ia_cotacao_mensagens')) {
            Schema::create('ia_cotacao_mensagens', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('sessao_id')->index();
                $table->string('role', 20); // user | assistant
                $table->string('tipo_entrada', 20)->default('texto'); // texto | foto | pdf | audio
                $table->text('conteudo_texto')->nullable();
                $table->string('anexo_path', 255)->nullable();
                $table->string('anexo_mime', 100)->nullable();
                $table->string('provedor', 30)->nullable();
                $table->string('modelo', 80)->nullable();
                $table->longText('resposta_estruturada_json')->nullable();
                $table->unsignedInteger('tokens_in')->nullable();
                $table->unsignedInteger('tokens_out')->nullable();
                $table->unsignedInteger('latencia_ms')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('parametros_sistema')) {
            $defaults = [
                [
                    'chave' => 'ASSISTENTE_IA_ATIVO',
                    'valor' => 'true',
                    'descricao' => 'Habilita o módulo de Assistente de IA na tela de cotação (também exige permissão por usuário)',
                    'tipo' => 'booleano',
                    'editavel_por' => 'administrador',
                ],
                [
                    'chave' => 'ASSISTENTE_IA_LIMITE_DIARIO_USUARIO',
                    'valor' => '60',
                    'descricao' => 'Limite máximo de mensagens enviadas ao Assistente de IA por usuário por dia',
                    'tipo' => 'numero',
                    'editavel_por' => 'administrador',
                ],
                [
                    'chave' => 'ASSISTENTE_IA_TEXTO_PROVEDOR',
                    'valor' => 'simulado',
                    'descricao' => 'Provedor de IA para entrada de Texto (simulado, gemini, openai, claude)',
                    'tipo' => 'texto',
                    'editavel_por' => 'administrador',
                ],
                [
                    'chave' => 'ASSISTENTE_IA_TEXTO_MODELO',
                    'valor' => 'gemini-3.5-flash-lite',
                    'descricao' => 'Modelo de IA utilizado para entrada de Texto',
                    'tipo' => 'texto',
                    'editavel_por' => 'administrador',
                ],
                [
                    'chave' => 'ASSISTENTE_IA_FOTO_PROVEDOR',
                    'valor' => 'simulado',
                    'descricao' => 'Provedor de IA para entrada de Foto (simulado, gemini, openai, claude)',
                    'tipo' => 'texto',
                    'editavel_por' => 'administrador',
                ],
                [
                    'chave' => 'ASSISTENTE_IA_FOTO_MODELO',
                    'valor' => 'gemini-3.5-flash-lite',
                    'descricao' => 'Modelo de IA utilizado para entrada de Foto',
                    'tipo' => 'texto',
                    'editavel_por' => 'administrador',
                ],
                [
                    'chave' => 'ASSISTENTE_IA_PDF_PROVEDOR',
                    'valor' => 'simulado',
                    'descricao' => 'Provedor de IA para entrada de PDF (simulado, gemini, openai, claude)',
                    'tipo' => 'texto',
                    'editavel_por' => 'administrador',
                ],
                [
                    'chave' => 'ASSISTENTE_IA_PDF_MODELO',
                    'valor' => 'gemini-3.5-flash-lite',
                    'descricao' => 'Modelo de IA utilizado para entrada de PDF',
                    'tipo' => 'texto',
                    'editavel_por' => 'administrador',
                ],
                [
                    'chave' => 'ASSISTENTE_IA_AUDIO_PROVEDOR',
                    'valor' => 'simulado',
                    'descricao' => 'Provedor de IA para entrada de Áudio (simulado, gemini, openai)',
                    'tipo' => 'texto',
                    'editavel_por' => 'administrador',
                ],
                [
                    'chave' => 'ASSISTENTE_IA_AUDIO_MODELO',
                    'valor' => 'gemini-3.5-flash-lite',
                    'descricao' => 'Modelo de IA utilizado para entrada de Áudio',
                    'tipo' => 'texto',
                    'editavel_por' => 'administrador',
                ],
                [
                    'chave' => 'ASSISTENTE_IA_GEMINI_KEY',
                    'valor' => '',
                    'descricao' => 'API Key criptografada do Google Gemini',
                    'tipo' => 'texto',
                    'editavel_por' => 'administrador',
                ],
                [
                    'chave' => 'ASSISTENTE_IA_OPENAI_KEY',
                    'valor' => '',
                    'descricao' => 'API Key criptografada da OpenAI',
                    'tipo' => 'texto',
                    'editavel_por' => 'administrador',
                ],
                [
                    'chave' => 'ASSISTENTE_IA_CLAUDE_KEY',
                    'valor' => '',
                    'descricao' => 'API Key criptografada da Anthropic (Claude)',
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
