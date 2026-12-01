<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Parceiro;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class PartnerController extends Controller
{
    /**
     * List partners/clients. Restricted to Administrators. Limited to 20 items by default.
     * High-performance query with index scans, terms filtering and query cache.
     */
    public function index(Request $request)
    {
        try {
            $user = Auth::user();
            $search = trim((string)$request->input('search', ''));
            $status = $request->input('status');
            $limit = $request->filled('limit') ? min((int)$request->input('limit'), 100) : 20;

            $restringir = filter_var(\App\Models\ParametroSistema::getVal('RESTRINGIR_CLIENTES_POR_REPRESENTANTE', true), FILTER_VALIDATE_BOOLEAN);
            $userScope = $user ? ($user->papel . '_' . ($user->codigo_sankhya ?: $user->id) . '_' . ($restringir ? '1' : '0')) : 'all';
            $cacheVer = (int) Cache::get('partners_cache_version', 1);

            $cacheKey = "partners_search_v9_{$cacheVer}_" . md5($userScope . '_' . mb_strtolower($search) . '_' . ($status ?? '') . '_' . $limit);

            $partners = Cache::remember($cacheKey, 60, function () use ($search, $status, $limit, $user, $restringir) {
                // Checagem segura e em cache de colunas opcionais
                static $hasVend6 = null;
                static $hasCarteiraLivre = null;
                static $hasVend1 = null;

                if ($hasVend6 === null) {
                    try {
                        $hasVend1 = Schema::hasColumn('parceiros', 'vendedor_1_codigo');
                        $hasCarteiraLivre = Schema::hasColumn('parceiros', 'carteira_livre');
                        $hasVend6 = Schema::hasColumn('parceiros', 'vendedor_6_codigo');
                    } catch (\Throwable $t) {
                        $hasVend1 = true;
                        $hasCarteiraLivre = false;
                        $hasVend6 = false;
                    }
                }

                // Carrega todos os campos da tabela parceiros de forma nativa e segura
                $query = Parceiro::query();

                // Regra de Proteção de Carteira com AD_CARTLIVRE
                if ($restringir && $user) {
                    $isSuperRole = $user->isAdministrador() || $user->isDiretor() || $user->isFaturamento() || $user->isSuporte() || ($user->papel === 'suporte');

                    if (!$isSuperRole && $hasVend1) {
                        if ($user->isGestor()) {
                            // Gestor: vê Carteira Livre + clientes da sua equipe
                            $memberCodes = $user->equipe ? $user->equipe->membros()->pluck('codigo_sankhya')->filter()->all() : [];
                            $teamCodes = array_values(array_unique(array_filter(array_merge([$user->codigo_sankhya], $memberCodes))));

                            $query->where(function ($q) use ($teamCodes, $hasCarteiraLivre, $hasVend6) {
                                if ($hasCarteiraLivre) {
                                    $q->where('carteira_livre', true);
                                }
                                if (!empty($teamCodes)) {
                                    $orFn = $hasCarteiraLivre ? 'orWhereIn' : 'whereIn';
                                    $q->$orFn('vendedor_1_codigo', $teamCodes)
                                      ->orWhereIn('vendedor_2_codigo', $teamCodes)
                                      ->orWhereIn('vendedor_3_codigo', $teamCodes)
                                      ->orWhereIn('vendedor_4_codigo', $teamCodes)
                                      ->orWhereIn('vendedor_5_codigo', $teamCodes);
                                    if ($hasVend6) {
                                        $q->orWhereIn('vendedor_6_codigo', $teamCodes);
                                    }
                                }
                            });
                        } elseif ($user->isRepresentante() || in_array($user->papel, ['representante', 'vendedor'])) {
                            // Vendedor (Externo ou Televendas/Interno): vê apenas sua carteira + Carteira Livre
                            $codVend = trim((string)($user->codigo_sankhya ?? ''));

                            $query->where(function ($q) use ($codVend, $hasCarteiraLivre, $hasVend6) {
                                if ($hasCarteiraLivre) {
                                    $q->where('carteira_livre', true);
                                }
                                if ($codVend !== '') {
                                    $orFn = $hasCarteiraLivre ? 'orWhere' : 'where';
                                    $q->$orFn('vendedor_1_codigo', $codVend)
                                      ->orWhere('vendedor_2_codigo', $codVend)
                                      ->orWhere('vendedor_3_codigo', $codVend)
                                      ->orWhere('vendedor_4_codigo', $codVend)
                                      ->orWhere('vendedor_5_codigo', $codVend);
                                    if ($hasVend6) {
                                        $q->orWhere('vendedor_6_codigo', $codVend);
                                    }

                                    if (is_numeric($codVend)) {
                                        $intCod = (string)((int)$codVend);
                                        $q->orWhere('vendedor_1_codigo', $intCod)
                                          ->orWhere('vendedor_2_codigo', $intCod)
                                          ->orWhere('vendedor_3_codigo', $intCod)
                                          ->orWhere('vendedor_4_codigo', $intCod)
                                          ->orWhere('vendedor_5_codigo', $intCod);
                                        if ($hasVend6) {
                                            $q->orWhere('vendedor_6_codigo', $intCod);
                                        }
                                    }
                                }
                            });
                        }
                    }
                }

                if ($search !== '') {
                    $terms = array_filter(explode(' ', trim($search)));
                    $cleanDigitsAll = preg_replace('/[^0-9]/', '', $search);

                    $query->where(function ($q) use ($terms, $cleanDigitsAll, $search) {
                        // Se a busca for um CNPJ/CPF completo ou quase completo (apenas digitos/pontos/hifens)
                        $isPureDocument = (strlen($cleanDigitsAll) >= 8 && preg_match('/^[0-9.\-\/\s]+$/', $search));

                        if ($isPureDocument) {
                            $q->where('cnpj', 'like', "%{$cleanDigitsAll}%")
                              ->orWhere('codigo_sankhya', 'like', "%{$cleanDigitsAll}%");
                            return;
                        }

                        // Busca multi-termo: CADA termo digitado deve ser encontrado no parceiro (AND entre termos)
                        foreach ($terms as $term) {
                            $q->where(function ($subQ) use ($term) {
                                $cleanTermDigits = preg_replace('/[^0-9]/', '', $term);
                                $termAscii = \Illuminate\Support\Str::ascii($term);

                                $subQ->where('razao_social', 'like', "%{$term}%")
                                     ->orWhere('nome_fantasia', 'like', "%{$term}%")
                                     ->orWhere('codigo_sankhya', 'like', "%{$term}%")
                                     ->orWhere('cidade', 'like', "%{$term}%");

                                if ($termAscii !== $term) {
                                    $subQ->orWhere('razao_social', 'like', "%{$termAscii}%")
                                         ->orWhere('nome_fantasia', 'like', "%{$termAscii}%")
                                         ->orWhere('cidade', 'like', "%{$termAscii}%");
                                }

                                // Se o termo individual tiver pelo menos 3 digitos, pode casar no CNPJ
                                if (strlen($cleanTermDigits) >= 3) {
                                    $subQ->orWhere('cnpj', 'like', "%{$cleanTermDigits}%");
                                }
                            });
                        }
                    });

                    $query->orderByRaw("
                        CASE 
                            WHEN codigo_sankhya = ? THEN 1
                            WHEN razao_social LIKE ? OR nome_fantasia LIKE ? THEN 2
                            ELSE 3
                        END ASC,
                        razao_social ASC
                    ", [$search, "{$search}%", "{$search}%"]);
                } else {
                    $query->orderBy('razao_social');
                }

                if ($status === 'ativo') {
                    $query->where('ativo', true);
                } elseif ($status === 'inativo') {
                    $query->where('ativo', false);
                }

                $results = $query->take($limit)->get();

                return $results;
            });

            return response()->json([
                'success' => true,
                'data' => $partners
            ]);
        } catch (\Throwable $e) {
            Log::error("Erro ao listar clientes (PartnerController::index): " . $e->getMessage(), [
                'exception' => $e
            ]);
            return response()->json([
                'success' => false,
                'error' => 'Erro ao carregar clientes: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a new partner.
     */
    public function store(Request $request)
    {
        $user = Auth::user();
        if (!$user->isAdministrador() && !$user->isSuporte()) {
            return response()->json(['error' => 'Forbidden.'], 403);
        }

        $validator = Validator::make($request->all(), [
            'codigo_sankhya' => 'required|string|max:100|unique:parceiros,codigo_sankhya',
            'razao_social' => 'required|string|max:255',
            'nome_fantasia' => 'nullable|string|max:255',
            'cnpj' => 'nullable|string|max:50',
            'telefone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:150',
            'endereco' => 'nullable|string|max:255',
            'cidade' => 'nullable|string|max:100',
            'uf' => 'nullable|string|max:2',
            'cep' => 'nullable|string|max:20',
            'ativo' => 'required|boolean'
        ]);

        if ($validator->fails()) {
            return response()->json(['error' => 'Validation error', 'messages' => $validator->errors()], 422);
        }

        try {
            $partner = Parceiro::create($request->all());

            return response()->json([
                'success' => true,
                'message' => 'Cliente criado com sucesso.',
                'data' => $partner
            ], 201);

        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Falha ao criar cliente: " . $e->getMessage(), ['exception' => $e]);
            return response()->json([
                'error' => 'Erro interno do servidor',
                'code' => 'PARTNER_CREATE_ERROR',
                'message' => config('app.debug') ? ('Falha ao criar cliente: ' . $e->getMessage()) : 'Ocorreu um erro ao criar o cliente. Os detalhes foram registrados nos logs do servidor.'
            ], 500);
        }
    }

    /**
     * Update an existing partner.
     */
    public function update(Request $request, $id)
    {
        $user = Auth::user();
        if (!$user->isAdministrador() && !$user->isSuporte()) {
            return response()->json(['error' => 'Forbidden.'], 403);
        }

        $partner = Parceiro::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'codigo_sankhya' => ['required', 'string', 'max:100', Rule::unique('parceiros', 'codigo_sankhya')->ignore($partner->id)],
            'razao_social' => 'required|string|max:255',
            'nome_fantasia' => 'nullable|string|max:255',
            'cnpj' => ['nullable', 'string', 'max:50'],
            'telefone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:150',
            'endereco' => 'nullable|string|max:255',
            'cidade' => 'nullable|string|max:100',
            'uf' => 'nullable|string|max:2',
            'cep' => 'nullable|string|max:20',
            'ativo' => 'required|boolean'
        ]);

        if ($validator->fails()) {
            return response()->json(['error' => 'Validation error', 'messages' => $validator->errors()], 422);
        }

        try {
            $partner->update($request->all());

            return response()->json([
                'success' => true,
                'message' => 'Cliente atualizado com sucesso.',
                'data' => $partner
            ]);

        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Falha ao atualizar cliente ID {$id}: " . $e->getMessage(), ['exception' => $e]);
            return response()->json([
                'error' => 'Erro interno do servidor',
                'code' => 'PARTNER_UPDATE_ERROR',
                'message' => config('app.debug') ? ('Falha ao atualizar cliente: ' . $e->getMessage()) : 'Ocorreu um erro ao atualizar o cliente. Os detalhes foram registrados nos logs do servidor.'
            ], 500);
        }
    }

    /**
     * Delete an existing partner.
     */
    public function destroy($id)
    {
        $user = Auth::user();
        if (!$user->isAdministrador()) {
            return response()->json(['error' => 'Forbidden.'], 403);
        }

        $partner = Parceiro::findOrFail($id);

        try {
            $partner->delete();
            return response()->json([
                'success' => true,
                'message' => 'Cliente excluído com sucesso.'
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Falha ao excluir cliente ID {$id}: " . $e->getMessage(), ['exception' => $e]);
            return response()->json([
                'error' => 'Erro interno do servidor',
                'code' => 'PARTNER_DELETE_ERROR',
                'message' => 'Falha ao excluir cliente. Pode haver cotações vinculadas. Tente desativá-lo.'
            ], 500);
        }
    }

    /**
     * Import partners from an uploaded CSV file.
     */
    public function importFile(Request $request, \App\Services\PartnerImportService $importService)
    {
        $user = Auth::user();
        if (!$user->isAdministrador()) {
            return response()->json(['error' => 'Forbidden.'], 403);
        }

        $validator = Validator::make($request->all(), [
            'arquivo' => 'required|file|max:51200', // max 50MB
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Arquivo inválido. Selecione um arquivo CSV ou TXT de até 50MB.',
                'errors'  => $validator->errors()
            ], 422);
        }

        $file = $request->file('arquivo');
        $path = $file->getRealPath();

        try {
            $result = $importService->importFromCsv($path);

            return response()->json([
                'success'     => true,
                'message'     => "Importação concluída: {$result['criados']} novos clientes cadastrados e {$result['atualizados']} atualizados de um total de {$result['total']} registros.",
                'total'       => $result['total'],
                'criados'     => $result['criados'],
                'atualizados' => $result['atualizados'],
                'erros'       => $result['erros'],
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Erro ao importar CSV de clientes: " . $e->getMessage(), ['exception' => $e]);
            return response()->json([
                'success' => false,
                'error' => 'Erro interno do servidor',
                'code' => 'PARTNER_IMPORT_ERROR',
                'message' => config('app.debug') ? ('Erro ao processar o arquivo: ' . $e->getMessage()) : 'Erro ao processar o arquivo de clientes. Os detalhes foram registrados nos logs do servidor.'
            ], 500);
        }
    }

    /**
     * Sincroniza em massa as carteiras de vendedores e carteira livre do Sankhya para todos os clientes.
     */
    public function syncAllSellers(Request $request)
    {
        $user = Auth::user();
        if (!$user->isAdministrador() && !$user->isSuporte() && !$user->isDiretor()) {
            return response()->json(['error' => 'Forbidden.'], 403);
        }

        try {
            $artisanPath = base_path('artisan');
            $phpBin = PHP_BINARY ?: 'php';

            if (PHP_OS_FAMILY !== 'Windows' && function_exists('exec')) {
                $logFile = storage_path('logs/sync-vendedores.log');
                $cmd = sprintf(
                    'nohup %s %s sankhya:sync-vendedores >> %s 2>&1 &',
                    escapeshellarg($phpBin),
                    escapeshellarg($artisanPath),
                    escapeshellarg($logFile)
                );
                @exec($cmd);

                return response()->json([
                    'success' => true,
                    'async' => true,
                    'message' => 'Sincronização de vendedores iniciada em segundo plano! Os clientes serão atualizados em alguns instantes sem travar a tela.'
                ], 202);
            }

            // Fallback síncrono (ex.: ambiente Windows local)
            $sankhyaDb = app(\App\Services\SankhyaDatabaseService::class);
            $res = $sankhyaDb->syncAllPartnerSellers();

            if ($res['success']) {
                Cache::increment('partners_cache_version');

                return response()->json([
                    'success' => true,
                    'message' => "Sincronização de vendedores concluída com sucesso! {$res['count']} cliente(s) atualizados (Total analisado no Sankhya: {$res['total_oracle']}).",
                    'data' => $res
                ]);
            }

            return response()->json([
                'success' => false,
                'error' => $res['error'] ?? 'Falha ao consultar vendedores no Sankhya.'
            ], 422);

        } catch (\Throwable $e) {
            Log::error("Falha ao sincronizar vendedores de clientes: " . $e->getMessage());
            return response()->json([
                'success' => false,
                'error' => 'Erro ao sincronizar vendedores: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Sincroniza um cliente específico com o Sankhya sob demanda.
     */
    public function syncFromSankhya($id)
    {
        $partner = Parceiro::findOrFail($id);
        if (empty($partner->codigo_sankhya)) {
            return response()->json([
                'success' => false,
                'error' => 'Parceiro sem código Sankhya cadastrado.'
            ], 422);
        }

        try {
            $sankhyaDb = app(\App\Services\SankhyaDatabaseService::class);
            $msgPartes = [];

            // 1. Sincronização direta e prioritária das carteiras de vendedores (Vendedor 1 a 6 e Carteira Livre)
            $sellerRes = $sankhyaDb->syncAllPartnerSellers($partner->codigo_sankhya);
            if ($sellerRes['success']) {
                $msgPartes[] = "Vendedores e carteira atualizados";
            }

            // 2. Consulta da tabela de preços da região na TSIREG.CODTAB
            $codTab = $sankhyaDb->fetchRegionPriceTableForPartner($partner->codigo_sankhya);
            if (!empty($codTab)) {
                $partner->update(['codigo_tabela_preco' => $codTab]);
                $msgPartes[] = "Tabela de preços (#{$codTab})";
            }

            // 3. Sincronização completa de dados cadastrais (endereço, contatos, etc.)
            $synced = $sankhyaDb->syncPartnerByCode($partner->codigo_sankhya);
            if ($synced) {
                $partner = $synced;
                $msgPartes[] = "Dados cadastrais atualizados";
            }

            $partner->refresh();

            $msgFinal = !empty($msgPartes)
                ? implode(' · ', $msgPartes) . " com sucesso do Sankhya."
                : "Cliente sincronizado com sucesso do Sankhya.";

            return response()->json([
                'success' => true,
                'message' => $msgFinal,
                'data' => $partner
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'error' => 'Falha ao sincronizar com Sankhya: ' . $e->getMessage(),
                'data' => $partner
            ], 500);
        }
    }
}

