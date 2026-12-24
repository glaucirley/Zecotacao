<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IaProdutoApelido extends Model
{
    public const ORIGEM_AUTO = 'AUTO';
    public const ORIGEM_MANUAL = 'MANUAL';

    protected $table = 'ia_produto_apelidos';

    protected $fillable = [
        'termo_normalizado',
        'termo_original',
        'produto_id',
        'parceiro_id',
        'escopo_chave',
        'origem',
        'vezes_confirmado',
        'ultimo_usuario_id',
        'ultimo_uso_em',
        'ativo',
    ];

    protected $casts = [
        'produto_id' => 'integer',
        'parceiro_id' => 'integer',
        'vezes_confirmado' => 'integer',
        'ultimo_usuario_id' => 'integer',
        'ativo' => 'boolean',
        'ultimo_uso_em' => 'datetime',
    ];

    public static function escopoPara(?int $parceiroId): string
    {
        return $parceiroId ? "parceiro:{$parceiroId}" : 'global';
    }

    public function produto()
    {
        return $this->belongsTo(Produto::class, 'produto_id');
    }

    public function parceiro()
    {
        return $this->belongsTo(Parceiro::class, 'parceiro_id');
    }

    public function ultimoUsuario()
    {
        return $this->belongsTo(User::class, 'ultimo_usuario_id');
    }
}
