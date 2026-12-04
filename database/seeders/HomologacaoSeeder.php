<?php

namespace Database\Seeders;

use App\Models\Equipe;
use App\Models\ParametroSistema;
use App\Models\Parceiro;
use App\Models\Produto;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class HomologacaoSeeder extends Seeder
{
    /**
     * Popula dados isolados e idempotentes para testes em ambiente de homologação.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('HomologacaoSeeder não pode ser executado em ambiente de produção.');
        }

        // 1. Parâmetros padrão do sistema (sem credenciais de produção)
        $parametros = [
            [
                'chave' => 'REENVIO_PARCIAL_MODO',
                'valor' => 'RECALCULA_TUDO',
                'descricao' => 'Modo de processamento de cotações devolvidas ao reabrir para edição',
                'tipo' => 'texto',
                'editavel_por' => 'diretor',
            ],
            [
                'chave' => 'VALIDADE_PADRAO_HORAS',
                'valor' => '24',
                'descricao' => 'Validade padrão em horas de uma nova cotação',
                'tipo' => 'numero',
                'editavel_por' => 'diretor',
            ],
            [
                'chave' => 'EXIGE_ANEXO_JUSTIFICATIVA',
                'valor' => 'true',
                'descricao' => 'Exige anexo de comprovante/documento ao enviar justificativa de desconto abaixo do preço mínimo',
                'tipo' => 'booleano',
                'editavel_por' => 'diretor',
            ],
            [
                'chave' => 'SEM_GESTOR_ACAO',
                'valor' => 'BLOQUEAR',
                'descricao' => 'Ação quando representante não possui gestor ativo configurado',
                'tipo' => 'texto',
                'editavel_por' => 'diretor',
            ],
            [
                'chave' => 'REGRA_LIBERACAO_DESCONTO',
                'valor' => 'PRECO_MINIMO',
                'descricao' => 'Regra para liberação automática de cotação',
                'tipo' => 'texto',
                'editavel_por' => 'diretor',
            ],
            [
                'chave' => 'DESCONTO_AVALIACAO_MODO',
                'valor' => 'ITEM_A_ITEM',
                'descricao' => 'Modo de avaliação de desconto para alçada de aprovação',
                'tipo' => 'texto',
                'editavel_por' => 'diretor',
            ],
            [
                'chave' => 'SANKHYA_CONN_TIPO',
                'valor' => 'DIRETO',
                'descricao' => 'Tipo de conexão com o banco de dados do Sankhya (Homologação)',
                'tipo' => 'texto',
                'editavel_por' => 'administrador',
            ],
            [
                'chave' => 'SANKHYA_DB_HOST',
                'valor' => '127.0.0.1',
                'descricao' => 'Host Oracle do Sankhya (configurar base de homologação antes de integrar)',
                'tipo' => 'texto',
                'editavel_por' => 'administrador',
            ],
            [
                'chave' => 'SANKHYA_DB_PORT',
                'valor' => '1521',
                'descricao' => 'Porta Oracle do Sankhya (Homologação)',
                'tipo' => 'numero',
                'editavel_por' => 'administrador',
            ],
            [
                'chave' => 'SANKHYA_DB_NAME',
                'valor' => 'XE',
                'descricao' => 'Service Name ou SID Oracle do Sankhya (Homologação)',
                'tipo' => 'texto',
                'editavel_por' => 'administrador',
            ],
            [
                'chave' => 'SANKHYA_DB_USER',
                'valor' => 'sankhya_homolog',
                'descricao' => 'Usuário Oracle do Sankhya (Homologação)',
                'tipo' => 'texto',
                'editavel_por' => 'administrador',
            ],
            [
                'chave' => 'SANKHYA_DB_PASS',
                'valor' => Crypt::encryptString('homolog_desativado'),
                'descricao' => 'Senha criptografada Oracle do Sankhya (Homologação)',
                'tipo' => 'texto',
                'editavel_por' => 'administrador',
            ],
            [
                'chave' => 'SANKHYA_SSH_HOST',
                'valor' => '',
                'descricao' => 'Host SSH intermediário (Homologação)',
                'tipo' => 'texto',
                'editavel_por' => 'administrador',
            ],
            [
                'chave' => 'SANKHYA_SSH_PORT',
                'valor' => '22',
                'descricao' => 'Porta SSH intermediária (Homologação)',
                'tipo' => 'numero',
                'editavel_por' => 'administrador',
            ],
            [
                'chave' => 'SANKHYA_SSH_USER',
                'valor' => '',
                'descricao' => 'Usuário SSH intermediário (Homologação)',
                'tipo' => 'texto',
                'editavel_por' => 'administrador',
            ],
            [
                'chave' => 'ALCADA_GRANDE_CONTA_VALOR',
                'valor' => '10000.00',
                'descricao' => 'Valor total limite para Grande Conta / Alta Prioridade',
                'tipo' => 'numero',
                'editavel_por' => 'diretor',
            ],
            [
                'chave' => 'ALCADA_GRANDE_CONTA_QTD',
                'valor' => '100',
                'descricao' => 'Quantidade total limite para Grande Conta / Alta Prioridade',
                'tipo' => 'numero',
                'editavel_por' => 'diretor',
            ],
            [
                'chave' => 'ALCADA_GRANDE_CONTA_MARGEM',
                'valor' => '15.00',
                'descricao' => 'Margem limite para Grande Conta / Alta Prioridade',
                'tipo' => 'numero',
                'editavel_por' => 'diretor',
            ],
        ];

        foreach ($parametros as $param) {
            ParametroSistema::firstOrCreate(
                ['chave' => $param['chave']],
                $param
            );
        }

        // 2. Usuários de teste para todos os perfis (senha: homolog123)
        $senhaPadrao = Hash::make('homolog123');

        User::updateOrCreate(
            ['email' => 'admin@homolog.zecotacao.local'],
            [
                'nome' => 'Admin Homologação',
                'papel' => 'administrador',
                'senha_hash' => $senhaPadrao,
                'telefone' => '(11) 99999-0001',
                'ativo' => true,
                'pode_aprovar_cadastro' => true,
            ]
        );

        User::updateOrCreate(
            ['email' => 'diretor@homolog.zecotacao.local'],
            [
                'nome' => 'Diretor Homologação',
                'papel' => 'diretor',
                'senha_hash' => $senhaPadrao,
                'telefone' => '(11) 99999-0002',
                'ativo' => true,
                'pode_aprovar_cadastro' => true,
            ]
        );

        $gestor = User::updateOrCreate(
            ['email' => 'gestor@homolog.zecotacao.local'],
            [
                'nome' => 'Gestor Homologação',
                'papel' => 'gestor',
                'senha_hash' => $senhaPadrao,
                'telefone' => '(11) 99999-0003',
                'limite_desconto_percentual' => 15.00,
                'ativo' => true,
            ]
        );

        User::updateOrCreate(
            ['email' => 'faturamento@homolog.zecotacao.local'],
            [
                'nome' => 'Faturamento Homologação',
                'papel' => 'faturamento',
                'senha_hash' => $senhaPadrao,
                'telefone' => '(11) 99999-0004',
                'ativo' => true,
            ]
        );

        // 3. Equipe de homologação
        $equipe = Equipe::updateOrCreate(
            ['nome' => 'Equipe Homologação'],
            ['gestor_id' => $gestor->id]
        );

        $gestor->update(['equipe_id' => $equipe->id]);

        User::updateOrCreate(
            ['email' => 'rep1@homolog.zecotacao.local'],
            [
                'nome' => 'Representante 1 Homolog',
                'papel' => 'representante',
                'equipe_id' => $equipe->id,
                'senha_hash' => $senhaPadrao,
                'telefone' => '(11) 99999-0005',
                'codigo_sankhya' => '9001',
                'ativo' => true,
            ]
        );

        User::updateOrCreate(
            ['email' => 'rep2@homolog.zecotacao.local'],
            [
                'nome' => 'Representante 2 Homolog',
                'papel' => 'representante',
                'equipe_id' => $equipe->id,
                'senha_hash' => $senhaPadrao,
                'telefone' => '(11) 99999-0006',
                'codigo_sankhya' => '9002',
                'ativo' => true,
            ]
        );

        // 4. Parceiros fictícios
        Parceiro::updateOrCreate(
            ['codigo_sankhya' => '99001'],
            [
                'razao_social' => 'Agropecuária Teste Homologação Ltda',
                'nome_fantasia' => 'Agro Teste 1',
                'cnpj' => '11222333000181',
                'tipo_pessoa' => 'J',
                'telefone' => '(11) 3333-9001',
                'email' => 'cliente1@homolog.zecotacao.local',
                'endereco' => 'Av. Paulista, 1000',
                'cidade' => 'São Paulo',
                'uf' => 'SP',
                'cep' => '01310100',
                'carteira_livre' => false,
                'vendedor_1_codigo' => '9001',
                'ativo' => true,
            ]
        );

        Parceiro::updateOrCreate(
            ['codigo_sankhya' => '99002'],
            [
                'razao_social' => 'Clínica Veterinária Homolog Sul S/A',
                'nome_fantasia' => 'Vet Homolog Sul',
                'cnpj' => '44555666000199',
                'tipo_pessoa' => 'J',
                'telefone' => '(41) 3333-9002',
                'email' => 'cliente2@homolog.zecotacao.local',
                'endereco' => 'Rua XV de Novembro, 500',
                'cidade' => 'Curitiba',
                'uf' => 'PR',
                'cep' => '80020310',
                'carteira_livre' => true,
                'vendedor_1_codigo' => '9002',
                'ativo' => true,
            ]
        );

        // 5. Produtos fictícios
        Produto::updateOrCreate(
            ['codigo_sankhya' => '88001'],
            [
                'descricao' => 'Produto Teste Homolog A 1L',
                'marca' => 'HOMOLOG',
                'unidade' => 'UN',
                'estoque' => 150,
                'ativo' => true,
            ]
        );

        Produto::updateOrCreate(
            ['codigo_sankhya' => '88002'],
            [
                'descricao' => 'Produto Teste Homolog B 10kg',
                'marca' => 'HOMOLOG',
                'unidade' => 'CX',
                'estoque' => 80,
                'ativo' => true,
            ]
        );

        Produto::updateOrCreate(
            ['codigo_sankhya' => '88003'],
            [
                'descricao' => 'Produto Teste Homolog C 50ml',
                'marca' => 'HOMOLOG',
                'unidade' => 'UN',
                'estoque' => 300,
                'ativo' => true,
            ]
        );
    }
}
