<?php

use App\Models\ParametroSistema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('parametros_sistema')) {
            return;
        }

        $termoPadrao = <<<'TXT'
TERMO DE ADESÃO E VERACIDADE CADASTRAL — ZÉ COTAÇÃO

Declaro, para os devidos fins comerciais e cadastrais, que as informações e documentos apresentados neste pré-cadastro são verdadeiros, atuais e pertencem ao titular/empresa identificada neste formulário.

Autorizo a análise cadastral, a validação antifraude dos dados informados (incluindo registros técnicos de aceite, IP, dispositivo e localização quando autorizada) e o uso das informações exclusivamente para relacionamento comercial, geração de cotações, faturamento e cumprimento de obrigações legais (LGPD - Lei nº 13.709/2018).
TXT;

        $docsConfigPadrao = json_encode([
            'PJ' => [
                ['codigo' => 'cartao_cnpj_contrato', 'label' => 'Cartão CNPJ ou Contrato Social', 'obrigatorio' => true],
                ['codigo' => 'documento_responsavel', 'label' => 'RG ou CNH do Sócio / Responsável', 'obrigatorio' => true],
                ['codigo' => 'comprovante_endereco', 'label' => 'Comprovante de Endereço Atualizado', 'obrigatorio' => true],
                ['codigo' => 'outro', 'label' => 'Outro Documento Complementar', 'obrigatorio' => false],
            ],
            'PF' => [
                ['codigo' => 'documento_identidade', 'label' => 'RG ou CNH (Frente e Verso)', 'obrigatorio' => true],
                ['codigo' => 'comprovante_endereco', 'label' => 'Comprovante de Endereço Atualizado', 'obrigatorio' => true],
                ['codigo' => 'outro', 'label' => 'Outro Documento Complementar', 'obrigatorio' => false],
            ],
            'PRODUTOR_RURAL' => [
                ['codigo' => 'documento_identidade', 'label' => 'RG ou CNH do Produtor Rural', 'obrigatorio' => true],
                ['codigo' => 'comprovante_endereco', 'label' => 'Comprovante de Endereço / Propriedade', 'obrigatorio' => true],
                ['codigo' => 'inscricao_estadual_car', 'label' => 'Comprovante de Inscrição Estadual ou CAR', 'obrigatorio' => true],
                ['codigo' => 'outro', 'label' => 'Outro Documento Complementar', 'obrigatorio' => false],
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $defaults = [
            [
                'chave' => 'MODULO_CADASTRO_PARCEIROS_ATIVO',
                'valor' => 'true',
                'descricao' => 'Habilita o módulo de Pré-cadastro e Aprovação de Parceiros no sistema',
                'tipo' => 'booleano',
                'editavel_por' => 'administrador',
            ],
            [
                'chave' => 'BLOQUEAR_COTACAO_SEM_CODPARC',
                'valor' => 'false',
                'descricao' => 'Bloqueia criação de cotações (manual e N8N) para parceiros sem CODPARC válido no Sankhya',
                'tipo' => 'booleano',
                'editavel_por' => 'administrador',
            ],
            [
                'chave' => 'TERMO_CADASTRO_VERSAO',
                'valor' => 'v1.0',
                'descricao' => 'Identificador da versão vigente do Termo de Cadastro de Parceiros',
                'tipo' => 'texto',
                'editavel_por' => 'diretor',
            ],
            [
                'chave' => 'TERMO_CADASTRO_TEXTO',
                'valor' => $termoPadrao,
                'descricao' => 'Texto completo exibido para aceite do cliente no link público de cadastro',
                'tipo' => 'texto',
                'editavel_por' => 'diretor',
            ],
            [
                'chave' => 'PRECADASTRO_WEBHOOK_WHATSAPP_URL',
                'valor' => '',
                'descricao' => 'URL do Webhook N8N para envio automático do link de cadastro e OTP por WhatsApp',
                'tipo' => 'texto',
                'editavel_por' => 'administrador',
            ],
            [
                'chave' => 'PRECADASTRO_WEBHOOK_WHATSAPP_TOKEN',
                'valor' => '',
                'descricao' => 'Token Bearer opcional enviado no header Authorization ao Webhook WhatsApp do N8N',
                'tipo' => 'texto',
                'editavel_por' => 'administrador',
            ],
            [
                'chave' => 'PRECADASTRO_DOCS_CONFIG',
                'valor' => $docsConfigPadrao,
                'descricao' => 'Configuração JSON de documentos aceitos/obrigatórios por tipo (PJ, PF, PRODUTOR_RURAL) - editável para adicionar novas opções',
                'tipo' => 'texto',
                'editavel_por' => 'administrador',
            ],
        ];

        foreach ($defaults as $param) {
            ParametroSistema::firstOrCreate(
                ['chave' => $param['chave']],
                $param
            );
        }
    }

    public function down(): void
    {
        // Migration estritamente aditiva.
    }
};
