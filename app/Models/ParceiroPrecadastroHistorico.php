<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ParceiroPrecadastroHistorico extends Model
{
    protected $table = 'parceiro_precadastro_historico';

    protected $fillable = [
        'precadastro_id',
        'evento',
        'status_anterior',
        'status_novo',
        'usuario_id',
        'ator_tipo',
        'descricao',
        'metadados',
        'ip',
    ];

    protected $casts = [
        'metadados' => 'array',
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
