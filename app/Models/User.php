<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $table = 'usuarios';

    protected $fillable = [
        'nome',
        'papel',
        'tipo_vendedor',
        'equipe_id',
        'email',
        'senha_hash',
        'telefone',
        'codigo_sankhya',
        'limite_desconto_percentual',
        'ativo',
        'permissoes_dashboard',
        'acesso_chat',
        'pode_aprovar_cadastro',
        'pode_usar_assistente_ia',
    ];

    protected $hidden = [
        'senha_hash',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'senha_hash' => 'hashed',
            'ativo' => 'boolean',
            'limite_desconto_percentual' => 'decimal:2',
            'permissoes_dashboard' => 'array',
            'acesso_chat' => 'boolean',
            'pode_aprovar_cadastro' => 'boolean',
            'pode_usar_assistente_ia' => 'boolean',
        ];
    }

    /**
     * Override password field for Laravel Auth.
     */
    public function getAuthPassword()
    {
        return $this->senha_hash;
    }

    /**
     * Relationship with the Team the user belongs to.
     */
    public function equipe()
    {
        return $this->belongsTo(Equipe::class, 'equipe_id');
    }

    /**
     * Teams managed by this user (if they are a gestor).
     */
    public function equipesGerenciadas()
    {
        return $this->hasMany(Equipe::class, 'gestor_id');
    }

    /**
     * Quotes created by this representative.
     */
    public function cotacoes()
    {
        return $this->hasMany(Cotacao::class, 'representante_id');
    }

    /**
     * Helper check roles.
     */
    public function isRepresentante(): bool
    {
        return $this->papel === 'representante';
    }

    public function isGestor(): bool
    {
        return $this->papel === 'gestor';
    }

    public function isDiretor(): bool
    {
        return $this->papel === 'diretor';
    }

    public function isFaturamento(): bool
    {
        return $this->papel === 'faturamento';
    }

    public function isAdministrador(): bool
    {
        return $this->papel === 'administrador';
    }

    public function isSuporte(): bool
    {
        return $this->papel === 'suporte';
    }

    public function podeAprovarCadastro(): bool
    {
        return (bool) $this->pode_aprovar_cadastro;
    }

    public function podeUsarAssistenteIa(): bool
    {
        return (bool) $this->pode_usar_assistente_ia;
    }

    /**
     * Helper check if representative is a Televendas (internal desk seller).
     */
    public function isTelevendas(): bool
    {
        return $this->papel === 'representante' && ($this->tipo_vendedor === 'interno');
    }

    /**
     * Check if user should use the Desktop interface.
     * Retaguarda and Televendas users use Desktop.
     */
    public function usaInterfaceDesktop(): bool
    {
        return !$this->isRepresentante() || $this->isTelevendas();
    }

    /**
     * Check if user should use the Mobile interface.
     * Only external field representatives use Mobile.
     */
    public function usaInterfaceMobile(): bool
    {
        return $this->isRepresentante() && !$this->isTelevendas();
    }

    /**
     * Check if user is allowed to view financial costs and profit margins.
     * Representatives and unauthenticated visitors cannot view costs.
     */
    public function canViewCosts(): bool
    {
        return ($this->isAdministrador() || $this->isGestor() || $this->isDiretor() || $this->isFaturamento() || $this->isSuporte());
    }

    public static function canUserViewCosts(?User $user = null): bool
    {
        $user = $user ?? auth()->user();
        if (!$user) {
            return false;
        }
        return $user->canViewCosts();
    }

    /**
     * Check if user is authorized to view or edit a specific quotation.
     * - Administrador, Diretor & Suporte: see all quotations.
     * - Faturamento: see quotations.
     * - Gestor: only quotations from representatives in their team(s) or created by themselves.
     * - Representante / others: only quotations where representante_id == user id.
     */
    public function canAccessQuote(\App\Models\Cotacao $quote): bool
    {
        if ($this->isAdministrador() || $this->isDiretor() || $this->isSuporte()) {
            return true;
        }

        if ($this->isFaturamento()) {
            return true;
        }

        if ($this->isGestor()) {
            if ((int) $quote->representante_id === (int) $this->id) {
                return true;
            }

            $teamIds = $this->equipesGerenciadas()->pluck('id')->toArray();
            if ($this->equipe_id && !in_array($this->equipe_id, $teamIds)) {
                $teamIds[] = $this->equipe_id;
            }

            if (!empty($teamIds)) {
                $rep = $quote->representante ?: \App\Models\User::find($quote->representante_id);
                if ($rep && $rep->equipe_id && in_array($rep->equipe_id, $teamIds)) {
                    return true;
                }
            }

            return false;
        }

        if (!$quote->representante_id) {
            return false;
        }

        return (int) $quote->representante_id === (int) $this->id;
    }

    /**
     * Check if user can access/manage a partner (client).
     */
    public function canAccessPartner(\App\Models\Parceiro $partner): bool
    {
        if ($this->isAdministrador() || $this->isDiretor() || $this->isFaturamento() || $this->isSuporte() || ($this->papel === 'suporte')) {
            return true;
        }

        $restringir = filter_var(\App\Models\ParametroSistema::getVal('RESTRINGIR_CLIENTES_POR_REPRESENTANTE', true), FILTER_VALIDATE_BOOLEAN);
        if (!$restringir || $partner->carteira_livre) {
            return true;
        }

        if ($this->isGestor()) {
            $memberCodes = $this->equipe ? $this->equipe->membros()->pluck('codigo_sankhya')->filter()->all() : [];
            $teamCodes = array_values(array_unique(array_filter(array_merge([$this->codigo_sankhya], $memberCodes))));
            $parcCodes = [
                $partner->vendedor_1_codigo, $partner->vendedor_2_codigo,
                $partner->vendedor_3_codigo, $partner->vendedor_4_codigo,
                $partner->vendedor_5_codigo, $partner->vendedor_6_codigo
            ];
            return !empty(array_intersect($teamCodes, array_filter($parcCodes)));
        }

        $codVend = trim((string)($this->codigo_sankhya ?? ''));
        if ($codVend === '') {
            return false;
        }

        $parcCodes = array_map('strval', array_filter([
            $partner->vendedor_1_codigo, $partner->vendedor_2_codigo,
            $partner->vendedor_3_codigo, $partner->vendedor_4_codigo,
            $partner->vendedor_5_codigo, $partner->vendedor_6_codigo
        ]));

        if (in_array($codVend, $parcCodes, true)) {
            return true;
        }

        if (is_numeric($codVend)) {
            $intCod = (string)((int)$codVend);
            foreach ($parcCodes as $pc) {
                if (is_numeric($pc) && (int)$pc === (int)$intCod) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Check if user has access to WhatsApp chat repository.
     */
    public function hasChatAccess(): bool
    {
        if ($this->acesso_chat) {
            return true;
        }

        return $this->isAdministrador() || $this->isDiretor() || $this->isGestor() || $this->isSuporte();
    }

    /**
     * Check if user has granular dashboard widget permission.
     */
    public function hasDashPermission(string $perm): bool
    {
        if ($this->papel === 'suporte') {
            return false;
        }

        $perms = $this->permissoes_dashboard;

        // If defined, return the boolean value
        if (is_array($perms) && isset($perms[$perm])) {
            return (bool)$perms[$perm];
        }

        // Fallback to role-based defaults
        switch ($this->papel) {
            case 'administrador':
            case 'diretor':
                return true;

            case 'gestor':
                return in_array($perm, ['ver_kpis', 'ver_evolucao_temporal', 'ver_status_dist', 'ver_ranking_vendedores', 'ver_top_clientes']);

            case 'faturamento':
                return in_array($perm, ['ver_kpis', 'ver_status_dist']);

            case 'representante':
                return in_array($perm, ['ver_evolucao_temporal']);

            case 'suporte':
            default:
                return false;
        }
    }
}
