<?php

namespace App\Services\AiAssistant;

use App\Models\IaProdutoApelido;
use App\Models\ParametroSistema;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AiAliasDictionaryService
{
    public const MODE_INTELIGENTE_VARIACAO = 'INTELIGENTE_VARIACAO';
    public const MODE_AUTO_COM_TROCA = 'AUTO_COM_TROCA';
    public const MODE_SOMENTE_SUGESTAO = 'SOMENTE_SUGESTAO';
    public const VALID_MODES = [
        self::MODE_INTELIGENTE_VARIACAO,
        self::MODE_AUTO_COM_TROCA,
        self::MODE_SOMENTE_SUGESTAO,
    ];

    protected ?bool $tableExistsCache = null;

    public function normalizeTerm(string $termo): string
    {
        $clean = Str::ascii(mb_strtolower(trim($termo), 'UTF-8'));
        $clean = preg_replace('/[^a-z0-9\s\.]/', ' ', $clean);
        $clean = trim(preg_replace('/\s+/', ' ', (string) $clean));
        return mb_substr($clean, 0, 180, 'UTF-8');
    }

    public function isValidTerm(string $norm): bool
    {
        return strlen($norm) >= 3 && !preg_match('/^\d+$/', $norm);
    }

    public function isEnabled(): bool
    {
        if (!$this->hasTable()) {
            return false;
        }
        return filter_var(ParametroSistema::getVal('ASSISTENTE_IA_APELIDOS_ATIVO', true), FILTER_VALIDATE_BOOLEAN);
    }

    public function minGlobalConfirmations(): int
    {
        return max(1, (int) ParametroSistema::getVal('ASSISTENTE_IA_APELIDOS_MIN_CONFIRMACOES', 2));
    }

    public function getMode(): string
    {
        $val = strtoupper(trim((string) ParametroSistema::getVal('ASSISTENTE_IA_APELIDOS_MODO', self::MODE_INTELIGENTE_VARIACAO)));
        return in_array($val, self::VALID_MODES, true) ? $val : self::MODE_INTELIGENTE_VARIACAO;
    }

    public function learnFromSelection(
        string $termoOriginal,
        int $produtoId,
        ?int $parceiroId,
        ?int $usuarioId,
        string $origem = IaProdutoApelido::ORIGEM_AUTO
    ): array {
        if (!$this->hasTable() || $produtoId <= 0) {
            return [];
        }

        $origem = strtoupper(trim($origem)) === IaProdutoApelido::ORIGEM_MANUAL
            ? IaProdutoApelido::ORIGEM_MANUAL
            : IaProdutoApelido::ORIGEM_AUTO;

        if ($origem === IaProdutoApelido::ORIGEM_AUTO && !$this->isEnabled()) {
            return [];
        }

        $norm = $this->normalizeTerm($termoOriginal);
        if (!$this->isValidTerm($norm)) {
            return [];
        }

        $origClean = mb_substr(trim($termoOriginal), 0, 255, 'UTF-8');
        $saved = [];

        if ($origem === IaProdutoApelido::ORIGEM_MANUAL) {
            $saved[] = $this->upsertAlias($norm, $origClean, $produtoId, $parceiroId, $usuarioId, IaProdutoApelido::ORIGEM_MANUAL);
            return $saved;
        }

        // AUTO: grava/incrementa no escopo global e no escopo específico do cliente (quando informado)
        $saved[] = $this->upsertAlias($norm, $origClean, $produtoId, null, $usuarioId, IaProdutoApelido::ORIGEM_AUTO);
        if ($parceiroId) {
            $saved[] = $this->upsertAlias($norm, $origClean, $produtoId, $parceiroId, $usuarioId, IaProdutoApelido::ORIGEM_AUTO);
        }

        return $saved;
    }

    public function revertAutoSelection(string $termoOriginal, int $produtoId, ?int $parceiroId): void
    {
        if (!$this->hasTable() || $produtoId <= 0) {
            return;
        }

        $norm = $this->normalizeTerm($termoOriginal);
        if (!$this->isValidTerm($norm)) {
            return;
        }

        $escopos = ['global'];
        if ($parceiroId) {
            $escopos[] = IaProdutoApelido::escopoPara($parceiroId);
        }

        $rows = IaProdutoApelido::where('termo_normalizado', $norm)
            ->where('produto_id', $produtoId)
            ->whereIn('escopo_chave', $escopos)
            ->where('origem', IaProdutoApelido::ORIGEM_AUTO)
            ->get();

        foreach ($rows as $row) {
            if ($row->vezes_confirmado <= 1) {
                $row->delete();
            } else {
                $row->update(['vezes_confirmado' => $row->vezes_confirmado - 1]);
            }
        }
    }

    /**
     * @return array{
     *   auto_product_id: ?int,
     *   auto_label: ?string,
     *   auto_origin: ?string,
     *   mode: string,
     *   all_product_ids: int[],
     *   boost_by_product_id: array<int, array{bonus: int, label: string, vezes: int, priority: int, origem: string}>
     * }
     */
    public function lookupForTerm(string $termo, ?int $parceiroId): array
    {
        $mode = $this->getMode();
        $empty = [
            'auto_product_id' => null,
            'auto_label' => null,
            'auto_origin' => null,
            'mode' => $mode,
            'all_product_ids' => [],
            'boost_by_product_id' => [],
        ];

        if (!$this->isEnabled()) {
            return $empty;
        }

        $norm = $this->normalizeTerm($termo);
        if (!$this->isValidTerm($norm)) {
            return $empty;
        }

        $clientScope = $parceiroId ? IaProdutoApelido::escopoPara($parceiroId) : null;
        $escopos = $clientScope ? ['global', $clientScope] : ['global'];

        $rows = IaProdutoApelido::where('termo_normalizado', $norm)
            ->where('ativo', true)
            ->whereIn('escopo_chave', $escopos)
            ->whereHas('produto', fn($q) => $q->where('ativo', true))
            ->get();

        if ($rows->isEmpty()) {
            return $empty;
        }

        $clientRows = $clientScope ? $rows->where('escopo_chave', $clientScope)->values() : collect();
        $globalRows = $rows->where('escopo_chave', 'global')->values();

        // Monta boost por produto mantendo a maior prioridade quando presente nos 2 escopos
        $boostByProd = [];
        $registerBoost = function (IaProdutoApelido $row, bool $isClient) use (&$boostByProd) {
            $isManual = $row->origem === IaProdutoApelido::ORIGEM_MANUAL;
            if ($isClient && $isManual) {
                $priority = 3;
                $bonus = 25;
                $label = 'Apelido cadastrado (cliente)';
            } elseif ($isClient) {
                $priority = 2;
                $bonus = 20;
                $label = 'Usado neste cliente';
            } elseif ($isManual) {
                $priority = 2;
                $bonus = 20;
                $label = 'Apelido cadastrado';
            } else {
                $priority = 1;
                $bonus = 14;
                $label = "Mais usado ({$row->vezes_confirmado}×)";
            }

            $pid = (int) $row->produto_id;
            if (!isset($boostByProd[$pid]) || $priority > $boostByProd[$pid]['priority'] || ($priority === $boostByProd[$pid]['priority'] && $row->vezes_confirmado > $boostByProd[$pid]['vezes'])) {
                $boostByProd[$pid] = [
                    'bonus' => $bonus,
                    'label' => $label,
                    'vezes' => (int) $row->vezes_confirmado,
                    'priority' => $priority,
                    'origem' => $row->origem,
                ];
            }
        };

        foreach ($globalRows as $gr) {
            $registerBoost($gr, false);
        }
        foreach ($clientRows as $cr) {
            $registerBoost($cr, true);
        }

        // Regras de auto-resolução (somente quando não há ambiguidade)
        $autoProductId = null;
        $autoLabel = null;
        $autoOrigin = null;

        if ($clientRows->isNotEmpty()) {
            $clientManual = $clientRows->where('origem', IaProdutoApelido::ORIGEM_MANUAL)->values();
            if ($clientManual->count() === 1) {
                $autoProductId = (int) $clientManual->first()->produto_id;
                $autoLabel = 'Apelido cadastrado (cliente)';
                $autoOrigin = IaProdutoApelido::ORIGEM_MANUAL;
            } elseif (
                $mode !== self::MODE_SOMENTE_SUGESTAO
                && $clientManual->isEmpty()
                && $clientRows->count() === 1
                && $clientRows->first()->vezes_confirmado >= 1
            ) {
                $autoProductId = (int) $clientRows->first()->produto_id;
                $autoLabel = 'Usado neste cliente';
                $autoOrigin = IaProdutoApelido::ORIGEM_AUTO;
            }
            // Se clientRows >= 2 (ou clientManual >= 2), NÃO auto-resolve: mantém boost no topo!
        } elseif ($globalRows->isNotEmpty()) {
            $globalManual = $globalRows->where('origem', IaProdutoApelido::ORIGEM_MANUAL)->values();
            if ($globalManual->count() === 1) {
                $autoProductId = (int) $globalManual->first()->produto_id;
                $autoLabel = 'Apelido cadastrado';
                $autoOrigin = IaProdutoApelido::ORIGEM_MANUAL;
            } elseif ($mode !== self::MODE_SOMENTE_SUGESTAO && $globalManual->isEmpty()) {
                $sortedGlobal = $globalRows->sortByDesc('vezes_confirmado')->values();
                $leader = $sortedGlobal->first();
                $second = $sortedGlobal->get(1);
                $minConf = $this->minGlobalConfirmations();
                if (
                    $leader
                    && $leader->vezes_confirmado >= $minConf
                    && (!$second || $leader->vezes_confirmado >= (3 * max(1, $second->vezes_confirmado)))
                ) {
                    $autoProductId = (int) $leader->produto_id;
                    $autoLabel = "Mais usado ({$leader->vezes_confirmado}×)";
                    $autoOrigin = IaProdutoApelido::ORIGEM_AUTO;
                }
            }
        }

        return [
            'auto_product_id' => $autoProductId,
            'auto_label' => $autoLabel,
            'auto_origin' => $autoOrigin,
            'mode' => $mode,
            'all_product_ids' => array_values(array_map('intval', array_keys($boostByProd))),
            'boost_by_product_id' => $boostByProd,
        ];
    }

    protected function upsertAlias(
        string $norm,
        string $origClean,
        int $produtoId,
        ?int $parceiroId,
        ?int $usuarioId,
        string $origem
    ): IaProdutoApelido {
        $escopo = IaProdutoApelido::escopoPara($parceiroId);

        $existing = IaProdutoApelido::where('termo_normalizado', $norm)
            ->where('produto_id', $produtoId)
            ->where('escopo_chave', $escopo)
            ->first();

        if ($existing) {
            $updates = [
                'termo_original' => $origClean !== '' ? $origClean : $existing->termo_original,
                'ultimo_usuario_id' => $usuarioId ?: $existing->ultimo_usuario_id,
                'ultimo_uso_em' => now(),
                'ativo' => true,
            ];
            if ($origem === IaProdutoApelido::ORIGEM_MANUAL) {
                $updates['origem'] = IaProdutoApelido::ORIGEM_MANUAL;
            } else {
                $updates['vezes_confirmado'] = $existing->vezes_confirmado + 1;
            }
            $existing->update($updates);
            return $existing;
        }

        return IaProdutoApelido::create([
            'termo_normalizado' => $norm,
            'termo_original' => $origClean,
            'produto_id' => $produtoId,
            'parceiro_id' => $parceiroId,
            'escopo_chave' => $escopo,
            'origem' => $origem,
            'vezes_confirmado' => 1,
            'ultimo_usuario_id' => $usuarioId,
            'ultimo_uso_em' => now(),
            'ativo' => true,
        ]);
    }

    protected function hasTable(): bool
    {
        if ($this->tableExistsCache === null) {
            try {
                $this->tableExistsCache = Schema::hasTable('ia_produto_apelidos');
            } catch (\Throwable $e) {
                $this->tableExistsCache = false;
            }
        }
        return $this->tableExistsCache;
    }
}
