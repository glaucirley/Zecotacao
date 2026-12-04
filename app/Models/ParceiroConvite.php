<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ParceiroConvite extends Model
{
    protected $table = 'parceiro_convites';

    protected $fillable = [
        'precadastro_id',
        'token_hash',
        'canal',
        'destino_whatsapp',
        'destino_email',
        'status_envio',
        'erro_envio',
        'enviado_em',
        'expira_em',
        'revogado_em',
        'usado_em',
        'criado_por_id',
    ];

    protected $casts = [
        'enviado_em' => 'datetime',
        'expira_em' => 'datetime',
        'revogado_em' => 'datetime',
        'usado_em' => 'datetime',
    ];

    public function precadastro()
    {
        return $this->belongsTo(ParceiroPrecadastro::class, 'precadastro_id');
    }

    public function criador()
    {
        return $this->belongsTo(User::class, 'criado_por_id');
    }

    public function otps()
    {
        return $this->hasMany(ParceiroOtp::class, 'convite_id')->orderByDesc('id');
    }

    public function estaValido(): bool
    {
        return $this->revogado_em === null
            && $this->usado_em === null
            && $this->expira_em !== null
            && $this->expira_em->isFuture();
    }
}
