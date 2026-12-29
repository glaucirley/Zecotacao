@extends('layouts.app')

@section('title', 'Dicionário de Apelidos — IA')
@section('page_title', 'Dicionário de Apelidos da IA')

@section('styles')
<style>
    .alias-page {
        display: flex;
        flex-direction: column;
        gap: 16px;
        max-width: 1440px;
        margin: 0 auto;
    }
    .alias-header-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 18px 20px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        flex-wrap: wrap;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
    }
    .alias-kpi-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 14px;
    }
    .alias-kpi-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 14px 16px;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03);
    }
    .alias-kpi-label {
        font-size: 11.5px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #64748b;
        margin-bottom: 6px;
    }
    .alias-kpi-val {
        font-size: 26px;
        font-weight: 800;
        color: #0f172a;
        line-height: 1;
    }
    .alias-table-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 16px 18px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
    }
    .alias-filters {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
        margin-bottom: 14px;
    }
    .alias-badge {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        padding: 3px 9px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 700;
        white-space: nowrap;
    }
    .alias-badge.manual {
        background: #dbeafe;
        color: #1e40af;
    }
    .alias-badge.auto {
        background: #d1fae5;
        color: #065f46;
    }
    .alias-badge.global {
        background: #f1f5f9;
        color: #334155;
    }
    .alias-badge.cliente {
        background: #fef3c7;
        color: #92400e;
    }
    .alias-modal-backdrop {
        display: none;
        position: fixed;
        inset: 0;
        z-index: 9500;
        background: rgba(15, 23, 42, 0.55);
        backdrop-filter: blur(2px);
        align-items: center;
        justify-content: center;
        padding: 16px;
    }
    .alias-modal-backdrop.open {
        display: flex;
    }
    .alias-modal-box {
        background: #ffffff;
        width: 100%;
        max-width: 560px;
        border-radius: 14px;
        box-shadow: 0 24px 48px rgba(15, 23, 42, 0.28);
        border: 1px solid #e2e8f0;
        overflow: visible;
    }
    .alias-modal-head {
        padding: 16px 20px;
        border-bottom: 1px solid #e2e8f0;
        display: flex;
        align-items: center;
        justify-content: space-between;
    }
    .alias-modal-body {
        padding: 18px 20px;
        display: flex;
        flex-direction: column;
        gap: 14px;
    }
    .alias-modal-foot {
        padding: 14px 20px;
        border-top: 1px solid #e2e8f0;
        background: #f8fafc;
        border-radius: 0 0 14px 14px;
        display: flex;
        justify-content: flex-end;
        gap: 10px;
    }
    .alias-dd {
        display: none;
        position: absolute;
        left: 0;
        right: 0;
        top: 100%;
        z-index: 9600;
        background: #ffffff;
        border: 1px solid #cbd5e1;
        border-radius: 9px;
        max-height: 220px;
        overflow-y: auto;
        box-shadow: 0 14px 28px rgba(15, 23, 42, 0.16);
        margin-top: 3px;
    }
    .alias-dd-opt {
        padding: 9px 12px;
        font-size: 12.5px;
        border-bottom: 1px solid #f1f5f9;
        cursor: pointer;
    }
    .alias-dd-opt:hover {
        background: #eff6ff;
    }
    @media (max-width: 960px) {
        .alias-kpi-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }
</style>
@endsection

@section('content')
<div class="alias-page">
    <!-- Header -->
    <div class="alias-header-card">
        <div>
            <h2 style="margin:0; font-size:18px; font-weight:800; color:#0f172a;">Dicionário de Apelidos da IA</h2>
            <p style="margin:4px 0 0; font-size:13px; color:#64748b;">
                Consulte e gerencie os termos que o Assistente de IA aprendeu com as escolhas dos representantes ou cadastre vínculos manuais (globais ou por cliente).
            </p>
        </div>
        <div style="display:flex; gap:10px; flex-wrap:wrap;">
            <a href="{{ url('/parametros') }}" class="btn btn-outline" style="text-decoration:none; font-size:13px; font-weight:600; padding:9px 14px;">
                ⚙ Configurações da IA
            </a>
            <button type="button" class="btn btn-primary" style="font-size:13px; font-weight:700; padding:9px 16px;" onclick="openAliasModal()">
                + Novo Apelido
            </button>
        </div>
    </div>

    <!-- KPIs -->
    <div class="alias-kpi-grid">
        <div class="alias-kpi-card">
            <div class="alias-kpi-label">Total de Apelidos</div>
            <div class="alias-kpi-val" id="kpi-total">0</div>
        </div>
        <div class="alias-kpi-card">
            <div class="alias-kpi-label">Aprendidos Automaticamente</div>
            <div class="alias-kpi-val" id="kpi-auto" style="color:#059669;">0</div>
        </div>
        <div class="alias-kpi-card">
            <div class="alias-kpi-label">Cadastrados Manualmente</div>
            <div class="alias-kpi-val" id="kpi-manual" style="color:#2563eb;">0</div>
        </div>
        <div class="alias-kpi-card">
            <div class="alias-kpi-label">Específicos por Cliente</div>
            <div class="alias-kpi-val" id="kpi-cliente" style="color:#b45309;">0</div>
        </div>
    </div>

    <!-- Filters & Table -->
    <div class="alias-table-card">
        <div class="alias-filters">
            <input type="text" id="filter-search" class="form-control" placeholder="Buscar por termo, código/descrição do produto ou cliente..." style="flex:1; min-width:240px; max-width:440px; font-size:13px;" oninput="debounceLoadAliases()">
            <select id="filter-origem" class="form-control" style="width:185px; font-size:13px;" onchange="loadAliases()">
                <option value="">Todas as origens</option>
                <option value="AUTO">Automático</option>
                <option value="MANUAL">Manual</option>
            </select>
            <select id="filter-escopo" class="form-control" style="width:185px; font-size:13px;" onchange="loadAliases()">
                <option value="">Todos os escopos</option>
                <option value="global">Global</option>
                <option value="cliente">Por cliente</option>
            </select>
            <button type="button" class="btn btn-outline" style="font-size:13px; padding:8px 14px;" onclick="loadAliases()">↻ Atualizar</button>
        </div>

        <div class="table-responsive">
            <table class="table-premium" style="font-size:13px; width:100%;">
                <thead>
                    <tr>
                        <th>Termo / Apelido</th>
                        <th>Produto Vinculado</th>
                        <th>Escopo</th>
                        <th>Origem</th>
                        <th style="text-align:center;">Confirmações</th>
                        <th>Último Uso</th>
                        <th style="text-align:center;">Ações</th>
                    </tr>
                </thead>
                <tbody id="aliases-tbody">
                    <tr><td colspan="7" style="text-align:center; color:#64748b; padding:28px;">Carregando dicionário de apelidos...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Novo Apelido Manual -->
<div id="alias-modal" class="alias-modal-backdrop" onclick="if (event.target === this) closeAliasModal()">
    <div class="alias-modal-box">
        <div class="alias-modal-head">
            <strong style="font-size:15px; color:#0f172a;">Novo Apelido Manual</strong>
            <button type="button" onclick="closeAliasModal()" style="border:none; background:none; font-size:22px; color:#64748b; cursor:pointer; line-height:1;">&times;</button>
        </div>
        <div class="alias-modal-body">
            <div>
                <label style="display:block; font-size:12px; font-weight:700; color:#334155; margin-bottom:5px;">Termo / Apelido usado pelo cliente *</label>
                <input type="text" id="modal-alias-termo" class="form-control" placeholder="Ex.: spray prateado, mata bixera" maxlength="180">
                <div style="font-size:11px; color:#64748b; margin-top:4px;">Mínimo de 3 caracteres (não pode conter apenas números).</div>
            </div>

            <div style="position:relative;">
                <label style="display:block; font-size:12px; font-weight:700; color:#334155; margin-bottom:5px;">Produto no Catálogo *</label>
                <input type="hidden" id="modal-alias-produto-id">
                <input type="text" id="modal-alias-produto-search" class="form-control" placeholder="Buscar por código ou descrição..." autocomplete="off" oninput="searchModalProducts(this.value)" onfocus="searchModalProducts(this.value)">
                <div id="modal-alias-produto-dd" class="alias-dd"></div>
            </div>

            <div style="position:relative;">
                <label style="display:block; font-size:12px; font-weight:700; color:#334155; margin-bottom:5px;">Cliente (opcional — vazio aplica para todos)</label>
                <input type="hidden" id="modal-alias-parceiro-id">
                <input type="text" id="modal-alias-parceiro-search" class="form-control" placeholder="Global (todos os clientes)" autocomplete="off" oninput="searchModalPartners(this.value)" onfocus="searchModalPartners(this.value)">
                <div id="modal-alias-parceiro-dd" class="alias-dd"></div>
            </div>
        </div>
        <div class="alias-modal-foot">
            <button type="button" class="btn btn-outline" onclick="closeAliasModal()" style="padding:8px 16px; font-size:13px;">Cancelar</button>
            <button type="button" id="btn-save-alias" class="btn btn-primary" onclick="saveManualAlias()" style="padding:8px 18px; font-size:13px; font-weight:700;">Salvar Apelido</button>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
    const ALIAS_API = "{{ url('/api/v1') }}";
    const ALIAS_CSRF = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    let filterTimer = null;
    let prodTimer = null;
    let parcTimer = null;

    function esc(s) {
        return String(s ?? '')
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function fmtDate(iso) {
        if (!iso) return '—';
        try {
            const d = new Date(iso);
            return d.toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
        } catch (e) {
            return '—';
        }
    }

    function notify(msg, type = 'info') {
        if (typeof showToast === 'function') {
            showToast(msg, type);
        } else {
            alert(msg);
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        loadAliases();
        document.addEventListener('click', (e) => {
            const pDd = document.getElementById('modal-alias-produto-dd');
            const pInp = document.getElementById('modal-alias-produto-search');
            if (pDd && pInp && !pDd.contains(e.target) && e.target !== pInp) pDd.style.display = 'none';

            const cDd = document.getElementById('modal-alias-parceiro-dd');
            const cInp = document.getElementById('modal-alias-parceiro-search');
            if (cDd && cInp && !cDd.contains(e.target) && e.target !== cInp) cDd.style.display = 'none';
        });
    });

    function debounceLoadAliases() {
        clearTimeout(filterTimer);
        filterTimer = setTimeout(loadAliases, 240);
    }

    async function loadAliases() {
        const tbody = document.getElementById('aliases-tbody');
        const search = document.getElementById('filter-search').value.trim();
        const origem = document.getElementById('filter-origem').value;
        const escopo = document.getElementById('filter-escopo').value;

        try {
            const qs = new URLSearchParams({ search, origem, escopo }).toString();
            const res = await fetch(`${ALIAS_API}/assistente-ia/apelidos?${qs}`);
            if (!res.ok) {
                tbody.innerHTML = '<tr><td colspan="7" style="text-align:center; color:#dc2626; padding:24px;">Acesso restrito ou erro ao carregar apelidos.</td></tr>';
                return;
            }
            const json = await res.json();
            const rows = json.data || [];

            // Atualiza KPIs com base nos dados carregados
            const isUnfiltered = !search && !origem && !escopo;
            if (isUnfiltered) {
                document.getElementById('kpi-total').innerText = rows.length;
                document.getElementById('kpi-auto').innerText = rows.filter(r => r.origem === 'AUTO').length;
                document.getElementById('kpi-manual').innerText = rows.filter(r => r.origem === 'MANUAL').length;
                document.getElementById('kpi-cliente').innerText = rows.filter(r => r.parceiro_id !== null).length;
            }

            if (rows.length === 0) {
                tbody.innerHTML = `
                    <tr>
                        <td colspan="7" style="text-align:center; padding:38px 20px; color:#64748b;">
                            <div style="font-size:14px; font-weight:700; color:#334155; margin-bottom:4px;">Nenhum apelido encontrado</div>
                            <div style="font-size:12.5px;">Os termos aparecerão aqui automaticamente conforme os representantes confirmarem dúvidas no Assistente de IA — ou você pode clicar em <strong>+ Novo Apelido</strong>.</div>
                        </td>
                    </tr>
                `;
                return;
            }

            tbody.innerHTML = rows.map(a => {
                const prodHtml = a.produto
                    ? `<strong>[${esc(a.produto.codigo_sankhya)}]</strong> ${esc(a.produto.descricao)}`
                    : `<span style="color:#64748b;">Produto #${a.produto_id}</span>`;

                const escHtml = a.parceiro
                    ? `<span class="alias-badge cliente" title="${esc(a.parceiro.razao_social)}">Cliente: ${esc(a.parceiro.razao_social)}</span>`
                    : `<span class="alias-badge global">Global</span>`;

                const origHtml = a.origem === 'MANUAL'
                    ? `<span class="alias-badge manual">Manual</span>`
                    : `<span class="alias-badge auto">Automático</span>`;

                const lastUse = `<div>${fmtDate(a.ultimo_uso_em)}</div>` +
                    (a.ultimo_usuario ? `<div style="font-size:11px; color:#64748b;">${esc(a.ultimo_usuario)}</div>` : '');

                return `
                    <tr>
                        <td>
                            <div style="font-weight:700; color:#0f172a;">${esc(a.termo_original)}</div>
                            <div style="font-size:11px; color:#64748b;">chave: ${esc(a.termo_normalizado)}</div>
                        </td>
                        <td>${prodHtml}</td>
                        <td>${escHtml}</td>
                        <td>${origHtml}</td>
                        <td style="text-align:center; font-weight:800; color:#0f172a;">${a.vezes_confirmado}×</td>
                        <td style="font-size:12px; color:#334155;">${lastUse}</td>
                        <td style="text-align:center;">
                            <button type="button" class="btn btn-outline" style="padding:4px 10px; font-size:11.5px; color:#dc2626; border-color:#fecaca;" onclick="deleteAlias(${a.id})">Excluir</button>
                        </td>
                    </tr>
                `;
            }).join('');
        } catch (e) {
            tbody.innerHTML = '<tr><td colspan="7" style="text-align:center; color:#dc2626; padding:24px;">Erro de conexão ao carregar apelidos.</td></tr>';
        }
    }

    function openAliasModal() {
        document.getElementById('modal-alias-termo').value = '';
        document.getElementById('modal-alias-produto-id').value = '';
        document.getElementById('modal-alias-produto-search').value = '';
        document.getElementById('modal-alias-parceiro-id').value = '';
        document.getElementById('modal-alias-parceiro-search').value = '';
        document.getElementById('alias-modal').classList.add('open');
        setTimeout(() => document.getElementById('modal-alias-termo').focus(), 80);
    }

    function closeAliasModal() {
        document.getElementById('alias-modal').classList.remove('open');
        document.getElementById('modal-alias-produto-dd').style.display = 'none';
        document.getElementById('modal-alias-parceiro-dd').style.display = 'none';
    }

    function searchModalProducts(q) {
        clearTimeout(prodTimer);
        document.getElementById('modal-alias-produto-id').value = '';
        const dd = document.getElementById('modal-alias-produto-dd');
        prodTimer = setTimeout(async () => {
            try {
                const res = await fetch(`${ALIAS_API}/produtos?search=${encodeURIComponent((q || '').trim())}&limit=15`);
                const json = await res.json();
                const list = json.data || [];
                if (list.length === 0) {
                    dd.innerHTML = '<div style="padding:10px 12px; font-size:12px; color:#94a3b8;">Nenhum produto encontrado.</div>';
                } else {
                    dd.innerHTML = list.map(p => `
                        <div class="alias-dd-opt" onclick="pickModalProduct(${p.id}, '[${esc(p.codigo_sankhya)}] ${esc(p.descricao).replace(/'/g, '')}')">
                            <strong>[${esc(p.codigo_sankhya)}]</strong> ${esc(p.descricao)}
                        </div>
                    `).join('');
                }
                dd.style.display = 'block';
            } catch (e) {}
        }, 220);
    }

    function pickModalProduct(id, label) {
        document.getElementById('modal-alias-produto-id').value = id;
        document.getElementById('modal-alias-produto-search').value = label;
        document.getElementById('modal-alias-produto-dd').style.display = 'none';
    }

    function searchModalPartners(q) {
        clearTimeout(parcTimer);
        if (!String(q || '').trim()) {
            document.getElementById('modal-alias-parceiro-id').value = '';
        }
        const dd = document.getElementById('modal-alias-parceiro-dd');
        parcTimer = setTimeout(async () => {
            try {
                const res = await fetch(`${ALIAS_API}/clientes?search=${encodeURIComponent((q || '').trim())}&status=ativo&limit=15`);
                const json = await res.json();
                const list = json.data || [];
                const globalOpt = `<div class="alias-dd-opt" style="font-weight:700; color:#065f46;" onclick="pickModalPartner('', '')">Global (todos os clientes)</div>`;
                dd.innerHTML = globalOpt + list.map(c => `
                    <div class="alias-dd-opt" onclick="pickModalPartner(${c.id}, '${esc(c.razao_social).replace(/'/g, '')}')">
                        ${esc(c.razao_social)}
                    </div>
                `).join('');
                dd.style.display = 'block';
            } catch (e) {}
        }, 220);
    }

    function pickModalPartner(id, label) {
        document.getElementById('modal-alias-parceiro-id').value = id;
        document.getElementById('modal-alias-parceiro-search').value = id ? label : '';
        document.getElementById('modal-alias-parceiro-dd').style.display = 'none';
    }

    async function saveManualAlias() {
        const termo = document.getElementById('modal-alias-termo').value.trim();
        const produtoId = parseInt(document.getElementById('modal-alias-produto-id').value, 10);
        const parceiroRaw = document.getElementById('modal-alias-parceiro-id').value;
        const parceiroId = parceiroRaw ? parseInt(parceiroRaw, 10) : null;

        if (termo.length < 3) {
            notify('Informe um termo com pelo menos 3 caracteres.', 'warning');
            return;
        }
        if (!produtoId) {
            notify('Selecione um produto na lista de busca.', 'warning');
            return;
        }

        const btn = document.getElementById('btn-save-alias');
        btn.disabled = true;
        btn.innerText = 'Salvando...';
        try {
            const res = await fetch(`${ALIAS_API}/assistente-ia/apelidos`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': ALIAS_CSRF,
                },
                body: JSON.stringify({ termo, produto_id: produtoId, parceiro_id: parceiroId }),
            });
            const json = await res.json();
            notify(json.message || 'Operação concluída.', json.success ? 'success' : 'error');
            if (json.success) {
                closeAliasModal();
                // Limpa filtros para garantir que o novo apelido apareça e atualize KPIs
                document.getElementById('filter-search').value = '';
                document.getElementById('filter-origem').value = '';
                document.getElementById('filter-escopo').value = '';
                loadAliases();
            }
        } catch (e) {
            notify('Erro de conexão ao salvar apelido.', 'error');
        } finally {
            btn.disabled = false;
            btn.innerText = 'Salvar Apelido';
        }
    }

    async function deleteAlias(aliasId) {
        if (!confirm('Deseja realmente remover este apelido do dicionário da IA?')) return;
        try {
            const res = await fetch(`${ALIAS_API}/assistente-ia/apelidos/${aliasId}`, {
                method: 'DELETE',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': ALIAS_CSRF,
                },
            });
            const json = await res.json();
            notify(json.message || 'Operação concluída.', json.success ? 'success' : 'error');
            if (json.success) loadAliases();
        } catch (e) {
            notify('Erro de conexão ao remover apelido.', 'error');
        }
    }
</script>
@endsection
