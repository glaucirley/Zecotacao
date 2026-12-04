<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ParceiroOtp extends Model
{
    protected $table = 'parceiro_otps';

    protected $fillable = [
        'convite_id',
        'precadastro_id',
        'codigo_hash',
        'canal',
        'destino',
        'tentativas',
        'max_tentativas',
        'expira_em',
        'verificado_em',
        'ip_solicitacao',
    ];

    protected $hidden = [
        'codigo_hash',
    ];

    protected $casts = [
        'tentativas' => 'integer',
        'max_tentativas' => 'integer',
        'expira_em' => 'datetime',
        'verificado_em' => 'datetime',
    ];

    public function convite()
    {
        return $this->belongsTo(ParceiroConvite::class, 'convite_id');
    }

    public function precadastro()
    {
        return $this->belongsTo(ParceiroPrecadastro::class, 'precadastro_id');
    }
}
