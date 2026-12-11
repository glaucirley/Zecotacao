<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Cotação #{{ $quote->numero }} - Central Veterinária</title>
    <style>
        @page {
            margin: 26px 28px 46px 28px;
        }
        body {
            font-family: 'DejaVu Sans', Helvetica, Arial, sans-serif;
            font-size: 10.5px;
            color: #1e293b;
            line-height: 1.45;
            margin: 0;
            padding: 0;
        }

        /* Fixed Footer on All Pages */
        .page-footer {
            position: fixed;
            bottom: -28px;
            left: 0;
            right: 0;
            height: 20px;
            border-top: 1px solid #cbd5e1;
            padding-top: 5px;
            font-size: 8.5px;
            color: #64748b;
        }

        /* Header Section */
        .header-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
            border-bottom: 2.5px solid #0f2d5e;
            padding-bottom: 10px;
        }
        .header-table td {
            vertical-align: middle;
        }
        .logo-cell {
            width: 72px;
            padding-right: 12px;
            vertical-align: top;
        }
        .logo-img {
            max-width: 64px;
            max-height: 64px;
            display: block;
        }
        .company-title {
            font-size: 11.5px;
            font-weight: bold;
            color: #0f2d5e;
            text-transform: uppercase;
            letter-spacing: 0.2px;
            margin-bottom: 3px;
        }
        .company-info {
            font-size: 9px;
            color: #475569;
            line-height: 1.38;
        }
        .quote-badge-card {
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            border-right: 4px solid #0f2d5e;
            border-radius: 6px;
            padding: 8px 12px;
            text-align: right;
        }
        .quote-eyebrow {
            font-size: 8px;
            font-weight: bold;
            color: #1e3a8a;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            margin-bottom: 2px;
        }
        .quote-number {
            font-size: 15.5px;
            font-weight: bold;
            color: #0f2d5e;
            line-height: 1.15;
            margin-bottom: 4px;
            white-space: nowrap;
        }
        .quote-meta {
            font-size: 9.5px;
            color: #334155;
            line-height: 1.4;
        }

        /* Client Details Card */
        .client-card {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            border-left: 4px solid #0f2d5e;
            border-radius: 6px;
        }
        .client-card td {
            padding: 7px 10px;
            vertical-align: top;
            border-bottom: 1px solid #e2e8f0;
            border-right: 1px solid #e2e8f0;
        }
        .client-card tr:last-child td {
            border-bottom: none;
        }
        .client-card td:last-child {
            border-right: none;
        }
        .field-label {
            font-size: 8px;
            font-weight: bold;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            display: block;
            margin-bottom: 2px;
        }
        .field-value {
            font-size: 10.5px;
            font-weight: bold;
            color: #0f172a;
        }

        /* Products Table */
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }
        .items-table thead {
            display: table-header-group;
        }
        .items-table th {
            background-color: #0f2d5e;
            color: #ffffff;
            font-weight: bold;
            text-transform: uppercase;
            font-size: 9px;
            letter-spacing: 0.4px;
            padding: 8px 6px;
            text-align: left;
        }
        .items-table tr {
            page-break-inside: avoid;
        }
        .items-table td {
            padding: 7px 6px;
            border-bottom: 1px solid #e2e8f0;
            vertical-align: middle;
            font-size: 10px;
            color: #1e293b;
        }
        .items-table tbody tr:nth-child(even) td {
            background-color: #f8fafc;
        }
        .prod-code-badge {
            font-weight: bold;
            color: #334155;
            font-size: 10px;
        }
        .prod-desc-title {
            font-size: 10.5px;
            font-weight: bold;
            color: #0f172a;
            line-height: 1.3;
        }
        .prod-brand-sub {
            font-size: 8.5px;
            color: #64748b;
            font-weight: bold;
            text-transform: uppercase;
            margin-top: 2px;
        }
        .prod-campaign-pill {
            display: inline-block;
            font-size: 8.5px;
            color: #047857;
            background-color: #ecfdf5;
            border: 1px solid #a7f3d0;
            border-radius: 3px;
            padding: 1px 6px;
            font-weight: bold;
            margin-top: 3px;
        }
        .text-right {
            text-align: right !important;
        }
        .text-center {
            text-align: center !important;
        }

        /* Totals & Brand Summary Block */
        .summary-totals-block {
            width: 100%;
            margin-bottom: 14px;
            page-break-inside: avoid;
        }
        .brand-section-title {
            font-size: 9px;
            font-weight: bold;
            color: #0f2d5e;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 5px;
            border-bottom: 1px solid #cbd5e1;
            padding-bottom: 3px;
        }
        .brand-summary-table {
            width: 100%;
            border-collapse: collapse;
        }
        .brand-summary-table th {
            font-size: 8.5px;
            font-weight: bold;
            color: #475569;
            text-transform: uppercase;
            padding: 5px 6px;
            border-bottom: 1px solid #cbd5e1;
            background-color: #f1f5f9;
        }
        .brand-summary-table td {
            font-size: 9.5px;
            padding: 4px 6px;
            border-bottom: 1px solid #e2e8f0;
        }
        .brand-summary-table .brand-name {
            font-weight: bold;
            color: #0f172a;
        }

        .totals-card {
            width: 100%;
            border-collapse: collapse;
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
        }
        .totals-card td {
            padding: 6px 10px;
            font-size: 10.5px;
        }
        .totals-card .label {
            font-weight: bold;
            color: #475569;
            text-align: right;
        }
        .totals-card .val {
            text-align: right;
            font-weight: bold;
            color: #0f172a;
            white-space: nowrap;
        }
        .totals-card .total-row td {
            background-color: #eef2ff;
            border-top: 2.5px solid #0f2d5e;
            padding: 9px 10px;
        }
        .totals-card .total-row .label {
            color: #0f2d5e;
            font-size: 12px;
        }
        .totals-card .total-row .val {
            color: #0f2d5e;
            font-size: 16px;
            font-weight: bold;
        }

        /* Commercial Conditions & Observations */
        .conditions-box {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            background-color: #ffffff;
            margin-bottom: 12px;
            page-break-inside: avoid;
        }
        .conditions-box td {
            padding: 8px 10px;
            font-size: 10px;
            vertical-align: top;
            border-bottom: 1px solid #e2e8f0;
        }
        .conditions-box tr:last-child td {
            border-bottom: none;
        }
        .cond-label {
            font-size: 8.5px;
            font-weight: bold;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            display: block;
            margin-bottom: 2px;
        }
        .cond-val {
            font-size: 10.5px;
            font-weight: bold;
            color: #0f172a;
        }
        .cond-obs-val {
            font-size: 10px;
            color: #334155;
            line-height: 1.45;
        }

        /* Validity Banner Box */
        .validity-banner {
            border: 1px solid #fcd34d;
            border-radius: 6px;
            padding: 8px 12px;
            text-align: center;
            font-size: 10px;
            font-weight: bold;
            color: #92400e;
            background-color: #fffbeb;
            page-break-inside: avoid;
        }
    </style>
</head>
<body>

    <div class="page-footer">
        Central Veterinária · Documento gerado automaticamente pelo Zé Cotação para conferência do cliente.
    </div>

    <!-- Header Section -->
    <table class="header-table">
        <tr>
            @if(!empty($logoBase64))
                <td class="logo-cell">
                    <img src="{{ $logoBase64 }}" alt="Central Veterinária" class="logo-img">
                </td>
            @endif
            <td style="vertical-align: top; padding-bottom: 8px;">
                <div class="company-title">CENTRAL DE ABASTECIMENTO E VETERINÁRIA LTDA</div>
                <div class="company-info">
                    Rua Ignez Favato, 302 · Distrito Industrial · CEP 38402-340 · Uberlândia - MG<br>
                    CNPJ: 38.510.210/0001-00 · Insc. Est.: 702835763.00-58<br>
                    Tel: (34) 3211-0500
                </div>
            </td>
            <td style="width: 38%; vertical-align: top; padding-bottom: 8px;">
                <div class="quote-badge-card">
                    <div class="quote-eyebrow">Proposta Comercial</div>
                    <div class="quote-number">Cotação {{ $quote->numero }}</div>
                    <div class="quote-meta">
                        <strong>Emissão:</strong> {{ $quote->data_emissao ? $quote->data_emissao->format('d/m/Y H:i') : now()->format('d/m/Y H:i') }}<br>
                        <strong>Validade:</strong> {{ $quote->validade_horas ?? 24 }}h (até {{ $quote->data_validade ? $quote->data_validade->format('d/m/Y H:i') : now()->addHours(24)->format('d/m/Y H:i') }})
                    </div>
                </div>
            </td>
        </tr>
    </table>

    <!-- Client Card -->
    <table class="client-card">
        <tr>
            <td style="width: 24%;">
                <span class="field-label">Código</span>
                <span class="field-value">{{ $quote->parceiro->codigo_sankhya ?? 'N/A' }}</span>
            </td>
            <td style="width: 44%;">
                <span class="field-label">Razão Social / Nome</span>
                <span class="field-value">{{ $quote->parceiro->razao_social ?? 'N/A' }}</span>
            </td>
            <td style="width: 32%;">
                <span class="field-label">Nome Fantasia</span>
                <span class="field-value">{{ $quote->parceiro->nome_fantasia ?: ($quote->parceiro->razao_social ?? 'N/A') }}</span>
            </td>
        </tr>
        <tr>
            <td>
                <span class="field-label">CNPJ / CPF</span>
                <span class="field-value" style="white-space: nowrap;">{{ $formattedDocument ?? ($quote->parceiro->cnpj ?? 'N/A') }}</span>
            </td>
            <td>
                <span class="field-label">Telefone</span>
                <span class="field-value">{{ $quote->parceiro->telefone ?? 'N/A' }}</span>
            </td>
            <td>
                <span class="field-label">E-mail</span>
                <span class="field-value">{{ $quote->parceiro->email ?? 'N/A' }}</span>
            </td>
        </tr>
        <tr>
            <td>
                <span class="field-label">Endereço</span>
                <span class="field-value">{{ $quote->parceiro->logradouro ?: ($quote->parceiro->endereco ?: 'N/A') }}{{ $quote->parceiro->numero ? ', ' . $quote->parceiro->numero : '' }}</span>
            </td>
            <td>
                <span class="field-label">Bairro</span>
                <span class="field-value">{{ $quote->parceiro->bairro ?? 'N/A' }}</span>
            </td>
            <td>
                <span class="field-label">Cidade / UF / CEP</span>
                <span class="field-value">
                    {{ $quote->parceiro->cidade ?? '' }}{{ $quote->parceiro->uf ? '/' . $quote->parceiro->uf : '' }}{{ !empty($formattedCep) ? ' · ' . $formattedCep : ($quote->parceiro->cep ? ' · ' . $quote->parceiro->cep : '') }}
                </span>
            </td>
        </tr>
    </table>

    <!-- Products Table -->
    <table class="items-table">
        <thead>
            <tr>
                <th style="width: 9%;">Cód.</th>
                <th style="width: 44%;">Descrição do Produto</th>
                <th style="width: 11%; text-align: center;">Validade</th>
                <th style="width: 6%; text-align: center;">UN</th>
                <th style="width: 7%; text-align: center;">Qtd</th>
                <th style="width: 11%; text-align: right;">Vl. Unit.</th>
                <th style="width: 12%; text-align: right;">Subtotal</th>
            </tr>
        </thead>
        <tbody>
            @foreach($items as $item)
                <tr>
                    <td class="prod-code-badge">{{ $item->produto->codigo_sankhya ?? '---' }}</td>
                    <td>
                        <div class="prod-desc-title">{{ $item->produto->descricao ?? 'Produto indisponível' }}</div>
                        @if(!empty($item->produto?->marca))
                            <div class="prod-brand-sub">Marca: {{ $item->produto->marca }}</div>
                        @endif
                        @php
                            $campanhaText = is_object($item->campanha) ? ($item->campanha->nome ?? null) : (is_string($item->campanha) ? $item->campanha : null);
                        @endphp
                        @if($item->mostrar_selo_campanha || $item->campanha_id || !empty($campanhaText))
                            <div class="prod-campaign-pill">Campanha: {{ $campanhaText ?: 'Condição Especial Aplicada' }}</div>
                        @endif
                    </td>
                    <td class="text-center" style="color: #475569; font-weight: bold;">
                        {{ $item->validade_formatada ?? '--' }}
                    </td>
                    <td class="text-center" style="font-weight: bold; color: #475569;">{{ $item->produto->unidade ?? 'UN' }}</td>
                    <td class="text-center" style="font-weight: bold; color: #0f172a;">{{ $item->qtd }}</td>
                    <td class="text-right" style="white-space: nowrap;">R$ {{ number_format($item->preco_unit_proposto, 2, ',', '.') }}</td>
                    <td class="text-right" style="font-weight: bold; color: #0f172a; white-space: nowrap;">R$ {{ number_format($item->subtotal, 2, ',', '.') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <!-- Totals & Brand Summary Block -->
    <div class="summary-totals-block">
        <table style="width: 100%; border-collapse: collapse;">
            <tr>
                <td style="width: 56%; vertical-align: top; padding-right: 16px;">
                    @if(!empty($brandSummary) && count($brandSummary) > 0)
                        <div class="brand-section-title">Resumo por Marca</div>
                        <table class="brand-summary-table">
                            <thead>
                                <tr>
                                    <th style="width: 46%; text-align: left;">Marca</th>
                                    <th style="width: 14%; text-align: center;">Qtd</th>
                                    <th style="width: 24%; text-align: right;">Total</th>
                                    <th style="width: 16%; text-align: right;">Part. (%)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($brandSummary as $b)
                                    <tr>
                                        <td class="brand-name">{{ $b['marca'] }}</td>
                                        <td style="text-align: center; color: #475569;">{{ $b['qtd_itens'] }}</td>
                                        <td style="text-align: right; font-weight: bold; color: #0f172a; white-space: nowrap;">R$ {{ number_format($b['total'], 2, ',', '.') }}</td>
                                        <td style="text-align: right; color: #475569;">{{ number_format(($b['total'] / max($quote->total, 0.01)) * 100, 1, ',', '.') }}%</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </td>
                <td style="width: 44%; vertical-align: top;">
                    <table class="totals-card">
                        <tr>
                            <td class="label">Subtotal</td>
                            <td class="val">R$ {{ number_format($quote->subtotal, 2, ',', '.') }}</td>
                        </tr>
                        @if($quote->desconto > 0)
                            <tr>
                                <td class="label">Desconto</td>
                                <td class="val" style="color: #dc2626;">− R$ {{ number_format($quote->desconto, 2, ',', '.') }}</td>
                            </tr>
                        @endif
                        <tr class="total-row">
                            <td class="label">Total da Cotação</td>
                            <td class="val">R$ {{ number_format($quote->total, 2, ',', '.') }}</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
    </div>

    <!-- Commercial Conditions & Observations -->
    <table class="conditions-box">
        <tr>
            <td style="width: 50%; border-right: 1px solid #e2e8f0;">
                <span class="cond-label">Forma de Pagamento</span>
                <span class="cond-val">{{ $quote->forma_pagamento ?: 'A combinar' }}</span>
            </td>
            <td style="width: 50%;">
                <span class="cond-label">Representante Comercial</span>
                <span class="cond-val">
                    {{ $quote->representante->nome ?? 'Atendimento Central' }}{{ !empty($quote->representante?->telefone) ? ' · ' . $quote->representante->telefone : '' }}
                </span>
            </td>
        </tr>
        @if($quote->observacao_cliente)
            <tr>
                <td colspan="2">
                    <span class="cond-label">Observações</span>
                    <span class="cond-obs-val">{{ $quote->observacao_cliente }}</span>
                </td>
            </tr>
        @endif
    </table>

    <!-- Validity Banner -->
    <div class="validity-banner">
        Cotação válida por {{ $quote->validade_horas ?? 24 }} horas ou enquanto durar o estoque.
    </div>

    <script type="text/php">
        if (isset($pdf)) {
            $font = $fontMetrics->getFont("DejaVu Sans", "normal");
            $pdf->page_text(500, 813, "Página {PAGE_NUM} de {PAGE_COUNT}", $font, 8.5, array(0.39, 0.45, 0.55));
        }
    </script>

</body>
</html>
