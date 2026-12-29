<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ParceiroPrecadastro extends Model
{
    public const STATUS_RASCUNHO = 'RASCUNHO';
    public const STATUS_AGUARDANDO_CLIENTE = 'AGUARDANDO_CLIENTE';
    public const STATUS_CLIENTE_CONFIRMOU = 'CLIENTE_CONFIRMOU';
    public const STATUS_PENDENTE_CLIENTE = 'PENDENTE_CLIENTE';
    public const STATUS_APROVADO = 'APROVADO';
    public const STATUS_INTEGRANDO = 'INTEGRANDO';
    public const STATUS_INTEGRADO = 'INTEGRADO';
    public const STATUS_ERRO_INTEGRACAO = 'ERRO_INTEGRACAO';
    public const STATUS_RECUSADO = 'RECUSADO';
    public const STATUS_CANCELADO = 'CANCELADO';
    public const STATUS_EXPIRADO = 'EXPIRADO';
    public const STATUS_NAO_RECONHECIDO = 'NAO_RECONHECIDO';

    public const TIPO_PJ = 'PJ';
    public const TIPO_PF = 'PF';
    public const TIPO_PRODUTOR_RURAL = 'PRODUTOR_RURAL';

    protected $table = 'parceiro_precadastros';

    protected $fillable = [
        'tipo_pessoa',
        'cpf_cnpj',
        'fonte_dados',
        'snapshot_receita',
        'razao_social',
        'nome_fantasia',
        'inscricao_estadual',
        'email',
        'telefone',
        'whatsapp',
        'contato_nome',
        'cep',
        'logradouro',
        'numero',
        'complemento',
        'bairro',
        'cidade',
        'uf',
        'codigo_ibge',
        'observacoes_representante',
        'observacoes_cliente',
        'codreg',
        'codtab',
        'codtipparc',
        'classificms',
        'limcred',
        'bloquear',
        'codvend',
        'status',
        'criado_por_id',
        'aprovado_por_id',
        'aprovado_em',
        'cliente_confirmou_em',
        'motivo_devolucao_recusa',
        'confirmacao_telefonica_em',
        'confirmacao_telefonica_obs',
        'confirmacao_telefonica_por_id',
        'parceiro_id',
        'codigo_sankhya_gerado',
        'integracao_modo',
        'integrado_em',
        'tentativas_integracao',
        'ultima_tentativa_integracao_em',
        'erro_integracao_msg',
        'integracao_payload_json',
    ];

    protected $casts = [
        'snapshot_receita' => 'array',
        'limcred' => 'decimal:2',
        'bloquear' => 'boolean',
        'aprovado_em' => 'datetime',
        'cliente_confirmou_em' => 'datetime',
        'confirmacao_telefonica_em' => 'datetime',
        'integrado_em' => 'datetime',
        'ultima_tentativa_integracao_em' => 'datetime',
        'tentativas_integracao' => 'integer',
        'integracao_payload_json' => 'array',
    ];

    public function criador()
    {
        return $this->belongsTo(User::class, 'criado_por_id');
    }

    public function aprovador()
    {
        return $this->belongsTo(User::class, 'aprovado_por_id');
    }

    public function confirmacaoTelefonicaPor()
    {
        return $this->belongsTo(User::class, 'confirmacao_telefonica_por_id');
    }

    public function parceiro()
    {
        return $this->belongsTo(Parceiro::class, 'parceiro_id');
    }

    public function convites()
    {
        return $this->hasMany(ParceiroConvite::class, 'precadastro_id')->orderByDesc('id');
    }

    public function conviteAtivo()
    {
        return $this->hasOne(ParceiroConvite::class, 'precadastro_id')
            ->whereNull('revogado_em')
            ->whereNull('usado_em')
            ->where('expira_em', '>', now())
            ->latest('id');
    }

    public function otps()
    {
        return $this->hasMany(ParceiroOtp::class, 'precadastro_id')->orderByDesc('id');
    }

    public function aceites()
    {
        return $this->hasMany(ParceiroAceite::class, 'precadastro_id')->orderByDesc('id');
    }

    public function ultimoAceite()
    {
        return $this->hasOne(ParceiroAceite::class, 'precadastro_id')->latest('id');
    }

    public function documentos()
    {
        return $this->hasMany(ParceiroDocumento::class, 'precadastro_id')->orderByDesc('id');
    }

    public function historico()
    {
        return $this->hasMany(ParceiroPrecadastroHistorico::class, 'precadastro_id')->orderByDesc('id');
    }

    public function checkinsRepresentante()
    {
        return $this->hasMany(RepresentanteCheckin::class, 'precadastro_id')->orderByDesc('id');
    }

    public function analisesCredito()
    {
        return $this->hasMany(ParceiroAnaliseCredito::class, 'precadastro_id')->orderByDesc('id');
    }

    public function ultimaAnaliseCredito()
    {
        return $this->hasOne(ParceiroAnaliseCredito::class, 'precadastro_id')->latest('id');
    }

    public function podeSerEditadoPeloRepresentante(): bool
    {
        return in_array($this->status, [
            self::STATUS_RASCUNHO,
            self::STATUS_PENDENTE_CLIENTE,
        ], true);
    }

    public function registrarHistorico(
        string $evento,
        ?string $statusAnterior = null,
        ?string $statusNovo = null,
        ?int $usuarioId = null,
        string $atorTipo = 'USUARIO',
        ?string $descricao = null,
        ?array $metadados = null,
        ?string $ip = null
    ): ParceiroPrecadastroHistorico {
        return $this->historico()->create([
            'evento' => $evento,
            'status_anterior' => $statusAnterior,
            'status_novo' => $statusNovo ?? $this->status,
            'usuario_id' => $usuarioId,
            'ator_tipo' => $atorTipo,
            'descricao' => $descricao,
            'metadados' => $metadados,
            'ip' => $ip,
        ]);
    }
}
