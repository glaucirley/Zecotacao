@extends('layouts.app')

@section('page_title', 'Aprovação de Cadastro de Parceiros')

@section('content')
<div class="card" style="margin-bottom: 18px;">
    <div style="display:flex; flex-wrap:wrap; gap:12px; align-items:center;">
        <input type="text" id="ap-q" class="form-control" placeholder="Buscar por Razão Social, CPF/CNPJ ou Cidade..." oninput="debounceLoad()" style="flex:1 1 260px;">
        <select id="ap-status" class="form-control" onchange="loadFila()" style="flex:0 1 220px;">
            <option value="CLIENTE_CONFIRMOU" selected>Aguardando Aprovação (Confirmados)</option>
            <option value="">Todos na Fila</option>
            <option value="PENDENTE_CLIENTE">Devolvidos p/ Ajuste</option>
            <option value="NAO_RECONHECIDO">Não Reconhecido (Alerta)</option>
            <option value="APROVADO">Aprovados</option>
            <option value="INTEGRANDO">Integrando no Sankhya</option>
            <option value="INTEGRADO">Integrados (com CODPARC)</option>
            <option value="ERRO_INTEGRACAO">Erro de Integração Sankhya</option>
            <option value="RECUSADO">Recusados</option>
        </select>
        <select id="ap-tipo" class="form-control" onchange="loadFila()" style="flex:0 1 180px;">
            <option value="">Todos os Tipos</option>
            <option value="PJ">Pessoa Jurídica</option>
            <option value="PF">Pessoa Física</option>
            <option value="PRODUTOR_RURAL">Produtor Rural</option>
        </select>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <div>
            <h3 style="margin:0;">Fila de Aprovação de Parceiros</h3>
            <span id="ap-count" style="font-size:12px; color:#64748b;">Carregando...</span>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table-premium">
            <thead>
                <tr>
                    <th># / Parceiro</th>
                    <th>Tipo / Documento</th>
                    <th>Representante</th>
                    <th>Risco Antifraude</th>
                    <th>Status / SLA</th>
                    <th style="text-align:center;">Ação</th>
                </tr>
            </thead>
            <tbody id="ap-tbody"></tbody>
        </table>
    </div>
</div>
@endsection

@section('scripts')
<script>
    const API_URL = "{{ url('/api/v1') }}";
    let timer = null;

    document.addEventListener('DOMContentLoaded', loadFila);

    function debounceLoad() {
        clearTimeout(timer);
        timer = setTimeout(loadFila, 350);
    }

    function riskBadge(nivel) {
        const map = {
            ALTO: 'background:#fee2e2; color:#991b1b;',
            MEDIO: 'background:#fef3c7; color:#92400e;',
            INFO: 'background:#dbeafe; color:#1e40af;',
            OK: 'background:#dcfce7; color:#166534;',
            PENDENTE: 'background:#f1f5f9; color:#475569;'
        };
        const st = map[nivel] || map.PENDENTE;
        return `<span style="display:inline-block; padding:3px 9px; border-radius:999px; font-size:11px; font-weight:700; ${st}">${escapeHtml(nivel || 'PENDENTE')}</span>`;
    }

    function creditBadge(analise) {
        if (!analise || analise.score === null || analise.score === undefined) {
            return `<div style="margin-top:4px;"><span style="font-size:11px; color:#64748b;">Crédito: pendente</span></div>`;
        }
        const map = {
            BAIXO: 'background:#dcfce7; color:#166534;',
            MODERADO: 'background:#fef3c7; color:#92400e;',
            ALTO: 'background:#ffedd5; color:#9a3412;',
            CRITICO: 'background:#fee2e2; color:#991b1b;'
        };
        const st = map[analise.faixa_risco] || 'background:#f1f5f9; color:#475569;';
        return `<div style="margin-top:4px;"><span style="display:inline-block; padding:2px 8px; border-radius:999px; font-size:10.5px; font-weight:700; ${st}">Crédito ${analise.score}/${analise.score_maximo || 100} • ${escapeHtml(analise.faixa_risco)}</span></div>`;
    }

    async function loadFila() {
        const params = new URLSearchParams({ apenas_fila: '1' });
        const q = document.getElementById('ap-q').value.trim();
        const status = document.getElementById('ap-status').value;
        const tipo = document.getElementById('ap-tipo').value;
        if (q) params.set('q', q);
        if (status) params.set('status', status);
        if (tipo) params.set('tipo_pessoa', tipo);

        try {
            const res = await fetch(`${API_URL}/precadastros?${params.toString()}`);
            const json = await res.json();
            const tbody = document.getElementById('ap-tbody');
            if (!json.success) {
                tbody.innerHTML = `<tr><td colspan="6" style="color:#b91c1c; text-align:center; padding:24px;">${escapeHtml(json.message)}</td></tr>`;
                return;
            }
            const list = json.data || [];
            document.getElementById('ap-count').innerText = `${list.length} registro(s) encontrado(s)`;
            if (list.length === 0) {
                tbody.innerHTML = `<tr><td colspan="6" style="color:#64748b; text-align:center; padding:30px;">Nenhum pré-cadastro encontrado com esses filtros.</td></tr>`;
                return;
            }

            tbody.innerHTML = list.map(item => {
                const risco = item.ultimo_aceite?.nivel_alerta || 'PENDENTE';
                const horasEspera = item.cliente_confirmou_em
                    ? Math.floor((Date.now() - new Date(item.cliente_confirmou_em).getTime()) / 3600000)
                    : 0;
                const slaHtml = item.status === 'CLIENTE_CONFIRMOU' && horasEspera >= 24
                    ? `<div style="font-size:11px; color:#dc2626; font-weight:700;">SLA: ${horasEspera}h aguardando</div>`
                    : '';

                return `
                    <tr>
                        <td>
                            <strong>#${item.id} — ${escapeHtml(item.razao_social)}</strong>
                            <div style="font-size:12px; color:#64748b;">${escapeHtml(item.cidade || '-')}/${escapeHtml(item.uf || '-')} • ${item.documentos_count || 0} doc(s)</div>
                        </td>
                        <td>
                            <span style="font-weight:600;">${escapeHtml(item.tipo_pessoa)}</span>
                            <div style="font-size:12px; color:#64748b;">${escapeHtml(item.cpf_cnpj)}</div>
                        </td>
                        <td>${escapeHtml(item.criador?.nome || '-')}</td>
                        <td>
                            ${riskBadge(risco)}
                            ${creditBadge(item.ultima_analise_credito)}
                        </td>
                        <td>
                            <strong style="${(item.status === 'NAO_RECONHECIDO' || item.status === 'ERRO_INTEGRACAO') ? 'color:#dc2626;' : (item.status === 'INTEGRADO' ? 'color:#15803d;' : '')}">${escapeHtml(item.status.replace(/_/g, ' '))}</strong>
                            ${item.codigo_sankhya_gerado ? `<div style="font-size:11px; color:#166534; font-weight:700;">CODPARC #${escapeHtml(item.codigo_sankhya_gerado)}</div>` : ''}
                            ${slaHtml}
                        </td>
                        <td style="text-align:center;">
                            <a href="{{ url('/aprovacoes-parceiros') }}/${item.id}" class="btn btn-primary" style="padding:6px 12px; font-size:12px; text-decoration:none;">Analisar</a>
                        </td>
                    </tr>
                `;
            }).join('');
        } catch (e) {
            showToast('Erro ao carregar fila de aprovação.', 'error');
        }
    }
</script>
@endsection
