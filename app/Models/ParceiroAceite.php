<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ParceiroAceite extends Model
{
    protected $table = 'parceiro_aceites';

    protected $fillable = [
        'precadastro_id',
        'convite_id',
        'termo_id',
        'termo_versao',
        'termo_texto_hash',
        'confirmante_nome',
        'confirmante_cpf',
        'ip',
        'isp',
        'ip_cidade',
        'ip_uf',
        'user_agent',
        'fingerprint',
        'gps_latitude',
        'gps_longitude',
        'gps_precisao_m',
        'endereco_latitude',
        'endereco_longitude',
        'distancia_km',
        'nivel_alerta',
        'alertas_json',
        'enriquecido_em',
        'aceito_em',
    ];

    protected $casts = [
        'gps_latitude' => 'float',
        'gps_longitude' => 'float',
        'gps_precisao_m' => 'float',
        'endereco_latitude' => 'float',
        'endereco_longitude' => 'float',
        'distancia_km' => 'float',
        'alertas_json' => 'array',
        'enriquecido_em' => 'datetime',
        'aceito_em' => 'datetime',
    ];

    public function precadastro()
    {
        return $this->belongsTo(ParceiroPrecadastro::class, 'precadastro_id');
    }

    public function convite()
    {
        return $this->belongsTo(ParceiroConvite::class, 'convite_id');
    }

    public function termo()
    {
        return $this->belongsTo(ParceiroTermo::class, 'termo_id');
    }
}
