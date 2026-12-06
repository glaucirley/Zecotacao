<?php

namespace App\Services\Precadastro\Credito;

use App\Models\ParceiroPrecadastro;

interface CreditProviderInterface
{
    public function getDriverName(): string;

    public function analisar(ParceiroPrecadastro $precadastro): array;
}
