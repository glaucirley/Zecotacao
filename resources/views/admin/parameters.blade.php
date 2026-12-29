@extends('layouts.app')

@section('page_title', 'Parâmetros e Regras do Sistema')

@section('content')
<style>
    /* Tabs Navigation */
    .param-nav-tabs {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin-bottom: 24px;
        border-bottom: 2px solid #e2e8f0;
    }
    .param-nav-tab {
        background: transparent;
        border: none;
        padding: 10px 16px;
        font-size: 13.5px;
        font-weight: 700;
        color: #64748b;
        cursor: pointer;
        display: flex;
        align-items: center;
        gap: 8px;
        border-radius: 8px 8px 0 0;
        border-bottom: 3px solid transparent;
        margin-bottom: -2px;
        transition: all 0.2s ease;
        white-space: nowrap;
    }
    .param-nav-tab:hover {
        color: #1e293b;
    }
    .param-nav-tab.active {
        color: var(--color-primary);
        border-bottom-color: var(--color-primary);
        background: rgba(37, 99, 235, 0.05);
    }

    /* Parameter Setting Cards */
    .param-card {
        background: #ffffff;
        border-radius: 14px;
        border: 1px solid #e2e8f0;
        padding: 22px;
        margin-bottom: 18px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.02);
        transition: box-shadow 0.2s ease, border-color 0.2s ease;
    }
    .param-card:hover {
        border-color: #cbd5e1;
        box-shadow: 0 4px 12px rgba(0,0,0,0.04);
    }
    .param-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        flex-wrap: wrap;
        gap: 12px;
        margin-bottom: 10px;
    }
    .param-title {
        font-size: 15.5px;
        font-weight: 700;
        color: #0f172a;
        margin: 0;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .param-key-badge {
        font-family: monospace;
        font-size: 11px;
        background: #f1f5f9;
        color: #475569;
        padding: 2px 7px;
        border-radius: 5px;
        border: 1px solid #e2e8f0;
        font-weight: 600;
    }
    .param-description {
        font-size: 13.5px;
        color: #475569;
        line-height: 1.5;
        margin-bottom: 12px;
    }
    .param-example-box {
        background: #f8fafc;
        border-left: 3px solid #3b82f6;
        padding: 10px 14px;
        border-radius: 0 8px 8px 0;
        font-size: 12.5px;
        color: #334155;
        margin-bottom: 16px;
        line-height: 1.5;
    }
    .param-action-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        flex-wrap: wrap;
        padding-top: 14px;
        border-top: 1px solid #f1f5f9;
    }
    .param-input-group {
        display: flex;
        align-items: center;
        gap: 12px;
        flex: 1 1 300px;
        max-width: 520px;
    }

    /* Status Banner for ERP */
    .erp-status-banner {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 20px 24px;
        margin-bottom: 24px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 18px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.02);
    }
    .erp-status-left {
        display: flex;
        align-items: center;
        gap: 14px;
    }
    .erp-indicator-dot {
        width: 14px;
        height: 14px;
        border-radius: 50%;
        background-color: #10b981;
        box-shadow: 0 0 0 4px rgba(16, 185, 129, 0.2);
        animation: pulseDot 2s infinite ease-in-out;
    }
    @keyframes pulseDot {
        0%, 100% { transform: scale(1); opacity: 1; }
        50% { transform: scale(1.15); opacity: 0.8; }
    }
</style>

<!-- Tabs Navigation (Item 8) -->
<div class="param-nav-tabs">
    <button type="button" class="param-nav-tab active" id="tab-btn-alcada" onclick="switchParamTab('alcada')">
        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
        </svg>
        Aprovação &amp; Alçada
    </button>
    <button type="button" class="param-nav-tab" id="tab-btn-validade" onclick="switchParamTab('validade')">
        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>
        </svg>
        Prazos &amp; Validade
    </button>
    <button type="button" class="param-nav-tab" id="tab-btn-grande-conta" onclick="switchParamTab('grande-conta')">
        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
        </svg>
        Grande Conta &amp; Prioridade
    </button>
    <button type="button" class="param-nav-tab" id="tab-btn-sankhya" onclick="switchParamTab('sankhya')">
        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <rect x="2" y="2" width="20" height="8" rx="2" ry="2"/><rect x="2" y="14" width="20" height="8" rx="2" ry="2"/><line x1="6" y1="6" x2="6.01" y2="6"/><line x1="6" y1="18" x2="6.01" y2="18"/>
        </svg>
        Integração Sankhya ERP
    </button>
    <button type="button" class="param-nav-tab" id="tab-btn-precadastro" onclick="switchParamTab('precadastro')">
        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>
        </svg>
        Cadastro de Parceiros &amp; Termo
    </button>
    <button type="button" class="param-nav-tab" id="tab-btn-assistente-ia" onclick="switchParamTab('assistente-ia')">
        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M12 2l2.4 7.2L22 12l-7.6 2.8L12 22l-2.4-7.2L2 12l7.6-2.8z"/>
        </svg>
        Assistente de IA
    </button>
</div>

<!-- Loading Spinner -->
<div id="loading-spinner" style="text-align: center; padding: 40px 20px;">
    <div style="border: 3px solid rgba(15,81,50,0.1); border-top: 3px solid var(--color-primary); border-radius: 50%; width: 32px; height: 32px; animation: spin 1s linear infinite; margin: 0 auto;"></div>
    <div style="margin-top: 10px; font-size: 13px; color: #64748b;">Carregando parâmetros...</div>
</div>

<!-- ========================================== -->
<!-- ABA 1: APROVAÇÃO & ALÇADA                  -->
<!-- ========================================== -->
<div id="tab-content-alcada" class="tab-content-panel">

    <!-- REGRA_LIBERACAO_DESCONTO -->
    <div class="param-card">
        <div class="param-header">
            <div>
                <h4 class="param-title">
                    Critério de Liberação Comercial de Cotações
                    <span class="param-key-badge">REGRA_LIBERACAO_DESCONTO</span>
                </h4>
            </div>
            <span class="user-role-label" style="background:#0284c7;">Diretoria</span>
        </div>
        <div class="param-description">
            Define o critério para aprovação hierárquica de cotações. Pela política comercial da empresa, cotações com preços no mínimo ou acima são liberadas automaticamente. A aprovação só é solicitada quando houver item abaixo do preço mínimo.
        </div>
        <div class="param-example-box">
            <strong>Exemplo prático:</strong> Com <em>Apenas Preço Mínimo</em>, se o vendedor mantiver os itens no preço mínimo ou acima, a cotação é liberada instantaneamente para envio em PDF/WhatsApp. A solicitação de liberação para Gestor/Diretoria só é acionada caso o preço proposto seja inferior ao preço mínimo do catálogo.
        </div>
        <div class="param-action-row">
            <div class="param-input-group" style="max-width: 100%;">
                <select id="val-REGRA_LIBERACAO_DESCONTO" class="form-control" style="font-size: 13.5px; padding: 8px 12px;">
                    <option value="PRECO_MINIMO">Apenas Preço Mínimo (Padrão da Empresa - Libera no Preço Mínimo)</option>
                    <option value="ALCADA_REPRESENTANTE">Alçada do Representante (Exige Gestor se ultrapassar % de alçada)</option>
                </select>
            </div>
        </div>
    </div>

    <!-- RESTRINGIR_CLIENTES_POR_REPRESENTANTE -->
    <div class="param-card">
        <div class="param-header">
            <div>
                <h4 class="param-title">
                    Restrição de Carteira de Clientes por Vendedor
                    <span class="param-key-badge">RESTRINGIR_CLIENTES_POR_REPRESENTANTE</span>
                </h4>
            </div>
            <span class="user-role-label" style="background:#0284c7;">Diretoria</span>
        </div>
        <div class="param-description">
            Define se os vendedores e televendas visualizam e cotam apenas os clientes vinculados à sua própria carteira (Vendedor 1 a 5) ou clientes marcados como <strong>Carteira Livre</strong> (AD_CARTLIVRE = 'S') no Sankhya.
        </div>
        <div class="param-example-box">
            <strong>Exemplo prático:</strong> Quando <em>Ativo</em>, o vendedor só pode selecionar e cotar clientes da sua carteira ou liberados como Carteira Livre no Sankhya. Diretores, Administradores, Faturamento e Suporte continuam com acesso total. Se <em>Inativo</em>, qualquer vendedor pode cotar para qualquer cliente do catálogo.
        </div>
        <div class="param-action-row">
            <div class="param-input-group" style="max-width: 100%;">
                <select id="val-RESTRINGIR_CLIENTES_POR_REPRESENTANTE" class="form-control" style="font-size: 13.5px; padding: 8px 12px;">
                    <option value="true">Ativo (Restringir à Carteira do Vendedor + Carteira Livre - Recomendado)</option>
                    <option value="false">Inativo (Permitir que qualquer vendedor cote qualquer cliente)</option>
                </select>
            </div>
        </div>
    </div>

    <!-- DESCONTO_AVALIACAO_MODO -->
    <div class="param-card">
        <div class="param-header">
            <div>
                <h4 class="param-title">
                    Modo de Avaliação do Desconto
                    <span class="param-key-badge">DESCONTO_AVALIACAO_MODO</span>
                </h4>
            </div>
            <span class="user-role-label" style="background:#0284c7;">Diretoria</span>
        </div>
        <div class="param-description">
            Determina se a validação da alçada de desconto é checada item por item ou pela média ponderada de toda a proposta.
        </div>
        <div class="param-example-box">
            <strong>Exemplo prático:</strong> No modo <em>Item a Item</em> (mais seguro), se 3 produtos estiverem com desconto de 2% e 1 produto estiver com 8%, a cotação exige aprovação pelo item excedente. Na <em>Média Total</em>, o desconto médio da proposta inteira é usado.
        </div>
        <div class="param-action-row">
            <div class="param-input-group" style="max-width: 100%;">
                <select id="val-DESCONTO_AVALIACAO_MODO" class="form-control" style="font-size: 13.5px; padding: 8px 12px;">
                    <option value="ITEM_A_ITEM">Item a Item (Mais Rigoroso / Recomendado)</option>
                    <option value="MEDIA_TOTAL">Média Total Ponderada da Proposta</option>
                </select>
            </div>
        </div>
    </div>

    <!-- EXIGE_ANEXO_JUSTIFICATIVA -->
    <div class="param-card">
        <div class="param-header">
            <div>
                <h4 class="param-title">
                    Obrigatoriedade de Comprovante em Justificativa
                    <span class="param-key-badge">EXIGE_ANEXO_JUSTIFICATIVA</span>
                </h4>
            </div>
            <span class="user-role-label" style="background:#0284c7;">Diretoria</span>
        </div>
        <div class="param-description">
            Obriga o representante a anexar um documento ou foto (ex: orçamento de concorrente ou nota fiscal recente) quando solicitar desconto abaixo do preço mínimo de tabela.
        </div>
        <div class="param-example-box">
            <strong>Exemplo prático:</strong> Se ativado, o representante não consegue enviar a cotação para aprovação apenas digitando texto; ele deve obrigatoriamente fazer upload do comprovante para a diretoria analisar.
        </div>
        <div class="param-action-row">
            <div class="param-input-group" style="max-width: 100%;">
                <select id="val-EXIGE_ANEXO_JUSTIFICATIVA" class="form-control" style="font-size: 13.5px; padding: 8px 12px;">
                    <option value="true">Ativo (Exigir anexo de documento/comprovante)</option>
                    <option value="false">Inativo (Permitir justificativa apenas por texto)</option>
                </select>
            </div>
        </div>
    </div>

    <!-- SEM_GESTOR_ACAO -->
    <div class="param-card">
        <div class="param-header">
            <div>
                <h4 class="param-title">
                    Ação Quando Representante Não Possui Gestor Ativo
                    <span class="param-key-badge">SEM_GESTOR_ACAO</span>
                </h4>
            </div>
            <span class="user-role-label" style="background:#0284c7;">Diretoria</span>
        </div>
        <div class="param-description">
            Define o comportamento do fluxo comercial quando um representante comercial solicita aprovação de desconto, mas sua equipe não tem gestor vinculado ou ativo.
        </div>
        <div class="param-example-box">
            <strong>Exemplo prático:</strong> Se configurado como <em>Encaminhar para Diretoria</em>, a cotação vai direto para a fila dos diretores. Se for <em>Bloquear Envio</em>, o representante é alertado para entrar em contato com o suporte comercial.
        </div>
        <div class="param-action-row">
            <div class="param-input-group" style="max-width: 100%;">
                <select id="val-SEM_GESTOR_ACAO" class="form-control" style="font-size: 13.5px; padding: 8px 12px;">
                    <option value="BLOQUEAR">Bloquear Envio (Exigir Gestor Ativo Cadastrado)</option>
                    <option value="DIRETORIA">Encaminhar Diretamente para a Diretoria</option>
                </select>
            </div>
        </div>
    </div>

    <!-- REENVIO_PARCIAL_MODO -->
    <div class="param-card">
        <div class="param-header">
            <div>
                <h4 class="param-title">
                    Recálculo em Reabertura de Cotação Devolvida
                    <span class="param-key-badge">REENVIO_PARCIAL_MODO</span>
                </h4>
            </div>
            <span class="user-role-label" style="background:#0284c7;">Diretoria</span>
        </div>
        <div class="param-description">
            Determina como o sistema reavalia as alçadas quando o gestor devolve a cotação para ajuste e o representante realiza alterações e reenvia.
        </div>
        <div class="param-example-box">
            <strong>Exemplo prático:</strong> <em>Recalcula Tudo</em> reavalia a conformidade e os preços de todos os produtos do pedido. <em>Só Itens Alterados</em> mantém a aprovação dos itens que o representante não mexeu.
        </div>
        <div class="param-action-row">
            <div class="param-input-group" style="max-width: 100%;">
                <select id="val-REENVIO_PARCIAL_MODO" class="form-control" style="font-size: 13.5px; padding: 8px 12px;">
                    <option value="RECALCULA_TUDO">Recalcula Tudo (Reavalia Todos os Itens)</option>
                    <option value="SO_ITENS_ALTERADOS">Só Itens Alterados (Preserva Itens Inalterados)</option>
                </select>
            </div>
        </div>
    </div>

    <!-- COTACAO_ACRESCIMO_ITEM_ATIVO / COTACAO_ACRESCIMO_ITEM_VALOR -->
    <div class="param-card">
        <div class="param-header">
            <div>
                <h4 class="param-title">
                    Acréscimo Unitário Automático nos Itens da Cotação
                    <span class="param-key-badge">COTACAO_ACRESCIMO_ITEM_ATIVO</span>
                    <span class="param-key-badge">COTACAO_ACRESCIMO_ITEM_VALOR</span>
                </h4>
            </div>
            <span class="user-role-label" style="background:#0284c7;">Diretoria</span>
        </div>
        <div class="param-description">
            Soma automaticamente um valor fixo ao <strong>preço unitário</strong> (sugerido, mínimo e inicial proposto) de cada item em <strong>novas cotações</strong> (manual, N8N/IA, inclusão manual e aceite de sugestão da IA). Cotações antigas já criadas ou enviadas permanecem intactas.
        </div>
        <div class="param-example-box">
            <strong>Exemplo prático:</strong> Com <code>R$ 0,01</code> ativo, um item de <code>R$ 15,00</code> (Qtd: <code>10</code>) passa para <code>R$ 15,01 × 10 = R$ 150,10</code>, fechando a multiplicação exata no painel e no PDF.
        </div>
        <div class="param-action-row" style="display:flex; gap:14px; flex-wrap:wrap; align-items:flex-end;">
            <div class="param-input-group" style="max-width: 340px; flex: 1; min-width: 220px;">
                <label style="display:block; font-size:12px; font-weight:600; color:#475569; margin-bottom:4px;">Status da regra</label>
                <select id="val-COTACAO_ACRESCIMO_ITEM_ATIVO" class="form-control" style="font-size: 13.5px; padding: 8px 12px;">
                    <option value="true">Ativo (Aplicar acréscimo no preço unitário)</option>
                    <option value="false">Inativo (Usar preço exato da tabela)</option>
                </select>
            </div>
            <div class="param-input-group" style="max-width: 220px; min-width: 160px;">
                <label style="display:block; font-size:12px; font-weight:600; color:#475569; margin-bottom:4px;">Valor por unidade (R$)</label>
                <div style="position: relative; width: 100%;">
                    <span style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); font-size: 12.5px; color: #64748b; font-weight: 700;">R$</span>
                    <input type="number" id="val-COTACAO_ACRESCIMO_ITEM_VALOR" class="form-control" min="0" max="100" step="0.01" style="font-size: 14px; padding: 8px 12px 8px 34px; font-weight: 600;">
                </div>
            </div>
        </div>
    </div>

    <!-- Tab 1 Unified Save Button -->
    <div style="display:flex; justify-content:flex-end; margin-top:20px; padding:16px 20px; background:#ffffff; border-radius:12px; border:1px solid #e2e8f0; box-shadow:0 1px 3px rgba(0,0,0,0.02);">
        <button type="button" class="btn btn-primary" onclick="saveTabParameters('alcada', this)" style="padding:10px 24px; font-weight:700; font-size:13.5px; display:flex; align-items:center; gap:8px;">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
            Salvar alterações de Aprovação &amp; Alçada
        </button>
    </div>

</div>

<!-- ========================================== -->
<!-- ABA 2: PRAZOS & VALIDADE                   -->
<!-- ========================================== -->
<div id="tab-content-validade" class="tab-content-panel" style="display: none;">

    <!-- VALIDADE_PADRAO_HORAS -->
    <div class="param-card">
        <div class="param-header">
            <div>
                <h4 class="param-title">
                    Prazo Padrão de Validade da Cotação (Horas)
                    <span class="param-key-badge">VALIDADE_PADRAO_HORAS</span>
                </h4>
            </div>
            <span class="user-role-label" style="background:#0284c7;">Diretoria</span>
        </div>
        <div class="param-description">
            Período de tempo (em horas) durante o qual as condições comerciais e preços acordados permanecem válidos. Após o término deste prazo, a cotação expira e não pode mais ser fechada sem revalidação de estoque e preços.
        </div>
        <div class="param-example-box">
            <strong>Exemplo prático:</strong> Valor configurado: <code>24</code> horas. Se uma cotação for criada na terça-feira às 14:00, ela expira na quarta-feira às 14:00 ("Vence em 24h"). Cotações expiradas saem da lista de ativas e bloqueiam faturamento direto.
        </div>
        <div class="param-action-row">
            <div class="param-input-group" style="max-width: 100%;">
                <div style="position: relative; width: 100%; max-width: 200px;">
                    <input type="number" id="val-VALIDADE_PADRAO_HORAS" class="form-control" min="1" max="720" style="font-size: 14px; padding: 8px 36px 8px 12px; font-weight: 600;">
                    <span style="position: absolute; right: 12px; top: 50%; transform: translateY(-50%); font-size: 12px; color: #64748b; font-weight: 600;">horas</span>
                </div>
                <span style="font-size: 12px; color: #64748b;">(Ex: 24h = 1 dia, 48h = 2 dias, 72h = 3 dias)</span>
            </div>
        </div>
    </div>

    <!-- Tab 2 Unified Save Button -->
    <div style="display:flex; justify-content:flex-end; margin-top:20px; padding:16px 20px; background:#ffffff; border-radius:12px; border:1px solid #e2e8f0; box-shadow:0 1px 3px rgba(0,0,0,0.02);">
        <button type="button" class="btn btn-primary" onclick="saveTabParameters('validade', this)" style="padding:10px 24px; font-weight:700; font-size:13.5px; display:flex; align-items:center; gap:8px;">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
            Salvar alterações de Prazos &amp; Validade
        </button>
    </div>

</div>

<!-- ========================================== -->
<!-- ABA 3: GRANDE CONTA & PRIORIDADE          -->
<!-- ========================================== -->
<div id="tab-content-grande-conta" class="tab-content-panel" style="display: none;">

    <!-- ALCADA_GRANDE_CONTA_VALOR -->
    <div class="param-card">
        <div class="param-header">
            <div>
                <h4 class="param-title">
                    Gatilho de Valor Financeiro Total (R$)
                    <span class="param-key-badge">ALCADA_GRANDE_CONTA_VALOR</span>
                </h4>
            </div>
            <span class="user-role-label" style="background:#0284c7;">Diretoria</span>
        </div>
        <div class="param-description">
            Cotações com valor bruto ou total igual ou superior a este montante recebem automaticamente a etiqueta de <strong>Grande Conta</strong> e prioridade máxima na fila de análise da gerência.
        </div>
        <div class="param-example-box">
            <strong>Exemplo prático:</strong> Valor configurado: <code>R$ 10.000,00</code>. Um pedido de R$ 12.500,00 entra no topo da fila dos gestores com destaque dourado de alta relevância comercial.
        </div>
        <div class="param-action-row">
            <div class="param-input-group" style="max-width: 100%;">
                <div style="position: relative; width: 100%; max-width: 220px;">
                    <span style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); font-size: 12px; color: #64748b; font-weight: 600;">R$</span>
                    <input type="number" step="0.01" id="val-ALCADA_GRANDE_CONTA_VALOR" class="form-control" style="font-size: 14px; padding: 8px 12px 8px 36px; font-weight: 600;">
                </div>
            </div>
        </div>
    </div>

    <!-- ALCADA_GRANDE_CONTA_QTD -->
    <div class="param-card">
        <div class="param-header">
            <div>
                <h4 class="param-title">
                    Gatilho de Volume de Peças / Itens
                    <span class="param-key-badge">ALCADA_GRANDE_CONTA_QTD</span>
                </h4>
            </div>
            <span class="user-role-label" style="background:#0284c7;">Diretoria</span>
        </div>
        <div class="param-description">
            Quantidade total somada de itens/unidades na cotação para acionar a classificação de Grande Conta devido ao volume de entrega e impacto na expedição.
        </div>
        <div class="param-example-box">
            <strong>Exemplo prático:</strong> Valor configurado: <code>100</code> unidades. Um pedido de 150 unidades dispara prioridade alta para verificação de capacidade de fornecimento e conferência rápida.
        </div>
        <div class="param-action-row">
            <div class="param-input-group" style="max-width: 100%;">
                <div style="position: relative; width: 100%; max-width: 220px;">
                    <input type="number" id="val-ALCADA_GRANDE_CONTA_QTD" class="form-control" style="font-size: 14px; padding: 8px 38px 8px 12px; font-weight: 600;">
                    <span style="position: absolute; right: 12px; top: 50%; transform: translateY(-50%); font-size: 12px; color: #64748b; font-weight: 600;">unid.</span>
                </div>
            </div>
        </div>
    </div>

    <!-- ALCADA_GRANDE_CONTA_MARGEM -->
    <div class="param-card">
        <div class="param-header">
            <div>
                <h4 class="param-title">
                    Margem Crítica de Alerta (%)
                    <span class="param-key-badge">ALCADA_GRANDE_CONTA_MARGEM</span>
                </h4>
            </div>
            <span class="user-role-label" style="background:#0284c7;">Diretoria</span>
        </div>
        <div class="param-description">
            Percentual mínimo de margem operacional. Se a margem calculada da cotação for igual ou menor que este percentual, a cotação é marcada como margem de risco.
        </div>
        <div class="param-example-box">
            <strong>Exemplo prático:</strong> Valor configurado: <code>15.0%</code>. Se o vendedor conceder descontos que resultem em uma margem de 11.5%, a cotação dispara alerta visual para a diretoria avaliar a viabilidade antes da aprovação.
        </div>
        <div class="param-action-row">
            <div class="param-input-group" style="max-width: 100%;">
                <div style="position: relative; width: 100%; max-width: 180px;">
                    <input type="number" step="0.1" id="val-ALCADA_GRANDE_CONTA_MARGEM" class="form-control" style="font-size: 14px; padding: 8px 30px 8px 12px; font-weight: 600;">
                    <span style="position: absolute; right: 12px; top: 50%; transform: translateY(-50%); font-size: 13px; color: #64748b; font-weight: 600;">%</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Tab 3 Unified Save Button -->
    <div style="display:flex; justify-content:flex-end; margin-top:20px; padding:16px 20px; background:#ffffff; border-radius:12px; border:1px solid #e2e8f0; box-shadow:0 1px 3px rgba(0,0,0,0.02);">
        <button type="button" class="btn btn-primary" onclick="saveTabParameters('grande-conta', this)" style="padding:10px 24px; font-weight:700; font-size:13.5px; display:flex; align-items:center; gap:8px;">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
            Salvar alterações de Grande Conta
        </button>
    </div>

</div>

<!-- ========================================== -->
<!-- ABA 4: INTEGRAÇÃO SANKHYA ERP (Item 8)     -->
<!-- ========================================== -->
<div id="tab-content-sankhya" class="tab-content-panel" style="display: none;">

    <!-- Live Connection Banner (Item 8: "Conectado · última sincronização há 2h") -->
    <div class="erp-status-banner">
        <div class="erp-status-left">
            <div class="erp-indicator-dot" id="erp-status-dot"></div>
            <div>
                <div style="font-size: 15px; font-weight: 700; color: #0f172a; display: flex; align-items: center; gap: 8px;">
                    <span id="erp-status-title">Conectado ao ERP Sankhya (Banco Oracle)</span>
                    <span class="user-role-label" style="background:#059669;">Sincronização Ativa</span>
                </div>
                <div style="font-size: 12.5px; color: #64748b; margin-top: 3px;" id="erp-last-sync-text">
                    Conexão pronta · Última sincronização de dados: recente (Hoje)
                </div>
            </div>
        </div>
        <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
            <button type="button" class="btn btn-secondary" onclick="testConnection()" id="btn-test-conn" style="font-size: 13px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px;">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/></svg>
                Testar Conexão
            </button>
            <button type="button" class="btn" onclick="syncPricesOnly()" id="btn-sync-prices" style="background: #0284c7; color: #ffffff; border: none; font-size: 13px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px; padding: 7px 14px; border-radius: 8px; cursor: pointer;">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                Sincronizar Apenas Preços
            </button>
            <button type="button" class="btn btn-primary" onclick="syncCatalog()" id="btn-sync-catalog" style="font-size: 13px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px;">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21.5 2v6h-6M21.34 15.57a10 10 0 1 1-.57-8.38l5.67-5.67"/></svg>
                Sincronizar Catálogo Completo
            </button>
        </div>
    </div>

    <!-- Technical Connection Form -->
    <div class="card" style="box-shadow: 0 1px 3px rgba(0,0,0,0.02); border-radius: 14px;">
        <div class="card-header" style="background:#ffffff; border-bottom: 1px solid #e2e8f0; padding: 18px 24px;">
            <h3 style="font-size: 15px; font-weight: 700; color: #0f172a; margin: 0;">Parâmetros Técnicos de Conectividade Oracle</h3>
        </div>
        <div style="padding: 24px;">
            <form id="sankhya-config-form" onsubmit="saveSankhyaConfig(event)">
                <!-- Row 1 -->
                <div class="grid-3" style="gap: 20px; margin-bottom: 20px;">
                    <div>
                        <label class="form-label" style="font-weight: 600; margin-bottom: 8px; display: block; font-size: 13px;">Tipo de Conexão</label>
                        <select id="sankhya-tipo" class="form-control" onchange="toggleSshFields()" required>
                            <option value="DIRETO">Conexão Direta (TCP)</option>
                            <option value="SSH_TUNNEL">Túnel SSH (Redirecionamento Localhost)</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" style="font-weight: 600; margin-bottom: 8px; display: block; font-size: 13px;">Host do Banco Oracle</label>
                        <input type="text" id="sankhya-host" class="form-control" placeholder="ex: 192.168.1.100" required>
                        <span style="font-size: 11px; color: var(--color-text-muted);" id="sankhya-host-note">Utilize o endereço IP ou Host real do servidor Oracle.</span>
                    </div>
                    <div>
                        <label class="form-label" style="font-weight: 600; margin-bottom: 8px; display: block; font-size: 13px;">Porta do Banco Oracle</label>
                        <input type="number" id="sankhya-port" class="form-control" value="1521" required>
                    </div>
                </div>

                <!-- Row 2 -->
                <div class="grid-3" style="gap: 20px; margin-bottom: 20px;">
                    <div>
                        <label class="form-label" style="font-weight: 600; margin-bottom: 8px; display: block; font-size: 13px;">Nome do Serviço / SID Oracle</label>
                        <input type="text" id="sankhya-name" class="form-control" placeholder="ex: XE" required>
                    </div>
                    <div>
                        <label class="form-label" style="font-weight: 600; margin-bottom: 8px; display: block; font-size: 13px;">Usuário do Banco</label>
                        <input type="text" id="sankhya-user" class="form-control" required>
                    </div>
                    <div>
                        <label class="form-label" style="font-weight: 600; margin-bottom: 8px; display: block; font-size: 13px;">Senha do Banco</label>
                        <div style="position: relative; display: flex; align-items: center;">
                            <input type="password" id="sankhya-pass" class="form-control" placeholder="Preencha apenas para alterar" style="padding-right: 40px;">
                            <button type="button" onclick="togglePassVisibility()" style="position: absolute; right: 10px; background: none; border: none; cursor: pointer; color: var(--color-text-muted); display: flex; align-items: center; justify-content: center; height: 100%;">
                                <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            </button>
                        </div>
                        <div id="sankhya-pass-status" style="font-size: 11.5px; margin-top: 5px;"></div>
                    </div>
                </div>

                <!-- Automatic Sync Scheduling Row -->
                <div class="grid-2" style="gap: 20px; margin-bottom: 20px; border-top: 1px solid var(--color-border); padding-top: 20px;">
                    <div>
                        <label class="form-label" style="font-weight: 600; margin-bottom: 8px; display: block; font-size: 13px;">Sincronização Automática (Background)</label>
                        <select id="sankhya-auto" class="form-control" onchange="toggleAutoSyncInterval()" required>
                            <option value="false">Desativada (Apenas manual)</option>
                            <option value="true">Ativada (Fundo / Agendada)</option>
                        </select>
                        <span style="font-size: 11px; color: var(--color-text-muted);">Requer a ativação do Scheduler / Cron no servidor da hospedagem.</span>
                    </div>
                    <div id="sync-interval-container" style="display: none;">
                        <label class="form-label" style="font-weight: 600; margin-bottom: 8px; display: block; font-size: 13px;">Intervalo da Sincronização</label>
                        <select id="sankhya-intervalo" class="form-control" required>
                            <option value="DIARIO">Diariamente (às 02:00 AM)</option>
                            <option value="CADA_12_HORAS">A cada 12 horas</option>
                            <option value="CADA_6_HORAS">A cada 6 horas</option>
                            <option value="HORARIO">A cada hora</option>
                        </select>
                    </div>
                </div>

                <!-- SSH Tunnel Info Section (Conditional) -->
                <div id="ssh-fields-container" style="display: none; border-top: 1px solid var(--color-border); padding-top: 20px; margin-bottom: 20px;">
                    <h4 style="font-size: 14px; font-weight: 600; margin-bottom: 15px; color: var(--color-text-main);">Informações do Servidor SSH (Apenas Informativo)</h4>
                    <div class="grid-3" style="gap: 20px;">
                        <div>
                            <label class="form-label" style="font-weight: 600; margin-bottom: 8px; display: block; font-size: 13px;">Host SSH (Jump Server)</label>
                            <input type="text" id="sankhya-ssh-host" class="form-control" placeholder="ex: jump.meuprovedor.com">
                        </div>
                        <div>
                            <label class="form-label" style="font-weight: 600; margin-bottom: 8px; display: block; font-size: 13px;">Porta SSH</label>
                            <input type="number" id="sankhya-ssh-port" class="form-control" value="22">
                        </div>
                        <div>
                            <label class="form-label" style="font-weight: 600; margin-bottom: 8px; display: block; font-size: 13px;">Usuário SSH</label>
                            <input type="text" id="sankhya-ssh-user" class="form-control">
                        </div>
                    </div>
                    <div style="background-color: rgba(59, 130, 246, 0.05); padding: 12px 16px; border-radius: 8px; margin-top: 15px; font-size: 12px; color: var(--color-text-muted); line-height: 1.5; border: 1px solid rgba(59,130,246,0.15);">
                        <strong>💡 Como funciona o Túnel SSH persistente no servidor:</strong><br>
                        Para que a plataforma converse com a porta 1521 localmente, você deve rodar no terminal do servidor o seguinte comando:<br>
                        <code>ssh -N -L 1521:IP_REMOTO_DO_ORACLE:1521 usuario_ssh@IP_JUMP_SERVER -p PORTA_SSH</code>
                    </div>
                </div>

                <div style="display: flex; justify-content: flex-end; margin-top: 20px; border-top: 1px solid var(--color-border); padding-top: 20px;">
                    <button type="submit" class="btn btn-primary" id="btn-save-sankhya" style="font-weight: 600; padding: 10px 24px; font-size: 13.5px;">
                        Salvar Conectividade
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>

<!-- ========================================== -->
<!-- ABA 5: CADASTRO DE PARCEIROS & TERMO       -->
<!-- ========================================== -->
<div id="tab-content-precadastro" class="tab-content-panel" style="display: none;">

    <!-- Bloco 1: Termo de Aceite Versionado -->
    <div class="param-card">
        <div class="param-header">
            <div>
                <h4 class="param-title">
                    Termo de Aceite e Confirmação de Cadastro (Versionamento Imutável)
                    <span id="term-active-badge" class="param-key-badge" style="background:#dcfce7; color:#166534; border-color:#86efac;">Carregando...</span>
                </h4>
            </div>
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                <button type="button" class="btn btn-outline" style="font-size:12px; padding:6px 12px; font-weight:700;" onclick="prepareNewTermVersion('minor')">+ Ajuste Mínimo (<span id="lbl-sug-minor">v1.1</span>)</button>
                <button type="button" class="btn btn-outline" style="font-size:12px; padding:6px 12px; font-weight:700;" onclick="prepareNewTermVersion('major')">+ Nova Versão Total (<span id="lbl-sug-major">v2.0</span>)</button>
            </div>
        </div>
        <div class="param-description">
            Qualquer alteração (mínima ou total) publica uma <strong>nova versão imutável</strong>. Aceites antigos continuam permanentemente vinculados ao texto exato da versão que o cliente assinou.
        </div>

        <div id="term-current-summary" style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:12px 14px; margin-bottom:16px; font-size:12.5px; color:#334155;">
            Carregando versão vigente...
        </div>

        <div style="display:grid; grid-template-columns:1.1fr 0.9fr; gap:18px; align-items:start;">
            <form id="term-publish-form" onsubmit="publishNewTermVersion(event)" style="border:1px solid #e2e8f0; border-radius:12px; padding:16px; background:#ffffff;">
                <h5 style="margin:0 0 12px 0; font-size:14px; color:#0f172a;">Publicar Nova Versão do Termo</h5>
                <div style="display:grid; grid-template-columns:140px 1fr; gap:10px; margin-bottom:10px;">
                    <div>
                        <label style="font-size:12px; font-weight:700; display:block; margin-bottom:4px;">Versão *</label>
                        <input type="text" id="term-new-versao" class="form-control" required placeholder="v1.1">
                    </div>
                    <div>
                        <label style="font-size:12px; font-weight:700; display:block; margin-bottom:4px;">Título do Termo *</label>
                        <input type="text" id="term-new-titulo" class="form-control" required oninput="updateTermLivePreview()">
                    </div>
                </div>
                <div style="margin-bottom:10px;">
                    <label style="font-size:12px; font-weight:700; display:block; margin-bottom:4px;">Conteúdo Completo (Cláusulas) *</label>
                    <textarea id="term-new-conteudo" class="form-control" rows="10" required oninput="updateTermLivePreview()" style="font-size:12.5px; line-height:1.45;"></textarea>
                </div>
                <div style="margin-bottom:10px;">
                    <label style="font-size:12px; font-weight:700; display:block; margin-bottom:4px;">Texto da Caixa de Seleção (Checkbox) *</label>
                    <input type="text" id="term-new-checkbox" class="form-control" required oninput="updateTermLivePreview()">
                </div>
                <div style="margin-bottom:14px;">
                    <label style="font-size:12px; font-weight:700; display:block; margin-bottom:4px;">Motivo da Alteração (Auditoria) *</label>
                    <input type="text" id="term-new-motivo" class="form-control" required placeholder="Ex.: Ajuste de cláusula 4 solicitado pelo jurídico">
                </div>
                <button type="submit" id="btn-publish-term" class="btn btn-primary" style="font-weight:700;">Publicar como Versão Vigente</button>
            </form>

            <!-- Pré-visualização ao vivo -->
            <div style="border:1px solid #cbd5e1; border-radius:12px; padding:16px; background:#f8fafc;">
                <div style="font-size:11px; font-weight:700; text-transform:uppercase; color:#64748b; margin-bottom:8px;">Pré-visualização na Tela do Cliente</div>
                <div style="background:#ffffff; border:1px solid #e2e8f0; border-radius:10px; padding:14px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                        <strong id="prev-term-titulo" style="font-size:13.5px; color:#0f172a;"></strong>
                        <span id="prev-term-versao" style="font-size:11px; background:#f1f5f9; padding:2px 8px; border-radius:999px; font-weight:700;"></span>
                    </div>
                    <div id="prev-term-conteudo" style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:10px; font-size:12px; white-space:pre-line; max-height:220px; overflow-y:auto; margin-bottom:10px; color:#1e293b;"></div>
                    <div style="font-size:12px; font-weight:700; color:#0f172a; margin-bottom:8px;">☐ <span id="prev-term-checkbox"></span></div>
                    <div style="font-size:11.5px; color:#64748b; margin-bottom:10px;">Nome de quem confirma: ______________________ · CPF: ______________</div>
                    <div style="display:flex; gap:6px; flex-wrap:wrap;">
                        <span style="background:#2563eb; color:#fff; font-size:10.5px; font-weight:700; padding:5px 8px; border-radius:6px;">CONFIRMO E ACEITO</span>
                        <span style="background:#fff; border:1px solid #cbd5e1; font-size:10.5px; font-weight:700; padding:5px 8px; border-radius:6px;">CORRIGIR DADOS</span>
                        <span style="background:#fff; border:1px solid #fca5a5; color:#dc2626; font-size:10.5px; font-weight:700; padding:5px 8px; border-radius:6px;">NÃO RECONHEÇO</span>
                    </div>
                </div>
            </div>
        </div>

        <div style="margin-top:18px;">
            <h5 style="margin:0 0 8px 0; font-size:13.5px; color:#0f172a;">Histórico de Versões Publicadas</h5>
            <div class="table-responsive">
                <table class="table-premium" style="font-size:12.5px;">
                    <thead>
                        <tr>
                            <th>Versão</th>
                            <th>Status</th>
                            <th>Aceites</th>
                            <th>Motivo / Autor</th>
                            <th>Hash SHA-256</th>
                            <th style="text-align:center;">Ações</th>
                        </tr>
                    </thead>
                    <tbody id="term-history-tbody"></tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Bloco 2: Configurações Gerais & Documentos Obrigatórios -->
    <div class="param-card">
        <div class="param-header">
            <div>
                <h4 class="param-title">Configurações do Módulo &amp; Documentos por Tipo de Pessoa</h4>
            </div>
        </div>

        <div style="display:grid; grid-template-columns:repeat(2, minmax(0, 1fr)); gap:14px; margin-bottom:16px;">
            <div>
                <label style="font-size:12px; font-weight:700; display:block; margin-bottom:4px;">Módulo de Cadastro de Parceiros</label>
                <select id="pc-cfg-modulo-ativo" class="form-control">
                    <option value="1">Ativo</option>
                    <option value="0">Desativado</option>
                </select>
            </div>
            <div>
                <label style="font-size:12px; font-weight:700; display:block; margin-bottom:4px;">Bloquear Cotação sem CODPARC (Manual e N8N)</label>
                <select id="pc-cfg-bloquear-cot" class="form-control">
                    <option value="0">Não bloquear (Desligado)</option>
                    <option value="1">Sim — Bloquear cotação sem CODPARC válido</option>
                </select>
            </div>
            <div>
                <label style="font-size:12px; font-weight:700; display:block; margin-bottom:4px;">Webhook N8N WhatsApp (Convite e OTP)</label>
                <input type="text" id="pc-cfg-webhook-url" class="form-control" placeholder="https://n8n.seudominio.com/webhook/precadastro">
            </div>
            <div>
                <label style="font-size:12px; font-weight:700; display:block; margin-bottom:4px;">Token Bearer Webhook N8N (Opcional)</label>
                <input type="text" id="pc-cfg-webhook-token" class="form-control" placeholder="Token de autenticação">
            </div>
        </div>

        <h5 style="margin:0 0 10px 0; font-size:13.5px; color:#0f172a;">Documentos Aceitos e Obrigatórios (adicione ou edite opções sem mexer em código)</h5>
        <div id="pc-docs-editor-root" style="display:grid; grid-template-columns:repeat(3, minmax(0, 1fr)); gap:12px; margin-bottom:16px;"></div>

        <button type="button" id="btn-save-pc-cfg" class="btn btn-primary" onclick="savePrecadastroSettings()" style="font-weight:700;">Salvar Configurações &amp; Documentos</button>
    </div>

</div>

<!-- ========================================== -->
<!-- ABA 6: ASSISTENTE DE IA (MULTI-PROVEDOR)   -->
<!-- ========================================== -->
<div id="tab-content-assistente-ia" class="tab-content-panel" style="display: none;">
    <datalist id="ai-model-suggestions">
        <option value="gemini-3.5-flash-lite">
        <option value="gemini-3.5-flash">
        <option value="gemini-2.5-pro">
        <option value="gpt-4o-mini">
        <option value="gpt-4o">
        <option value="claude-sonnet-4-5">
        <option value="claude-haiku-4-5">
        <option value="simulado-local">
    </datalist>

    <div class="param-card">
        <div class="param-header">
            <div>
                <h4 class="param-title">
                    Configurações Gerais &amp; Roteamento por Tipo de Entrada
                    <span class="param-key-badge">ASSISTENTE_IA_ATIVO</span>
                </h4>
            </div>
            <span class="user-role-label" style="background:#0f2d5e;">Administrador</span>
        </div>
        <div class="param-description">
            Vincule livremente um provedor e modelo de IA para cada tipo de entrada (ex.: Texto no Gemini, Foto no Claude, Áudio no GPT). Para liberar aos representantes, marque também a permissão <strong>"Usa Assistente de IA"</strong> no cadastro de cada usuário.
        </div>

        <div style="display:grid; grid-template-columns:repeat(3, minmax(0, 1fr)); gap:14px; margin:14px 0 18px;">
            <div>
                <label style="display:block; font-size:12px; font-weight:700; color:#334155; margin-bottom:4px;">Módulo Assistente de IA</label>
                <select id="ia-cfg-ativo" class="form-control">
                    <option value="1">Ativo (liberado para usuários com permissão)</option>
                    <option value="0">Desativado globalmente</option>
                </select>
            </div>
            <div>
                <label style="display:block; font-size:12px; font-weight:700; color:#334155; margin-bottom:4px;">Limite diário de mensagens por usuário</label>
                <input type="number" id="ia-cfg-limite" class="form-control" min="1" max="5000" value="60">
            </div>
            <div>
                <label style="display:block; font-size:12px; font-weight:700; color:#334155; margin-bottom:4px;">Dicionário de Apelidos</label>
                <select id="ia-cfg-apelidos-ativo" class="form-control">
                    <option value="1">Ativo (aprende com as escolhas)</option>
                    <option value="0">Desativado</option>
                </select>
            </div>
            <div>
                <label style="display:block; font-size:12px; font-weight:700; color:#334155; margin-bottom:4px;">Mín. confirmações globais (auto)</label>
                <input type="number" id="ia-cfg-apelidos-min" class="form-control" min="1" max="20" value="2">
            </div>
            <div style="grid-column:span 2;">
                <label style="display:block; font-size:12px; font-weight:700; color:#334155; margin-bottom:4px;">Comportamento com variações/gramaturas</label>
                <select id="ia-cfg-apelidos-modo" class="form-control">
                    <option value="INTELIGENTE_VARIACAO">Inteligente por variação (confirma se houver outras gramaturas)</option>
                    <option value="AUTO_COM_TROCA">Automático rápido (aprova o mais usado + botão Trocar)</option>
                    <option value="SOMENTE_SUGESTAO">Somente sugestão (AUTO só destaca em 1º com ⭐)</option>
                </select>
            </div>
        </div>

        <div style="overflow-x:auto; margin-bottom:18px;">
            <table style="width:100%; border-collapse:collapse; font-size:13px;">
                <thead>
                    <tr style="background:#f8fafc; border-bottom:1px solid #e2e8f0; text-align:left;">
                        <th style="padding:10px;">Tipo de Entrada</th>
                        <th style="padding:10px;">Provedor</th>
                        <th style="padding:10px;">Modelo (campo livre)</th>
                        <th style="padding:10px;">Observação</th>
                    </tr>
                </thead>
                <tbody>
                    <tr style="border-bottom:1px solid #f1f5f9;">
                        <td style="padding:10px; font-weight:700;">💬 Texto <span style="font-size:10.5px; color:#059669;">(Entrega 1)</span></td>
                        <td style="padding:10px;">
                            <select id="ia-rt-texto-prov" class="form-control">
                                <option value="simulado">Simulado (sem chave)</option>
                                <option value="gemini">Google Gemini</option>
                                <option value="openai">OpenAI (GPT)</option>
                                <option value="claude">Anthropic (Claude)</option>
                            </select>
                        </td>
                        <td style="padding:10px;"><input type="text" id="ia-rt-texto-mod" list="ai-model-suggestions" class="form-control" placeholder="gemini-3.5-flash-lite"></td>
                        <td style="padding:10px; font-size:11.5px; color:#64748b;">Ativo agora em homologação.</td>
                    </tr>
                    <tr style="border-bottom:1px solid #f1f5f9;">
                        <td style="padding:10px; font-weight:700;">📷 Foto <span style="font-size:10.5px; color:#64748b;">(Entrega 2)</span></td>
                        <td style="padding:10px;">
                            <select id="ia-rt-foto-prov" class="form-control">
                                <option value="simulado">Simulado (sem chave)</option>
                                <option value="gemini">Google Gemini</option>
                                <option value="openai">OpenAI (GPT)</option>
                                <option value="claude">Anthropic (Claude)</option>
                            </select>
                        </td>
                        <td style="padding:10px;"><input type="text" id="ia-rt-foto-mod" list="ai-model-suggestions" class="form-control" placeholder="gemini-3.5-flash-lite"></td>
                        <td style="padding:10px; font-size:11.5px; color:#64748b;">Gemini, OpenAI e Claude suportam visão.</td>
                    </tr>
                    <tr style="border-bottom:1px solid #f1f5f9;">
                        <td style="padding:10px; font-weight:700;">📄 PDF <span style="font-size:10.5px; color:#64748b;">(Entrega 2)</span></td>
                        <td style="padding:10px;">
                            <select id="ia-rt-pdf-prov" class="form-control">
                                <option value="simulado">Simulado (sem chave)</option>
                                <option value="gemini">Google Gemini</option>
                                <option value="openai">OpenAI (GPT)</option>
                                <option value="claude">Anthropic (Claude)</option>
                            </select>
                        </td>
                        <td style="padding:10px;"><input type="text" id="ia-rt-pdf-mod" list="ai-model-suggestions" class="form-control" placeholder="gemini-3.5-flash-lite"></td>
                        <td style="padding:10px; font-size:11.5px; color:#64748b;">Leitura nativa de pedidos em PDF.</td>
                    </tr>
                    <tr>
                        <td style="padding:10px; font-weight:700;">🎤 Áudio <span style="font-size:10.5px; color:#64748b;">(Entrega 3)</span></td>
                        <td style="padding:10px;">
                            <select id="ia-rt-audio-prov" class="form-control">
                                <option value="simulado">Simulado (sem chave)</option>
                                <option value="gemini">Google Gemini</option>
                                <option value="openai">OpenAI (GPT/Whisper)</option>
                            </select>
                        </td>
                        <td style="padding:10px;"><input type="text" id="ia-rt-audio-mod" list="ai-model-suggestions" class="form-control" placeholder="gemini-3.5-flash-lite"></td>
                        <td style="padding:10px; font-size:11.5px; color:#92400e;">Claude não aceita áudio bruto diretamente.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <h5 style="margin:0 0 10px; font-size:13.5px; color:#0f172a;">Chaves de API (armazenadas criptografadas — preencha apenas as que usar)</h5>
        <div style="display:grid; grid-template-columns:repeat(3, minmax(0, 1fr)); gap:12px; margin-bottom:16px;">
            <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:12px;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
                    <strong style="font-size:12.5px;">Google Gemini</strong>
                    <span id="ia-key-status-gemini" style="font-size:10.5px; font-weight:700; color:#64748b;">—</span>
                </div>
                <input type="password" id="ia-key-gemini" class="form-control" placeholder="Cole nova API Key para alterar" style="font-size:12px; margin-bottom:8px;">
                <button type="button" class="btn btn-outline" style="width:100%; font-size:12px; padding:5px;" onclick="testAiProvider('gemini')">🔌 Testar Gemini</button>
            </div>
            <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:12px;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
                    <strong style="font-size:12.5px;">OpenAI (GPT)</strong>
                    <span id="ia-key-status-openai" style="font-size:10.5px; font-weight:700; color:#64748b;">—</span>
                </div>
                <input type="password" id="ia-key-openai" class="form-control" placeholder="Cole nova API Key para alterar" style="font-size:12px; margin-bottom:8px;">
                <button type="button" class="btn btn-outline" style="width:100%; font-size:12px; padding:5px;" onclick="testAiProvider('openai')">🔌 Testar OpenAI</button>
            </div>
            <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:12px;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
                    <strong style="font-size:12.5px;">Anthropic (Claude)</strong>
                    <span id="ia-key-status-claude" style="font-size:10.5px; font-weight:700; color:#64748b;">—</span>
                </div>
                <input type="password" id="ia-key-claude" class="form-control" placeholder="Cole nova API Key para alterar" style="font-size:12px; margin-bottom:8px;">
                <button type="button" class="btn btn-outline" style="width:100%; font-size:12px; padding:5px;" onclick="testAiProvider('claude')">🔌 Testar Claude</button>
            </div>
        </div>

        <button type="button" id="btn-save-ia-cfg" class="btn btn-primary" onclick="saveAiAssistantSettings()" style="font-weight:700;">
            Salvar Configurações de IA
        </button>
    </div>

    <!-- Card 2: Dicionário de Apelidos -->
    <div class="param-card" style="margin-top:16px;">
        <div class="param-header">
            <div>
                <h4 class="param-title">
                    📚 Dicionário de Apelidos (Aprendizado da IA)
                    <span class="param-key-badge">ia_produto_apelidos</span>
                </h4>
            </div>
            <span class="user-role-label" style="background:#065f46;">Entrega 4</span>
        </div>
        <div class="param-description">
            Sempre que um representante confirma um item em dúvida, o Zé aprende o vínculo entre o termo informado e o produto escolhido (geral e por cliente). Aqui você pode consultar, remover vínculos errados ou cadastrar apelidos manualmente.
        </div>

        <!-- Cadastro manual -->
        <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:14px; margin:14px 0 16px;">
            <div style="font-size:12.5px; font-weight:700; color:#0f172a; margin-bottom:10px;">+ Cadastrar Apelido Manual</div>
            <div style="display:grid; grid-template-columns:1.1fr 1.3fr 1.1fr auto; gap:10px; align-items:end;">
                <div>
                    <label style="display:block; font-size:11.5px; font-weight:700; color:#475569; margin-bottom:3px;">Termo / Apelido *</label>
                    <input type="text" id="ia-alias-termo" class="form-control" placeholder="Ex.: spray prateado, mata bixera" style="font-size:12.5px;">
                </div>
                <div style="position:relative;">
                    <label style="display:block; font-size:11.5px; font-weight:700; color:#475569; margin-bottom:3px;">Produto no Catálogo *</label>
                    <input type="hidden" id="ia-alias-produto-id">
                    <input type="text" id="ia-alias-produto-search" class="form-control" placeholder="Buscar código ou descrição..." autocomplete="off" style="font-size:12.5px;" oninput="searchAliasProducts(this.value)" onfocus="searchAliasProducts(this.value)">
                    <div id="ia-alias-produto-dd" style="display:none; position:absolute; left:0; right:0; top:100%; z-index:40; background:#fff; border:1px solid #cbd5e1; border-radius:8px; max-height:220px; overflow-y:auto; box-shadow:0 12px 24px rgba(15,23,42,0.14); margin-top:2px;"></div>
                </div>
                <div style="position:relative;">
                    <label style="display:block; font-size:11.5px; font-weight:700; color:#475569; margin-bottom:3px;">Cliente (opcional — vazio = Global)</label>
                    <input type="hidden" id="ia-alias-parceiro-id">
                    <input type="text" id="ia-alias-parceiro-search" class="form-control" placeholder="Global (todos os clientes)" autocomplete="off" style="font-size:12.5px;" oninput="searchAliasPartners(this.value)" onfocus="searchAliasPartners(this.value)">
                    <div id="ia-alias-parceiro-dd" style="display:none; position:absolute; left:0; right:0; top:100%; z-index:40; background:#fff; border:1px solid #cbd5e1; border-radius:8px; max-height:200px; overflow-y:auto; box-shadow:0 12px 24px rgba(15,23,42,0.14); margin-top:2px;"></div>
                </div>
                <button type="button" id="btn-add-ia-alias" class="btn btn-primary" style="font-weight:700; font-size:12.5px; padding:8px 14px; white-space:nowrap;" onclick="createManualAiAlias()">+ Cadastrar Apelido</button>
            </div>
        </div>

        <!-- Filtros & Tabela -->
        <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap; margin-bottom:10px;">
            <input type="text" id="ia-alias-filter-search" class="form-control" placeholder="Filtrar por termo, produto ou cliente..." style="max-width:300px; font-size:12.5px;" oninput="debounceLoadAiAliases()">
            <select id="ia-alias-filter-origem" class="form-control" style="max-width:160px; font-size:12.5px;" onchange="loadAiAliases()">
                <option value="">Todas as origens</option>
                <option value="AUTO">Automático</option>
                <option value="MANUAL">Manual</option>
            </select>
            <select id="ia-alias-filter-escopo" class="form-control" style="max-width:160px; font-size:12.5px;" onchange="loadAiAliases()">
                <option value="">Todos os escopos</option>
                <option value="global">Global</option>
                <option value="cliente">Por cliente</option>
            </select>
            <button type="button" class="btn btn-outline" style="font-size:12px; padding:6px 12px;" onclick="loadAiAliases()">↻ Atualizar</button>
        </div>

        <div class="table-responsive">
            <table class="table-premium" style="font-size:12.5px;">
                <thead>
                    <tr>
                        <th>Termo</th>
                        <th>Produto Vinculado</th>
                        <th>Escopo</th>
                        <th>Origem</th>
                        <th style="text-align:center;">Confirmações</th>
                        <th style="text-align:center;">Ações</th>
                    </tr>
                </thead>
                <tbody id="ia-aliases-tbody">
                    <tr><td colspan="6" style="text-align:center; color:#64748b; padding:18px;">Carregando apelidos...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Container for any custom/dynamic unknown parameters -->
<div id="tab-content-outros" class="tab-content-panel" style="display: none;">
    <div id="dynamic-other-params"></div>
</div>
@endsection

@section('scripts')
<script>
    document.addEventListener("DOMContentLoaded", () => {
        loadParameters();
        loadPrecadastroTermsAndSettings();
        loadAiAssistantSettings();
        loadAiAliases();

        document.addEventListener('click', (e) => {
            const pDd = document.getElementById('ia-alias-produto-dd');
            const pInp = document.getElementById('ia-alias-produto-search');
            if (pDd && pInp && !pDd.contains(e.target) && e.target !== pInp) pDd.style.display = 'none';
            const cDd = document.getElementById('ia-alias-parceiro-dd');
            const cInp = document.getElementById('ia-alias-parceiro-search');
            if (cDd && cInp && !cDd.contains(e.target) && e.target !== cInp) cDd.style.display = 'none';
        });
    });

    // Switch between the 4 thematic sections
    function switchParamTab(tabKey) {
        document.querySelectorAll('.param-nav-tab').forEach(b => b.classList.remove('active'));
        document.querySelectorAll('.tab-content-panel').forEach(p => p.style.display = 'none');

        const tabBtn = document.getElementById(`tab-btn-${tabKey}`);
        const tabContent = document.getElementById(`tab-content-${tabKey}`);

        if (tabBtn) tabBtn.classList.add('active');
        if (tabContent) tabContent.style.display = 'block';
    }

    async function loadParameters() {
        try {
            const res = await fetch("{{ url('/api/v1/parametros') }}");
            
            if (res.status === 401 || res.status === 403) {
                window.location.href = "{{ url('/login') }}";
                return;
            }

            const data = await res.json();
            document.getElementById("loading-spinner").style.display = "none";

            if (data.success) {
                const list = data.data;

                // Status da senha do banco Oracle
                const passStatusEl = document.getElementById("sankhya-pass-status");
                if (passStatusEl) {
                    if (data.sankhya_pass_configured) {
                        passStatusEl.innerHTML = '<span style="color: #16a34a; font-weight: 600;">🔒 Senha configurada no sistema. Preencha apenas se desejar alterá-la.</span>';
                    } else {
                        passStatusEl.innerHTML = '<span style="color: #dc2626; font-weight: 600;">⚠️ Nenhuma senha do Oracle informada (ou está com senha padrão). Digite a senha do banco Sankhya acima e clique em Salvar.</span>';
                    }
                }

                // Technical Sankhya keys
                const connectionKeys = [
                    'SANKHYA_CONN_TIPO', 'SANKHYA_DB_HOST', 'SANKHYA_DB_PORT', 
                    'SANKHYA_DB_NAME', 'SANKHYA_DB_USER', 'SANKHYA_DB_PASS',
                    'SANKHYA_SSH_HOST', 'SANKHYA_SSH_PORT', 'SANKHYA_SSH_USER',
                    'SANKHYA_SYNC_AUTO', 'SANKHYA_SYNC_INTERVALO'
                ];

                list.forEach(p => {
                    // Populate technical Oracle fields
                    if (connectionKeys.includes(p.chave)) {
                        if (p.chave === 'SANKHYA_CONN_TIPO') {
                            const el = document.getElementById('sankhya-tipo');
                            if (el) el.value = (p.valor || 'DIRETO').toUpperCase();
                            toggleSshFields();
                        }
                        if (p.chave === 'SANKHYA_DB_HOST') {
                            const el = document.getElementById('sankhya-host');
                            if (el) el.value = p.valor || '';
                        }
                        if (p.chave === 'SANKHYA_DB_PORT') {
                            const el = document.getElementById('sankhya-port');
                            if (el) el.value = p.valor || '1521';
                        }
                        if (p.chave === 'SANKHYA_DB_NAME') {
                            const el = document.getElementById('sankhya-name');
                            if (el) el.value = p.valor || '';
                        }
                        if (p.chave === 'SANKHYA_DB_USER') {
                            const el = document.getElementById('sankhya-user');
                            if (el) el.value = p.valor || '';
                        }
                        if (p.chave === 'SANKHYA_SSH_HOST') {
                            const el = document.getElementById('sankhya-ssh-host');
                            if (el) el.value = p.valor || '';
                        }
                        if (p.chave === 'SANKHYA_SSH_PORT') {
                            const el = document.getElementById('sankhya-ssh-port');
                            if (el) el.value = p.valor || '22';
                        }
                        if (p.chave === 'SANKHYA_SSH_USER') {
                            const el = document.getElementById('sankhya-ssh-user');
                            if (el) el.value = p.valor || '';
                        }
                        if (p.chave === 'SANKHYA_SYNC_AUTO') {
                            const el = document.getElementById('sankhya-auto');
                            const isAuto = p.valor === 'true' || p.valor === '1' || p.valor === 1;
                            if (el) el.value = isAuto ? 'true' : 'false';
                            toggleAutoSyncInterval();
                        }
                        if (p.chave === 'SANKHYA_SYNC_INTERVALO') {
                            const el = document.getElementById('sankhya-intervalo');
                            if (el) el.value = p.valor || 'DIARIO';
                        }
                        return;
                    }

                    // Populate pre-rendered thematic inputs
                    const inputEl = document.getElementById(`val-${p.chave}`);
                    if (inputEl) {
                        const safeVal = p.valor !== null && p.valor !== undefined ? p.valor : '';
                        inputEl.value = safeVal;
                    }
                });
            } else {
                showToast("Erro ao carregar parâmetros: " + (data.error || 'Erro desconhecido'), "error");
            }
        } catch (e) {
            console.error(e);
            document.getElementById("loading-spinner").style.display = "none";
            showToast("Erro de conexão ao carregar parâmetros.", "error");
        }
    }

    async function saveTabParameters(tabId, btnEl) {
        const panel = document.getElementById(`tab-content-${tabId}`);
        if (!panel) return;

        const inputs = panel.querySelectorAll('input[id^="val-"], select[id^="val-"]');
        if (inputs.length === 0) return;

        const originalText = btnEl ? btnEl.innerHTML : '';
        if (btnEl) {
            btnEl.innerHTML = '<span style="display:inline-block; animation:spin 1s linear infinite; margin-right:6px;">⏳</span> Salvando alterações...';
            btnEl.disabled = true;
        }

        try {
            const promises = [];
            inputs.forEach(input => {
                const chave = input.id.replace('val-', '');
                const val = input.value;
                promises.push(
                    fetch(`{{ url('/api/v1/parametros') }}/${chave}`, {
                        method: "PATCH",
                        headers: {
                            "Content-Type": "application/json",
                            "Accept": "application/json",
                            "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                        },
                        body: JSON.stringify({ valor: val })
                    }).then(async r => {
                        const json = await r.json().catch(() => ({}));
                        return { ok: r.ok, status: r.status, chave, data: json };
                    })
                );
            });

            const results = await Promise.all(promises);
            const failed = results.filter(r => !r.ok);
            if (failed.length === 0) {
                showToast("Todas as alterações da aba foram salvas com sucesso!", "success");
            } else {
                const msgs = failed.map(f => `${f.chave}: ${f.data.message || f.data.error || 'Erro ' + f.status}`).join(' | ');
                showToast(`Atenção: ${failed.length} parâmetro(s) falharam ao salvar: ${msgs}`, "error");
            }
        } catch (e) {
            console.error(e);
            showToast("Erro de comunicação ao salvar parâmetros.", "error");
        } finally {
            if (btnEl) {
                btnEl.innerHTML = originalText;
                btnEl.disabled = false;
            }
        }
    }

    async function saveParameter(chave, btnEl) {
        const inputEl = document.getElementById(`val-${chave}`);
        if (!inputEl) return;

        const val = inputEl.value;
        const originalText = btnEl ? btnEl.innerText : 'Salvar';
        if (btnEl) {
            btnEl.innerText = "Salvando...";
            btnEl.disabled = true;
        }

        try {
            const res = await fetch(`{{ url('/api/v1/parametros') }}/${chave}`, {
                method: "PATCH",
                headers: {
                    "Content-Type": "application/json",
                    "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify({ valor: val })
            });

            const data = await res.json();
            if (data.success) {
                showToast(`Parâmetro atualizado com sucesso!`, "success");
            } else {
                showToast("Erro ao salvar: " + (data.message || data.error), "error");
            }
        } catch (e) {
            showToast("Erro de comunicação ao salvar parâmetro.", "error");
        } finally {
            if (btnEl) {
                btnEl.innerText = originalText;
                btnEl.disabled = false;
            }
        }
    }

    function toggleSshFields() {
        const tipo = document.getElementById("sankhya-tipo").value;
        const container = document.getElementById("ssh-fields-container");
        const note = document.getElementById("sankhya-host-note");
        
        if (tipo === 'SSH_TUNNEL') {
            container.style.display = "block";
            note.innerText = "Utilize '127.0.0.1' pois a conexão será tunelada localmente.";
        } else {
            container.style.display = "none";
            note.innerText = "Utilize o endereço IP ou Host real do servidor Oracle.";
        }
    }

    function toggleAutoSyncInterval() {
        const auto = document.getElementById("sankhya-auto").value;
        const container = document.getElementById("sync-interval-container");
        if (auto === 'true') {
            container.style.display = "block";
        } else {
            container.style.display = "none";
        }
    }

    function togglePassVisibility() {
        const input = document.getElementById("sankhya-pass");
        if (input.type === "password") {
            input.type = "text";
        } else {
            input.type = "password";
        }
    }

    async function saveSankhyaConfig(e) {
        e.preventDefault();
        const btn = document.getElementById("btn-save-sankhya");
        const originalText = btn.innerText;
        btn.innerText = "Salvando...";
        btn.disabled = true;

        const payload = {
            tipo: document.getElementById("sankhya-tipo").value,
            host: document.getElementById("sankhya-host").value,
            port: document.getElementById("sankhya-port").value,
            name: document.getElementById("sankhya-name").value,
            user: document.getElementById("sankhya-user").value,
            pass: document.getElementById("sankhya-pass").value || null,
            ssh_host: document.getElementById("sankhya-ssh-host").value || null,
            ssh_port: document.getElementById("sankhya-ssh-port").value || null,
            ssh_user: document.getElementById("sankhya-ssh-user").value || null,
            auto_sync: document.getElementById("sankhya-auto").value === 'true' ? 1 : 0,
            intervalo: document.getElementById("sankhya-intervalo").value,
        };

        try {
            const res = await fetch("{{ url('/api/v1/parametros/sankhya/conexao') }}", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify(payload)
            });

            const data = await res.json();
            if (data.success) {
                showToast("Conectividade do Sankhya salva com sucesso!", "success");
                document.getElementById("sankhya-pass").value = "";
                loadParameters();
            } else {
                showToast("Erro ao salvar: " + (data.message || data.error), "error");
            }
        } catch(err) {
            showToast("Erro de rede ao salvar configurações do Sankhya.", "error");
        } finally {
            btn.innerText = originalText;
            btn.disabled = false;
        }
    }

    async function testConnection() {
        const btn = document.getElementById("btn-test-conn");
        const originalText = btn.innerHTML;
        btn.innerHTML = "<span>Testando...</span>";
        btn.disabled = true;

        try {
            const res = await fetch("{{ url('/api/v1/parametros/sankhya/testar') }}", {
                method: "POST",
                headers: {
                    "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                }
            });
            const data = await res.json();
            if (data.success) {
                showToast("Conexão bem-sucedida! " + data.message, "success");
                document.getElementById("erp-status-dot").style.backgroundColor = "#10b981";
                document.getElementById("erp-status-title").innerText = "Conectado ao ERP Sankhya (Banco Oracle)";
            } else {
                showToast("Falha na conexão: " + data.message, "error");
                document.getElementById("erp-status-dot").style.backgroundColor = "#ef4444";
                document.getElementById("erp-status-title").innerText = "Falha ao conectar com o ERP Sankhya";
            }
        } catch(err) {
            showToast("Erro de rede ao testar conexão.", "error");
        } finally {
            btn.innerHTML = originalText;
            btn.disabled = false;
        }
    }

    function syncCatalog() {
        appConfirmModal({
            title: "Sincronizar Catálogo com Sankhya",
            message: "Esta ação importará e atualizará Clientes, Produtos, Vendedores e Tabelas de Preço do banco Oracle do Sankhya. Deseja iniciar agora?",
            confirmText: "Sincronizar Agora",
            cancelText: "Cancelar",
            isDanger: false,
            onConfirm: async () => {
                const btn = document.getElementById("btn-sync-catalog");
                const originalHtml = btn.innerHTML;
                btn.innerHTML = "<span>Sincronizando...</span>";
                btn.disabled = true;

                try {
                    const res = await fetch("{{ url('/api/v1/parametros/sankhya/sincronizar') }}", {
                        method: "POST",
                        headers: {
                            "Accept": "application/json",
                            "Content-Type": "application/json",
                            "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                        }
                    });

                    const rawText = await res.text();
                    let data;
                    try {
                        data = JSON.parse(rawText);
                    } catch (e) {
                        throw new Error("Resposta inesperada do servidor: " + rawText.substring(0, 150));
                    }

                    if (data.success) {
                        showToast(data.message, "success");
                        const lastSyncEl = document.getElementById("erp-last-sync-text");
                        if (lastSyncEl) {
                            lastSyncEl.innerText = "Conectado · Sincronizado agora mesmo com sucesso!";
                        }
                    } else {
                        showToast(data.message || data.error || "Falha na sincronização.", "error");
                    }
                } catch(err) {
                    console.error("Sync error:", err);
                    showToast("Erro durante a sincronização: " + err.message, "error");
                } finally {
                    btn.innerHTML = originalHtml;
                    btn.disabled = false;
                }
            }
        });
    }

    function syncPricesOnly() {
        const btn = document.getElementById("btn-sync-prices");
        const originalHtml = btn.innerHTML;
        btn.innerHTML = "<span>Sincronizando Preços...</span>";
        btn.disabled = true;

        fetch("{{ url('/api/v1/parametros/sankhya/sincronizar-precos') }}", {
            method: "POST",
            headers: {
                "Accept": "application/json",
                "Content-Type": "application/json",
                "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]').getAttribute('content')
            }
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                showToast(data.message, "success");
            } else {
                showToast(data.error || data.message || "Falha ao sincronizar preços.", "error");
            }
        })
        .catch(err => {
            showToast("Erro ao sincronizar preços: " + err.message, "error");
        })
        .finally(() => {
            btn.innerHTML = originalHtml;
            btn.disabled = false;
        });
    }

    let termVersionsCache = [];
    let termSuggestions = { minor: 'v1.1', major: 'v2.0' };
    let docsConfigEditorState = { PJ: [], PF: [], PRODUTOR_RURAL: [] };

    async function loadPrecadastroTermsAndSettings() {
        try {
            const res = await fetch("{{ url('/api/v1/precadastros/termos') }}");
            const json = await res.json();
            if (!json.success) return;
            const d = json.data;
            termVersionsCache = d.termos || [];
            termSuggestions = {
                minor: d.sugestao_minor || 'v1.1',
                major: d.sugestao_major || 'v2.0'
            };
            document.getElementById('lbl-sug-minor').innerText = termSuggestions.minor;
            document.getElementById('lbl-sug-major').innerText = termSuggestions.major;

            const v = d.vigente;
            if (v) {
                document.getElementById('term-active-badge').innerText = `Vigente: ${v.versao}`;
                document.getElementById('term-current-summary').innerHTML = `
                    <strong>Versão Vigente:</strong> ${escapeHtml(v.versao)} — <strong>${escapeHtml(v.titulo)}</strong><br>
                    <span>Publicada em ${v.publicado_em ? new Date(v.publicado_em).toLocaleString('pt-BR') : '-'} • Aceites vinculados: <strong>${v.aceites_count || 0}</strong></span><br>
                    <small style="color:#64748b; word-break:break-all;">Hash SHA-256: ${escapeHtml(v.hash_sha256)}</small>
                `;
                prepareNewTermVersion('minor', v);
            }

            renderTermHistoryTable();

            const cfg = d.configuracoes || {};
            document.getElementById('pc-cfg-modulo-ativo').value = cfg.modulo_ativo ? '1' : '0';
            document.getElementById('pc-cfg-bloquear-cot').value = cfg.bloquear_cotacao_sem_codparc ? '1' : '0';
            document.getElementById('pc-cfg-webhook-url').value = cfg.webhook_whatsapp_url || '';
            document.getElementById('pc-cfg-webhook-token').value = cfg.webhook_whatsapp_token || '';
            docsConfigEditorState = cfg.docs_config || { PJ: [], PF: [], PRODUTOR_RURAL: [] };
            renderDocsConfigEditor();
        } catch (e) {}
    }

    function escapeHtmlParam(s) {
        return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    function prepareNewTermVersion(mode, baseObj = null) {
        const base = baseObj || termVersionsCache.find(t => t.ativo) || termVersionsCache[0];
        document.getElementById('term-new-versao').value = mode === 'major' ? termSuggestions.major : termSuggestions.minor;
        if (base) {
            document.getElementById('term-new-titulo').value = base.titulo || '';
            document.getElementById('term-new-conteudo').value = mode === 'major' ? '' : (base.conteudo || '');
            document.getElementById('term-new-checkbox').value = base.texto_checkbox || 'Li e estou de acordo com as declarações acima.';
        }
        document.getElementById('term-new-motivo').value = '';
        updateTermLivePreview();
    }

    function useTermAsBase(id) {
        const found = termVersionsCache.find(t => t.id === id);
        if (!found) return;
        document.getElementById('term-new-versao').value = termSuggestions.minor;
        document.getElementById('term-new-titulo').value = found.titulo || '';
        document.getElementById('term-new-conteudo').value = found.conteudo || '';
        document.getElementById('term-new-checkbox').value = found.texto_checkbox || '';
        document.getElementById('term-new-motivo').value = `Baseado na versão ${found.versao}`;
        updateTermLivePreview();
        showToast(`Texto da versão ${found.versao} carregado no editor.`, 'info');
    }

    function updateTermLivePreview() {
        document.getElementById('prev-term-versao').innerText = document.getElementById('term-new-versao').value || 'v?';
        document.getElementById('prev-term-titulo').innerText = document.getElementById('term-new-titulo').value || '';
        document.getElementById('prev-term-conteudo').innerText = document.getElementById('term-new-conteudo').value || '';
        document.getElementById('prev-term-checkbox').innerText = document.getElementById('term-new-checkbox').value || '';
    }

    function renderTermHistoryTable() {
        const tbody = document.getElementById('term-history-tbody');
        if (!tbody) return;
        tbody.innerHTML = termVersionsCache.map(t => `
            <tr>
                <td><strong>${escapeHtmlParam(t.versao)}</strong></td>
                <td>${t.ativo ? '<span style="background:#dcfce7; color:#166534; padding:2px 8px; border-radius:999px; font-weight:700; font-size:11px;">VIGENTE</span>' : '<span style="background:#f1f5f9; color:#64748b; padding:2px 8px; border-radius:999px; font-size:11px;">Arquivada</span>'}</td>
                <td><strong>${t.aceites_count || 0}</strong></td>
                <td>
                    <div>${escapeHtmlParam(t.motivo_alteracao || '-')}</div>
                    <small style="color:#64748b;">${escapeHtmlParam(t.criador?.nome || 'Sistema')} • ${t.publicado_em ? new Date(t.publicado_em).toLocaleString('pt-BR') : '-'}</small>
                </td>
                <td><small style="font-family:monospace;">${escapeHtmlParam((t.hash_sha256 || '').slice(0, 14))}...</small></td>
                <td style="text-align:center; white-space:nowrap;">
                    <button type="button" class="btn btn-outline" style="padding:4px 8px; font-size:11px;" onclick="useTermAsBase(${t.id})">Usar como base</button>
                </td>
            </tr>
        `).join('');
    }

    async function publishNewTermVersion(e) {
        e.preventDefault();
        const btn = document.getElementById('btn-publish-term');
        btn.disabled = true;
        try {
            const payload = {
                versao: document.getElementById('term-new-versao').value.trim(),
                titulo: document.getElementById('term-new-titulo').value.trim(),
                conteudo: document.getElementById('term-new-conteudo').value.trim(),
                texto_checkbox: document.getElementById('term-new-checkbox').value.trim(),
                motivo_alteracao: document.getElementById('term-new-motivo').value.trim(),
            };
            const res = await fetch("{{ url('/api/v1/precadastros/termos') }}", {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify(payload)
            });
            const json = await res.json();
            showToast(json.message || 'Versão publicada.', json.success ? 'success' : 'error');
            if (json.success) {
                await loadPrecadastroTermsAndSettings();
            }
        } finally {
            btn.disabled = false;
        }
    }

    function renderDocsConfigEditor() {
        const root = document.getElementById('pc-docs-editor-root');
        if (!root) return;
        const labels = { PJ: 'Pessoa Jurídica (PJ)', PF: 'Pessoa Física (PF)', PRODUTOR_RURAL: 'Produtor Rural' };
        root.innerHTML = ['PJ', 'PF', 'PRODUTOR_RURAL'].map(tipo => {
            const list = docsConfigEditorState[tipo] || [];
            return `
                <div style="border:1px solid #e2e8f0; border-radius:10px; padding:10px; background:#f8fafc;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                        <strong style="font-size:12.5px;">${labels[tipo]}</strong>
                        <button type="button" class="btn btn-outline" style="padding:2px 8px; font-size:11px;" onclick="addDocOption('${tipo}')">+ Opção</button>
                    </div>
                    ${list.map((doc, idx) => `
                        <div style="background:#fff; border:1px solid #e2e8f0; border-radius:8px; padding:6px; margin-bottom:6px; font-size:11.5px;">
                            <input type="text" class="form-control" value="${escapeHtmlParam(doc.label)}" onchange="docsConfigEditorState['${tipo}'][${idx}].label = this.value" placeholder="Nome do documento" style="font-size:12px; padding:4px 6px; margin-bottom:4px;">
                            <div style="display:flex; justify-content:space-between; align-items:center;">
                                <label style="display:flex; align-items:center; gap:4px; cursor:pointer;">
                                    <input type="checkbox" ${doc.obrigatorio ? 'checked' : ''} onchange="docsConfigEditorState['${tipo}'][${idx}].obrigatorio = this.checked"> Obrigatório
                                </label>
                                <button type="button" style="background:none; border:none; color:#dc2626; cursor:pointer; font-size:11px;" onclick="removeDocOption('${tipo}', ${idx})">Remover</button>
                            </div>
                        </div>
                    `).join('')}
                </div>
            `;
        }).join('');
    }

    function addDocOption(tipo) {
        const n = (docsConfigEditorState[tipo] || []).length + 1;
        docsConfigEditorState[tipo].push({
            codigo: `doc_extra_${n}_${Date.now().toString().slice(-4)}`,
            label: 'Novo Documento',
            obrigatorio: false
        });
        renderDocsConfigEditor();
    }

    function removeDocOption(tipo, idx) {
        if ((docsConfigEditorState[tipo] || []).length <= 1) {
            showToast('Mantenha pelo menos 1 opção de documento.', 'warning');
            return;
        }
        docsConfigEditorState[tipo].splice(idx, 1);
        renderDocsConfigEditor();
    }

    async function savePrecadastroSettings() {
        const btn = document.getElementById('btn-save-pc-cfg');
        btn.disabled = true;
        try {
            const payload = {
                modulo_ativo: document.getElementById('pc-cfg-modulo-ativo').value === '1',
                bloquear_cotacao_sem_codparc: document.getElementById('pc-cfg-bloquear-cot').value === '1',
                webhook_whatsapp_url: document.getElementById('pc-cfg-webhook-url').value.trim(),
                webhook_whatsapp_token: document.getElementById('pc-cfg-webhook-token').value.trim(),
                docs_config: docsConfigEditorState,
            };
            const res = await fetch("{{ url('/api/v1/precadastros/configuracoes') }}", {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify(payload)
            });
            const json = await res.json();
            showToast(json.message || 'Configurações salvas.', json.success ? 'success' : 'error');
            if (json.success && json.data?.docs_config) {
                docsConfigEditorState = json.data.docs_config;
                renderDocsConfigEditor();
            }
        } finally {
            btn.disabled = false;
        }
    }

    async function loadAiAssistantSettings() {
        try {
            const res = await fetch("{{ url('/api/v1/assistente-ia/configuracoes') }}");
            if (!res.ok) return;
            const json = await res.json();
            if (!json.success || !json.data) return;
            const d = json.data;
            document.getElementById('ia-cfg-ativo').value = d.ativo ? '1' : '0';
            document.getElementById('ia-cfg-limite').value = d.limite_diario_usuario || 60;
            const apAtivoEl = document.getElementById('ia-cfg-apelidos-ativo');
            const apMinEl = document.getElementById('ia-cfg-apelidos-min');
            const apModoEl = document.getElementById('ia-cfg-apelidos-modo');
            if (apAtivoEl) apAtivoEl.value = (d.apelidos_ativo !== false) ? '1' : '0';
            if (apMinEl) apMinEl.value = d.apelidos_min_confirmacoes || 2;
            if (apModoEl && d.apelidos_modo) apModoEl.value = d.apelidos_modo;
            ['texto', 'foto', 'pdf', 'audio'].forEach(tipo => {
                const rt = d.roteamento?.[tipo] || {};
                const provEl = document.getElementById(`ia-rt-${tipo}-prov`);
                const modEl = document.getElementById(`ia-rt-${tipo}-mod`);
                if (provEl && rt.provedor) provEl.value = rt.provedor;
                if (modEl && rt.modelo) modEl.value = rt.modelo;
            });
            ['gemini', 'openai', 'claude'].forEach(p => {
                const st = document.getElementById(`ia-key-status-${p}`);
                if (st) {
                    const ok = Boolean(d.chaves_configuradas?.[p]);
                    st.innerText = ok ? 'Configurada' : 'Não configurada';
                    st.style.color = ok ? '#059669' : '#94a3b8';
                }
            });
        } catch (e) {}
    }

    async function saveAiAssistantSettings() {
        const btn = document.getElementById('btn-save-ia-cfg');
        btn.disabled = true;
        try {
            const payload = {
                ativo: document.getElementById('ia-cfg-ativo').value === '1',
                limite_diario_usuario: parseInt(document.getElementById('ia-cfg-limite').value, 10) || 60,
                apelidos_ativo: document.getElementById('ia-cfg-apelidos-ativo').value === '1',
                apelidos_min_confirmacoes: parseInt(document.getElementById('ia-cfg-apelidos-min').value, 10) || 2,
                apelidos_modo: document.getElementById('ia-cfg-apelidos-modo').value,
                roteamento: {
                    texto: { provedor: document.getElementById('ia-rt-texto-prov').value, modelo: document.getElementById('ia-rt-texto-mod').value.trim() || 'gemini-3.5-flash-lite' },
                    foto: { provedor: document.getElementById('ia-rt-foto-prov').value, modelo: document.getElementById('ia-rt-foto-mod').value.trim() || 'gemini-3.5-flash-lite' },
                    pdf: { provedor: document.getElementById('ia-rt-pdf-prov').value, modelo: document.getElementById('ia-rt-pdf-mod').value.trim() || 'gemini-3.5-flash-lite' },
                    audio: { provedor: document.getElementById('ia-rt-audio-prov').value, modelo: document.getElementById('ia-rt-audio-mod').value.trim() || 'gemini-3.5-flash-lite' },
                },
                chaves: {
                    gemini: document.getElementById('ia-key-gemini').value.trim(),
                    openai: document.getElementById('ia-key-openai').value.trim(),
                    claude: document.getElementById('ia-key-claude').value.trim(),
                }
            };
            const res = await fetch("{{ url('/api/v1/assistente-ia/configuracoes') }}", {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify(payload)
            });
            const json = await res.json();
            showToast(json.message || 'Configurações salvas.', json.success ? 'success' : 'error');
            if (json.success) {
                ['gemini', 'openai', 'claude'].forEach(p => {
                    document.getElementById(`ia-key-${p}`).value = '';
                });
                loadAiAssistantSettings();
            }
        } finally {
            btn.disabled = false;
        }
    }

    async function testAiProvider(provedor) {
        const keyInput = document.getElementById(`ia-key-${provedor}`);
        const modFallback = provedor === 'gemini' ? 'gemini-3.5-flash-lite' : (provedor === 'openai' ? 'gpt-4o-mini' : 'claude-sonnet-4-5');
        let modeloEscolhido = '';
        for (const tipo of ['texto', 'foto', 'pdf', 'audio']) {
            const pEl = document.getElementById(`ia-rt-${tipo}-prov`);
            const mEl = document.getElementById(`ia-rt-${tipo}-mod`);
            if (pEl && mEl && pEl.value === provedor && mEl.value.trim() !== '') {
                modeloEscolhido = mEl.value.trim();
                break;
            }
        }
        const modDefault = modeloEscolhido || modFallback;
        try {
            const res = await fetch("{{ url('/api/v1/assistente-ia/testar-provedor') }}", {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify({
                    provedor,
                    modelo: modDefault,
                    api_key: keyInput ? keyInput.value.trim() : ''
                })
            });
            const json = await res.json();
            showToast(json.message || 'Teste finalizado.', json.success ? 'success' : 'error');
        } catch (e) {
            showToast('Erro de conexão ao testar provedor.', 'error');
        }
    }

    let iaAliasFilterTimer = null;
    let iaAliasProdTimer = null;
    let iaAliasParcTimer = null;

    function iaEsc(s) {
        return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function debounceLoadAiAliases() {
        clearTimeout(iaAliasFilterTimer);
        iaAliasFilterTimer = setTimeout(loadAiAliases, 240);
    }

    async function loadAiAliases() {
        const tbody = document.getElementById('ia-aliases-tbody');
        if (!tbody) return;
        const search = document.getElementById('ia-alias-filter-search')?.value.trim() || '';
        const origem = document.getElementById('ia-alias-filter-origem')?.value || '';
        const escopo = document.getElementById('ia-alias-filter-escopo')?.value || '';
        try {
            const qs = new URLSearchParams({ search, origem, escopo }).toString();
            const res = await fetch(`{{ url('/api/v1/assistente-ia/apelidos') }}?${qs}`);
            if (!res.ok) {
                tbody.innerHTML = '<tr><td colspan="6" style="text-align:center; color:#94a3b8; padding:16px;">Acesso restrito ou erro ao carregar.</td></tr>';
                return;
            }
            const json = await res.json();
            const rows = json.data || [];
            if (rows.length === 0) {
                tbody.innerHTML = '<tr><td colspan="6" style="text-align:center; color:#64748b; padding:18px;">Nenhum apelido cadastrado ou aprendido ainda.</td></tr>';
                return;
            }
            tbody.innerHTML = rows.map(a => {
                const prodTxt = a.produto ? `[${iaEsc(a.produto.codigo_sankhya)}] ${iaEsc(a.produto.descricao)}` : `#${a.produto_id}`;
                const escTxt = a.parceiro ? `Cliente: ${iaEsc(a.parceiro.razao_social)}` : 'Global';
                const origBadge = a.origem === 'MANUAL'
                    ? '<span style="background:#dbeafe; color:#1e40af; padding:2px 8px; border-radius:999px; font-size:11px; font-weight:700;">Manual</span>'
                    : '<span style="background:#d1fae5; color:#065f46; padding:2px 8px; border-radius:999px; font-size:11px; font-weight:700;">Automático</span>';
                return `
                    <tr>
                        <td><strong>${iaEsc(a.termo_original)}</strong><div style="font-size:10.5px; color:#64748b;">norm: ${iaEsc(a.termo_normalizado)}</div></td>
                        <td>${prodTxt}</td>
                        <td>${escTxt}</td>
                        <td>${origBadge}</td>
                        <td style="text-align:center; font-weight:700;">${a.vezes_confirmado}×</td>
                        <td style="text-align:center;">
                            <button type="button" class="btn btn-outline" style="padding:3px 9px; font-size:11px; color:#dc2626; border-color:#fecaca;" onclick="deleteAiAlias(${a.id})">Excluir</button>
                        </td>
                    </tr>
                `;
            }).join('');
        } catch (e) {
            tbody.innerHTML = '<tr><td colspan="6" style="text-align:center; color:#dc2626; padding:16px;">Erro de conexão ao carregar apelidos.</td></tr>';
        }
    }

    function searchAliasProducts(q) {
        clearTimeout(iaAliasProdTimer);
        document.getElementById('ia-alias-produto-id').value = '';
        const dd = document.getElementById('ia-alias-produto-dd');
        iaAliasProdTimer = setTimeout(async () => {
            try {
                const res = await fetch(`{{ url('/api/v1/produtos') }}?search=${encodeURIComponent((q || '').trim())}&limit=15`);
                const json = await res.json();
                const list = json.data || [];
                if (list.length === 0) {
                    dd.innerHTML = '<div style="padding:8px 10px; font-size:12px; color:#94a3b8;">Nenhum produto encontrado.</div>';
                } else {
                    dd.innerHTML = list.map(p => `
                        <div style="padding:8px 10px; font-size:12px; border-bottom:1px solid #f1f5f9; cursor:pointer;"
                             onmouseover="this.style.background='#f0f9ff'" onmouseout="this.style.background='#fff'"
                             onclick="pickAliasProduct(${p.id}, '[${iaEsc(p.codigo_sankhya)}] ${iaEsc(p.descricao).replace(/'/g, '')}')">
                            <strong>[${iaEsc(p.codigo_sankhya)}]</strong> ${iaEsc(p.descricao)}
                        </div>
                    `).join('');
                }
                dd.style.display = 'block';
            } catch (e) {}
        }, 220);
    }

    function pickAliasProduct(id, label) {
        document.getElementById('ia-alias-produto-id').value = id;
        document.getElementById('ia-alias-produto-search').value = label;
        document.getElementById('ia-alias-produto-dd').style.display = 'none';
    }

    function searchAliasPartners(q) {
        clearTimeout(iaAliasParcTimer);
        if (!String(q || '').trim()) {
            document.getElementById('ia-alias-parceiro-id').value = '';
        }
        const dd = document.getElementById('ia-alias-parceiro-dd');
        iaAliasParcTimer = setTimeout(async () => {
            try {
                const res = await fetch(`{{ url('/api/v1/clientes') }}?search=${encodeURIComponent((q || '').trim())}&status=ativo&limit=15`);
                const json = await res.json();
                const list = json.data || [];
                const globalOpt = `<div style="padding:8px 10px; font-size:12px; font-weight:700; color:#065f46; border-bottom:1px solid #e2e8f0; cursor:pointer;" onclick="pickAliasPartner('', 'Global (todos os clientes)')">🌐 Global (todos os clientes)</div>`;
                dd.innerHTML = globalOpt + list.map(c => `
                    <div style="padding:8px 10px; font-size:12px; border-bottom:1px solid #f1f5f9; cursor:pointer;"
                         onmouseover="this.style.background='#f0f9ff'" onmouseout="this.style.background='#fff'"
                         onclick="pickAliasPartner(${c.id}, '${iaEsc(c.razao_social).replace(/'/g, '')}')">
                        ${iaEsc(c.razao_social)}
                    </div>
                `).join('');
                dd.style.display = 'block';
            } catch (e) {}
        }, 220);
    }

    function pickAliasPartner(id, label) {
        document.getElementById('ia-alias-parceiro-id').value = id;
        document.getElementById('ia-alias-parceiro-search').value = id ? label : '';
        document.getElementById('ia-alias-parceiro-dd').style.display = 'none';
    }

    async function createManualAiAlias() {
        const termo = document.getElementById('ia-alias-termo').value.trim();
        const produtoId = parseInt(document.getElementById('ia-alias-produto-id').value, 10);
        const parceiroRaw = document.getElementById('ia-alias-parceiro-id').value;
        const parceiroId = parceiroRaw ? parseInt(parceiroRaw, 10) : null;

        if (termo.length < 3) {
            showToast('Informe um termo com pelo menos 3 caracteres.', 'warning');
            return;
        }
        if (!produtoId) {
            showToast('Selecione um produto na lista de busca.', 'warning');
            return;
        }

        const btn = document.getElementById('btn-add-ia-alias');
        btn.disabled = true;
        try {
            const res = await fetch("{{ url('/api/v1/assistente-ia/apelidos') }}", {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify({ termo, produto_id: produtoId, parceiro_id: parceiroId })
            });
            const json = await res.json();
            showToast(json.message || 'Operação concluída.', json.success ? 'success' : 'error');
            if (json.success) {
                document.getElementById('ia-alias-termo').value = '';
                document.getElementById('ia-alias-produto-id').value = '';
                document.getElementById('ia-alias-produto-search').value = '';
                document.getElementById('ia-alias-parceiro-id').value = '';
                document.getElementById('ia-alias-parceiro-search').value = '';
                loadAiAliases();
            }
        } finally {
            btn.disabled = false;
        }
    }

    async function deleteAiAlias(aliasId) {
        if (!confirm('Deseja realmente remover este apelido do dicionário da IA?')) return;
        try {
            const res = await fetch(`{{ url('/api/v1/assistente-ia/apelidos') }}/${aliasId}`, {
                method: 'DELETE',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                }
            });
            const json = await res.json();
            showToast(json.message || 'Operação concluída.', json.success ? 'success' : 'error');
            if (json.success) loadAiAliases();
        } catch (e) {
            showToast('Erro de conexão ao remover apelido.', 'error');
        }
    }
</script>
@endsection
