<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IaCotacaoMensagem extends Model
{
    protected $table = 'ia_cotacao_mensagens';

    protected $fillable = [
        'sessao_id',
        'role',
        'tipo_entrada',
        'conteudo_texto',
        'anexo_path',
        'anexo_mime',
        'provedor',
        'modelo',
        'resposta_estruturada_json',
        'tokens_in',
        'tokens_out',
        'latencia_ms',
    ];

    protected $casts = [
        'resposta_estruturada_json' => 'array',
        'tokens_in' => 'integer',
        'tokens_out' => 'integer',
        'latencia_ms' => 'integer',
    ];

    public function sessao()
    {
        return $this->belongsTo(IaCotacaoSessao::class, 'sessao_id');
    }
}
