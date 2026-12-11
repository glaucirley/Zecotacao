<?php

use App\Models\ParametroSistema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('parceiro_termos')) {
            Schema::create('parceiro_termos', function (Blueprint $table) {
                $table->id();
                $table->string('versao', 30)->unique();
                $table->string('titulo', 255);
                $table->longText('conteudo');
                $table->string('texto_checkbox', 255);
                $table->string('hash_sha256', 64);
                $table->boolean('ativo')->default(false)->index();
                $table->string('motivo_alteracao', 500)->nullable();
                $table->foreignId('criado_por_id')->nullable()->constrained('usuarios')->nullOnDelete();
                $table->timestamp('publicado_em')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('parceiro_aceites')) {
            Schema::table('parceiro_aceites', function (Blueprint $table) {
                if (!Schema::hasColumn('parceiro_aceites', 'termo_id')) {
                    $table->foreignId('termo_id')->nullable()->after('convite_id')->constrained('parceiro_termos')->nullOnDelete();
                }
                if (!Schema::hasColumn('parceiro_aceites', 'confirmante_nome')) {
                    $table->string('confirmante_nome', 150)->nullable()->after('termo_texto_hash');
                }
                if (!Schema::hasColumn('parceiro_aceites', 'confirmante_cpf')) {
                    $table->string('confirmante_cpf', 14)->nullable()->after('confirmante_nome');
                }
            });
        }

        $titulo = 'TERMO DE ACEITE E CONFIRMAÇÃO DE CADASTRO';
        $conteudo = <<<'TXT'
Ao clicar em “Confirmo e aceito”, declaro que:

1. Solicitei meu cadastro como cliente da CENTRAL DE ABASTECIMENTO E VETERINÁRIA LTDA, CNPJ 38.510.210/0001-00, empresa que conheço e reconheço.

2. Conferi os dados exibidos nesta tela, preenchidos com o auxílio do representante comercial, e confirmo que são verdadeiros e atuais. Comprometo-me a informar qualquer alteração.

3. Sou o titular do cadastro ou, se pessoa jurídica, tenho poderes ou autorização para confirmá-lo em nome da empresa.

4. Estou ciente de que meus dados serão utilizados para cadastro, análise de crédito, pedidos, faturamento, entrega e cobrança, e poderão ser compartilhados, no que for necessário, com representantes, transportadoras, instituições financeiras e órgãos de proteção ao crédito, conforme a Lei nº 13.709/2018 (LGPD).

5. Realizo este aceite pessoalmente e reconheço sua validade como manifestação eletrônica da minha vontade, autorizando o registro de data, hora, IP e dispositivo utilizado como comprovação.
TXT;
        $textoCheckbox = 'Li e estou de acordo com as declarações acima.';
        $hash = hash('sha256', $titulo . "\n" . $conteudo . "\n" . $textoCheckbox);

        if (Schema::hasTable('parceiro_termos') && !DB::table('parceiro_termos')->where('versao', 'v1.0')->exists()) {
            $jaTemAtivo = DB::table('parceiro_termos')->where('ativo', true)->exists();
            DB::table('parceiro_termos')->insert([
                'versao' => 'v1.0',
                'titulo' => $titulo,
                'conteudo' => $conteudo,
                'texto_checkbox' => $textoCheckbox,
                'hash_sha256' => $hash,
                'ativo' => !$jaTemAtivo,
                'motivo_alteracao' => 'Versão inicial oficial aprovada pelo jurídico (FS|RO).',
                'criado_por_id' => null,
                'publicado_em' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (Schema::hasTable('parametros_sistema')) {
            ParametroSistema::updateOrCreate(
                ['chave' => 'TERMO_CADASTRO_VERSAO'],
                [
                    'valor' => 'v1.0',
                    'descricao' => 'Identificador da versão vigente do Termo de Cadastro de Parceiros',
                    'tipo' => 'texto',
                    'editavel_por' => 'diretor',
                ]
            );
            ParametroSistema::updateOrCreate(
                ['chave' => 'TERMO_CADASTRO_TEXTO'],
                [
                    'valor' => $titulo . "\n\n" . $conteudo,
                    'descricao' => 'Texto completo exibido para aceite do cliente no link público de cadastro',
                    'tipo' => 'texto',
                    'editavel_por' => 'diretor',
                ]
            );
        }
    }

    public function down(): void
    {
        // Migration estritamente aditiva.
    }
};
