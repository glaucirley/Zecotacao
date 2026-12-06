<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ParceiroAnaliseCredito extends Model
{
    protected $table = 'parceiro_analises_credito';

    protected $fillable = [
        'precadastro_id',
        'driver',
        'provedor',
        'score',
        'score_maximo',
        'faixa_risco',
        'recomendacao',
        'sugestao_limcred',
        'situacao_receita',
        'data_abertura',
        'idade_meses',
        'capital_social',
        'porte',
        'simples_nacional',
        'mei',
        'qtd_socios',
        'qtd_pendencias',
        'valor_pendencias',
        'grupo_economico_json',
        'fatores_json',
        'payload_bruto',
        'solicitado_por_id',
        'valido_ate',
    ];

    protected $casts = [
        'data_abertura' => 'date',
        'capital_social' => 'float',
        'sugestao_limcred' => 'float',
        'valor_pendencias' => 'float',
        'simples_nacional' => 'boolean',
        'mei' => 'boolean',
        'grupo_economico_json' => 'array',
        'fatores_json' => 'array',
        'payload_bruto' => 'array',
        'valido_ate' => 'datetime',
    ];

    public function precadastro()
    {
        return $this->belongsTo(ParceiroPrecadastro::class, 'precadastro_id');
    }

    public function solicitadoPor()
    {
        return $this->belongsTo(User::class, 'solicitado_por_id');
    }
}
