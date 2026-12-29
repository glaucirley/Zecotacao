@extends('layouts.app')

@section('page_title', 'Análise de Pré-Cadastro #' . $precadastroId)

@section('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
<style>
    .det-grid { display: grid; grid-template-columns: 1.2fr 1fr; gap: 18px; }
    @media (max-width: 960px) { .det-grid { grid-template-columns: 1fr; } }
    .cmp-row { display: grid; grid-template-columns: 140px 1fr 1fr; gap: 8px; padding: 7px 0; border-bottom: 1px solid #f1f5f9; font-size: 13px; }
    .cmp-diff { background: #fffbeb; }
    .risk-box { padding: 10px 12px; border-radius: 10px; margin-bottom: 8px; font-size: 12.5px; }
    .risk-ALTO { background: #fee2e2; border: 1px solid #fca5a5; color: #991b1b; }
    .risk-MEDIO { background: #fef3c7; border: 1px solid #fcd34d; color: #92400e; }
    .risk-INFO { background: #eff6ff; border: 1px solid #bfdbfe; color: #1e40af; }
    #antifraud-map { height: 240px; border-radius: 12px; border: 1px solid #e2e8f0; margin-top: 10px; z-index: 1; }
    .credit-meter-track { width: 100%; height: 10px; border-radius: 999px; background: #e2e8f0; overflow: hidden; margin: 8px 0; }
    .credit-meter-fill { height: 100%; border-radius: 999px; transition: width 0.3s ease; }
    .credit-kv-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; margin: 10px 0; font-size: 12.5px; }
    .credit-kv-item { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 8px 10px; }
    .credit-factor { padding: 8px 10px; border-radius: 8px; margin-bottom: 6px; font-size: 12px; }
    .cf-positivo { background: #f0fdf4; border: 1px solid #bbf7d0; color: #166534; }
    .cf-atencao { background: #fffbeb; border: 1px solid #fde68a; color: #92400e; }
    .cf-negativo { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; }
    .cf-info { background: #eff6ff; border: 1px solid #bfdbfe; color: #1e40af; }
</style>
@endsection

@section('content')
<div id="detail-root">
    <div class="card" style="text-align:center; padding:36px; color:#64748b;">Carregando dossiê completo do pré-cadastro...</div>
</div>
@endsection

@section('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<script>
    const API_URL = "{{ url('/api/v1') }}";
    const PRECADASTRO_ID = {{ (int) $precadastroId }};
    const CURRENT_USER_ID = {{ (int) auth()->id() }};
    const CSRF = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    let metaCache = { tabelas_preco: [], vendedores: [] };

    document.addEventListener('DOMContentLoaded', async () => {
        await loadMeta();
        await loadDetail();
    });

    async function loadMeta() {
        try {
            const res = await fetch(`${API_URL}/precadastros/meta`);
            const json = await res.json();
            if (json.success) metaCache = json.data;
        } catch (e) {}
    }

    async function loadDetail() {
        const res = await fetch(`${API_URL}/precadastros/${PRECADASTRO_ID}`);
        const json = await res.json();
        const root = document.getElementById('detail-root');
        if (!json.success) {
            root.innerHTML = `<div class="card" style="color:#b91c1c;">${escapeHtml(json.message || 'Erro ao carregar.')}</div>`;
            return;
        }

        const p = json.data;
        const receita = p.snapshot_receita || {};
        const aceite = p.ultimo_aceite || null;
        const credito = p.ultima_analise_credito || null;
        const repCheckin = (p.checkins_representante && p.checkins_representante[0]) || null;
        const isSelfCreated = p.criado_por_id === CURRENT_USER_ID;
        const hasHighRisk = aceite && aceite.nivel_alerta === 'ALTO';
        const needsPhoneConf = hasHighRisk && !p.confirmacao_telefonica_em;
        const canDecide = !isSelfCreated && p.status === 'CLIENTE_CONFIRMOU';
        const canReprocess = ['APROVADO', 'ERRO_INTEGRACAO', 'INTEGRANDO'].includes(p.status);
        window._currentPrecadastro = p;

        let sankhyaBannerHtml = '';
        if (p.status === 'INTEGRADO') {
            const modoLbl = p.integracao_modo === 'SIMULADO'
                ? 'Modo Simulado'
                : (p.integracao_modo === 'MANUAL_CODPARC' ? 'Vínculo Manual' : 'Procedure Oracle');
            sankhyaBannerHtml = `
                <div class="card" style="background:#f0fdf4; border:2px solid #16a34a; color:#166534; margin-bottom:16px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
                        <div>
                            <strong style="font-size:15px;">✓ Integrado ao Sankhya — CODPARC #${escapeHtml(p.codigo_sankhya_gerado || '-')}</strong>
                            <div style="font-size:12.5px; margin-top:3px;">
                                Origem: <strong>${escapeHtml(modoLbl)}</strong> • Integrado em ${p.integrado_em ? new Date(p.integrado_em).toLocaleString('pt-BR') : '-'} • Cliente liberado para cotações no Zé.
                            </div>
                        </div>
                    </div>
                </div>
            `;
        } else if (p.status === 'INTEGRANDO') {
            sankhyaBannerHtml = `
                <div class="card" style="background:#eff6ff; border:2px solid #2563eb; color:#1e40af; margin-bottom:16px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
                        <div>
                            <strong>⏳ Integração com o Sankhya em andamento...</strong>
                            <div style="font-size:12.5px; margin-top:3px;">Aguardando retorno da procedure Oracle. Clique em atualizar para checar o status.</div>
                        </div>
                        <button type="button" class="btn btn-outline" onclick="loadDetail()" style="font-size:12px; font-weight:700;">↻ Atualizar Status</button>
                    </div>
                </div>
            `;
        } else if (p.status === 'ERRO_INTEGRACAO') {
            sankhyaBannerHtml = `
                <div class="card" style="background:#fef2f2; border:2px solid #dc2626; color:#991b1b; margin-bottom:16px;">
                    <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:10px;">
                        <div style="flex:1; min-width:240px;">
                            <strong style="font-size:14.5px;">⚠ Falha na Integração com o Sankhya (tentativas: ${p.tentativas_integracao || 0})</strong>
                            <div style="font-size:12.5px; margin-top:4px; word-break:break-word;">${escapeHtml(p.erro_integracao_msg || 'Erro não detalhado.')}</div>
                            <div style="font-size:11.5px; margin-top:4px; opacity:0.85;">Você pode corrigir os campos comerciais abaixo (CODREG, CODTAB, CODTIPPARC, CLASSIFICMS, CODVEND) e reprocessar, ou vincular o CODPARC manualmente.</div>
                        </div>
                        <div style="display:flex; gap:8px; flex-wrap:wrap;">
                            <button type="button" id="btn-reproc-sk" class="btn btn-primary" onclick="reprocessarSankhya()" style="font-size:12px; font-weight:700;">↻ Reprocessar Envio ao Sankhya</button>
                            <button type="button" class="btn btn-outline" onclick="openBindCodparcModal()" style="font-size:12px; font-weight:700;">🔗 Vincular CODPARC Manual</button>
                        </div>
                    </div>
                </div>
            `;
        } else if (p.status === 'APROVADO') {
            sankhyaBannerHtml = `
                <div class="card" style="background:#f8fafc; border:1.5px solid #cbd5e1; color:#0f172a; margin-bottom:16px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
                        <div>
                            <strong>Pré-cadastro Aprovado — Aguardando integração com o Sankhya</strong>
                            <div style="font-size:12.5px; color:#475569; margin-top:2px;">Envie pela integração automática ou cadastre manualmente no Sankhya e vincule o CODPARC abaixo.</div>
                        </div>
                        <div style="display:flex; gap:8px; flex-wrap:wrap;">
                            <button type="button" class="btn btn-outline" onclick="copyDataForSankhya()" style="font-size:12px; font-weight:700;">📋 Copiar dados p/ Sankhya</button>
                            <button type="button" id="btn-reproc-sk" class="btn btn-primary" onclick="reprocessarSankhya()" style="font-size:12px; font-weight:700;">🚀 Enviar p/ Sankhya</button>
                            <button type="button" class="btn btn-outline" onclick="openBindCodparcModal()" style="font-size:12px; font-weight:700;">🔗 Vincular CODPARC Manual</button>
                        </div>
                    </div>
                </div>
            `;
        }

        const fieldsCmp = [
            ['Razão Social', p.razao_social, receita.razao_social],
            ['Nome Fantasia', p.nome_fantasia, receita.nome_fantasia],
            ['CEP', p.cep, receita.cep],
            ['Endereço', `${p.logradouro || ''}, ${p.numero || ''}`, `${receita.logradouro || ''}, ${receita.numero || ''}`],
            ['Bairro', p.bairro, receita.bairro],
            ['Cidade / UF', `${p.cidade || ''}/${p.uf || ''}`, `${receita.cidade || ''}/${receita.uf || ''}`],
            ['Telefone', p.telefone || p.whatsapp, receita.telefone],
            ['E-mail', p.email, receita.email],
        ].map(([lbl, inf, rec]) => {
            const diff = rec && String(inf || '').trim().toLowerCase() !== String(rec || '').trim().toLowerCase();
            return `
                <div class="cmp-row ${diff ? 'cmp-diff' : ''}">
                    <strong style="color:#475569;">${escapeHtml(lbl)}</strong>
                    <div>${escapeHtml(inf || '-')}</div>
                    <div style="color:#64748b;">${escapeHtml(rec || '(Manual / N/D)')}</div>
                </div>
            `;
        }).join('');

        const docsHtml = (p.documentos || []).map(d => `
            <div style="display:flex; justify-content:space-between; align-items:center; padding:8px 10px; border:1px solid #e2e8f0; border-radius:8px; margin-bottom:6px; font-size:13px;">
                <div>
                    <strong>${escapeHtml(d.rotulo_documento || d.tipo_documento)}</strong>
                    <div style="font-size:11.5px; color:#64748b;">${escapeHtml(d.nome_original)} • Enviado por ${escapeHtml(d.enviado_por)}</div>
                </div>
                <a href="${API_URL}/precadastros/${p.id}/documentos/${d.id}/download" target="_blank" class="btn btn-outline" style="padding:5px 10px; font-size:12px; text-decoration:none;">Visualizar</a>
            </div>
        `).join('') || `<p style="color:#64748b; font-size:13px;">Nenhum documento anexado.</p>`;

        const alertasHtml = (aceite && Array.isArray(aceite.alertas_json) && aceite.alertas_json.length > 0)
            ? aceite.alertas_json.map(a => `<div class="risk-box risk-${escapeHtml(a.nivel)}"><strong>[${escapeHtml(a.nivel)}] ${escapeHtml(a.titulo)}</strong><div>${escapeHtml(a.detalhe)}</div></div>`).join('')
            : `<div style="padding:10px; border-radius:8px; background:#dcfce7; color:#166534; font-size:12.5px;">Nenhum alerta antifraude detectado.</div>`;

        const codtabOptions = (metaCache.tabelas_preco || []).map(t =>
            `<option value="${escapeHtml(t.codigo_sankhya)}" ${String(p.codtab || '') === String(t.codigo_sankhya) ? 'selected' : ''}>${escapeHtml(t.codigo_sankhya)} — ${escapeHtml(t.nome_tabela)}</option>`
        ).join('');

        const codvendOptions = (metaCache.vendedores || []).map(v =>
            `<option value="${escapeHtml(v.codigo_sankhya)}" ${String(p.codvend || p.criador?.codigo_sankhya || '') === String(v.codigo_sankhya) ? 'selected' : ''}>${escapeHtml(v.codigo_sankhya)} — ${escapeHtml(v.nome)}</option>`
        ).join('');

        root.innerHTML = `
            ${sankhyaBannerHtml}
            ${p.status === 'NAO_RECONHECIDO' ? `<div class="card" style="background:#fef2f2; border:2px solid #dc2626; color:#991b1b; margin-bottom:16px;"><strong>ALERTA DE SEGURANÇA — CADASTRO NÃO RECONHECIDO:</strong> o destinatário clicou em "Não reconheço este cadastro". Link bloqueado.${p.motivo_devolucao_recusa ? `<div style="margin-top:4px; font-size:12.5px;">Detalhe: ${escapeHtml(p.motivo_devolucao_recusa)}</div>` : ''}</div>` : ''}
            ${isSelfCreated ? `<div class="card" style="background:#fef2f2; border:1px solid #fca5a5; color:#991b1b; margin-bottom:16px;"><strong>Bloqueio de Autoaprovação:</strong> você criou este pré-cadastro e não pode aprovar, devolver ou recusar.</div>` : ''}

            <div class="det-grid">
                <div>
                    <div class="card" style="margin-bottom:18px;">
                        <div class="card-header">
                            <div>
                                <h3 style="margin:0;">${escapeHtml(p.razao_social)}</h3>
                                <span style="font-size:12.5px; color:#64748b;">${escapeHtml(p.tipo_pessoa)} • Doc: ${escapeHtml(p.cpf_cnpj)} • Status: <strong>${escapeHtml(p.status)}</strong></span>
                            </div>
                        </div>
                        <div class="cmp-row" style="font-weight:700; color:#0f172a; background:#f8fafc;">
                            <div>Campo</div>
                            <div>Informado / Cliente</div>
                            <div>Receita Federal</div>
                        </div>
                        ${fieldsCmp}
                    </div>

                    <div class="card" style="margin-bottom:18px;">
                        <h3 style="margin-top:0;">Documentos Anexados</h3>
                        ${docsHtml}
                    </div>

                    <div class="card">
                        <h3 style="margin-top:0;">Histórico de Auditoria</h3>
                        ${(p.historico || []).map(h => `
                            <div style="font-size:12.5px; padding:7px 0; border-bottom:1px solid #f1f5f9;">
                                <strong>${escapeHtml(h.evento)}</strong> — ${escapeHtml(h.descricao || '')}
                                <div style="font-size:11px; color:#94a3b8;">${new Date(h.created_at).toLocaleString('pt-BR')} • IP: ${escapeHtml(h.ip || '-')}</div>
                            </div>
                        `).join('')}
                    </div>
                </div>

                <div>
                    <div class="card" style="margin-bottom:18px;">
                        <h3 style="margin-top:0;">Check-in &amp; Antifraude (Nível: ${escapeHtml(aceite?.nivel_alerta || 'PENDENTE')})</h3>
                        ${aceite ? `
                            <div style="font-size:12.5px; color:#334155; margin-bottom:10px;">
                                <div>
                                    <strong>Termo:</strong> ${escapeHtml(aceite.termo_versao)} em ${new Date(aceite.aceito_em).toLocaleString('pt-BR')}
                                    ${aceite.termo ? ` <button type="button" class="btn btn-outline" style="padding:2px 8px; font-size:11px; margin-left:6px;" onclick="openAcceptedTermModal()">Ver Texto Exato Aceito</button>` : ''}
                                </div>
                                ${aceite.confirmante_nome ? `<div><strong>Confirmado por:</strong> ${escapeHtml(aceite.confirmante_nome)} (CPF: ${escapeHtml(aceite.confirmante_cpf || '-')})</div>` : ''}
                                ${aceite.termo_texto_hash ? `<div style="font-size:11px; color:#64748b; word-break:break-all;"><strong>Hash SHA-256:</strong> ${escapeHtml(aceite.termo_texto_hash)}</div>` : ''}
                                <div><strong>IP Cliente:</strong> ${escapeHtml(aceite.ip || '-')} (${escapeHtml(aceite.ip_cidade || '-')}/${escapeHtml(aceite.ip_uf || '-')}, ISP: ${escapeHtml(aceite.isp || '-')})</div>
                                <div><strong>Fingerprint Cliente:</strong> ${escapeHtml(aceite.fingerprint || '-')}</div>
                                <div><strong>Distância GPS × Endereço:</strong> ${aceite.distancia_km !== null ? aceite.distancia_km + ' km' : 'N/D'}</div>
                                ${repCheckin ? `<div><strong>IP/FP Representante:</strong> ${escapeHtml(repCheckin.ip || '-')} / ${escapeHtml(repCheckin.fingerprint || '-')}</div>` : ''}
                            </div>
                        ` : '<p style="font-size:13px; color:#64748b;">Cliente ainda não realizou aceite via OTP.</p>'}

                        ${alertasHtml}
                        <div id="antifraud-map"></div>

                        ${hasHighRisk ? `
                            <div style="margin-top:12px; padding:12px; border:1px solid #fca5a5; border-radius:10px; background:#fef2f2;">
                                <strong style="font-size:13px; color:#991b1b;">Confirmação Telefônica Obrigatória (Alerta ALTO)</strong>
                                ${p.confirmacao_telefonica_em ? `
                                    <div style="font-size:12.5px; color:#166534; margin-top:6px;">
                                        ✓ Confirmado em ${new Date(p.confirmacao_telefonica_em).toLocaleString('pt-BR')}: ${escapeHtml(p.confirmacao_telefonica_obs)}
                                    </div>
                                ` : `
                                    <textarea id="conf-tel-obs" class="form-control" rows="2" placeholder="Registre com quem falou e o número discado..." style="margin-top:8px;"></textarea>
                                    <button type="button" class="btn btn-outline" style="margin-top:8px;" onclick="registerPhoneCheck()" ${isSelfCreated ? 'disabled' : ''}>Registrar Confirmação Telefônica</button>
                                `}
                            </div>
                        ` : ''}
                    </div>

                    <div class="card" style="margin-bottom:18px;" id="credit-analysis-card">
                        ${renderCreditCardHtml(credito, receita)}
                    </div>

                    <div class="card">
                        <h3 style="margin-top:0;">Parametrização Comercial (Sankhya) e Decisão</h3>
                        <div class="form-group" style="margin-bottom:10px;">
                            <label class="form-label">Código Região (CODREG) *</label>
                            <input type="text" id="ap-codreg" class="form-control" value="${escapeHtml(p.codreg || '')}" placeholder="Ex: 1">
                        </div>
                        <div class="form-group" style="margin-bottom:10px;">
                            <label class="form-label">Tabela de Preço (CODTAB) *</label>
                            <select id="ap-codtab" class="form-control">
                                <option value="">Selecione ou informe...</option>
                                ${codtabOptions}
                            </select>
                        </div>
                        <div class="form-group" style="margin-bottom:10px;">
                            <label class="form-label">Tipo de Parceiro (CODTIPPARC) *</label>
                            <input type="text" id="ap-codtipparc" class="form-control" value="${escapeHtml(p.codtipparc || '')}" placeholder="Ex: 10100">
                        </div>
                        <div class="form-group" style="margin-bottom:10px;">
                            <label class="form-label">Classificação ICMS (CLASSIFICMS) *</label>
                            <select id="ap-classificms" class="form-control">
                                <option value="C" ${p.classificms === 'C' ? 'selected' : ''}>C — Consumidor Final Não Contribuinte</option>
                                <option value="R" ${p.classificms === 'R' ? 'selected' : ''}>R — Revendedor / Contribuinte</option>
                                <option value="I" ${p.classificms === 'I' ? 'selected' : ''}>I — Industrial</option>
                                <option value="P" ${p.classificms === 'P' ? 'selected' : ''}>P — Produtor Rural</option>
                            </select>
                        </div>
                        <div class="form-group" style="margin-bottom:10px;">
                            <label class="form-label">Limite de Crédito (R$)</label>
                            <input type="number" step="0.01" id="ap-limcred" class="form-control" value="${escapeHtml(p.limcred || '0')}">
                        </div>
                        <div class="form-group" style="margin-bottom:10px;">
                            <label class="form-label">Vendedor Responsável (CODVEND) *</label>
                            <select id="ap-codvend" class="form-control">
                                <option value="">Selecione...</option>
                                ${codvendOptions}
                            </select>
                        </div>
                        <label style="display:flex; align-items:center; gap:8px; font-size:13px; margin-bottom:14px;">
                            <input type="checkbox" id="ap-bloquear" ${p.bloquear ? 'checked' : ''}>
                            Iniciar bloqueado no financeiro (BLOQUEAR = S)
                        </label>

                        <div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:14px;">
                            ${canReprocess
                                ? `<button type="button" class="btn btn-primary" onclick="reprocessarSankhya()" style="flex:1; font-weight:700;">↻ Reprocessar / Enviar p/ Sankhya</button>`
                                : `<button type="button" class="btn btn-primary" onclick="approvePartner()" ${(!canDecide || needsPhoneConf) ? 'disabled' : ''} style="flex:1; font-weight:700;">Aprovar Cadastro</button>`}
                        </div>

                        <div style="border-top:1px solid #e2e8f0; padding-top:12px;">
                            <label class="form-label">Motivo (para Devolver ou Recusar)</label>
                            <textarea id="ap-motivo" class="form-control" rows="2" placeholder="Descreva o motivo caso devolva ou recuse..."></textarea>
                            <div style="display:flex; gap:8px; margin-top:8px;">
                                <button type="button" class="btn btn-outline" onclick="returnPartner()" ${!canDecide ? 'disabled' : ''} style="flex:1; color:#c2410c; border-color:#fdba74;">Devolver p/ Ajuste</button>
                                <button type="button" class="btn btn-outline" onclick="rejectPartner()" ${!canDecide ? 'disabled' : ''} style="flex:1; color:#dc2626; border-color:#fca5a5;">Recusar</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        `;

        window._acceptedTermSnapshot = aceite?.termo || null;
        renderMap(aceite, repCheckin);
    }

    function openAcceptedTermModal() {
        const t = window._acceptedTermSnapshot;
        if (!t) return;
        let overlay = document.getElementById('accepted-term-overlay');
        if (!overlay) {
            overlay = document.createElement('div');
            overlay.id = 'accepted-term-overlay';
            overlay.style.cssText = 'position:fixed; inset:0; background:rgba(15,23,42,0.65); z-index:99999; display:flex; align-items:center; justify-content:center; padding:16px;';
            overlay.onclick = () => overlay.remove();
            document.body.appendChild(overlay);
        }
        overlay.innerHTML = `
            <div onclick="event.stopPropagation()" style="background:#fff; border-radius:14px; max-width:680px; width:100%; max-height:88vh; overflow-y:auto; padding:22px; box-shadow:0 20px 35px rgba(0,0,0,0.25);">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
                    <h3 style="margin:0; font-size:16px;">${escapeHtml(t.titulo)} (${escapeHtml(t.versao)})</h3>
                    <button type="button" onclick="document.getElementById('accepted-term-overlay').remove()" style="background:none; border:none; font-size:22px; cursor:pointer;">&times;</button>
                </div>
                <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:14px; font-size:13px; white-space:pre-line; line-height:1.5; margin-bottom:10px;">${escapeHtml(t.conteudo)}</div>
                <div style="font-size:12.5px; font-weight:700; margin-bottom:6px;">☑ ${escapeHtml(t.texto_checkbox)}</div>
                <div style="font-size:11px; color:#64748b; word-break:break-all;">Hash SHA-256 imutável: ${escapeHtml(t.hash_sha256)}</div>
            </div>
        `;
    }

    function formatBrl(val) {
        if (val === null || val === undefined || isNaN(Number(val))) return 'N/D';
        return Number(val).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
    }

    function renderCreditCardHtml(credito, receita) {
        if (!credito) {
            return `
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
                    <h3 style="margin:0;">Análise de Crédito &amp; Risco</h3>
                    <button type="button" id="btn-run-credit" class="btn btn-outline" style="font-size:12px; font-weight:700;" onclick="runCreditAnalysis()">Executar Análise de Crédito Gratuita Agora</button>
                </div>
                <p style="margin:10px 0 0 0; font-size:13px; color:#64748b;">Nenhuma análise de crédito registrada ainda para este pré-cadastro.</p>
            `;
        }

        const faixaPalette = {
            BAIXO: { bg: '#dcfce7', color: '#166534', bar: '#16a34a' },
            MODERADO: { bg: '#fef3c7', color: '#92400e', bar: '#d97706' },
            ALTO: { bg: '#ffedd5', color: '#9a3412', bar: '#ea580c' },
            CRITICO: { bg: '#fee2e2', color: '#991b1b', bar: '#dc2626' }
        }[credito.faixa_risco] || { bg: '#f1f5f9', color: '#475569', bar: '#64748b' };

        const recLabels = {
            CREDITO_PADRAO: 'Crédito Padrão',
            LIMITE_CONSERVADOR: 'Limite Conservador',
            SOMENTE_A_VISTA: 'Somente à Vista',
            BLOQUEAR_REVISAR: 'Bloquear / Revisar'
        };

        const scorePct = Math.max(0, Math.min(100, Math.round(((credito.score || 0) / (credito.score_maximo || 100)) * 100)));
        const idadeTxt = credito.idade_meses !== null && credito.idade_meses !== undefined
            ? `${credito.idade_meses} meses (${(credito.idade_meses / 12).toFixed(1)} anos)`
            : 'N/D';
        const regimeTxt = [
            credito.porte || null,
            credito.simples_nacional === true ? 'Simples Nacional' : null,
            credito.mei === true ? 'MEI' : null
        ].filter(Boolean).join(' • ') || 'N/D';

        const qsaNomes = Array.isArray(receita?.qsa) ? receita.qsa.filter(Boolean).slice(0, 4).join(', ') : '';
        const grupoHtml = Array.isArray(credito.grupo_economico_json) && credito.grupo_economico_json.length > 0
            ? `<div style="margin:10px 0; padding:8px 10px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; font-size:12px;">
                    <strong>Grupo Econômico na Base (${credito.grupo_economico_json.length}):</strong>
                    ${credito.grupo_economico_json.map(g => `<div>• ${escapeHtml(g.razao_social)} (${escapeHtml(g.cnpj || '-')}) — ${g.ativo ? 'Ativo' : 'Inativo'}</div>`).join('')}
               </div>`
            : '';

        const fatoresHtml = (credito.fatores_json || []).map(f => `
            <div class="credit-factor cf-${escapeHtml(f.tipo || 'info')}">
                <strong>${escapeHtml(f.titulo)}</strong>
                <div>${escapeHtml(f.detalhe || '')}</div>
            </div>
        `).join('');

        const sugestaoVal = credito.sugestao_limcred !== null && credito.sugestao_limcred !== undefined ? Number(credito.sugestao_limcred) : null;

        return `
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:10px;">
                <h3 style="margin:0;">Análise de Crédito &amp; Risco</h3>
                <button type="button" id="btn-run-credit" class="btn btn-outline" style="font-size:12px; padding:5px 10px; font-weight:700;" onclick="runCreditAnalysis()">Reavaliar Crédito</button>
            </div>

            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
                <div>
                    <span style="font-size:22px; font-weight:800; color:#0f172a;">${credito.score ?? '-'}</span>
                    <span style="font-size:12.5px; color:#64748b;">/ ${credito.score_maximo || 100} pts</span>
                </div>
                <div style="display:flex; gap:6px; flex-wrap:wrap;">
                    <span style="padding:3px 9px; border-radius:999px; font-size:11px; font-weight:700; background:${faixaPalette.bg}; color:${faixaPalette.color};">Risco ${escapeHtml(credito.faixa_risco)}</span>
                    <span style="padding:3px 9px; border-radius:999px; font-size:11px; font-weight:700; background:#eff6ff; color:#1e40af;">${escapeHtml(recLabels[credito.recomendacao] || credito.recomendacao)}</span>
                </div>
            </div>

            <div class="credit-meter-track">
                <div class="credit-meter-fill" style="width:${scorePct}%; background:${faixaPalette.bar};"></div>
            </div>

            <div class="credit-kv-grid">
                <div class="credit-kv-item">
                    <div style="font-size:11px; color:#64748b;">Situação Receita</div>
                    <strong>${escapeHtml(credito.situacao_receita || 'N/D (PF/Manual)')}</strong>
                </div>
                <div class="credit-kv-item">
                    <div style="font-size:11px; color:#64748b;">Tempo de Abertura</div>
                    <strong>${escapeHtml(idadeTxt)}</strong>
                </div>
                <div class="credit-kv-item">
                    <div style="font-size:11px; color:#64748b;">Capital Social</div>
                    <strong>${formatBrl(credito.capital_social)}</strong>
                </div>
                <div class="credit-kv-item">
                    <div style="font-size:11px; color:#64748b;">Porte / Regime</div>
                    <strong>${escapeHtml(regimeTxt)}</strong>
                </div>
            </div>

            ${credito.qtd_socios > 0 ? `<div style="font-size:12px; color:#334155; margin-bottom:8px;"><strong>Sócios (${credito.qtd_socios}):</strong> ${escapeHtml(qsaNomes || 'Consulte QSA no snapshot')}</div>` : ''}
            ${grupoHtml}
            ${fatoresHtml}

            ${sugestaoVal !== null ? `
            <div style="margin-top:10px; padding:10px 12px; background:#f8fafc; border:1px solid #cbd5e1; border-radius:10px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
                <div style="font-size:12.5px;">
                    <strong>Sugestão Orientativa de Limite:</strong> ${formatBrl(sugestaoVal)}
                </div>
                <button type="button" class="btn btn-outline" style="font-size:11.5px; padding:5px 10px; font-weight:700;" onclick="applySuggestedLimit(${sugestaoVal}, '${escapeHtml(credito.recomendacao)}')">Aplicar Sugestão (${formatBrl(sugestaoVal)})</button>
            </div>` : ''}

            <div style="margin-top:8px; font-size:11px; color:#64748b;">
                Driver: <strong>${escapeHtml(credito.driver)}</strong> (${escapeHtml(credito.provedor || '-')}) • Gerada em ${new Date(credito.created_at).toLocaleString('pt-BR')}
            </div>
        `;
    }

    function applySuggestedLimit(valor, recomendacao) {
        const input = document.getElementById('ap-limcred');
        if (input) {
            input.value = Number(valor).toFixed(2);
            input.focus();
        }
        const blq = document.getElementById('ap-bloquear');
        if (blq && recomendacao === 'BLOQUEAR_REVISAR') {
            blq.checked = true;
        }
        showToast('Sugestão de limite aplicada ao formulário comercial.', 'info');
    }

    async function runCreditAnalysis() {
        const btn = document.getElementById('btn-run-credit');
        if (btn) {
            btn.disabled = true;
            btn.innerText = 'Analisando...';
        }
        try {
            const res = await fetch(`${API_URL}/precadastros/${PRECADASTRO_ID}/analise-credito`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
                body: JSON.stringify({})
            });
            const json = await res.json();
            showToast(json.message || 'Análise concluída.', json.success ? 'success' : 'error');
            if (json.success) {
                await loadDetail();
            }
        } catch (e) {
            showToast('Erro de conexão ao executar análise de crédito.', 'error');
        } finally {
            if (btn) btn.disabled = false;
        }
    }

    function renderMap(aceite, repCheckin) {
        const mapEl = document.getElementById('antifraud-map');
        if (!mapEl || typeof L === 'undefined') return;

        const points = [];
        if (aceite?.gps_latitude && aceite?.gps_longitude) {
            points.push({ lat: aceite.gps_latitude, lng: aceite.gps_longitude, label: 'GPS Cliente (Aceite)' });
        }
        if (aceite?.endereco_latitude && aceite?.endereco_longitude) {
            points.push({ lat: aceite.endereco_latitude, lng: aceite.endereco_longitude, label: 'Endereço Cadastrado' });
        }
        if (repCheckin?.gps_latitude && repCheckin?.gps_longitude) {
            points.push({ lat: repCheckin.gps_latitude, lng: repCheckin.gps_longitude, label: 'GPS Representante' });
        }

        if (points.length === 0) {
            mapEl.innerHTML = `<div style="display:flex; align-items:center; justify-content:center; height:100%; color:#64748b; font-size:12.5px;">Sem coordenadas GPS/geocodificação para exibir no mapa.</div>`;
            return;
        }

        const map = L.map('antifraud-map');
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap'
        }).addTo(map);

        const bounds = [];
        points.forEach(pt => {
            L.marker([pt.lat, pt.lng]).addTo(map).bindPopup(escapeHtml(pt.label));
            bounds.push([pt.lat, pt.lng]);
        });
        if (bounds.length === 1) {
            map.setView(bounds[0], 14);
        } else {
            map.fitBounds(bounds, { padding: [30, 30] });
        }
    }

    async function registerPhoneCheck() {
        const obs = document.getElementById('conf-tel-obs').value.trim();
        const res = await fetch(`${API_URL}/precadastros/${PRECADASTRO_ID}/confirmacao-telefonica`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
            body: JSON.stringify({ observacao: obs })
        });
        const json = await res.json();
        showToast(json.message, json.success ? 'success' : 'error');
        if (json.success) loadDetail();
    }

    async function approvePartner() {
        const payload = {
            codreg: document.getElementById('ap-codreg').value.trim(),
            codtab: document.getElementById('ap-codtab').value.trim(),
            codtipparc: document.getElementById('ap-codtipparc').value.trim(),
            classificms: document.getElementById('ap-classificms').value.trim(),
            limcred: parseFloat(document.getElementById('ap-limcred').value || '0'),
            bloquear: document.getElementById('ap-bloquear').checked,
            codvend: document.getElementById('ap-codvend').value.trim(),
        };
        const res = await fetch(`${API_URL}/precadastros/${PRECADASTRO_ID}/aprovar`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
            body: JSON.stringify(payload)
        });
        const json = await res.json();
        showToast(json.message, json.success ? 'success' : 'error');
        if (json.success) loadDetail();
    }

    async function returnPartner() {
        const motivo = document.getElementById('ap-motivo').value.trim();
        const res = await fetch(`${API_URL}/precadastros/${PRECADASTRO_ID}/devolver`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
            body: JSON.stringify({ motivo })
        });
        const json = await res.json();
        showToast(json.message, json.success ? 'success' : 'error');
        if (json.success) loadDetail();
    }

    async function rejectPartner() {
        const motivo = document.getElementById('ap-motivo').value.trim();
        const res = await fetch(`${API_URL}/precadastros/${PRECADASTRO_ID}/recusar`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
            body: JSON.stringify({ motivo })
        });
        const json = await res.json();
        showToast(json.message, json.success ? 'success' : 'error');
        if (json.success) loadDetail();
    }

    async function reprocessarSankhya() {
        const btn = document.getElementById('btn-reproc-sk');
        if (btn) {
            btn.disabled = true;
            btn.innerText = 'Enviando...';
        }
        try {
            const payload = {
                codreg: document.getElementById('ap-codreg')?.value.trim() || '',
                codtab: document.getElementById('ap-codtab')?.value.trim() || '',
                codtipparc: document.getElementById('ap-codtipparc')?.value.trim() || '',
                classificms: document.getElementById('ap-classificms')?.value.trim() || '',
                limcred: parseFloat(document.getElementById('ap-limcred')?.value || '0'),
                bloquear: document.getElementById('ap-bloquear')?.checked || false,
                codvend: document.getElementById('ap-codvend')?.value.trim() || '',
            };
            const res = await fetch(`${API_URL}/precadastros/${PRECADASTRO_ID}/reprocessar-sankhya`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
                body: JSON.stringify(payload)
            });
            const json = await res.json();
            showToast(json.message || 'Processamento finalizado.', json.success ? 'success' : 'error');
            await loadDetail();
        } catch (e) {
            showToast('Erro de conexão ao reprocessar integração com o Sankhya.', 'error');
        } finally {
            if (btn) btn.disabled = false;
        }
    }

    function openBindCodparcModal() {
        let overlay = document.getElementById('bind-codparc-overlay');
        if (!overlay) {
            overlay = document.createElement('div');
            overlay.id = 'bind-codparc-overlay';
            overlay.style.cssText = 'position:fixed; inset:0; background:rgba(15,23,42,0.65); z-index:99999; display:flex; align-items:center; justify-content:center; padding:16px;';
            overlay.onclick = () => overlay.remove();
            document.body.appendChild(overlay);
        }
        overlay.innerHTML = `
            <div onclick="event.stopPropagation()" style="background:#fff; border-radius:14px; max-width:440px; width:100%; padding:22px; box-shadow:0 20px 35px rgba(0,0,0,0.25);">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
                    <h3 style="margin:0; font-size:16px;">Vincular CODPARC (Sankhya)</h3>
                    <button type="button" onclick="document.getElementById('bind-codparc-overlay').remove()" style="background:none; border:none; font-size:22px; cursor:pointer;">&times;</button>
                </div>
                <p style="font-size:12.5px; color:#475569; margin:0 0 12px;">Informe o código do parceiro gerado no Sankhya. O cliente será imediatamente sincronizado e liberado para cotações no Zé.</p>
                <label class="form-label">CODPARC *</label>
                <input type="text" id="bind-codparc-input" class="form-control" placeholder="Ex.: 12345" style="margin-bottom:10px;">
                <label class="form-label">Observação (opcional)</label>
                <input type="text" id="bind-codparc-obs" class="form-control" placeholder="Ex.: Cadastrado manualmente pela equipe" style="margin-bottom:14px;">
                <div style="display:flex; justify-content:flex-end; gap:8px;">
                    <button type="button" class="btn btn-outline" onclick="document.getElementById('bind-codparc-overlay').remove()">Cancelar</button>
                    <button type="button" id="btn-confirm-bind-codparc" class="btn btn-primary" onclick="confirmBindCodparc()" style="font-weight:700;">Vincular e Liberar</button>
                </div>
            </div>
        `;
        setTimeout(() => document.getElementById('bind-codparc-input')?.focus(), 60);
    }

    async function confirmBindCodparc() {
        const codparc = document.getElementById('bind-codparc-input')?.value.trim() || '';
        const observacao = document.getElementById('bind-codparc-obs')?.value.trim() || '';
        const btn = document.getElementById('btn-confirm-bind-codparc');
        if (btn) btn.disabled = true;
        try {
            const res = await fetch(`${API_URL}/precadastros/${PRECADASTRO_ID}/vincular-codparc`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
                body: JSON.stringify({ codparc, observacao })
            });
            const json = await res.json();
            showToast(json.message || 'Operação concluída.', json.success ? 'success' : 'error');
            if (json.success) {
                document.getElementById('bind-codparc-overlay')?.remove();
                await loadDetail();
            }
        } finally {
            if (btn) btn.disabled = false;
        }
    }

    function copyDataForSankhya() {
        const p = window._currentPrecadastro;
        if (!p) return;
        const lines = [
            `Tipo: ${p.tipo_pessoa}`,
            `CPF/CNPJ: ${p.cpf_cnpj}`,
            `Razão Social: ${p.razao_social}`,
            `Nome Fantasia: ${p.nome_fantasia || p.razao_social}`,
            `IE: ${p.inscricao_estadual || 'ISENTO'}`,
            `E-mail: ${p.email || ''}`,
            `Telefone/WhatsApp: ${p.telefone || p.whatsapp || ''}`,
            `CEP: ${p.cep || ''}`,
            `Endereço: ${p.logradouro || ''}, ${p.numero || 'S/N'} ${p.complemento || ''}`,
            `Bairro: ${p.bairro || ''}`,
            `Cidade/UF: ${p.cidade || ''}/${p.uf || ''} (IBGE: ${p.codigo_ibge || ''})`,
            `--- Comercial Sankhya ---`,
            `CODREG: ${document.getElementById('ap-codreg')?.value || p.codreg || ''}`,
            `CODTAB: ${document.getElementById('ap-codtab')?.value || p.codtab || ''}`,
            `CODTIPPARC: ${document.getElementById('ap-codtipparc')?.value || p.codtipparc || ''}`,
            `CLASSIFICMS: ${document.getElementById('ap-classificms')?.value || p.classificms || ''}`,
            `LIMCRED: ${document.getElementById('ap-limcred')?.value || p.limcred || '0'}`,
            `CODVEND: ${document.getElementById('ap-codvend')?.value || p.codvend || ''}`,
        ].join('\n');
        navigator.clipboard?.writeText(lines)
            .then(() => showToast('Dados copiados para a área de transferência!', 'success'))
            .catch(() => showToast('Não foi possível copiar automaticamente.', 'warning'));
    }
</script>
@endsection
