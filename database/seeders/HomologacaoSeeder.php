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
                'pode_usar_assistente_ia' => true,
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
                'pode_usar_assistente_ia' => false,
                'ativo' => true,
            ]
        );

        User::whereIn('email', ['admin@homolog.zecotacao.local', 'diretor@homolog.zecotacao.local'])
            ->update(['pode_usar_assistente_ia' => true]);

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
                'codigo_tabela_preco' => '01',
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
                'codigo_tabela_preco' => '01',
                'carteira_livre' => true,
                'vendedor_1_codigo' => '9002',
                'ativo' => true,
            ]
        );

        // 5. Tabela de Preço + Produtos fictícios (incluindo pares ambíguos para teste do Assistente de IA)
        $tabela = \App\Models\TabelaPreco::updateOrCreate(
            ['codigo_sankhya' => '01'],
            ['nome_tabela' => 'Tabela Padrão Homologação', 'ativa' => true]
        );

        $produtosSeed = [
            ['cod' => '88001', 'desc' => 'Produto Teste Homolog A 1L', 'marca' => 'HOMOLOG', 'un' => 'UN', 'est' => 150, 'sug' => 85.00, 'min' => 75.00, 'custo' => 45.00],
            ['cod' => '88002', 'desc' => 'Produto Teste Homolog B 10kg', 'marca' => 'HOMOLOG', 'un' => 'CX', 'est' => 80, 'sug' => 280.00, 'min' => 250.00, 'custo' => 160.00],
            ['cod' => '88003', 'desc' => 'Produto Teste Homolog C 50ml', 'marca' => 'HOMOLOG', 'un' => 'UN', 'est' => 300, 'sug' => 45.00, 'min' => 38.00, 'custo' => 22.00],
            ['cod' => '3147', 'desc' => 'AEROCID PRATA SPRAY 12X500 ML', 'marca' => 'PRATA', 'un' => 'UN', 'est' => 120, 'sug' => 18.90, 'min' => 14.54, 'custo' => 9.80],
            ['cod' => '1128', 'desc' => 'MATA BICHEIRA LEPECID 12X400ML', 'marca' => 'OUROFINO', 'un' => 'UN', 'est' => 340, 'sug' => 14.23, 'min' => 11.22, 'custo' => 7.40],
            ['cod' => '4245', 'desc' => 'MATA BICHEIRA MAX PRATA 12X500ML VANSIL', 'marca' => 'VANSIL', 'un' => 'UN', 'est' => 95, 'sug' => 21.01, 'min' => 16.96, 'custo' => 11.50],
            ['cod' => '783', 'desc' => 'THUYA AVICOLA NATURRICH 24X100ML', 'marca' => 'NATURRICH', 'un' => 'UN', 'est' => 210, 'sug' => 18.00, 'min' => 14.46, 'custo' => 8.90],
            ['cod' => '808', 'desc' => 'SERINGA AUTOM. 50ML (COMPLETA) TRIANGULO', 'marca' => 'TRIANGULO', 'un' => 'UN', 'est' => 18, 'sug' => 330.68, 'min' => 285.21, 'custo' => 210.00],
            ['cod' => '3727', 'desc' => 'SERINGA AUTOM. 50ML (COMPLETA) MALETA', 'marca' => 'HOPP', 'un' => 'UN', 'est' => 25, 'sug' => 310.00, 'min' => 285.77, 'custo' => 205.00],
            ['cod' => '9101', 'desc' => 'VACINA AFTOSA BOVINA 50 DOSES', 'marca' => 'VALLEE', 'un' => 'FR', 'est' => 60, 'sug' => 96.00, 'min' => 82.00, 'custo' => 58.00],
        ];

        foreach ($produtosSeed as $ps) {
            $prod = Produto::updateOrCreate(
                ['codigo_sankhya' => $ps['cod']],
                [
                    'descricao' => $ps['desc'],
                    'marca' => $ps['marca'],
                    'unidade' => $ps['un'],
                    'estoque' => $ps['est'],
                    'custo_variavel' => $ps['custo'],
                    'ativo' => true,
                ]
            );

            \App\Models\TabelaPrecoItem::updateOrCreate(
                [
                    'tabela_preco_id' => $tabela->id,
                    'codigo_sankhya_produto' => $ps['cod'],
                ],
                [
                    'codigo_sankhya_tabela' => '01',
                    'produto_id' => $prod->id,
                    'preco_venda' => $ps['sug'],
                    'preco_minimo' => $ps['min'],
                    'custo_variavel' => $ps['custo'],
                ]
            );
        }
    }
}
