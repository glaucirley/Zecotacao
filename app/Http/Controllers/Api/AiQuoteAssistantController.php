<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CondicaoPagamento;
use App\Models\Cotacao;
use App\Models\CotacaoHistorico;
use App\Models\CotacaoItem;
use App\Models\IaCotacaoMensagem;
use App\Models\IaCotacaoSessao;
use App\Models\IaProdutoApelido;
use App\Models\ParametroSistema;
use App\Models\Parceiro;
use App\Models\Produto;
use App\Models\TabelaPrecoItem;
use App\Services\AiAssistant\AiAliasDictionaryService;
use App\Services\AiAssistant\AiCatalogMatcherService;
use App\Services\AiAssistant\AiOrderExtractorRouter;
use App\Services\QuoteWorkflowService;
use App\Services\RestricaoComercialService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class AiQuoteAssistantController extends Controller
{
    public function __construct(
        protected AiOrderExtractorRouter $router,
        protected AiCatalogMatcherService $matcher,
        protected AiAliasDictionaryService $aliasService,
        protected RestricaoComercialService $restricaoService
    ) {
    }

    public function meta()
    {
        $user = Auth::user();
        $cfg = $this->router->getConfigPublica();

        if (!$cfg['ativo']) {
            return response()->json([
                'success' => false,
                'message' => 'O Assistente de IA está desativado nas configurações do sistema.',
            ], 403);
        }

        if (!$user || !$user->podeUsarAssistenteIa()) {
            return response()->json([
                'success' => false,
                'message' => 'Seu usuário não possui permissão para utilizar o Assistente de IA.',
            ], 403);
        }

        $condicoes = Cache::remember('condicoes_pagamento_ativas_list', 3600, function () {
            return CondicaoPagamento::where('ativa', true)
                ->orderBy('descricao')
                ->get(['id', 'codigo_sankhya', 'descricao', 'venda_minima', 'venda_maxima']);
        });

        $usadasHoje = IaCotacaoMensagem::whereHas('sessao', fn($q) => $q->where('usuario_id', $user->id))
            ->where('role', 'user')
            ->whereDate('created_at', today())
            ->count();

        return response()->json([
            'success' => true,
            'data' => [
                'ativo' => $cfg['ativo'],
                'provedor_texto' => $cfg['roteamento']['texto']['provedor'] ?? 'simulado',
                'modelo_texto' => $cfg['roteamento']['texto']['modelo'] ?? 'simulado-local',
                'roteamento' => $cfg['roteamento'],
                'limite_diario' => $cfg['limite_diario_usuario'],
                'usadas_hoje' => $usadasHoje,
                'condicoes_pagamento' => $condicoes,
                'acrescimo_unitario' => CotacaoItem::getAcrescimoUnitarioAtivo(),
            ],
        ]);
    }

    public function createSession(Request $request)
    {
        if ($denied = $this->ensureAssistantAccess()) {
            return $denied;
        }

        $validator = Validator::make($request->all(), [
            'parceiro_id' => 'required|integer|exists:parceiros,id',
        ], [
            'parceiro_id.required' => 'Selecione um cliente antes de iniciar o pedido com IA.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'messages' => $validator->errors(),
            ], 422);
        }

        $user = Auth::user();
        $partner = Parceiro::findOrFail((int) $request->input('parceiro_id'));

        if (filter_var(ParametroSistema::getVal('BLOQUEAR_COTACAO_SEM_CODPARC', false), FILTER_VALIDATE_BOOLEAN)) {
            $codparcVal = trim((string) ($partner->codigo_sankhya ?? ''));
            if ($codparcVal === '' || stripos($codparcVal, 'TEMP') === 0 || !preg_match('/^\d+$/', $codparcVal)) {
                return response()->json([
                    'success' => false,
                    'message' => "O cliente '{$partner->razao_social}' ainda não possui CODPARC definitivo no Sankhya.",
                ], 422);
            }
        }

        $restringir = filter_var(ParametroSistema::getVal('RESTRINGIR_CLIENTES_POR_REPRESENTANTE', true), FILTER_VALIDATE_BOOLEAN);
        $isSuperRole = $user->isAdministrador() || $user->isDiretor() || $user->isFaturamento() || $user->isSuporte();
        if ($restringir && !$isSuperRole && ($user->isRepresentante() || $user->papel === 'vendedor')) {
            if (!$partner->pertenceAoVendedor($user->codigo_sankhya)) {
                return response()->json([
                    'success' => false,
                    'message' => "O cliente '{$partner->razao_social}' pertence à carteira exclusiva de outro vendedor.",
                ], 403);
            }
        }

        $cfg = $this->router->getConfigPublica();
        $sessao = IaCotacaoSessao::create([
            'usuario_id' => $user->id,
            'parceiro_id' => $partner->id,
            'status' => IaCotacaoSessao::STATUS_RASCUNHO,
            'itens_json' => [],
            'ultimo_provedor' => $cfg['roteamento']['texto']['provedor'] ?? 'simulado',
            'ultimo_modelo' => $cfg['roteamento']['texto']['modelo'] ?? 'simulado-local',
        ]);

        IaCotacaoMensagem::create([
            'sessao_id' => $sessao->id,
            'role' => 'assistant',
            'tipo_entrada' => 'texto',
            'conteudo_texto' => "Pronto! Cliente selecionado: {$partner->razao_social}. Digite o pedido, cole um print (Ctrl+V) ou anexe uma foto/PDF que eu interpreto e confiro catálogo, preço mínimo e disponibilidade para você.",
            'provedor' => 'sistema',
            'modelo' => 'boas-vindas',
        ]);

        $sessao->load(['parceiro', 'mensagens']);

        return response()->json([
            'success' => true,
            'data' => $this->formatSessionPayload($sessao),
        ], 201);
    }

    public function activeSession()
    {
        if ($denied = $this->ensureAssistantAccess()) {
            return $denied;
        }

        $user = Auth::user();
        $sessao = IaCotacaoSessao::with(['parceiro', 'mensagens', 'cotacao:id,numero,status'])
            ->where('usuario_id', $user->id)
            ->where('status', IaCotacaoSessao::STATUS_RASCUNHO)
            ->latest('updated_at')
            ->first();

        return response()->json([
            'success' => true,
            'data' => $sessao ? $this->formatSessionPayload($sessao) : null,
        ]);
    }

    public function discardSession(int $id)
    {
        if ($denied = $this->ensureAssistantAccess()) {
            return $denied;
        }

        $user = Auth::user();
        $sessao = IaCotacaoSessao::findOrFail($id);

        if ($sessao->usuario_id !== $user->id && !$user->isAdministrador() && !$user->isDiretor()) {
            return response()->json(['success' => false, 'message' => 'Acesso não autorizado.'], 403);
        }

        if ($sessao->status === IaCotacaoSessao::STATUS_RASCUNHO) {
            $sessao->update(['status' => IaCotacaoSessao::STATUS_DESCARTADA]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Conversa descartada.',
        ]);
    }

    public function showSession(int $id)
    {
        if ($denied = $this->ensureAssistantAccess()) {
            return $denied;
        }

        $user = Auth::user();
        $sessao = IaCotacaoSessao::with(['parceiro', 'mensagens', 'cotacao:id,numero,status'])->findOrFail($id);

        if ($sessao->usuario_id !== $user->id && !$user->isAdministrador() && !$user->isDiretor()) {
            return response()->json(['success' => false, 'message' => 'Acesso não autorizado a esta sessão.'], 403);
        }

        return response()->json([
            'success' => true,
            'data' => $this->formatSessionPayload($sessao),
        ]);
    }

    public function sendMessage(Request $request, int $id)
    {
        if ($denied = $this->ensureAssistantAccess()) {
            return $denied;
        }

        $user = Auth::user();
        $sessao = IaCotacaoSessao::with('parceiro')->findOrFail($id);

        if ($sessao->usuario_id !== $user->id && !$user->isAdministrador() && !$user->isDiretor()) {
            return response()->json(['success' => false, 'message' => 'Acesso não autorizado a esta sessão.'], 403);
        }

        if ($sessao->status !== IaCotacaoSessao::STATUS_RASCUNHO) {
            return response()->json([
                'success' => false,
                'message' => 'Esta conversa já foi convertida em cotação ou descartada. Inicie uma nova conversa.',
            ], 422);
        }

        if (!$sessao->parceiro) {
            return response()->json(['success' => false, 'message' => 'Sessão sem cliente vinculado.'], 422);
        }

        $validator = Validator::make($request->all(), [
            'texto' => 'nullable|string|max:8000',
            'anexo' => 'nullable|file|max:10240',
        ], [
            'anexo.file' => 'O anexo enviado é inválido.',
            'anexo.max' => 'O arquivo deve ter no máximo 10 MB.',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        $texto = trim((string) $request->input('texto', ''));
        $hasFile = $request->hasFile('anexo');

        if (!$hasFile && mb_strlen($texto, 'UTF-8') < 2) {
            return response()->json([
                'success' => false,
                'message' => 'Digite os itens do pedido (mínimo 2 caracteres) ou anexe uma foto/PDF.',
            ], 422);
        }

        $limiteDiario = max(1, (int) ParametroSistema::getVal('ASSISTENTE_IA_LIMITE_DIARIO_USUARIO', 60));
        $usadasHoje = IaCotacaoMensagem::whereHas('sessao', fn($q) => $q->where('usuario_id', $user->id))
            ->where('role', 'user')
            ->whereDate('created_at', today())
            ->count();

        if ($usadasHoje >= $limiteDiario) {
            return response()->json([
                'success' => false,
                'message' => "Limite diário de {$limiteDiario} mensagens do Assistente de IA atingido.",
            ], 429);
        }

        $tipoEntrada = 'texto';
        $anexoPath = null;
        $anexoMime = null;
        $anexoPayload = null;
        $conteudoTextoUser = $texto;

        if ($hasFile) {
            $file = $request->file('anexo');
            if (!$file || !$file->isValid()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Falha no upload do arquivo. Tente novamente.',
                ], 422);
            }

            $realPath = $file->getRealPath();
            $fileSize = (int) $file->getSize();
            if (!$realPath || $fileSize <= 0 || $fileSize > 10 * 1024 * 1024) {
                return response()->json([
                    'success' => false,
                    'message' => 'O arquivo deve ter entre 1 byte e 10 MB.',
                ], 422);
            }

            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $detectedMime = strtolower(trim((string) $finfo->file($realPath)));

            $allowedMap = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
                'application/pdf' => 'pdf',
            ];

            if (!isset($allowedMap[$detectedMime])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Formato não permitido. Envie apenas imagem (JPG, PNG, WEBP) ou PDF.',
                ], 422);
            }

            $ext = $allowedMap[$detectedMime];
            $tipoEntrada = $detectedMime === 'application/pdf' ? 'pdf' : 'foto';
            $rawOrigName = basename((string) $file->getClientOriginalName());
            $nomeOriginal = preg_replace('/[^\w.\- ()áéíóúâêôãõçÁÉÍÓÚÂÊÔÃÕÇ]/u', '_', $rawOrigName);
            $nomeOriginal = trim((string) $nomeOriginal) ?: "anexo.{$ext}";

            $bytes = file_get_contents($realPath);
            if ($bytes === false) {
                return response()->json([
                    'success' => false,
                    'message' => 'Não foi possível ler o arquivo enviado.',
                ], 500);
            }

            $relDir = "assistente_ia/{$sessao->id}";
            $relPath = "{$relDir}/" . Str::uuid()->toString() . ".{$ext}";

            try {
                $stored = Storage::disk('local')->put($relPath, $bytes);
                if (!$stored) {
                    Log::error('AiQuoteAssistantController::sendMessage - Storage::disk(local)->put retornou false', [
                        'sessao_id' => $sessao->id,
                        'rel_path' => $relPath,
                        'usuario_id' => $user->id,
                    ]);
                    return response()->json([
                        'success' => false,
                        'message' => 'Erro ao armazenar o anexo com segurança no servidor.',
                    ], 500);
                }
            } catch (\Throwable $e) {
                Log::error('AiQuoteAssistantController::sendMessage - falha ao salvar anexo: ' . $e->getMessage(), [
                    'sessao_id' => $sessao->id,
                    'rel_path' => $relPath,
                    'usuario_id' => $user->id,
                ]);
                return response()->json([
                    'success' => false,
                    'message' => 'Erro ao armazenar o anexo com segurança no servidor.',
                ], 500);
            }

            $anexoPath = $relPath;
            $anexoMime = $detectedMime;
            $anexoPayload = [
                'path' => $relPath,
                'mime' => $detectedMime,
                'nome_original' => $nomeOriginal,
                'tamanho_bytes' => strlen($bytes),
                'base64' => base64_encode($bytes),
            ];

            if ($conteudoTextoUser === '') {
                $conteudoTextoUser = $tipoEntrada === 'pdf'
                    ? "PDF enviado: {$nomeOriginal}"
                    : "Foto enviada: {$nomeOriginal}";
            }
        }

        $currentItems = is_array($sessao->itens_json) ? $sessao->itens_json : [];

        IaCotacaoMensagem::create([
            'sessao_id' => $sessao->id,
            'role' => 'user',
            'tipo_entrada' => $tipoEntrada,
            'conteudo_texto' => $conteudoTextoUser,
            'anexo_path' => $anexoPath,
            'anexo_mime' => $anexoMime,
        ]);

        $extracted = $this->router->extract($tipoEntrada, $texto, $anexoPayload, $currentItems);

        if (!$extracted['success']) {
            IaCotacaoMensagem::create([
                'sessao_id' => $sessao->id,
                'role' => 'assistant',
                'tipo_entrada' => $tipoEntrada,
                'conteudo_texto' => $extracted['resumo_assistente'] ?: 'Não foi possível processar o pedido com a IA configurada.',
                'provedor' => $extracted['provedor'],
                'modelo' => $extracted['modelo'],
                'latencia_ms' => $extracted['latencia_ms'] ?? 0,
            ]);

            $sessao->load(['parceiro', 'mensagens']);
            return response()->json([
                'success' => false,
                'message' => $extracted['error'] ?? 'Falha ao interpretar mensagem com IA.',
                'data' => $this->formatSessionPayload($sessao),
            ], 422);
        }

        $rawExtractedItems = $extracted['itens'] ?? [];
        $updatedItems = $currentItems;
        $removidos = 0;
        $atualizados = 0;
        $paraAdicionar = [];

        foreach ($rawExtractedItems as $entry) {
            $op = $entry['operacao'] ?? 'adicionar';
            if ($op === 'remover') {
                $termoNorm = Str::ascii(mb_strtolower(trim((string) ($entry['termo_produto'] ?? '')), 'UTF-8'));
                $codCitado = !empty($entry['codigo_citado']) ? ltrim((string) $entry['codigo_citado'], '0') : null;
                $beforeCount = count($updatedItems);
                $updatedItems = array_values(array_filter($updatedItems, function ($it) use ($termoNorm, $codCitado) {
                    $pCod = isset($it['produto_selecionado']['codigo_sankhya']) ? ltrim((string) $it['produto_selecionado']['codigo_sankhya'], '0') : null;
                    if ($codCitado && $pCod === $codCitado) {
                        return false;
                    }
                    $pDesc = Str::ascii(mb_strtolower((string) ($it['produto_selecionado']['descricao'] ?? $it['termo_produto'] ?? ''), 'UTF-8'));
                    if ($termoNorm !== '' && strlen($termoNorm) >= 3 && str_contains($pDesc, $termoNorm)) {
                        return false;
                    }
                    return true;
                }));
                $removidos += ($beforeCount - count($updatedItems));
            } elseif ($op === 'atualizar') {
                $termoNorm = Str::ascii(mb_strtolower(trim((string) ($entry['termo_produto'] ?? '')), 'UTF-8'));
                $codCitado = !empty($entry['codigo_citado']) ? ltrim((string) $entry['codigo_citado'], '0') : null;
                $matchedExisting = false;
                foreach ($updatedItems as &$it) {
                    $pCod = isset($it['produto_selecionado']['codigo_sankhya']) ? ltrim((string) $it['produto_selecionado']['codigo_sankhya'], '0') : null;
                    $pDesc = Str::ascii(mb_strtolower((string) ($it['produto_selecionado']['descricao'] ?? $it['termo_produto'] ?? ''), 'UTF-8'));
                    if (($codCitado && $pCod === $codCitado) || ($termoNorm !== '' && strlen($termoNorm) >= 3 && str_contains($pDesc, $termoNorm))) {
                        $it['qtd'] = max(1, (int) ($entry['quantidade'] ?? 1));
                        $matchedExisting = true;
                        $atualizados++;
                        break;
                    }
                }
                unset($it);
                if (!$matchedExisting) {
                    $paraAdicionar[] = $entry;
                }
            } else {
                $paraAdicionar[] = $entry;
            }
        }

        $restricoesVerificadas = false;
        $adicionadosProntos = 0;
        $adicionadosDuvida = 0;
        $adicionadosPendentes = 0;
        $newItemUids = [];

        if (!empty($paraAdicionar)) {
            $matchRes = $this->matcher->matchItems($paraAdicionar, $sessao->parceiro, $user);
            $restricoesVerificadas = $matchRes['restricoes_verificadas'];
            foreach ($matchRes['items'] as $newIt) {
                $newIt['origin_status'] = $newIt['status'];
                $updatedItems[] = $newIt;
                $newItemUids[] = $newIt['uid'];
                if ($newIt['status'] === AiCatalogMatcherService::STATUS_ENCONTRADO) {
                    $adicionadosProntos++;
                } elseif ($newIt['status'] === AiCatalogMatcherService::STATUS_DUVIDA) {
                    $adicionadosDuvida++;
                } else {
                    $adicionadosPendentes++;
                }
            }
        }

        if (($extracted['provedor'] ?? '') === 'simulado' && in_array($tipoEntrada, ['foto', 'pdf'], true)) {
            $prefixoResumo = $extracted['resumo_assistente'] . "\n";
        } else {
            $prefixoResumo = '';
        }

        if ($adicionadosDuvida > 0 && $adicionadosProntos === 0 && $adicionadosPendentes === 0) {
            $msgAssistente = $prefixoResumo . "Não encontrei correspondência exata para {$adicionadosDuvida} item(ns). Selecione os produtos correlatos abaixo.";
        } elseif ($adicionadosProntos > 0 && $adicionadosDuvida === 0 && $adicionadosPendentes === 0) {
            $msgAssistente = $prefixoResumo . "Adicionei {$adicionadosProntos} item(ns) à cotação ao lado. Confira as quantidades e valores.";
        } elseif ($adicionadosDuvida > 0 || $adicionadosProntos > 0 || $adicionadosPendentes > 0) {
            $parts = [];
            if ($adicionadosProntos > 0) $parts[] = "{$adicionadosProntos} pronto(s)";
            if ($adicionadosDuvida > 0) $parts[] = "{$adicionadosDuvida} para confirmar abaixo";
            if ($adicionadosPendentes > 0) $parts[] = "{$adicionadosPendentes} indisponível(is)/não encontrado(s)";
            $msgAssistente = $prefixoResumo . "Analisei seu pedido: " . implode(', ', $parts) . '.';
        } elseif ($atualizados > 0 || $removidos > 0) {
            $parts = [];
            if ($atualizados > 0) $parts[] = "{$atualizados} quantidade(s) atualizada(s)";
            if ($removidos > 0) $parts[] = "{$removidos} item(ns) removido(s)";
            $msgAssistente = $prefixoResumo . "Atualizei a lista ao lado: " . implode(', ', $parts) . '.';
        } else {
            $msgAssistente = $extracted['resumo_assistente'];
        }

        $assistantMsg = IaCotacaoMensagem::create([
            'sessao_id' => $sessao->id,
            'role' => 'assistant',
            'tipo_entrada' => $tipoEntrada,
            'conteudo_texto' => $msgAssistente,
            'provedor' => $extracted['provedor'],
            'modelo' => $extracted['modelo'],
            'resposta_estruturada_json' => $extracted['raw_json'],
            'tokens_in' => (int) ($extracted['tokens_in'] ?? 0),
            'tokens_out' => (int) ($extracted['tokens_out'] ?? 0),
            'latencia_ms' => (int) ($extracted['latencia_ms'] ?? 0),
        ]);

        if (!empty($newItemUids)) {
            $newUidSet = array_flip($newItemUids);
            foreach ($updatedItems as &$it) {
                if (isset($newUidSet[$it['uid'] ?? ''])) {
                    $it['mensagem_id'] = $assistantMsg->id;
                }
            }
            unset($it);
        }

        $sessao->update([
            'itens_json' => array_values($updatedItems),
            'total_tokens_in' => $sessao->total_tokens_in + (int) ($extracted['tokens_in'] ?? 0),
            'total_tokens_out' => $sessao->total_tokens_out + (int) ($extracted['tokens_out'] ?? 0),
            'ultimo_provedor' => $extracted['provedor'],
            'ultimo_modelo' => $extracted['modelo'],
        ]);

        $sessao->load(['parceiro', 'mensagens']);

        return response()->json([
            'success' => true,
            'data' => $this->formatSessionPayload($sessao),
        ]);
    }

    public function downloadAttachment(int $msgId)
    {
        if ($denied = $this->ensureAssistantAccess()) {
            return $denied;
        }

        $user = Auth::user();
        $msg = IaCotacaoMensagem::with('sessao')->findOrFail($msgId);

        if (!$msg->sessao || ($msg->sessao->usuario_id !== $user->id && !$user->isAdministrador() && !$user->isDiretor())) {
            return response()->json(['success' => false, 'message' => 'Acesso não autorizado a este anexo.'], 403);
        }

        if (empty($msg->anexo_path)) {
            return response()->json(['success' => false, 'message' => 'Anexo não encontrado para esta mensagem.'], 404);
        }

        $baseDir = realpath(storage_path('app/private/assistente_ia'));
        $absPath = realpath(storage_path('app/private/' . ltrim($msg->anexo_path, '/\\')));

        if (!$baseDir || !$absPath || !str_starts_with($absPath, $baseDir . DIRECTORY_SEPARATOR) || !is_file($absPath)) {
            return response()->json(['success' => false, 'message' => 'Arquivo de anexo indisponível no servidor.'], 404);
        }

        $mime = $msg->anexo_mime ?: 'application/octet-stream';
        $safeName = basename($absPath);

        return response()->file($absPath, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
            'Content-Disposition' => "inline; filename=\"{$safeName}\"",
        ]);
    }

    public function updateItem(Request $request, int $id, string $itemUid)
    {
        if ($denied = $this->ensureAssistantAccess()) {
            return $denied;
        }

        $user = Auth::user();
        $sessao = IaCotacaoSessao::with('parceiro')->findOrFail($id);

        if ($sessao->usuario_id !== $user->id && !$user->isAdministrador() && !$user->isDiretor()) {
            return response()->json(['success' => false, 'message' => 'Acesso não autorizado.'], 403);
        }

        if ($sessao->status !== IaCotacaoSessao::STATUS_RASCUNHO) {
            return response()->json(['success' => false, 'message' => 'Sessão já finalizada.'], 422);
        }

        $items = is_array($sessao->itens_json) ? $sessao->itens_json : [];
        $foundIdx = null;
        foreach ($items as $idx => $it) {
            if (($it['uid'] ?? '') === $itemUid) {
                $foundIdx = $idx;
                break;
            }
        }

        if ($foundIdx === null) {
            return response()->json(['success' => false, 'message' => 'Item não encontrado na sessão.'], 404);
        }

        $item = $items[$foundIdx];

        if ($request->filled('qtd')) {
            $item['qtd'] = max(1, (int) $request->input('qtd'));
        }

        $apelidoAprendido = false;
        if ($request->filled('produto_id')) {
            $novoProdId = (int) $request->input('produto_id');
            $prevLearnedProdId = !empty($item['apelido_aprendido_produto_id']) ? (int) $item['apelido_aprendido_produto_id'] : null;

            $hydrated = $this->matcher->hydrateSelectedProduct(
                $novoProdId,
                $sessao->parceiro,
                $user,
                (int) ($item['qtd'] ?? 1),
                $request->filled('preco_unit_proposto') ? (float) $request->input('preco_unit_proposto') : null
            );
            $item['status'] = $hydrated['status'];
            $item['motivo'] = $hydrated['motivo'];
            $item['produto_selecionado'] = $hydrated['produto_selecionado'];
            $item['preco_unit_proposto'] = $hydrated['preco_unit_proposto'];

            if ($hydrated['status'] === AiCatalogMatcherService::STATUS_ENCONTRADO) {
                $termoAprendizado = trim((string) ($item['termo_produto'] ?? ''));
                if ($termoAprendizado !== '') {
                    if ($prevLearnedProdId && $prevLearnedProdId !== $novoProdId) {
                        $this->aliasService->revertAutoSelection($termoAprendizado, $prevLearnedProdId, $sessao->parceiro_id);
                    }
                    if ($prevLearnedProdId !== $novoProdId) {
                        $savedAliases = $this->aliasService->learnFromSelection(
                            $termoAprendizado,
                            $novoProdId,
                            $sessao->parceiro_id,
                            $user->id,
                            IaProdutoApelido::ORIGEM_AUTO
                        );
                        if (!empty($savedAliases)) {
                            $item['apelido_aprendido_produto_id'] = $novoProdId;
                            $apelidoAprendido = true;
                        }
                    }
                }
            }
        } elseif ($request->filled('preco_unit_proposto') && $item['status'] === AiCatalogMatcherService::STATUS_ENCONTRADO) {
            $novoPreco = round((float) $request->input('preco_unit_proposto'), 2);
            if ($novoPreco > 0) {
                $item['preco_unit_proposto'] = $novoPreco;
            }
        }

        $items[$foundIdx] = $item;
        $sessao->update(['itens_json' => array_values($items)]);
        $sessao->load(['parceiro', 'mensagens']);

        return response()->json([
            'success' => true,
            'apelido_aprendido' => $apelidoAprendido,
            'data' => $this->formatSessionPayload($sessao),
        ]);
    }

    public function removeItem(int $id, string $itemUid)
    {
        if ($denied = $this->ensureAssistantAccess()) {
            return $denied;
        }

        $user = Auth::user();
        $sessao = IaCotacaoSessao::with('parceiro')->findOrFail($id);

        if ($sessao->usuario_id !== $user->id && !$user->isAdministrador() && !$user->isDiretor()) {
            return response()->json(['success' => false, 'message' => 'Acesso não autorizado.'], 403);
        }

        if ($sessao->status !== IaCotacaoSessao::STATUS_RASCUNHO) {
            return response()->json(['success' => false, 'message' => 'Sessão já finalizada.'], 422);
        }

        $items = is_array($sessao->itens_json) ? $sessao->itens_json : [];
        $items = array_values(array_filter($items, fn($it) => ($it['uid'] ?? '') !== $itemUid));
        $sessao->update(['itens_json' => $items]);
        $sessao->load(['parceiro', 'mensagens']);

        return response()->json([
            'success' => true,
            'data' => $this->formatSessionPayload($sessao),
        ]);
    }

    public function saveQuote(Request $request, int $id)
    {
        if ($denied = $this->ensureAssistantAccess()) {
            return $denied;
        }

        $user = Auth::user();
        $sessao = IaCotacaoSessao::with('parceiro')->findOrFail($id);

        if ($sessao->usuario_id !== $user->id && !$user->isAdministrador() && !$user->isDiretor()) {
            return response()->json(['success' => false, 'message' => 'Acesso não autorizado.'], 403);
        }

        if ($sessao->status !== IaCotacaoSessao::STATUS_RASCUNHO) {
            return response()->json(['success' => false, 'message' => 'Esta conversa já foi convertida em cotação.'], 422);
        }

        $validator = Validator::make($request->all(), [
            'forma_pagamento' => 'nullable|string|max:120',
            'condicao_pagamento_id' => 'nullable|integer',
            'frete_tipo' => 'nullable|in:CIF,FOB',
            'observacao_cliente' => 'nullable|string|max:2000',
            'ignorar_pendentes' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        $formaPagamento = trim((string) $request->input('forma_pagamento', ''));
        if ($formaPagamento === '' || strcasecmp($formaPagamento, 'Selecione') === 0) {
            $formaPagamento = 'A Definir';
        }

        $partner = $sessao->parceiro;
        if (!$partner) {
            return response()->json(['success' => false, 'message' => 'Cliente não encontrado.'], 422);
        }

        $codTabRegiao = trim((string) ($partner->codigo_tabela_preco ?? ''));
        if ($codTabRegiao === '') {
            return response()->json([
                'success' => false,
                'message' => 'A região deste cliente não possui tabela de preços vinculada.',
            ], 422);
        }

        $items = is_array($sessao->itens_json) ? $sessao->itens_json : [];
        $duvidas = array_filter($items, fn($it) => ($it['status'] ?? '') === AiCatalogMatcherService::STATUS_DUVIDA);
        $ignorarPendentes = $request->boolean('ignorar_pendentes');

        if (!empty($duvidas) && !$ignorarPendentes) {
            return response()->json([
                'success' => false,
                'code' => 'TEM_ITENS_DUVIDA',
                'message' => 'Ainda existem ' . count($duvidas) . ' item(ns) com dúvida. Escolha a opção desejada, remova-os ou confirme salvar apenas os itens prontos.',
            ], 422);
        }

        $readyItems = array_values(array_filter($items, function ($it) {
            return ($it['status'] ?? '') === AiCatalogMatcherService::STATUS_ENCONTRADO
                && !empty($it['produto_selecionado']['produto_id']);
        }));

        if (empty($readyItems)) {
            return response()->json([
                'success' => false,
                'message' => 'Nenhum item pronto para salvar. Confirme os itens na lista ao lado.',
            ], 422);
        }

        $tabVariations = array_values(array_unique(array_filter([
            $codTabRegiao,
            is_numeric($codTabRegiao) ? (string) ((int) $codTabRegiao) : null,
            is_numeric($codTabRegiao) ? str_pad((string) ((int) $codTabRegiao), 2, '0', STR_PAD_LEFT) : null,
            is_numeric($codTabRegiao) ? str_pad((string) ((int) $codTabRegiao), 3, '0', STR_PAD_LEFT) : null,
            is_numeric($codTabRegiao) ? str_pad((string) ((int) $codTabRegiao), 4, '0', STR_PAD_LEFT) : null,
        ])));

        $acrescimoUnit = CotacaoItem::getAcrescimoUnitarioAtivo();
        $codVend = trim((string) ($user->codigo_sankhya ?: $partner->vendedor_1_codigo ?: ''));
        $codParc = trim((string) ($partner->codigo_sankhya ?? ''));

        $prodIds = array_values(array_unique(array_map(fn($it) => (int) $it['produto_selecionado']['produto_id'], $readyItems)));
        $produtosMap = Produto::whereIn('id', $prodIds)->get()->keyBy('id');
        $prodCodes = $produtosMap->pluck('codigo_sankhya')->filter()->unique()->values()->all();

        $priceItems = TabelaPrecoItem::whereIn('codigo_sankhya_tabela', $tabVariations)
            ->where(function ($q) use ($prodIds, $prodCodes) {
                $q->whereIn('produto_id', $prodIds)
                  ->orWhereIn('codigo_sankhya_produto', $prodCodes);
            })->get();

        $priceById = [];
        $priceByCode = [];
        foreach ($priceItems as $pi) {
            if (!empty($pi->produto_id) && !isset($priceById[$pi->produto_id])) $priceById[$pi->produto_id] = $pi;
            $pc = trim((string) ($pi->codigo_sankhya_produto ?? ''));
            if ($pc !== '' && !isset($priceByCode[$pc])) $priceByCode[$pc] = $pi;
        }

        // Revalidação de restrição comercial antes de salvar (quando Oracle estiver acessível)
        $itensBloqueados = [];
        if ($codVend !== '' && $codParc !== '') {
            try {
                foreach ($readyItems as $rIt) {
                    $prod = $produtosMap->get((int) $rIt['produto_selecionado']['produto_id']);
                    $cp = trim((string) ($prod?->codigo_sankhya ?? ''));
                    if ($cp === '') continue;
                    $resR = $this->restricaoService->validarItem($codVend, $codParc, $cp, 'ZC');
                    if (!empty($resR['sucesso_consulta']) && ($resR['efeito'] ?? 'L') === 'B') {
                        $itensBloqueados[] = "{$prod->descricao}: " . ($resR['msg_vendedor'] ?? 'Produto bloqueado.');
                    }
                }
            } catch (\Throwable $e) {
                // Em homologação sem Oracle, não impede salvar o rascunho; produção revalida antes do envio/aprovação
            }
        }

        if (!empty($itensBloqueados)) {
            return response()->json([
                'success' => false,
                'message' => 'Existem itens bloqueados por restrição comercial: ' . implode('; ', $itensBloqueados),
            ], 422);
        }

        $quote = null;
        DB::transaction(function () use (
            $request,
            $formaPagamento,
            $sessao,
            $user,
            $partner,
            $codTabRegiao,
            $readyItems,
            $produtosMap,
            $priceById,
            $priceByCode,
            $acrescimoUnit,
            &$quote
        ) {
            $validityHours = (int) ParametroSistema::getVal('VALIDADE_PADRAO_HORAS', 24);
            $emissionDate = now();
            $validityDate = $emissionDate->copy()->addHours($validityHours);
            $plainToken = bin2hex(random_bytes(16));

            $quote = Cotacao::create([
                'numero' => Cotacao::generateNextNumero(),
                'parceiro_id' => $partner->id,
                'representante_id' => $user->id,
                'codigo_tabela_preco' => $codTabRegiao,
                'status' => 'EM_CRIACAO',
                'origem' => 'assistente_ia',
                'data_emissao' => $emissionDate,
                'validade_horas' => $validityHours,
                'data_validade' => $validityDate,
                'subtotal' => 0.00,
                'desconto' => 0.00,
                'total' => 0.00,
                'forma_pagamento' => $formaPagamento,
                'condicao_pagamento_id' => $request->input('condicao_pagamento_id'),
                'frete_tipo' => $request->input('frete_tipo', 'CIF') ?: 'CIF',
                'observacao_cliente' => $request->input('observacao_cliente'),
                'token_representante' => hash('sha256', $plainToken),
            ]);

            $ordem = 1;
            $inconsistentes = [];
            foreach ($readyItems as $rIt) {
                $prod = $produtosMap->get((int) $rIt['produto_selecionado']['produto_id']);
                if (!$prod) continue;

                $priceItem = $priceById[$prod->id] ?? ($priceByCode[trim((string) $prod->codigo_sankhya)] ?? null);
                if (!$priceItem || (float) $priceItem->preco_venda <= 0) continue;

                $baseSug = round((float) $priceItem->preco_venda, 2);
                $baseMin = (float) $priceItem->preco_minimo > 0
                    ? round((float) $priceItem->preco_minimo, 2)
                    : round((float) $priceItem->preco_venda * 0.90, 2);
                $sugerido = CotacaoItem::aplicarAcrescimoUnitario($baseSug, $acrescimoUnit);
                $minimo = CotacaoItem::aplicarAcrescimoUnitario($baseMin, $acrescimoUnit);
                $qtd = max(1, (int) ($rIt['qtd'] ?? 1));
                $propRaw = isset($rIt['preco_unit_proposto']) ? (float) $rIt['preco_unit_proposto'] : $minimo;
                $proposto = $propRaw > 0 ? round($propRaw, 2) : $minimo;

                $rawAjuste = $sugerido > 0 ? (($proposto - $sugerido) / $sugerido) * 100 : 0.00;
                $ajuste = round(max(-999.99, min(999.99, $rawAjuste)), 2);
                $custo = (float) ($priceItem->custo_variavel ?? $prod->custo_variavel ?? 0);
                $custo = $custo > 0 ? round($custo, 2) : null;
                $margem = ($proposto > 0 && $custo > 0)
                    ? round(max(-999.99, min(999.99, (($proposto - $custo) / $proposto) * 100)), 2)
                    : null;

                $isInconsistente = ($sugerido > 0 && $minimo > $sugerido);

                $itemData = [
                    'cotacao_id' => $quote->id,
                    'produto_id' => $prod->id,
                    'qtd' => $qtd,
                    'preco_unit_sugerido' => $sugerido,
                    'preco_minimo' => $minimo,
                    'preco_unit_proposto' => $proposto,
                    'ajuste_percentual' => $ajuste,
                    'subtotal' => ceil(round(round($qtd * $proposto, 4) * 100, 2)) / 100,
                    'status_item' => 'pendente',
                    'inconsistente' => $isInconsistente,
                    'custo' => $custo,
                    'imposto' => 18.00,
                    'margem_calculada' => $margem,
                    'ordem_exibicao' => $ordem++,
                    'nao_encontrado' => false,
                    'descricao_original' => $rIt['linha_original'] ?? $rIt['termo_produto'] ?? null,
                    'restricao_efeito' => 'L',
                    'restricao_origem' => 'PAINEL',
                ];
                if (CotacaoItem::hasValidadeColumn() && !empty($prod->validade_proxima)) {
                    $itemData['validade'] = $prod->validade_proxima;
                }

                $createdItem = CotacaoItem::create($itemData);
                if ($isInconsistente) {
                    $inconsistentes[] = $createdItem;
                }
            }

            if (!empty($inconsistentes)) {
                QuoteWorkflowService::notifyAdminsAboutInconsistentItems($quote, $inconsistentes);
            }

            $quote->recalcularTotais();

            CotacaoHistorico::create([
                'cotacao_id' => $quote->id,
                'evento' => 'CRIADA_ASSISTENTE_IA',
                'usuario_id' => $user->id,
                'papel' => $user->papel,
                'condicao' => sprintf(
                    'Cotação criada via Assistente de IA (%s / %s) por %s com %d item(ns).',
                    $sessao->ultimo_provedor ?: 'simulado',
                    $sessao->ultimo_modelo ?: 'simulado-local',
                    $user->nome,
                    count($readyItems)
                ),
            ]);

            $sessao->update([
                'status' => IaCotacaoSessao::STATUS_CONVERTIDA,
                'cotacao_id' => $quote->id,
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => "Cotação {$quote->numero} criada com sucesso!",
            'cotacao_id' => $quote->id,
            'numero' => $quote->numero,
            'redirect_url' => url("/cotacoes/id/{$quote->id}"),
        ], 201);
    }

    public function getConfig()
    {
        $user = Auth::user();
        if (!$user || (!$user->isAdministrador() && !$user->isDiretor())) {
            return response()->json(['success' => false, 'message' => 'Acesso restrito a administradores e diretores.'], 403);
        }

        return response()->json([
            'success' => true,
            'data' => $this->router->getConfigPublica(),
        ]);
    }

    public function saveConfig(Request $request)
    {
        $user = Auth::user();
        if (!$user || (!$user->isAdministrador() && !$user->isDiretor())) {
            return response()->json(['success' => false, 'message' => 'Acesso restrito a administradores e diretores.'], 403);
        }

        $validator = Validator::make($request->all(), [
            'ativo' => 'required|boolean',
            'limite_diario_usuario' => 'required|integer|min:1|max:5000',
            'apelidos_ativo' => 'nullable|boolean',
            'apelidos_min_confirmacoes' => 'nullable|integer|min:1|max:20',
            'apelidos_modo' => 'nullable|in:INTELIGENTE_VARIACAO,AUTO_COM_TROCA,SOMENTE_SUGESTAO',
            'roteamento' => 'required|array',
            'roteamento.texto.provedor' => 'required|in:simulado,gemini,openai,claude',
            'roteamento.texto.modelo' => 'required|string|max:80',
            'roteamento.foto.provedor' => 'required|in:simulado,gemini,openai,claude',
            'roteamento.foto.modelo' => 'required|string|max:80',
            'roteamento.pdf.provedor' => 'required|in:simulado,gemini,openai,claude',
            'roteamento.pdf.modelo' => 'required|string|max:80',
            'roteamento.audio.provedor' => 'required|in:simulado,gemini,openai',
            'roteamento.audio.modelo' => 'required|string|max:80',
            'chaves' => 'nullable|array',
            'chaves.gemini' => 'nullable|string|max:300',
            'chaves.openai' => 'nullable|string|max:300',
            'chaves.claude' => 'nullable|string|max:300',
        ], [
            'roteamento.audio.provedor.in' => 'Para Áudio, selecione Gemini, OpenAI ou Simulado (Claude não suporta áudio bruto).',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        ParametroSistema::updateOrCreate(
            ['chave' => 'ASSISTENTE_IA_ATIVO'],
            ['valor' => $request->boolean('ativo') ? 'true' : 'false', 'descricao' => 'Habilita o módulo Assistente de IA', 'tipo' => 'booleano', 'editavel_por' => 'administrador']
        );
        ParametroSistema::updateOrCreate(
            ['chave' => 'ASSISTENTE_IA_LIMITE_DIARIO_USUARIO'],
            ['valor' => (string) (int) $request->input('limite_diario_usuario'), 'descricao' => 'Limite diário de mensagens IA por usuário', 'tipo' => 'numero', 'editavel_por' => 'administrador']
        );

        if ($request->has('apelidos_ativo')) {
            ParametroSistema::updateOrCreate(
                ['chave' => 'ASSISTENTE_IA_APELIDOS_ATIVO'],
                ['valor' => $request->boolean('apelidos_ativo') ? 'true' : 'false', 'descricao' => 'Habilita o Dicionário de Apelidos do Assistente de IA', 'tipo' => 'booleano', 'editavel_por' => 'administrador']
            );
        }
        if ($request->filled('apelidos_min_confirmacoes')) {
            ParametroSistema::updateOrCreate(
                ['chave' => 'ASSISTENTE_IA_APELIDOS_MIN_CONFIRMACOES'],
                ['valor' => (string) max(1, min(20, (int) $request->input('apelidos_min_confirmacoes'))), 'descricao' => 'Mínimo de confirmações globais para apelido automático', 'tipo' => 'numero', 'editavel_por' => 'administrador']
            );
        }
        if ($request->filled('apelidos_modo')) {
            ParametroSistema::updateOrCreate(
                ['chave' => 'ASSISTENTE_IA_APELIDOS_MODO'],
                ['valor' => strtoupper(trim((string) $request->input('apelidos_modo'))), 'descricao' => 'Comportamento do dicionário de apelidos com variações/gramaturas', 'tipo' => 'texto', 'editavel_por' => 'administrador']
            );
        }

        foreach (AiOrderExtractorRouter::VALID_TYPES as $tipo) {
            $prefix = 'ASSISTENTE_IA_' . strtoupper($tipo);
            $prov = strtolower(trim((string) $request->input("roteamento.{$tipo}.provedor")));
            $mod = trim((string) $request->input("roteamento.{$tipo}.modelo"));
            ParametroSistema::updateOrCreate(
                ['chave' => "{$prefix}_PROVEDOR"],
                ['valor' => $prov, 'descricao' => "Provedor de IA para {$tipo}", 'tipo' => 'texto', 'editavel_por' => 'administrador']
            );
            ParametroSistema::updateOrCreate(
                ['chave' => "{$prefix}_MODELO"],
                ['valor' => $mod, 'descricao' => "Modelo de IA para {$tipo}", 'tipo' => 'texto', 'editavel_por' => 'administrador']
            );
        }

        foreach (['gemini' => 'ASSISTENTE_IA_GEMINI_KEY', 'openai' => 'ASSISTENTE_IA_OPENAI_KEY', 'claude' => 'ASSISTENTE_IA_CLAUDE_KEY'] as $prov => $chave) {
            $raw = $request->input("chaves.{$prov}");
            if ($raw !== null && trim((string) $raw) !== '') {
                ParametroSistema::updateOrCreate(
                    ['chave' => $chave],
                    ['valor' => Crypt::encryptString(trim((string) $raw)), 'descricao' => "API Key criptografada ({$prov})", 'tipo' => 'texto', 'editavel_por' => 'administrador']
                );
            }
        }

        ParametroSistema::flushRuntimeCache();

        return response()->json([
            'success' => true,
            'message' => 'Configurações do Assistente de IA salvas com sucesso!',
            'data' => $this->router->getConfigPublica(),
        ]);
    }

    public function testProvider(Request $request)
    {
        $user = Auth::user();
        if (!$user || (!$user->isAdministrador() && !$user->isDiretor())) {
            return response()->json(['success' => false, 'message' => 'Acesso restrito a administradores e diretores.'], 403);
        }

        $validator = Validator::make($request->all(), [
            'provedor' => 'required|in:simulado,gemini,openai,claude',
            'modelo' => 'nullable|string|max:80',
            'api_key' => 'nullable|string|max:300',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        $result = $this->router->testProvider(
            (string) $request->input('provedor'),
            (string) $request->input('modelo', ''),
            $request->input('api_key')
        );

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    public function listAliases(Request $request)
    {
        $user = Auth::user();
        if (!$user || (!$user->isAdministrador() && !$user->isDiretor())) {
            return response()->json(['success' => false, 'message' => 'Acesso restrito a administradores e diretores.'], 403);
        }

        $query = IaProdutoApelido::with([
            'produto:id,codigo_sankhya,descricao,unidade',
            'parceiro:id,codigo_sankhya,razao_social',
            'ultimoUsuario:id,nome',
        ]);

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $norm = $this->aliasService->normalizeTerm($search);
            $likeRaw = '%' . $search . '%';
            $likeNorm = '%' . ($norm ?: $search) . '%';
            $query->where(function ($q) use ($likeRaw, $likeNorm) {
                $q->where('termo_normalizado', 'like', $likeNorm)
                  ->orWhere('termo_original', 'like', $likeRaw)
                  ->orWhereHas('produto', fn($pq) => $pq->where('descricao', 'like', $likeRaw)->orWhere('codigo_sankhya', 'like', $likeRaw))
                  ->orWhereHas('parceiro', fn($cq) => $cq->where('razao_social', 'like', $likeRaw));
            });
        }

        $origem = strtoupper(trim((string) $request->query('origem', '')));
        if (in_array($origem, [IaProdutoApelido::ORIGEM_AUTO, IaProdutoApelido::ORIGEM_MANUAL], true)) {
            $query->where('origem', $origem);
        }

        $escopo = strtolower(trim((string) $request->query('escopo', '')));
        if ($escopo === 'global') {
            $query->whereNull('parceiro_id');
        } elseif ($escopo === 'cliente') {
            $query->whereNotNull('parceiro_id');
        }

        $rows = $query->orderByDesc('ultimo_uso_em')
            ->orderByDesc('vezes_confirmado')
            ->limit(100)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $rows->map(fn(IaProdutoApelido $a) => [
                'id' => $a->id,
                'termo_normalizado' => $a->termo_normalizado,
                'termo_original' => $a->termo_original,
                'produto_id' => $a->produto_id,
                'produto' => $a->produto ? [
                    'id' => $a->produto->id,
                    'codigo_sankhya' => $a->produto->codigo_sankhya,
                    'descricao' => $a->produto->descricao,
                    'unidade' => $a->produto->unidade,
                ] : null,
                'parceiro_id' => $a->parceiro_id,
                'parceiro' => $a->parceiro ? [
                    'id' => $a->parceiro->id,
                    'codigo_sankhya' => $a->parceiro->codigo_sankhya,
                    'razao_social' => $a->parceiro->razao_social,
                ] : null,
                'escopo_chave' => $a->escopo_chave,
                'origem' => $a->origem,
                'vezes_confirmado' => $a->vezes_confirmado,
                'ultimo_usuario' => $a->ultimoUsuario?->nome,
                'ultimo_uso_em' => $a->ultimo_uso_em?->toIso8601String(),
                'ativo' => $a->ativo,
            ])->values(),
        ]);
    }

    public function storeAlias(Request $request)
    {
        $user = Auth::user();
        if (!$user || (!$user->isAdministrador() && !$user->isDiretor())) {
            return response()->json(['success' => false, 'message' => 'Acesso restrito a administradores e diretores.'], 403);
        }

        $validator = Validator::make($request->all(), [
            'termo' => 'required|string|min:3|max:180',
            'produto_id' => 'required|integer|exists:produtos,id',
            'parceiro_id' => 'nullable|integer|exists:parceiros,id',
        ], [
            'termo.required' => 'Informe o apelido ou termo usado pelo cliente.',
            'termo.min' => 'O termo deve ter pelo menos 3 caracteres.',
            'produto_id.required' => 'Selecione um produto do catálogo.',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        $termo = trim((string) $request->input('termo'));
        $norm = $this->aliasService->normalizeTerm($termo);
        if (!$this->aliasService->isValidTerm($norm)) {
            return response()->json(['success' => false, 'message' => 'Informe um termo com pelo menos 3 caracteres e não apenas números.'], 422);
        }

        $saved = $this->aliasService->learnFromSelection(
            $termo,
            (int) $request->input('produto_id'),
            $request->filled('parceiro_id') ? (int) $request->input('parceiro_id') : null,
            $user->id,
            IaProdutoApelido::ORIGEM_MANUAL
        );

        $alias = $saved[0] ?? null;
        if ($alias) {
            $alias->load(['produto:id,codigo_sankhya,descricao,unidade', 'parceiro:id,codigo_sankhya,razao_social']);
        }

        return response()->json([
            'success' => true,
            'message' => 'Apelido cadastrado com sucesso!',
            'data' => $alias,
        ], 201);
    }

    public function deleteAlias(int $aliasId)
    {
        $user = Auth::user();
        if (!$user || (!$user->isAdministrador() && !$user->isDiretor())) {
            return response()->json(['success' => false, 'message' => 'Acesso restrito a administradores e diretores.'], 403);
        }

        $alias = IaProdutoApelido::findOrFail($aliasId);
        $alias->delete();

        return response()->json([
            'success' => true,
            'message' => 'Apelido removido com sucesso.',
        ]);
    }

    protected function ensureAssistantAccess()
    {
        $user = Auth::user();
        $ativo = filter_var(ParametroSistema::getVal('ASSISTENTE_IA_ATIVO', true), FILTER_VALIDATE_BOOLEAN);

        if (!$ativo) {
            return response()->json([
                'success' => false,
                'message' => 'O Assistente de IA está temporariamente desativado pelo administrador.',
            ], 403);
        }

        if (!$user || !$user->podeUsarAssistenteIa()) {
            return response()->json([
                'success' => false,
                'message' => 'Seu usuário não possui permissão para utilizar o Assistente de IA. Solicite liberação ao administrador.',
            ], 403);
        }

        return null;
    }

    protected function formatSessionPayload(IaCotacaoSessao $sessao): array
    {
        $items = is_array($sessao->itens_json) ? $sessao->itens_json : [];
        $countProntos = 0;
        $countDuvidas = 0;
        $countPendentes = 0;
        $totalEstimado = 0.0;

        foreach ($items as $it) {
            $st = $it['status'] ?? '';
            if ($st === AiCatalogMatcherService::STATUS_ENCONTRADO) {
                $countProntos++;
                $qtd = max(1, (int) ($it['qtd'] ?? 1));
                $prop = (float) ($it['preco_unit_proposto'] ?? $it['produto_selecionado']['preco_inicial'] ?? 0);
                $totalEstimado += ceil(round(round($qtd * $prop, 4) * 100, 2)) / 100;
            } elseif ($st === AiCatalogMatcherService::STATUS_DUVIDA) {
                $countDuvidas++;
            } else {
                $countPendentes++;
            }
        }

        return [
            'id' => $sessao->id,
            'status' => $sessao->status,
            'cotacao_id' => $sessao->cotacao_id,
            'cotacao' => $sessao->cotacao,
            'ultimo_provedor' => $sessao->ultimo_provedor,
            'ultimo_modelo' => $sessao->ultimo_modelo,
            'total_tokens_in' => $sessao->total_tokens_in,
            'total_tokens_out' => $sessao->total_tokens_out,
            'parceiro' => $sessao->parceiro ? [
                'id' => $sessao->parceiro->id,
                'codigo_sankhya' => $sessao->parceiro->codigo_sankhya,
                'razao_social' => $sessao->parceiro->razao_social,
                'nome_fantasia' => $sessao->parceiro->nome_fantasia,
                'cnpj' => $sessao->parceiro->cnpj,
                'cidade' => $sessao->parceiro->cidade,
                'uf' => $sessao->parceiro->uf,
                'codigo_tabela_preco' => $sessao->parceiro->codigo_tabela_preco,
            ] : null,
            'itens' => $items,
            'resumo' => [
                'prontos' => $countProntos,
                'duvidas' => $countDuvidas,
                'pendentes' => $countPendentes,
                'total_estimado' => ceil(round(round($totalEstimado, 4) * 100, 2)) / 100,
            ],
            'mensagens' => $sessao->relationLoaded('mensagens') ? $sessao->mensagens->map(function ($m) {
                $hasAnexo = !empty($m->anexo_path);
                $anexoNome = null;
                if ($hasAnexo) {
                    $txt = (string) ($m->conteudo_texto ?? '');
                    if (preg_match('/^(?:PDF|Foto)\s+enviad[oa]:\s*(.+)$/u', $txt, $mn)) {
                        $anexoNome = trim($mn[1]);
                    } else {
                        $anexoNome = basename((string) $m->anexo_path);
                    }
                }

                return [
                    'id' => $m->id,
                    'role' => $m->role,
                    'tipo_entrada' => $m->tipo_entrada,
                    'conteudo_texto' => $m->conteudo_texto,
                    'anexo_mime' => $m->anexo_mime,
                    'anexo_nome' => $anexoNome,
                    'anexo_url' => $hasAnexo ? url("/api/v1/assistente-ia/mensagens/{$m->id}/anexo") : null,
                    'provedor' => $m->provedor,
                    'modelo' => $m->modelo,
                    'latencia_ms' => $m->latencia_ms,
                    'created_at' => $m->created_at?->toIso8601String(),
                ];
            })->values() : [],
        ];
    }
}
