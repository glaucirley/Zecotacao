<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Equipe;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    /**
     * List all users and teams for dropdowns. Restricted to Directors.
     */
    public function index(Request $request)
    {
        $currentUser = Auth::user();
        if (!$currentUser->isAdministrador() && !$currentUser->isSuporte()) {
            return response()->json(['error' => 'Forbidden. Only administrators and support can manage users.'], 403);
        }

        // Ensure every gestor has an Equipe linked to them so they appear in Visão por Equipes
        $gestores = User::where('papel', 'GESTOR')->get();
        foreach ($gestores as $g) {
            $hasTeam = Equipe::where('gestor_id', $g->id)->exists();
            if (!$hasTeam) {
                $team = Equipe::create([
                    'nome' => 'Equipe ' . $g->nome,
                    'gestor_id' => $g->id,
                ]);
                if (!$g->equipe_id) {
                    $g->update(['equipe_id' => $team->id]);
                }
            }
        }

        $users = User::with('equipe')->orderBy('nome')->get();
        $teams = Equipe::with('gestor')->orderBy('nome')->get();

        return response()->json([
            'success' => true,
            'data' => [
                'users' => $users,
                'teams' => $teams
            ]
        ]);
    }

    /**
     * Create a new team.
     */
    public function storeTeam(Request $request)
    {
        $currentUser = Auth::user();
        if (!$currentUser->isAdministrador() && !$currentUser->isSuporte()) {
            return response()->json(['error' => 'Forbidden. Only administrators and support can create teams.'], 403);
        }

        $validator = Validator::make($request->all(), [
            'nome' => 'required|string|max:255',
            'gestor_id' => 'nullable|exists:usuarios,id'
        ]);

        if ($validator->fails()) {
            return response()->json(['error' => 'Erro de validação', 'messages' => $validator->errors()], 422);
        }

        $team = Equipe::create([
            'nome' => $request->nome,
            'gestor_id' => $request->gestor_id
        ]);

        if ($request->filled('gestor_id')) {
            $gestor = User::find($request->gestor_id);
            if ($gestor && !$gestor->equipe_id) {
                $gestor->update(['equipe_id' => $team->id]);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Equipe criada com sucesso.',
            'data' => $team->load('gestor')
        ], 201);
    }

    /**
     * Create a new user.
     */
    public function store(Request $request)
    {
        $currentUser = Auth::user();
        if (!$currentUser->isAdministrador() && !$currentUser->isSuporte()) {
            return response()->json(['error' => 'Forbidden. Only administrators and support can manage users.'], 403);
        }

        $validator = Validator::make($request->all(), [
            'nome' => 'required|string|max:255',
            'email' => 'required|email|unique:usuarios,email',
            'password' => 'required|string|min:6',
            'papel' => 'required|in:diretor,gestor,representante,faturamento,administrador,suporte',
            'tipo_vendedor' => 'nullable|in:interno,externo',
            'telefone' => 'nullable|string|max:50',
            'limite_desconto_percentual' => 'nullable|numeric|min:0|max:100',
            'codigo_sankhya' => 'nullable|string|max:100|unique:usuarios,codigo_sankhya',
            'equipe_id' => 'nullable|exists:equipes,id',
            'ativo' => 'required|boolean',
            'permissoes_dashboard' => 'nullable|array',
            'acesso_chat' => 'nullable|boolean',
            'pode_aprovar_cadastro' => 'nullable|boolean',
            'pode_usar_assistente_ia' => 'nullable|boolean',
        ], [
            'codigo_sankhya.unique' => 'Este Código Sankhya já está em uso por outro usuário.',
            'email.unique' => 'Este e-mail já está em uso por outro usuário.',
        ]);

        if ($validator->fails()) {
            $errors = $validator->errors();
            if ($errors->has('codigo_sankhya')) {
                $code = $request->input('codigo_sankhya');
                $conflict = User::where('codigo_sankhya', $code)->first();
                if ($conflict) {
                    $status = $conflict->ativo ? 'Ativo' : 'Inativo';
                    $errors->add('codigo_sankhya_detalhe', "O Código Sankhya {$code} já está vinculado ao usuário '{$conflict->nome}' ({$conflict->email}) — [{$status}].");
                }
            }
            return response()->json(['error' => 'Validation error', 'messages' => $errors], 422);
        }

        if ($currentUser->isSuporte() && in_array($request->input('papel'), ['administrador', 'diretor'])) {
            return response()->json(['error' => 'Acesso não autorizado. Suporte não pode criar administradores ou diretores.'], 403);
        }

        if ($request->input('papel') === 'representante' && filter_var($request->input('ativo', true), FILTER_VALIDATE_BOOLEAN) && empty($request->input('equipe_id'))) {
            return response()->json([
                'error' => 'Validation error',
                'messages' => [
                    'equipe_id' => ['Representantes comerciais ativos devem obrigatoriamente estar vinculados a uma equipe.']
                ]
            ], 422);
        }

        try {
            $createData = [
                'nome' => $request->input('nome'),
                'email' => $request->input('email'),
                'senha_hash' => Hash::make($request->input('password')),
                'papel' => $request->input('papel'),
                'tipo_vendedor' => $request->input('tipo_vendedor', 'externo') ?: 'externo',
                'telefone' => $request->input('telefone'),
                'limite_desconto_percentual' => $request->input('limite_desconto_percentual', 0.00),
                'codigo_sankhya' => $request->input('codigo_sankhya'),
                'equipe_id' => $request->input('equipe_id'),
                'ativo' => $request->input('ativo', true),
                'permissoes_dashboard' => $request->input('permissoes_dashboard'),
                'acesso_chat' => $request->input('acesso_chat', false),
                'pode_aprovar_cadastro' => $request->boolean('pode_aprovar_cadastro'),
                'pode_usar_assistente_ia' => $request->boolean('pode_usar_assistente_ia'),
            ];

            try {
                $user = User::create($createData);
            } catch (\Illuminate\Database\QueryException $qe) {
                $msg = strtolower($qe->getMessage());
                if (str_contains($msg, 'tipo_vendedor') || (str_contains($msg, '1054') && str_contains($msg, 'column'))) {
                    try {
                        \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
                    } catch (\Throwable $mEx) {}
                    try {
                        \Illuminate\Support\Facades\DB::statement("ALTER TABLE usuarios ADD COLUMN tipo_vendedor ENUM('interno', 'externo') NOT NULL DEFAULT 'externo' AFTER papel");
                    } catch (\Throwable $aEx) {}
                    $user = User::create($createData);
                } elseif (str_contains($msg, 'papel') || str_contains($msg, 'truncated') || str_contains($msg, 'enum') || in_array($qe->getCode(), ['01000', '22001', 1265])) {
                    try {
                        \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
                    } catch (\Throwable $mEx) {}
                    try {
                        \Illuminate\Support\Facades\DB::statement("ALTER TABLE usuarios MODIFY COLUMN papel ENUM('representante', 'gestor', 'diretor', 'faturamento', 'administrador', 'suporte') NOT NULL");
                    } catch (\Throwable $aEx) {}
                    $user = User::create($createData);
                } else {
                    throw $qe;
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'Usuário criado com sucesso.',
                'data' => $user
            ], 201);

        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Falha ao criar usuário: " . $e->getMessage(), ['exception' => $e]);
            return response()->json([
                'error' => 'Erro interno do servidor',
                'code' => 'USER_CREATE_ERROR',
                'message' => 'Falha ao criar usuário: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update an existing user.
     */
    public function update(Request $request, $id)
    {
        $currentUser = Auth::user();
        if (!$currentUser->isAdministrador() && !$currentUser->isSuporte()) {
            return response()->json(['error' => 'Forbidden.', 'message' => 'Apenas administradores e suporte podem gerenciar usuários.'], 403);
        }

        $user = User::findOrFail($id);

        if ($currentUser->isSuporte()) {
            if (in_array($user->papel, ['administrador', 'diretor'])) {
                return response()->json(['error' => 'Acesso não autorizado. Suporte não pode alterar contas de administradores ou diretores.'], 403);
            }
            if (in_array($request->input('papel'), ['administrador', 'diretor'])) {
                return response()->json(['error' => 'Acesso não autorizado. Suporte não pode promover usuários a administrador ou diretor.'], 403);
            }
        }

        $validator = Validator::make($request->all(), [
            'nome' => 'required|string|max:255',
            'email' => ['required', 'email', Rule::unique('usuarios', 'email')->ignore($user->id)],
            'password' => 'nullable|string|min:6',
            'papel' => 'required|in:diretor,gestor,representante,faturamento,administrador,suporte',
            'tipo_vendedor' => 'nullable|in:interno,externo',
            'telefone' => 'nullable|string|max:50',
            'limite_desconto_percentual' => 'nullable|numeric|min:0|max:100',
            'codigo_sankhya' => ['nullable', 'string', 'max:100', Rule::unique('usuarios', 'codigo_sankhya')->ignore($user->id)],
            'equipe_id' => 'nullable|exists:equipes,id',
            'ativo' => 'required|boolean',
            'permissoes_dashboard' => 'nullable|array',
            'acesso_chat' => 'nullable|boolean',
            'pode_aprovar_cadastro' => 'nullable|boolean',
            'pode_usar_assistente_ia' => 'nullable|boolean',
        ], [
            'codigo_sankhya.unique' => 'Este Código Sankhya já está em uso por outro usuário.',
            'email.unique' => 'Este e-mail já está em uso por outro usuário.',
        ]);

        if ($validator->fails()) {
            $errors = $validator->errors();
            if ($errors->has('codigo_sankhya')) {
                $code = $request->input('codigo_sankhya');
                $conflict = User::where('codigo_sankhya', $code)->where('id', '!=', $user->id)->first();
                if ($conflict) {
                    $status = $conflict->ativo ? 'Ativo' : 'Inativo';
                    $errors->add('codigo_sankhya_detalhe', "O Código Sankhya {$code} já está vinculado ao usuário '{$conflict->nome}' ({$conflict->email}) — [{$status}].");
                }
            }
            return response()->json(['error' => 'Validation error', 'messages' => $errors], 422);
        }

        if ($request->input('papel') === 'representante' && filter_var($request->input('ativo'), FILTER_VALIDATE_BOOLEAN) && empty($request->input('equipe_id'))) {
            return response()->json([
                'error' => 'Validation error',
                'messages' => [
                    'equipe_id' => ['Representantes comerciais ativos devem obrigatoriamente estar vinculados a uma equipe.']
                ]
            ], 422);
        }

        try {
            $updateData = [
                'nome' => $request->input('nome'),
                'email' => $request->input('email'),
                'papel' => $request->input('papel'),
                'tipo_vendedor' => $request->input('tipo_vendedor', 'externo') ?: 'externo',
                'telefone' => $request->input('telefone'),
                'limite_desconto_percentual' => $request->input('limite_desconto_percentual', 0.00),
                'codigo_sankhya' => $request->input('codigo_sankhya'),
                'equipe_id' => $request->input('equipe_id'),
                'ativo' => $request->input('ativo'),
                'permissoes_dashboard' => $request->input('permissoes_dashboard'),
                'acesso_chat' => $request->input('acesso_chat', false),
                'pode_aprovar_cadastro' => $request->boolean('pode_aprovar_cadastro'),
                'pode_usar_assistente_ia' => $request->boolean('pode_usar_assistente_ia'),
            ];

            // Only update password if filled
            if ($request->filled('password')) {
                $updateData['senha_hash'] = Hash::make($request->input('password'));
            }

            try {
                $user->update($updateData);
            } catch (\Illuminate\Database\QueryException $qe) {
                $msg = strtolower($qe->getMessage());
                if (str_contains($msg, 'tipo_vendedor') || (str_contains($msg, '1054') && str_contains($msg, 'column'))) {
                    try {
                        \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
                    } catch (\Throwable $mEx) {}
                    try {
                        \Illuminate\Support\Facades\DB::statement("ALTER TABLE usuarios ADD COLUMN tipo_vendedor ENUM('interno', 'externo') NOT NULL DEFAULT 'externo' AFTER papel");
                    } catch (\Throwable $aEx) {}
                    $user->update($updateData);
                } elseif (str_contains($msg, 'papel') || str_contains($msg, 'truncated') || str_contains($msg, 'enum') || in_array($qe->getCode(), ['01000', '22001', 1265])) {
                    try {
                        \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
                    } catch (\Throwable $mEx) {}
                    try {
                        \Illuminate\Support\Facades\DB::statement("ALTER TABLE usuarios MODIFY COLUMN papel ENUM('representante', 'gestor', 'diretor', 'faturamento', 'administrador', 'suporte') NOT NULL");
                    } catch (\Throwable $aEx) {}
                    $user->update($updateData);
                } else {
                    throw $qe;
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'Usuário atualizado com sucesso.',
                'data' => $user
            ]);

        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Falha ao atualizar usuário ID {$id}: " . $e->getMessage(), ['exception' => $e]);
            return response()->json([
                'error' => 'Erro interno do servidor',
                'code' => 'USER_UPDATE_ERROR',
                'message' => 'Falha ao atualizar usuário: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Delete a user.
     */
    public function destroy($id)
    {
        $currentUser = Auth::user();
        if (!$currentUser->isAdministrador()) {
            return response()->json(['error' => 'Forbidden.'], 403);
        }

        $user = User::findOrFail($id);

        // Prevent self deletion
        if ($user->id === $currentUser->id) {
            return response()->json(['error' => 'Conflict', 'message' => 'Você não pode excluir seu próprio usuário.'], 409);
        }

        try {
            $user->delete();
            return response()->json([
                'success' => true,
                'message' => 'Usuário excluído com sucesso.'
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Falha ao excluir usuário ID {$id}: " . $e->getMessage(), ['exception' => $e]);
            return response()->json([
                'error' => 'Erro interno do servidor',
                'code' => 'USER_DELETE_ERROR',
                'message' => 'Falha ao excluir usuário. Pode haver cotações vinculadas. Tente desativá-lo.'
            ], 500);
        }
    }

    /**
     * Sincroniza representantes ativos do Sankhya (TGFVEN com ATIVO='S' e AD_ATVCOT='S').
     */
    public function syncSankhyaRepresentatives(\App\Services\SankhyaDatabaseService $sankhyaDb)
    {
        $currentUser = Auth::user();
        if (!$currentUser || (!$currentUser->isAdministrador() && !$currentUser->isDiretor() && !$currentUser->isGestor() && !$currentUser->isSuporte())) {
            return response()->json(['error' => 'Acesso não autorizado.'], 403);
        }

        try {
            $rows = $sankhyaDb->fetchRepresentatives();

            $createdCount = 0;
            $updatedCount = 0;
            $activeCodes = [];

            foreach ($rows as $row) {
                $codVend = trim((string)($row['CODVEND'] ?? $row['codvend'] ?? ''));
                if ($codVend === '') {
                    continue;
                }

                $apelido = trim((string)($row['APELIDO'] ?? $row['apelido'] ?? ''));
                if (empty($apelido)) {
                    $apelido = 'Vendedor ' . $codVend;
                }

                $email = trim((string)($row['EMAIL'] ?? $row['email'] ?? ''));
                if (empty($email)) {
                    $email = 'vendedor' . $codVend . '@zecotacao.com.br';
                }

                $telefone = $row['TELEFONE'] ?? $row['telefone'] ?? $row['AD_TELEFONE'] ?? $row['ad_telefone'] ?? null;
                if (!empty($telefone)) {
                    $telefone = trim((string)$telefone);
                }

                $tipVend = strtoupper(trim((string)($row['TIPVEND'] ?? $row['tipvend'] ?? '')));
                $tipoVendedor = ($tipVend === 'V') ? 'interno' : 'externo';

                $activeCodes[] = $codVend;
                if (is_numeric($codVend)) {
                    $activeCodes[] = (string)((int)$codVend);
                }

                $user = User::where('codigo_sankhya', $codVend)
                    ->orWhere('codigo_sankhya', (string)((int)$codVend))
                    ->orWhere(function ($q) use ($email) {
                        if (!empty($email) && !str_ends_with($email, '@zecotacao.com.br')) {
                            $q->where('email', $email);
                        }
                    })
                    ->first();

                if ($user) {
                    if (!empty($user->codigo_sankhya)) {
                        $activeCodes[] = (string)$user->codigo_sankhya;
                        if (is_numeric($user->codigo_sankhya)) {
                            $activeCodes[] = (string)((int)$user->codigo_sankhya);
                        }
                    }
                    $user->update([
                        'nome' => $apelido,
                        'email' => $email,
                        'codigo_sankhya' => $codVend,
                        'telefone' => $telefone ?: $user->telefone,
                        'tipo_vendedor' => !empty($tipVend) ? $tipoVendedor : ($user->tipo_vendedor ?: 'externo'),
                        'ativo' => true,
                    ]);
                    $updatedCount++;
                } else {
                    // Se o e-mail já estiver em uso por outro registro sem código sankhya, gera e-mail único
                    if (User::where('email', $email)->exists()) {
                        $email = 'vendedor' . $codVend . '_' . time() . '@zecotacao.com.br';
                    }

                    User::create([
                        'nome' => $apelido,
                        'papel' => 'representante',
                        'tipo_vendedor' => $tipoVendedor,
                        'email' => $email,
                        'telefone' => $telefone,
                        'senha_hash' => Hash::make(\Illuminate\Support\Str::random(16)),
                        'codigo_sankhya' => $codVend,
                        'ativo' => true,
                    ]);
                    $createdCount++;
                }
            }

            // Inativa representantes locais que não estão mais ativos no Sankhya ou foram desmarcados de AD_ATVCOT='S'
            $inactivatedCount = 0;
            if (!empty($activeCodes)) {
                $activeCodes = array_values(array_unique(array_filter($activeCodes)));
                $inactivatedCount = User::where('papel', 'representante')
                    ->whereNotNull('codigo_sankhya')
                    ->whereNotIn('codigo_sankhya', $activeCodes)
                    ->where('ativo', true)
                    ->update(['ativo' => false]);
            }

            $totalActive = count($activeCodes);
            $msgParts = [];
            if ($createdCount > 0) $msgParts[] = "{$createdCount} novo(s)";
            if ($updatedCount > 0) $msgParts[] = "{$updatedCount} atualizado(s)";
            if ($inactivatedCount > 0) $msgParts[] = "{$inactivatedCount} inativado(s)";
            $details = !empty($msgParts) ? implode(', ', $msgParts) : "Nenhuma alteração cadastral pendente";

            return response()->json([
                'success' => true,
                'total' => $totalActive,
                'novos' => $createdCount,
                'atualizados' => $updatedCount,
                'inativados' => $inactivatedCount,
                'message' => "Sincronização concluída com o Sankhya! {$details} ({$totalActive} representantes ativos no total)."
            ]);

        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Erro na sincronização de representantes do Sankhya: " . $e->getMessage(), [
                'exception' => $e
            ]);

            return response()->json([
                'success' => false,
                'error' => 'SANKHYA_SYNC_ERROR',
                'message' => 'Não foi possível sincronizar com o Sankhya no momento: ' . $e->getMessage()
            ], 500);
        }
    }
}
