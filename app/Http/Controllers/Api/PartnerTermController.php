<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ParametroSistema;
use App\Models\ParceiroTermo;
use App\Services\Precadastro\ConsultaDocumentoService;
use App\Services\Precadastro\SankhyaPartnerIntegrationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PartnerTermController extends Controller
{
    public function __construct(
        protected ConsultaDocumentoService $consultaService,
        protected SankhyaPartnerIntegrationService $sankhyaService
    ) {
    }

    public function index()
    {
        $user = Auth::user();
        if (!$user || (!$user->isAdministrador() && !$user->isDiretor())) {
            return response()->json(['success' => false, 'message' => 'Acesso restrito a administradores e diretores.'], 403);
        }

        $termos = ParceiroTermo::with('criador:id,nome')
            ->withCount('aceites')
            ->orderByDesc('ativo')
            ->orderByDesc('id')
            ->get();

        $vigente = $termos->firstWhere('ativo', true) ?? $termos->first();
        [$sugMinor, $sugMajor] = $this->sugerirProximasVersoes($vigente?->versao);

        return response()->json([
            'success' => true,
            'data' => [
                'termos' => $termos,
                'vigente' => $vigente,
                'sugestao_minor' => $sugMinor,
                'sugestao_major' => $sugMajor,
                'configuracoes' => [
                    'modulo_ativo' => (bool) ParametroSistema::getVal('MODULO_CADASTRO_PARCEIROS_ATIVO', true),
                    'bloquear_cotacao_sem_codparc' => (bool) ParametroSistema::getVal('BLOQUEAR_COTACAO_SEM_CODPARC', false),
                    'webhook_whatsapp_url' => (string) ParametroSistema::getVal('PRECADASTRO_WEBHOOK_WHATSAPP_URL', ''),
                    'webhook_whatsapp_token' => (string) ParametroSistema::getVal('PRECADASTRO_WEBHOOK_WHATSAPP_TOKEN', ''),
                    'docs_config' => $this->consultaService->getDocumentosConfig(),
                    'sankhya_integracao' => $this->sankhyaService->getConfigPublica(),
                ],
            ],
        ]);
    }

    public function store(Request $request)
    {
        $user = Auth::user();
        if (!$user || (!$user->isAdministrador() && !$user->isDiretor())) {
            return response()->json(['success' => false, 'message' => 'Acesso restrito a administradores e diretores.'], 403);
        }

        $validator = Validator::make($request->all(), [
            'versao' => 'required|string|max:30|unique:parceiro_termos,versao',
            'titulo' => 'required|string|max:255',
            'conteudo' => 'required|string|min:30',
            'texto_checkbox' => 'required|string|max:255',
            'motivo_alteracao' => 'required|string|min:3|max:500',
        ], [
            'versao.required' => 'Informe o identificador da versão (ex.: v1.1 ou v2.0).',
            'versao.unique' => 'Esta versão já existe. Utilize um novo número de versão para manter a imutabilidade jurídica.',
            'titulo.required' => 'Informe o título do termo.',
            'conteudo.required' => 'Informe o texto completo do termo.',
            'conteudo.min' => 'O texto do termo deve ter pelo menos 30 caracteres.',
            'texto_checkbox.required' => 'Informe o texto da caixa de seleção de aceite.',
            'motivo_alteracao.required' => 'Descreva o motivo desta nova versão para auditoria.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'messages' => $validator->errors(),
            ], 422);
        }

        $titulo = trim((string) $request->input('titulo'));
        $conteudo = trim((string) $request->input('conteudo'));
        $checkbox = trim((string) $request->input('texto_checkbox'));
        $versao = trim((string) $request->input('versao'));
        $hash = ParceiroTermo::gerarHash($titulo, $conteudo, $checkbox);

        $termo = DB::transaction(function () use ($versao, $titulo, $conteudo, $checkbox, $hash, $request, $user) {
            ParceiroTermo::where('ativo', true)->update(['ativo' => false]);

            $novo = ParceiroTermo::create([
                'versao' => $versao,
                'titulo' => $titulo,
                'conteudo' => $conteudo,
                'texto_checkbox' => $checkbox,
                'hash_sha256' => $hash,
                'ativo' => true,
                'motivo_alteracao' => trim((string) $request->input('motivo_alteracao')),
                'criado_por_id' => $user->id,
                'publicado_em' => now(),
            ]);

            ParametroSistema::updateOrCreate(
                ['chave' => 'TERMO_CADASTRO_VERSAO'],
                [
                    'valor' => $versao,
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

            return $novo;
        });

        return response()->json([
            'success' => true,
            'message' => "Versão {$termo->versao} publicada como vigente! Versões anteriores permanecem preservadas em histórico.",
            'data' => $termo->load('criador:id,nome'),
        ], 201);
    }

    public function updateSettings(Request $request)
    {
        $user = Auth::user();
        if (!$user || (!$user->isAdministrador() && !$user->isDiretor())) {
            return response()->json(['success' => false, 'message' => 'Acesso restrito a administradores e diretores.'], 403);
        }

        $validator = Validator::make($request->all(), [
            'modulo_ativo' => 'required|boolean',
            'bloquear_cotacao_sem_codparc' => 'required|boolean',
            'webhook_whatsapp_url' => 'nullable|string|max:500',
            'webhook_whatsapp_token' => 'nullable|string|max:500',
            'docs_config' => 'required|array',
            'docs_config.PJ' => 'required|array|min:1',
            'docs_config.PF' => 'required|array|min:1',
            'docs_config.PRODUTOR_RURAL' => 'required|array|min:1',
            'sankhya_modo' => 'nullable|in:SIMULADO,ORACLE_PROCEDURE,MANUAL',
            'sankhya_procedure' => 'nullable|string|max:120',
            'write_host' => 'nullable|string|max:255',
            'write_port' => 'nullable|string|max:10',
            'write_db_name' => 'nullable|string|max:120',
            'write_user' => 'nullable|string|max:120',
            'write_pass' => 'nullable|string|max:300',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        $cleanDocs = [];
        foreach (['PJ', 'PF', 'PRODUTOR_RURAL'] as $tipo) {
            $items = [];
            foreach ($request->input("docs_config.{$tipo}", []) as $row) {
                $label = trim((string) ($row['label'] ?? ''));
                $codigo = preg_replace('/[^a-z0-9_]/', '_', mb_strtolower(trim((string) ($row['codigo'] ?? $label))));
                $codigo = trim((string) preg_replace('/_+/', '_', $codigo), '_');
                if ($label === '' || $codigo === '') {
                    continue;
                }
                $items[] = [
                    'codigo' => $codigo,
                    'label' => $label,
                    'obrigatorio' => !empty($row['obrigatorio']),
                ];
            }
            if (empty($items)) {
                return response()->json(['success' => false, 'message' => "Adicione pelo menos 1 tipo de documento para {$tipo}."], 422);
            }
            $cleanDocs[$tipo] = $items;
        }

        DB::transaction(function () use ($request, $cleanDocs) {
            ParametroSistema::updateOrCreate(
                ['chave' => 'MODULO_CADASTRO_PARCEIROS_ATIVO'],
                ['valor' => $request->boolean('modulo_ativo') ? 'true' : 'false', 'tipo' => 'booleano', 'editavel_por' => 'administrador']
            );
            ParametroSistema::updateOrCreate(
                ['chave' => 'BLOQUEAR_COTACAO_SEM_CODPARC'],
                ['valor' => $request->boolean('bloquear_cotacao_sem_codparc') ? 'true' : 'false', 'tipo' => 'booleano', 'editavel_por' => 'administrador']
            );
            ParametroSistema::updateOrCreate(
                ['chave' => 'PRECADASTRO_WEBHOOK_WHATSAPP_URL'],
                ['valor' => trim((string) $request->input('webhook_whatsapp_url', '')), 'tipo' => 'texto', 'editavel_por' => 'administrador']
            );
            ParametroSistema::updateOrCreate(
                ['chave' => 'PRECADASTRO_WEBHOOK_WHATSAPP_TOKEN'],
                ['valor' => trim((string) $request->input('webhook_whatsapp_token', '')), 'tipo' => 'texto', 'editavel_por' => 'administrador']
            );
            ParametroSistema::updateOrCreate(
                ['chave' => 'PRECADASTRO_DOCS_CONFIG'],
                ['valor' => json_encode($cleanDocs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'tipo' => 'texto', 'editavel_por' => 'administrador']
            );

            if ($request->filled('sankhya_modo')) {
                ParametroSistema::updateOrCreate(
                    ['chave' => 'PRECADASTRO_SANKHYA_MODO'],
                    ['valor' => strtoupper(trim((string) $request->input('sankhya_modo'))), 'tipo' => 'texto', 'editavel_por' => 'administrador']
                );
            }
            if ($request->has('sankhya_procedure')) {
                $proc = trim((string) $request->input('sankhya_procedure', ''));
                if ($proc !== '' && !preg_match('/^[A-Z0-9_$.]+$/i', $proc)) {
                    throw new \InvalidArgumentException('Nome de procedure Sankhya inválido.');
                }
                ParametroSistema::updateOrCreate(
                    ['chave' => 'PRECADASTRO_SANKHYA_PROCEDURE'],
                    ['valor' => $proc ?: 'AD_STP_ZC_INSERE_PARCEIRO', 'tipo' => 'texto', 'editavel_por' => 'administrador']
                );
            }
            if ($request->has('write_host')) {
                ParametroSistema::updateOrCreate(
                    ['chave' => 'SANKHYA_WRITE_DB_HOST'],
                    ['valor' => trim((string) $request->input('write_host', '')), 'tipo' => 'texto', 'editavel_por' => 'administrador']
                );
            }
            if ($request->has('write_port')) {
                ParametroSistema::updateOrCreate(
                    ['chave' => 'SANKHYA_WRITE_DB_PORT'],
                    ['valor' => trim((string) $request->input('write_port', '')), 'tipo' => 'texto', 'editavel_por' => 'administrador']
                );
            }
            if ($request->has('write_db_name')) {
                ParametroSistema::updateOrCreate(
                    ['chave' => 'SANKHYA_WRITE_DB_NAME'],
                    ['valor' => trim((string) $request->input('write_db_name', '')), 'tipo' => 'texto', 'editavel_por' => 'administrador']
                );
            }
            if ($request->has('write_user')) {
                ParametroSistema::updateOrCreate(
                    ['chave' => 'SANKHYA_WRITE_DB_USER'],
                    ['valor' => trim((string) $request->input('write_user', '')), 'tipo' => 'texto', 'editavel_por' => 'administrador']
                );
            }
            $rawPass = $request->input('write_pass');
            if ($rawPass !== null && trim((string) $rawPass) !== '') {
                ParametroSistema::updateOrCreate(
                    ['chave' => 'SANKHYA_WRITE_DB_PASS'],
                    ['valor' => Crypt::encryptString((string) $rawPass), 'tipo' => 'texto', 'editavel_por' => 'administrador']
                );
            }
        });

        ParametroSistema::flushRuntimeCache();

        return response()->json([
            'success' => true,
            'message' => 'Configurações do módulo de Pré-Cadastro salvas com sucesso!',
            'data' => [
                'docs_config' => $cleanDocs,
                'sankhya_integracao' => $this->sankhyaService->getConfigPublica(),
            ],
        ]);
    }

    public function testSankhyaWrite(Request $request)
    {
        $user = Auth::user();
        if (!$user || (!$user->isAdministrador() && !$user->isDiretor())) {
            return response()->json(['success' => false, 'message' => 'Acesso restrito a administradores e diretores.'], 403);
        }

        $result = $this->sankhyaService->testWriteConnection([
            'sankhya_procedure' => $request->input('sankhya_procedure'),
            'write_host' => $request->input('write_host'),
            'write_port' => $request->input('write_port'),
            'write_db_name' => $request->input('write_db_name'),
            'write_user' => $request->input('write_user'),
            'write_pass' => $request->input('write_pass'),
        ]);

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    protected function sugerirProximasVersoes(?string $atual): array
    {
        if (!$atual || !preg_match('/^v?(\d+)(?:\.(\d+))?/', trim($atual), $m)) {
            return ['v1.1', 'v2.0'];
        }
        $major = (int) $m[1];
        $minor = isset($m[2]) ? (int) $m[2] : 0;

        $sugMinor = 'v' . $major . '.' . ($minor + 1);
        $sugMajor = 'v' . ($major + 1) . '.0';

        while (ParceiroTermo::where('versao', $sugMinor)->exists()) {
            $minor++;
            $sugMinor = 'v' . $major . '.' . ($minor + 1);
        }
        while (ParceiroTermo::where('versao', $sugMajor)->exists()) {
            $major++;
            $sugMajor = 'v' . ($major + 1) . '.0';
        }

        return [$sugMinor, $sugMajor];
    }
}
