<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ParceiroTermo extends Model
{
    protected $table = 'parceiro_termos';

    protected $fillable = [
        'versao',
        'titulo',
        'conteudo',
        'texto_checkbox',
        'hash_sha256',
        'ativo',
        'motivo_alteracao',
        'criado_por_id',
        'publicado_em',
    ];

    protected $casts = [
        'ativo' => 'boolean',
        'publicado_em' => 'datetime',
    ];

    public function criador()
    {
        return $this->belongsTo(User::class, 'criado_por_id');
    }

    public function aceites()
    {
        return $this->hasMany(ParceiroAceite::class, 'termo_id');
    }

    public static function vigente(): ?self
    {
        return self::where('ativo', true)
            ->orderByDesc('publicado_em')
            ->orderByDesc('id')
            ->first();
    }

    public function computeHash(): string
    {
        return self::gerarHash($this->titulo, $this->conteudo, $this->texto_checkbox);
    }

    public static function gerarHash(string $titulo, string $conteudo, string $textoCheckbox): string
    {
        return hash('sha256', trim($titulo) . "\n" . trim($conteudo) . "\n" . trim($textoCheckbox));
    }
}
