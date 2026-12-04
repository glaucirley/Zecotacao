<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RepresentanteCheckin extends Model
{
    protected $table = 'representante_checkins';

    protected $fillable = [
        'precadastro_id',
        'usuario_id',
        'acao',
        'ip',
        'user_agent',
        'fingerprint',
        'gps_latitude',
        'gps_longitude',
        'gps_precisao_m',
    ];

    protected $casts = [
        'gps_latitude' => 'float',
        'gps_longitude' => 'float',
        'gps_precisao_m' => 'float',
    ];

    public function precadastro()
    {
        return $this->belongsTo(ParceiroPrecadastro::class, 'precadastro_id');
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
