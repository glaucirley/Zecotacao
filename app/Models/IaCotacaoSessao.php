<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IaCotacaoSessao extends Model
{
    public const STATUS_RASCUNHO = 'RASCUNHO';
    public const STATUS_CONVERTIDA = 'CONVERTIDA';
    public const STATUS_DESCARTADA = 'DESCARTADA';

    protected $table = 'ia_cotacao_sessoes';

    protected $fillable = [
        'usuario_id',
        'parceiro_id',
        'cotacao_id',
        'status',
        'itens_json',
        'total_tokens_in',
        'total_tokens_out',
        'ultimo_provedor',
        'ultimo_modelo',
    ];

    protected $casts = [
        'itens_json' => 'array',
        'total_tokens_in' => 'integer',
        'total_tokens_out' => 'integer',
    ];

    public function usuario()
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function parceiro()
    {
        return $this->belongsTo(Parceiro::class, 'parceiro_id');
    }

    public function cotacao()
    {
        return $this->belongsTo(Cotacao::class, 'cotacao_id');
    }

    public function mensagens()
    {
        return $this->hasMany(IaCotacaoMensagem::class, 'sessao_id')->orderBy('id');
    }
}
