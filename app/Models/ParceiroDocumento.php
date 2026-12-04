<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ParceiroDocumento extends Model
{
    protected $table = 'parceiro_documentos';

    protected $fillable = [
        'precadastro_id',
        'tipo_documento',
        'rotulo_documento',
        'disco',
        'caminho',
        'nome_original',
        'mime_real',
        'tamanho_bytes',
        'hash_sha256',
        'enviado_por',
        'usuario_id',
    ];

    protected $hidden = [
        'caminho',
    ];

    protected $casts = [
        'tamanho_bytes' => 'integer',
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
