<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\IntegrarParceiroSankhyaJob;
use App\Models\Notificacao;
use App\Models\ParametroSistema;
use App\Models\ParceiroConvite;
use App\Models\ParceiroDocumento;
use App\Models\ParceiroPrecadastro;
use App\Models\RepresentanteCheckin;
use App\Models\TabelaPreco;
use App\Models\User;
use App\Services\Precadastro\ConsultaDocumentoService;
use App\Services\Precadastro\Credito\CreditAnalysisService;
use App\Services\Precadastro\PartnerDocumentService;
use App\Services\Precadastro\PartnerMessagingService;
use App\Services\Precadastro\SankhyaPartnerIntegrationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PartnerPreRegistrationController extends Controller
{
    public function __construct(
        protected ConsultaDocumentoService $consultaService,
        protected PartnerDocumentService $documentService,
        protected PartnerMessagingService $messagingService,
        protected CreditAnalysisService $creditService,
        protected SankhyaPartnerIntegrationService $sankhyaIntegration
    ) {
    }

    public function consultaDocumento(string $doc)
    {
        $resultado = $this->consultaService->consultarDocumento($doc);
        if (!($resultado['valido'] ?? false)) {
            return response()->json([
                'success' => false,
                'message' => $resultado['erro'] ?? 'Documento inválido.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'data' => $resultado,
        ]);
    }

    public function consultaCep(string $cep)
    {
        $resultado = $this->consultaService->consultarCep($cep);
        if (!($resultado['sucesso'] ?? false)) {
            return response()->json([
                'success' => false,
                'message' => $resultado['erro'] ?? 'CEP não encontrado.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'data' => $resultado['dados'],
        ]);
    }

    public function meta()
    {
        $user = Auth::user();

        $tabelasPreco = TabelaPreco::where('ativa', true)
            ->orderBy('codigo_sankhya')
            ->get(['id', 'codigo_sankhya', 'nome_tabela']);

        $vendedores = User::where('ativo', true)
            ->whereNotNull('codigo_sankhya')
            ->where('codigo_sankhya', '!=', '')
            ->orderBy('nome')
            ->get(['id', 'nome', 'codigo_sankhya', 'papel']);

        return response()->json([
            'success' => true,
            'data' => [
                'modulo_ativo' => (bool) ParametroSistema::getVal('MODULO_CADASTRO_PARCEIROS_ATIVO', true),
                'bloquear_cotacao_sem_codparc' => (bool) ParametroSistema::getVal('BLOQUEAR_COTACAO_SEM_CODPARC', false),
                'termo_versao' => (string) ParametroSistema::getVal('TERMO_CADASTRO_VERSAO', 'v1.0'),
                'docs_config' => $this->consultaService->getDocumentosConfig(),
                'pode_aprovar_cadastro' => $user ? $user->podeAprovarCadastro() : false,
                'tabelas_preco' => $tabelasPreco,
                'vendedores' => $vendedores,
            ],
        ]);
    }

    public function index(Request $request)
    {
        $user = Auth::user();
        $query = ParceiroPrecadastro::with([
            'criador:id,nome,email,codigo_sankhya',
            'aprovador:id,nome',
            'ultimoAceite',
            'ultimaAnaliseCredito',
        ])->withCount('documentos');

        $apenasFila = filter_var($request->query('apenas_fila', false), FILTER_VALIDATE_BOOLEAN);

        if ($apenasFila) {
            if (!$user->podeAprovarCadastro()) {
                return response()->json(['success' => false, 'message' => 'Sem permissão para visualizar fila de aprovação de parceiros.'], 403);
            }
        } elseif (!$user->isAdministrador() && !$user->isDiretor() && !$user->isSuporte() && !$user->podeAprovarCadastro()) {
            if ($user->isGestor()) {
                $memberIds = $user->equipe ? $user->equipe->membros()->pluck('id')->all() : [];
                $allowedIds = array_values(array_unique(array_merge([$user->id], $memberIds)));
                $query->whereIn('criado_por_id', $allowedIds);
            } else {
                $query->where('criado_por_id', $user->id);
            }
        }

        if ($status = trim((string) $request->query('status', ''))) {
            $query->where('status', $status);
        } elseif ($apenasFila) {
            $query->whereIn('status', [
                ParceiroPrecadastro::STATUS_CLIENTE_CONFIRMOU,
                ParceiroPrecadastro::STATUS_PENDENTE_CLIENTE,
                ParceiroPrecadastro::STATUS_APROVADO,
                ParceiroPrecadastro::STATUS_INTEGRANDO,
                ParceiroPrecadastro::STATUS_INTEGRADO,
                ParceiroPrecadastro::STATUS_ERRO_INTEGRACAO,
                ParceiroPrecadastro::STATUS_RECUSADO,
                ParceiroPrecadastro::STATUS_NAO_RECONHECIDO,
            ]);
        }

        if ($tipo = trim((string) $request->query('tipo_pessoa', ''))) {
            $query->where('tipo_pessoa', $tipo);
        }

        if ($q = trim((string) $request->query('q', ''))) {
            $digits = ConsultaDocumentoService::limparDocumento($q);
            $query->where(function ($sub) use ($q, $digits) {
                $sub->where('razao_social', 'like', "%{$q}%")
                    ->orWhere('nome_fantasia', 'like', "%{$q}%")
                    ->orWhere('cidade', 'like', "%{$q}%");
                if ($digits !== '') {
                    $sub->orWhere('cpf_cnpj', 'like', "%{$digits}%");
                }
            });
        }

        $items = $query->orderByRaw("CASE WHEN status = 'CLIENTE_CONFIRMOU' THEN 0 ELSE 1 END")
            ->orderByDesc('updated_at')
            ->limit(200)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $items,
        ]);
    }

    public function store(Request $request)
    {
        if (!ParametroSistema::getVal('MODULO_CADASTRO_PARCEIROS_ATIVO', true)) {
            return response()->json(['success' => false, 'message' => 'O módulo de pré-cadastro de parceiros está desativado.'], 403);
        }

        $user = Auth::user();
        $docLimpo = ConsultaDocumentoService::limparDocumento($request->input('cpf_cnpj'));

        $validator = Validator::make(array_merge($request->all(), ['cpf_cnpj_limpo' => $docLimpo]), [
            'tipo_pessoa' => 'required|in:PJ,PF,PRODUTOR_RURAL',
            'cpf_cnpj_limpo' => 'required|string|min:11|max:14',
            'razao_social' => 'required|string|max:255',
            'nome_fantasia' => 'nullable|string|max:255',
            'inscricao_estadual' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'telefone' => 'nullable|string|max:50',
            'whatsapp' => 'nullable|string|max:50',
            'contato_nome' => 'nullable|string|max:150',
            'cep' => 'nullable|string|max:12',
            'logradouro' => 'nullable|string|max:255',
            'numero' => 'nullable|string|max:40',
            'complemento' => 'nullable|string|max:120',
            'bairro' => 'nullable|string|max:120',
            'cidade' => 'nullable|string|max:120',
            'uf' => 'nullable|string|max:2',
            'codigo_ibge' => 'nullable|string|max:12',
            'observacoes_representante' => 'nullable|string',
            'fonte_dados' => 'nullable|in:RECEITA,MANUAL',
            'snapshot_receita' => 'nullable|array',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'messages' => $validator->errors(),
            ], 422);
        }

        $tipo = $request->input('tipo_pessoa');
        if ($tipo === ParceiroPrecadastro::TIPO_PJ && !ConsultaDocumentoService::validarCnpj($docLimpo)) {
            return response()->json(['success' => false, 'message' => 'CNPJ inválido para Pessoa Jurídica.'], 422);
        }
        if (in_array($tipo, [ParceiroPrecadastro::TIPO_PF, ParceiroPrecadastro::TIPO_PRODUTOR_RURAL], true) && !ConsultaDocumentoService::validarCpf($docLimpo)) {
            return response()->json(['success' => false, 'message' => 'CPF inválido.'], 422);
        }

        $consulta = $this->consultaService->consultarDocumento($docLimpo);
        if (!empty($consulta['duplicado'])) {
            return response()->json([
                'success' => false,
                'message' => $consulta['duplicidade']['mensagem'] ?? 'Documento já cadastrado no sistema.',
                'duplicidade' => $consulta['duplicidade'],
            ], 422);
        }

        $precadastro = DB::transaction(function () use ($request, $user, $docLimpo, $tipo) {
            $precadastro = ParceiroPrecadastro::create([
                'tipo_pessoa' => $tipo,
                'cpf_cnpj' => $docLimpo,
                'fonte_dados' => $request->input('fonte_dados', 'MANUAL'),
                'snapshot_receita' => $request->input('snapshot_receita'),
                'razao_social' => $request->input('razao_social'),
                'nome_fantasia' => $request->input('nome_fantasia'),
                'inscricao_estadual' => $request->input('inscricao_estadual'),
                'email' => $request->input('email'),
                'telefone' => $request->input('telefone'),
                'whatsapp' => $request->input('whatsapp') ?: $request->input('telefone'),
                'contato_nome' => $request->input('contato_nome'),
                'cep' => ConsultaDocumentoService::limparDocumento($request->input('cep')),
                'logradouro' => $request->input('logradouro'),
                'numero' => $request->input('numero'),
                'complemento' => $request->input('complemento'),
                'bairro' => $request->input('bairro'),
                'cidade' => $request->input('cidade'),
                'uf' => strtoupper((string) $request->input('uf', '')) ?: null,
                'codigo_ibge' => $request->input('codigo_ibge'),
                'observacoes_representante' => $request->input('observacoes_representante'),
                'codvend' => $user->codigo_sankhya ?: null,
                'status' => ParceiroPrecadastro::STATUS_RASCUNHO,
                'criado_por_id' => $user->id,
            ]);

            RepresentanteCheckin::create([
                'precadastro_id' => $precadastro->id,
                'usuario_id' => $user->id,
                'acao' => 'CRIACAO',
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'fingerprint' => $request->input('fingerprint'),
                'gps_latitude' => $request->input('gps_latitude'),
                'gps_longitude' => $request->input('gps_longitude'),
                'gps_precisao_m' => $request->input('gps_precisao_m'),
            ]);

            $precadastro->registrarHistorico(
                'CRIACAO',
                null,
                ParceiroPrecadastro::STATUS_RASCUNHO,
                $user->id,
                'USUARIO',
                "Pré-cadastro criado por {$user->nome}.",
                ['tipo_pessoa' => $tipo, 'fonte_dados' => $precadastro->fonte_dados],
                $request->ip()
            );

            return $precadastro;
        });

        return response()->json([
            'success' => true,
            'message' => 'Pré-cadastro salvo em rascunho.',
            'data' => $precadastro->load(['criador:id,nome,codigo_sankhya', 'documentos']),
        ], 201);
    }

    public function show(int $id)
    {
        $precadastro = ParceiroPrecadastro::with([
            'criador:id,nome,email,codigo_sankhya,telefone',
            'aprovador:id,nome,email',
            'confirmacaoTelefonicaPor:id,nome',
            'documentos',
            'ultimoAceite.termo',
            'aceites.termo',
            'checkinsRepresentante.usuario:id,nome',
            'convites',
            'ultimaAnaliseCredito',
            'analisesCredito.solicitadoPor:id,nome',
            'historico.usuario:id,nome',
        ])->findOrFail($id);

        if (!$this->canView(Auth::user(), $precadastro)) {
            return response()->json(['success' => false, 'message' => 'Acesso não autorizado a este pré-cadastro.'], 403);
        }

        return response()->json([
            'success' => true,
            'data' => $precadastro,
        ]);
    }

    public function update(Request $request, int $id)
    {
        $precadastro = ParceiroPrecadastro::findOrFail($id);
        $user = Auth::user();

        if (!$this->canEdit($user, $precadastro)) {
            return response()->json(['success' => false, 'message' => 'Sem permissão para editar este pré-cadastro.'], 403);
        }

        if (!$precadastro->podeSerEditadoPeloRepresentante()) {
            return response()->json([
                'success' => false,
                'message' => "Pré-cadastro no status '{$precadastro->status}' não pode ser editado diretamente.",
            ], 422);
        }

        $validator = Validator::make($request->all(), [
            'razao_social' => 'required|string|max:255',
            'nome_fantasia' => 'nullable|string|max:255',
            'inscricao_estadual' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'telefone' => 'nullable|string|max:50',
            'whatsapp' => 'nullable|string|max:50',
            'contato_nome' => 'nullable|string|max:150',
            'cep' => 'nullable|string|max:12',
            'logradouro' => 'nullable|string|max:255',
            'numero' => 'nullable|string|max:40',
            'complemento' => 'nullable|string|max:120',
            'bairro' => 'nullable|string|max:120',
            'cidade' => 'nullable|string|max:120',
            'uf' => 'nullable|string|max:2',
            'codigo_ibge' => 'nullable|string|max:12',
            'observacoes_representante' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'messages' => $validator->errors(),
            ], 422);
        }

        $precadastro->update([
            'razao_social' => $request->input('razao_social'),
            'nome_fantasia' => $request->input('nome_fantasia'),
            'inscricao_estadual' => $request->input('inscricao_estadual'),
            'email' => $request->input('email'),
            'telefone' => $request->input('telefone'),
            'whatsapp' => $request->input('whatsapp') ?: $request->input('telefone'),
            'contato_nome' => $request->input('contato_nome'),
            'cep' => ConsultaDocumentoService::limparDocumento($request->input('cep')),
            'logradouro' => $request->input('logradouro'),
            'numero' => $request->input('numero'),
            'complemento' => $request->input('complemento'),
            'bairro' => $request->input('bairro'),
            'cidade' => $request->input('cidade'),
            'uf' => strtoupper((string) $request->input('uf', '')) ?: null,
            'codigo_ibge' => $request->input('codigo_ibge'),
            'observacoes_representante' => $request->input('observacoes_representante'),
        ]);

        $precadastro->registrarHistorico(
            'EDICAO_RASCUNHO',
            $precadastro->status,
            $precadastro->status,
            $user->id,
            'USUARIO',
            "Dados atualizados por {$user->nome}.",
            null,
            $request->ip()
        );

        return response()->json([
            'success' => true,
            'message' => 'Pré-cadastro atualizado com sucesso.',
            'data' => $precadastro->fresh(['documentos', 'criador:id,nome']),
        ]);
    }

    public function uploadDocumento(Request $request, int $id)
    {
        $precadastro = ParceiroPrecadastro::findOrFail($id);
        $user = Auth::user();

        if (!$this->canEdit($user, $precadastro) && !$user->podeAprovarCadastro()) {
            return response()->json(['success' => false, 'message' => 'Sem permissão para anexar documentos.'], 403);
        }

        $validator = Validator::make($request->all(), [
            'arquivo' => 'required|file|max:10240',
            'tipo_documento' => 'required|string|max:60',
            'rotulo_documento' => 'nullable|string|max:120',
        ], [
            'arquivo.max' => 'O arquivo deve ter no máximo 10 MB.',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        try {
            $doc = $this->documentService->armazenar(
                $precadastro,
                $request->file('arquivo'),
                $request->input('tipo_documento'),
                $request->input('rotulo_documento'),
                'REPRESENTANTE',
                $user->id
            );

            $precadastro->registrarHistorico(
                'DOCUMENTO_ANEXADO',
                $precadastro->status,
                $precadastro->status,
                $user->id,
                'USUARIO',
                "Documento '{$doc->nome_original}' anexado ({$doc->tipo_documento}).",
                ['documento_id' => $doc->id, 'mime' => $doc->mime_real],
                $request->ip()
            );

            return response()->json([
                'success' => true,
                'message' => 'Documento enviado com sucesso.',
                'data' => $doc,
            ], 201);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function removerDocumento(Request $request, int $id, int $docId)
    {
        $precadastro = ParceiroPrecadastro::findOrFail($id);
        $user = Auth::user();

        if (!$this->canEdit($user, $precadastro)) {
            return response()->json(['success' => false, 'message' => 'Sem permissão para remover documento.'], 403);
        }

        $doc = ParceiroDocumento::where('precadastro_id', $precadastro->id)->findOrFail($docId);
        $nome = $doc->nome_original;
        $this->documentService->remover($doc);

        $precadastro->registrarHistorico(
            'DOCUMENTO_REMOVIDO',
            $precadastro->status,
            $precadastro->status,
            $user->id,
            'USUARIO',
            "Documento '{$nome}' removido.",
            null,
            $request->ip()
        );

        return response()->json(['success' => true, 'message' => 'Documento removido.']);
    }

    public function downloadDocumento(int $id, int $docId)
    {
        $precadastro = ParceiroPrecadastro::findOrFail($id);
        if (!$this->canView(Auth::user(), $precadastro)) {
            abort(403, 'Sem permissão para visualizar este documento.');
        }

        $doc = ParceiroDocumento::where('precadastro_id', $precadastro->id)->findOrFail($docId);
        return $this->documentService->stream($doc);
    }

    public function enviarConvite(Request $request, int $id)
    {
        $precadastro = ParceiroPrecadastro::findOrFail($id);
        $user = Auth::user();

        if (!$this->canEdit($user, $precadastro)) {
            return response()->json(['success' => false, 'message' => 'Sem permissão para enviar convite.'], 403);
        }

        if (!in_array($precadastro->status, [
            ParceiroPrecadastro::STATUS_RASCUNHO,
            ParceiroPrecadastro::STATUS_AGUARDANDO_CLIENTE,
            ParceiroPrecadastro::STATUS_PENDENTE_CLIENTE,
            ParceiroPrecadastro::STATUS_EXPIRADO,
        ], true)) {
            return response()->json([
                'success' => false,
                'message' => "Não é possível enviar convite no status '{$precadastro->status}'.",
            ], 422);
        }

        $canal = $request->input('canal', 'ambos');
        if (!in_array($canal, ['whatsapp', 'email', 'ambos'], true)) {
            return response()->json(['success' => false, 'message' => 'Canal inválido (use whatsapp, email ou ambos).'], 422);
        }

        $destinoWhatsapp = $request->input('destino_whatsapp') ?: $precadastro->whatsapp ?: $precadastro->telefone;
        $destinoEmail = $request->input('destino_email') ?: $precadastro->email;

        if ($canal === 'whatsapp' && empty($destinoWhatsapp)) {
            return response()->json(['success' => false, 'message' => 'Informe um número de WhatsApp para enviar o convite.'], 422);
        }
        if ($canal === 'email' && empty($destinoEmail)) {
            return response()->json(['success' => false, 'message' => 'Informe um e-mail para enviar o convite.'], 422);
        }
        if ($canal === 'ambos' && empty($destinoWhatsapp) && empty($destinoEmail)) {
            return response()->json(['success' => false, 'message' => 'Informe ao menos WhatsApp ou E-mail do cliente.'], 422);
        }

        $plainToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $plainToken);

        $convite = DB::transaction(function () use ($precadastro, $user, $request, $canal, $destinoWhatsapp, $destinoEmail, $tokenHash) {
            ParceiroConvite::where('precadastro_id', $precadastro->id)
                ->whereNull('revogado_em')
                ->whereNull('usado_em')
                ->update(['revogado_em' => now()]);

            $convite = ParceiroConvite::create([
                'precadastro_id' => $precadastro->id,
                'token_hash' => $tokenHash,
                'canal' => $canal,
                'destino_whatsapp' => $destinoWhatsapp,
                'destino_email' => $destinoEmail,
                'status_envio' => 'PENDENTE',
                'expira_em' => now()->addDays(7),
                'criado_por_id' => $user->id,
            ]);

            $statusAnterior = $precadastro->status;
            $precadastro->update(['status' => ParceiroPrecadastro::STATUS_AGUARDANDO_CLIENTE]);

            RepresentanteCheckin::create([
                'precadastro_id' => $precadastro->id,
                'usuario_id' => $user->id,
                'acao' => 'CONVITE',
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'fingerprint' => $request->input('fingerprint'),
                'gps_latitude' => $request->input('gps_latitude'),
                'gps_longitude' => $request->input('gps_longitude'),
                'gps_precisao_m' => $request->input('gps_precisao_m'),
            ]);

            $precadastro->registrarHistorico(
                'CONVITE_ENVIADO',
                $statusAnterior,
                ParceiroPrecadastro::STATUS_AGUARDANDO_CLIENTE,
                $user->id,
                'USUARIO',
                "Convite gerado via {$canal} para cliente.",
                ['convite_id' => $convite->id, 'canal' => $canal],
                $request->ip()
            );

            return $convite;
        });

        $envio = $this->messagingService->enviarConvite($convite, $plainToken, $precadastro);

        $respData = [
            'convite' => $convite->fresh(),
            'status_envio' => $envio['status'],
            'sucessos' => $envio['sucessos'],
            'erros' => $envio['erros'],
        ];

        if (app()->environment(['local', 'staging', 'testing'])) {
            $respData['debug_link'] = $envio['link'];
        }

        $msg = !empty($envio['sucessos'])
            ? 'Convite enviado ao cliente com sucesso!'
            : 'Convite gerado (verifique os canais de entrega: ' . implode('; ', $envio['erros']) . ').';

        return response()->json([
            'success' => true,
            'message' => $msg,
            'data' => $respData,
        ]);
    }

    public function cancelar(Request $request, int $id)
    {
        $precadastro = ParceiroPrecadastro::findOrFail($id);
        $user = Auth::user();

        if (!$this->canEdit($user, $precadastro)) {
            return response()->json(['success' => false, 'message' => 'Sem permissão para cancelar este pré-cadastro.'], 403);
        }

        if ($precadastro->status === ParceiroPrecadastro::STATUS_APROVADO) {
            return response()->json(['success' => false, 'message' => 'Cadastro já aprovado não pode ser cancelado.'], 422);
        }

        $statusAnterior = $precadastro->status;
        DB::transaction(function () use ($precadastro, $user, $request, $statusAnterior) {
            ParceiroConvite::where('precadastro_id', $precadastro->id)
                ->whereNull('revogado_em')
                ->whereNull('usado_em')
                ->update(['revogado_em' => now()]);

            $precadastro->update(['status' => ParceiroPrecadastro::STATUS_CANCELADO]);
            $precadastro->registrarHistorico(
                'CANCELADO',
                $statusAnterior,
                ParceiroPrecadastro::STATUS_CANCELADO,
                $user->id,
                'USUARIO',
                $request->input('motivo') ?: "Pré-cadastro cancelado por {$user->nome}.",
                null,
                $request->ip()
            );
        });

        return response()->json(['success' => true, 'message' => 'Pré-cadastro cancelado.']);
    }

    public function registrarConfirmacaoTelefonica(Request $request, int $id)
    {
        $user = Auth::user();
        $precadastro = ParceiroPrecadastro::findOrFail($id);

        if (!$user->podeAprovarCadastro()) {
            return response()->json(['success' => false, 'message' => 'Apenas aprovadores autorizados podem registrar confirmação telefônica.'], 403);
        }
        if ($precadastro->criado_por_id === $user->id) {
            return response()->json(['success' => false, 'message' => 'Bloqueio de autoaprovação: o criador não pode validar seu próprio pré-cadastro.'], 403);
        }

        $validator = Validator::make($request->all(), [
            'observacao' => 'required|string|min:5|max:1000',
        ], [
            'observacao.required' => 'Informe o resumo da confirmação telefônica realizada com o cliente.',
            'observacao.min' => 'Descreva a confirmação telefônica com pelo menos 5 caracteres.',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        $precadastro->update([
            'confirmacao_telefonica_em' => now(),
            'confirmacao_telefonica_obs' => $request->input('observacao'),
            'confirmacao_telefonica_por_id' => $user->id,
        ]);

        $precadastro->registrarHistorico(
            'CONFIRMACAO_TELEFONICA',
            $precadastro->status,
            $precadastro->status,
            $user->id,
            'USUARIO',
            "Confirmação telefônica registrada por {$user->nome}: " . $request->input('observacao'),
            null,
            $request->ip()
        );

        return response()->json([
            'success' => true,
            'message' => 'Confirmação telefônica registrada.',
            'data' => $precadastro->fresh(['confirmacaoTelefonicaPor:id,nome']),
        ]);
    }

    public function aprovar(Request $request, int $id)
    {
        $user = Auth::user();
        $precadastro = ParceiroPrecadastro::with('ultimoAceite')->findOrFail($id);

        if (!$user->podeAprovarCadastro()) {
            return response()->json(['success' => false, 'message' => 'Usuário sem permissão para aprovar cadastros de parceiros.'], 403);
        }
        if ($precadastro->criado_por_id === $user->id) {
            return response()->json(['success' => false, 'message' => 'Bloqueio de autoaprovação: você não pode aprovar um pré-cadastro criado por você mesmo.'], 403);
        }

        if ($precadastro->status !== ParceiroPrecadastro::STATUS_CLIENTE_CONFIRMOU) {
            return response()->json([
                'success' => false,
                'message' => "Somente cadastros no status CLIENTE_CONFIRMOU podem ser aprovados (atual: {$precadastro->status}).",
            ], 422);
        }

        if ($precadastro->ultimoAceite && $precadastro->ultimoAceite->nivel_alerta === 'ALTO' && !$precadastro->confirmacao_telefonica_em) {
            return response()->json([
                'success' => false,
                'code' => 'REQUER_CONFIRMACAO_TELEFONICA',
                'message' => 'Este cadastro possui alerta antifraude ALTO. Registre a confirmação telefônica com o cliente antes de aprovar.',
            ], 422);
        }

        $validator = Validator::make($request->all(), [
            'codreg' => 'required|string|max:30',
            'codtab' => 'required|string|max:30',
            'codtipparc' => 'required|string|max:30',
            'classificms' => 'required|string|max:30',
            'limcred' => 'nullable|numeric|min:0',
            'bloquear' => 'nullable|boolean',
            'codvend' => 'required|string|max:30',
        ], [
            'codreg.required' => 'Informe o Código de Região (CODREG).',
            'codtab.required' => 'Informe a Tabela de Preço (CODTAB).',
            'codtipparc.required' => 'Informe o Tipo de Parceiro (CODTIPPARC).',
            'classificms.required' => 'Informe a Classificação ICMS (CLASSIFICMS).',
            'codvend.required' => 'Informe o Vendedor Responsável (CODVEND).',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'messages' => $validator->errors(),
            ], 422);
        }

        $statusAnterior = $precadastro->status;

        DB::transaction(function () use ($precadastro, $user, $request, $statusAnterior) {
            $precadastro->update([
                'codreg' => $request->input('codreg'),
                'codtab' => $request->input('codtab'),
                'codtipparc' => $request->input('codtipparc'),
                'classificms' => $request->input('classificms'),
                'limcred' => $request->input('limcred', 0),
                'bloquear' => $request->boolean('bloquear'),
                'codvend' => $request->input('codvend'),
                'status' => ParceiroPrecadastro::STATUS_APROVADO,
                'aprovado_por_id' => $user->id,
                'aprovado_em' => now(),
            ]);

            $precadastro->registrarHistorico(
                'APROVADO',
                $statusAnterior,
                ParceiroPrecadastro::STATUS_APROVADO,
                $user->id,
                'USUARIO',
                "Pré-cadastro aprovado por {$user->nome}.",
                [
                    'codreg' => $precadastro->codreg,
                    'codtab' => $precadastro->codtab,
                    'codtipparc' => $precadastro->codtipparc,
                    'classificms' => $precadastro->classificms,
                    'limcred' => $precadastro->limcred,
                    'codvend' => $precadastro->codvend,
                ],
                $request->ip()
            );

            Notificacao::create([
                'usuario_id' => $precadastro->criado_por_id,
                'titulo' => 'Pré-cadastro aprovado!',
                'mensagem' => "O pré-cadastro #{$precadastro->id} ({$precadastro->razao_social}) foi aprovado por {$user->nome}.",
                'link' => '/precadastros',
                'lida' => false,
            ]);
        });

        $modo = $this->sankhyaIntegration->getModo();
        if ($modo === SankhyaPartnerIntegrationService::MODO_SIMULADO) {
            $resInt = $this->sankhyaIntegration->integrar($precadastro->fresh(), $user->id);
            return response()->json([
                'success' => true,
                'message' => $resInt['message'] ?? 'Pré-cadastro aprovado e integrado em modo simulado!',
                'data' => $precadastro->fresh(['aprovador:id,nome', 'parceiro']),
            ]);
        }

        if ($modo === SankhyaPartnerIntegrationService::MODO_ORACLE_PROCEDURE) {
            $precadastro->update(['status' => ParceiroPrecadastro::STATUS_INTEGRANDO, 'integracao_modo' => $modo]);
            IntegrarParceiroSankhyaJob::dispatch($precadastro->id, $user->id);
            return response()->json([
                'success' => true,
                'message' => 'Pré-cadastro aprovado! Integração automática com o Sankhya iniciada em segundo plano.',
                'data' => $precadastro->fresh(['aprovador:id,nome', 'parceiro']),
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Pré-cadastro aprovado! (Modo manual: cadastre no Sankhya e vincule o CODPARC.)',
            'data' => $precadastro->fresh(['aprovador:id,nome']),
        ]);
    }

    public function reprocessarSankhya(Request $request, int $id)
    {
        $user = Auth::user();
        if (!$user || (!$user->podeAprovarCadastro() && !$user->isAdministrador() && !$user->isDiretor())) {
            return response()->json(['success' => false, 'message' => 'Sem permissão para reprocessar integração com o Sankhya.'], 403);
        }

        $precadastro = ParceiroPrecadastro::findOrFail($id);
        if ($precadastro->criado_por_id === $user->id && !$user->isAdministrador() && !$user->isDiretor()) {
            return response()->json(['success' => false, 'message' => 'Bloqueio de autoaprovação: você não pode reprocessar seu próprio pré-cadastro.'], 403);
        }

        $permitidos = [
            ParceiroPrecadastro::STATUS_APROVADO,
            ParceiroPrecadastro::STATUS_ERRO_INTEGRACAO,
            ParceiroPrecadastro::STATUS_INTEGRANDO,
        ];
        if (!in_array($precadastro->status, $permitidos, true)) {
            return response()->json([
                'success' => false,
                'message' => "Somente cadastros APROVADO, INTEGRANDO ou ERRO_INTEGRACAO podem ser enviados ao Sankhya (atual: {$precadastro->status}).",
            ], 422);
        }

        $updates = [];
        foreach (['codreg', 'codtab', 'codtipparc', 'classificms', 'codvend'] as $field) {
            if ($request->filled($field)) {
                $updates[$field] = trim((string) $request->input($field));
            }
        }
        if ($request->has('limcred') && $request->input('limcred') !== null && $request->input('limcred') !== '') {
            $updates['limcred'] = max(0, (float) $request->input('limcred'));
        }
        if ($request->has('bloquear')) {
            $updates['bloquear'] = $request->boolean('bloquear');
        }
        if (!empty($updates)) {
            $precadastro->update($updates);
        }

        $resInt = $this->sankhyaIntegration->integrar($precadastro->fresh(), $user->id);

        return response()->json([
            'success' => (bool) ($resInt['success'] ?? false),
            'message' => $resInt['message'] ?? 'Reprocessamento finalizado.',
            'data' => $precadastro->fresh(['aprovador:id,nome', 'parceiro']),
        ], ($resInt['success'] ?? false) ? 200 : 422);
    }

    public function vincularCodparc(Request $request, int $id)
    {
        $user = Auth::user();
        if (!$user || (!$user->podeAprovarCadastro() && !$user->isAdministrador() && !$user->isDiretor())) {
            return response()->json(['success' => false, 'message' => 'Sem permissão para vincular CODPARC.'], 403);
        }

        $precadastro = ParceiroPrecadastro::findOrFail($id);
        $permitidos = [
            ParceiroPrecadastro::STATUS_APROVADO,
            ParceiroPrecadastro::STATUS_ERRO_INTEGRACAO,
            ParceiroPrecadastro::STATUS_INTEGRANDO,
        ];
        if (!in_array($precadastro->status, $permitidos, true)) {
            return response()->json([
                'success' => false,
                'message' => "Somente cadastros aprovados ou com erro de integração podem receber CODPARC manual (atual: {$precadastro->status}).",
            ], 422);
        }

        $validator = Validator::make($request->all(), [
            'codparc' => ['required', 'regex:/^\d{1,12}$/'],
            'observacao' => 'nullable|string|max:500',
        ], [
            'codparc.required' => 'Informe o CODPARC do Sankhya.',
            'codparc.regex' => 'O CODPARC deve conter apenas números (até 12 dígitos).',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        $updated = $this->sankhyaIntegration->vincularCodparcManual(
            $precadastro,
            (string) $request->input('codparc'),
            $user->id,
            $request->input('observacao')
        );

        return response()->json([
            'success' => true,
            'message' => "CODPARC #{$updated->codigo_sankhya_gerado} vinculado com sucesso! Cliente liberado para cotação.",
            'data' => $updated,
        ]);
    }

    public function devolver(Request $request, int $id)
    {
        $user = Auth::user();
        $precadastro = ParceiroPrecadastro::findOrFail($id);

        if (!$user->podeAprovarCadastro()) {
            return response()->json(['success' => false, 'message' => 'Sem permissão para devolver cadastros.'], 403);
        }
        if ($precadastro->criado_por_id === $user->id) {
            return response()->json(['success' => false, 'message' => 'Bloqueio de autoaprovação: você não pode devolver seu próprio pré-cadastro.'], 403);
        }

        $validator = Validator::make($request->all(), [
            'motivo' => 'required|string|min:5|max:1000',
        ], [
            'motivo.required' => 'Informe o motivo da devolução para ajuste.',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        $statusAnterior = $precadastro->status;
        $motivo = $request->input('motivo');

        DB::transaction(function () use ($precadastro, $user, $request, $statusAnterior, $motivo) {
            $precadastro->update([
                'status' => ParceiroPrecadastro::STATUS_PENDENTE_CLIENTE,
                'motivo_devolucao_recusa' => $motivo,
            ]);

            $precadastro->registrarHistorico(
                'DEVOLVIDO_AJUSTE',
                $statusAnterior,
                ParceiroPrecadastro::STATUS_PENDENTE_CLIENTE,
                $user->id,
                'USUARIO',
                "Devolvido por {$user->nome}: {$motivo}",
                null,
                $request->ip()
            );

            Notificacao::create([
                'usuario_id' => $precadastro->criado_por_id,
                'titulo' => 'Pré-cadastro devolvido para ajuste',
                'mensagem' => "O cadastro #{$precadastro->id} ({$precadastro->razao_social}) foi devolvido: {$motivo}",
                'link' => '/precadastros',
                'lida' => false,
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Pré-cadastro devolvido para ajuste e representante notificado.',
            'data' => $precadastro->fresh(),
        ]);
    }

    public function recusar(Request $request, int $id)
    {
        $user = Auth::user();
        $precadastro = ParceiroPrecadastro::findOrFail($id);

        if (!$user->podeAprovarCadastro()) {
            return response()->json(['success' => false, 'message' => 'Sem permissão para recusar cadastros.'], 403);
        }
        if ($precadastro->criado_por_id === $user->id) {
            return response()->json(['success' => false, 'message' => 'Bloqueio de autoaprovação: você não pode recusar seu próprio pré-cadastro.'], 403);
        }

        $validator = Validator::make($request->all(), [
            'motivo' => 'required|string|min:5|max:1000',
        ], [
            'motivo.required' => 'Informe o motivo da recusa.',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        $statusAnterior = $precadastro->status;
        $motivo = $request->input('motivo');

        DB::transaction(function () use ($precadastro, $user, $request, $statusAnterior, $motivo) {
            ParceiroConvite::where('precadastro_id', $precadastro->id)
                ->whereNull('revogado_em')
                ->whereNull('usado_em')
                ->update(['revogado_em' => now()]);

            $precadastro->update([
                'status' => ParceiroPrecadastro::STATUS_RECUSADO,
                'aprovado_por_id' => $user->id,
                'motivo_devolucao_recusa' => $motivo,
            ]);

            $precadastro->registrarHistorico(
                'RECUSADO',
                $statusAnterior,
                ParceiroPrecadastro::STATUS_RECUSADO,
                $user->id,
                'USUARIO',
                "Recusado por {$user->nome}: {$motivo}",
                null,
                $request->ip()
            );

            Notificacao::create([
                'usuario_id' => $precadastro->criado_por_id,
                'titulo' => 'Pré-cadastro recusado',
                'mensagem' => "O cadastro #{$precadastro->id} ({$precadastro->razao_social}) foi recusado: {$motivo}",
                'link' => '/precadastros',
                'lida' => false,
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Pré-cadastro recusado.',
            'data' => $precadastro->fresh(),
        ]);
    }

    public function executarAnaliseCredito(Request $request, int $id)
    {
        $user = Auth::user();
        if (!$user || (!$user->podeAprovarCadastro() && !$user->isAdministrador() && !$user->isDiretor())) {
            return response()->json(['success' => false, 'message' => 'Sem permissão para executar análise de crédito.'], 403);
        }

        $precadastro = ParceiroPrecadastro::findOrFail($id);
        $analise = $this->creditService->executarAnalise($precadastro, $user->id, true);

        return response()->json([
            'success' => true,
            'message' => "Análise de crédito atualizada (Score {$analise->score}/{$analise->score_maximo} — Risco {$analise->faixa_risco}).",
            'data' => [
                'analise' => $analise->load('solicitadoPor:id,nome'),
                'snapshot_receita' => $precadastro->fresh()->snapshot_receita,
            ],
        ]);
    }

    protected function canView(?User $user, ParceiroPrecadastro $precadastro): bool
    {
        if (!$user) {
            return false;
        }
        if ($user->isAdministrador() || $user->isDiretor() || $user->isSuporte() || $user->podeAprovarCadastro()) {
            return true;
        }
        if ($precadastro->criado_por_id === $user->id) {
            return true;
        }
        if ($user->isGestor() && $user->equipe) {
            $memberIds = $user->equipe->membros()->pluck('id')->all();
            return in_array($precadastro->criado_por_id, $memberIds, true);
        }
        return false;
    }

    protected function canEdit(?User $user, ParceiroPrecadastro $precadastro): bool
    {
        if (!$user) {
            return false;
        }
        return $precadastro->criado_por_id === $user->id || $user->isAdministrador() || $user->isDiretor();
    }
}
