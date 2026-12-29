@extends(auth()->user()->usaInterfaceMobile() ? 'layouts.representative' : 'layouts.app')

@section('page_title', 'Pré-Cadastros de Parceiros')

@section('styles')
<style>
    .pc-header-bar {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        margin-bottom: 16px;
    }
    .pc-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 16px;
        margin-bottom: 12px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.03);
    }
    .pc-badge {
        display: inline-flex;
        align-items: center;
        padding: 3px 9px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.03em;
    }
    .pc-status-RASCUNHO { background: #f1f5f9; color: #475569; }
    .pc-status-AGUARDANDO_CLIENTE { background: #dbeafe; color: #1d4ed8; }
    .pc-status-CLIENTE_CONFIRMOU { background: #fef3c7; color: #92400e; }
    .pc-status-PENDENTE_CLIENTE { background: #ffedd5; color: #c2410c; }
    .pc-status-APROVADO { background: #dcfce7; color: #15803d; }
    .pc-status-INTEGRANDO { background: #dbeafe; color: #1d4ed8; }
    .pc-status-INTEGRADO { background: #bbf7d0; color: #14532d; }
    .pc-status-ERRO_INTEGRACAO { background: #fee2e2; color: #991b1b; }
    .pc-status-RECUSADO { background: #fee2e2; color: #b91c1c; }
    .pc-status-CANCELADO { background: #e2e8f0; color: #64748b; }
    .pc-status-EXPIRADO { background: #f3f4f6; color: #6b7280; }

    .pc-modal-backdrop {
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.65);
        z-index: 9999;
        display: none;
        align-items: center;
        justify-content: center;
        padding: 16px;
    }
    .pc-modal-backdrop.open { display: flex; }
    .pc-modal-box {
        background: #ffffff;
        border-radius: 16px;
        max-width: 780px;
        width: 100%;
        max-height: 92vh;
        overflow-y: auto;
        padding: 20px;
        box-shadow: 0 20px 35px -5px rgba(0,0,0,0.25);
    }
    .pc-grid-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px;
    }
    @media (max-width: 640px) {
        .pc-grid-2 { grid-template-columns: 1fr; }
    }
    .pc-label {
        display: block;
        font-size: 12px;
        font-weight: 600;
        color: #334155;
        margin-bottom: 4px;
    }
    .pc-input {
        width: 100%;
        padding: 9px 11px;
        border-radius: 9px;
        border: 1px solid #cbd5e1;
        font-size: 13.5px;
        color: #0f172a;
        background: #ffffff;
        outline: none;
    }
    .pc-input:focus {
        border-color: #2563eb;
        box-shadow: 0 0 0 2px rgba(37,99,235,0.12);
    }
</style>
@endsection

@section('content')
<div style="padding: {{ auth()->user()->usaInterfaceMobile() ? '12px' : '0' }};">
    <div class="pc-header-bar">
        <div>
            <h2 style="margin:0; font-size:18px; color:#0f172a;">Pré-Cadastros de Clientes / Parceiros</h2>
            <p style="margin:4px 0 0 0; font-size:12.5px; color:#64748b;">Inicie o cadastro de PJ, PF ou Produtor Rural e envie o link de confirmação para o cliente.</p>
        </div>
        <button type="button" class="btn btn-primary" onclick="openPrecadastroModal()" style="padding:9px 16px; font-weight:700;">
            + Novo Pré-Cadastro
        </button>
    </div>

    <div class="pc-card" style="padding:12px 14px;">
        <div style="display:flex; flex-wrap:wrap; gap:10px; align-items:center;">
            <input type="text" id="filter-q" class="pc-input" placeholder="Buscar por Razão Social, Nome, CPF/CNPJ ou Cidade..." oninput="debounceLoad()" style="flex:1 1 220px;">
            <select id="filter-status" class="pc-input" onchange="loadPrecadastros()" style="flex:0 1 200px;">
                <option value="">Todos os Status</option>
                <option value="RASCUNHO">Rascunho</option>
                <option value="AGUARDANDO_CLIENTE">Aguardando Cliente</option>
                <option value="CLIENTE_CONFIRMOU">Cliente Confirmou (Em Análise)</option>
                <option value="PENDENTE_CLIENTE">Devolvido p/ Ajuste</option>
                <option value="APROVADO">Aprovado</option>
                <option value="INTEGRANDO">Integrando</option>
                <option value="INTEGRADO">Integrado (com CODPARC)</option>
                <option value="ERRO_INTEGRACAO">Erro Integração</option>
                <option value="RECUSADO">Recusado</option>
                <option value="EXPIRADO">Expirado</option>
                <option value="CANCELADO">Cancelado</option>
            </select>
            <select id="filter-tipo" class="pc-input" onchange="loadPrecadastros()" style="flex:0 1 170px;">
                <option value="">Todos os Tipos</option>
                <option value="PJ">Pessoa Jurídica (PJ)</option>
                <option value="PF">Pessoa Física (PF)</option>
                <option value="PRODUTOR_RURAL">Produtor Rural</option>
            </select>
        </div>
    </div>

    <div id="precadastros-list">
        <div class="pc-card" style="text-align:center; color:#64748b; padding:32px;">Carregando pré-cadastros...</div>
    </div>
</div>

<!-- Modal Criar / Editar Pré-Cadastro -->
<div id="precadastro-modal" class="pc-modal-backdrop" onclick="closePrecadastroModal()">
    <div class="pc-modal-box" onclick="event.stopPropagation()">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px;">
            <h3 id="pc-modal-title" style="margin:0; font-size:17px; color:#0f172a;">Novo Pré-Cadastro</h3>
            <button type="button" onclick="closePrecadastroModal()" style="background:none; border:none; font-size:22px; cursor:pointer; color:#64748b;">&times;</button>
        </div>

        <form id="pc-form" onsubmit="savePrecadastro(event)">
            <input type="hidden" id="pc-id">
            <input type="hidden" id="pc-fonte-dados" value="MANUAL">
            <input type="hidden" id="pc-codigo-ibge">

            <div class="pc-grid-2" style="margin-bottom:12px;">
                <div>
                    <label class="pc-label" for="pc-tipo-pessoa">Tipo de Pessoa *</label>
                    <select id="pc-tipo-pessoa" class="pc-input" required onchange="onTipoPessoaChange()">
                        <option value="PJ">Pessoa Jurídica (CNPJ)</option>
                        <option value="PF">Pessoa Física (CPF)</option>
                        <option value="PRODUTOR_RURAL">Produtor Rural (CPF + IE/CAR)</option>
                    </select>
                </div>
                <div>
                    <label class="pc-label" for="pc-cpf-cnpj">CPF / CNPJ *</label>
                    <div style="display:flex; gap:6px;">
                        <input type="text" id="pc-cpf-cnpj" class="pc-input" required placeholder="Somente números ou formatado">
                        <button type="button" id="btn-consultar-doc" class="btn btn-outline" onclick="consultarDocumento()" style="white-space:nowrap; font-weight:600;">Consultar</button>
                    </div>
                </div>
            </div>

            <div id="pc-consulta-alert" style="display:none; padding:10px 12px; border-radius:10px; font-size:12.5px; margin-bottom:12px;"></div>

            <div class="pc-grid-2" style="margin-bottom:12px;">
                <div>
                    <label class="pc-label" for="pc-razao-social">Razão Social / Nome Completo *</label>
                    <input type="text" id="pc-razao-social" class="pc-input" required>
                </div>
                <div>
                    <label class="pc-label" for="pc-nome-fantasia">Nome Fantasia / Apelido</label>
                    <input type="text" id="pc-nome-fantasia" class="pc-input">
                </div>
            </div>

            <div class="pc-grid-2" style="margin-bottom:12px;">
                <div>
                    <label class="pc-label" for="pc-ie">Inscrição Estadual (ou CAR)</label>
                    <input type="text" id="pc-ie" class="pc-input" placeholder="Opcional / Obrigatório p/ Produtor Rural">
                </div>
                <div>
                    <label class="pc-label" for="pc-contato-nome">Nome do Contato / Responsável</label>
                    <input type="text" id="pc-contato-nome" class="pc-input">
                </div>
            </div>

            <div class="pc-grid-2" style="margin-bottom:12px;">
                <div>
                    <label class="pc-label" for="pc-whatsapp">WhatsApp do Cliente</label>
                    <input type="text" id="pc-whatsapp" class="pc-input" placeholder="(11) 99999-9999">
                </div>
                <div>
                    <label class="pc-label" for="pc-email">E-mail do Cliente</label>
                    <input type="email" id="pc-email" class="pc-input" placeholder="cliente@empresa.com.br">
                </div>
            </div>

            <div class="pc-grid-2" style="margin-bottom:12px;">
                <div>
                    <label class="pc-label" for="pc-telefone">Telefone Fixo / Secundário</label>
                    <input type="text" id="pc-telefone" class="pc-input">
                </div>
                <div>
                    <label class="pc-label" for="pc-cep">CEP</label>
                    <div style="display:flex; gap:6px;">
                        <input type="text" id="pc-cep" class="pc-input" placeholder="00000000">
                        <button type="button" class="btn btn-outline" onclick="consultarCep()" style="white-space:nowrap;">Buscar CEP</button>
                    </div>
                </div>
            </div>

            <div class="pc-grid-2" style="margin-bottom:12px;">
                <div>
                    <label class="pc-label" for="pc-logradouro">Logradouro</label>
                    <input type="text" id="pc-logradouro" class="pc-input">
                </div>
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
                    <div>
                        <label class="pc-label" for="pc-numero">Número</label>
                        <input type="text" id="pc-numero" class="pc-input">
                    </div>
                    <div>
                        <label class="pc-label" for="pc-complemento">Complemento</label>
                        <input type="text" id="pc-complemento" class="pc-input">
                    </div>
                </div>
            </div>

            <div class="pc-grid-2" style="margin-bottom:12px;">
                <div>
                    <label class="pc-label" for="pc-bairro">Bairro</label>
                    <input type="text" id="pc-bairro" class="pc-input">
                </div>
                <div style="display:grid; grid-template-columns:2fr 1fr; gap:8px;">
                    <div>
                        <label class="pc-label" for="pc-cidade">Cidade</label>
                        <input type="text" id="pc-cidade" class="pc-input">
                    </div>
                    <div>
                        <label class="pc-label" for="pc-uf">UF</label>
                        <input type="text" id="pc-uf" class="pc-input" maxlength="2" style="text-transform:uppercase;">
                    </div>
                </div>
            </div>

            <div style="margin-bottom:16px;">
                <label class="pc-label" for="pc-obs">Observações do Representante</label>
                <textarea id="pc-obs" class="pc-input" rows="2"></textarea>
            </div>

            <div style="display:flex; justify-content:flex-end; gap:10px; flex-wrap:wrap;">
                <button type="button" class="btn btn-outline" onclick="closePrecadastroModal()">Fechar</button>
                <button type="submit" id="btn-save-pc" class="btn btn-primary" style="font-weight:700;">Salvar Rascunho</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Documentos / Convite / Detalhes -->
<div id="pc-actions-modal" class="pc-modal-backdrop" onclick="closeActionsModal()">
    <div class="pc-modal-box" onclick="event.stopPropagation()">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
            <h3 id="pca-title" style="margin:0; font-size:17px; color:#0f172a;">Gerenciar Pré-Cadastro</h3>
            <button type="button" onclick="closeActionsModal()" style="background:none; border:none; font-size:22px; cursor:pointer; color:#64748b;">&times;</button>
        </div>
        <div id="pca-body"></div>
    </div>
</div>
@endsection

@section('scripts')
<script>
    const PC_API = "{{ url('/api/v1') }}";
    const CSRF = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    let metaConfig = { docs_config: {} };
    let snapshotReceitaTemp = null;
    let searchTimer = null;
    let cachedList = [];

    function getDeviceFingerprint() {
        const raw = [
            navigator.userAgent,
            navigator.language,
            screen.width + 'x' + screen.height,
            Intl.DateTimeFormat().resolvedOptions().timeZone || ''
        ].join('|');
        let hash = 0;
        for (let i = 0; i < raw.length; i++) {
            hash = ((hash << 5) - hash) + raw.charCodeAt(i);
            hash |= 0;
        }
        return 'fp_' + Math.abs(hash).toString(16);
    }

    function captureQuickGps() {
        return new Promise((resolve) => {
            if (!navigator.geolocation) return resolve({});
            navigator.geolocation.getCurrentPosition(
                (pos) => resolve({
                    gps_latitude: pos.coords.latitude,
                    gps_longitude: pos.coords.longitude,
                    gps_precisao_m: pos.coords.accuracy
                }),
                () => resolve({}),
                { timeout: 3000, maximumAge: 60000 }
            );
        });
    }

    document.addEventListener('DOMContentLoaded', async () => {
        await loadMeta();
        await loadPrecadastros();
    });

    async function loadMeta() {
        try {
            const res = await fetch(`${PC_API}/precadastros/meta`);
            const json = await res.json();
            if (json.success) metaConfig = json.data;
        } catch (e) {}
    }

    function debounceLoad() {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(loadPrecadastros, 350);
    }

    async function loadPrecadastros() {
        const q = document.getElementById('filter-q').value.trim();
        const status = document.getElementById('filter-status').value;
        const tipo = document.getElementById('filter-tipo').value;
        const params = new URLSearchParams();
        if (q) params.set('q', q);
        if (status) params.set('status', status);
        if (tipo) params.set('tipo_pessoa', tipo);

        try {
            const res = await fetch(`${PC_API}/precadastros?${params.toString()}`);
            const json = await res.json();
            const container = document.getElementById('precadastros-list');
            if (!json.success) {
                container.innerHTML = `<div class="pc-card" style="color:#b91c1c;">${escapeHtml(json.message || 'Erro ao carregar lista.')}</div>`;
                return;
            }
            cachedList = json.data || [];
            if (cachedList.length === 0) {
                container.innerHTML = `<div class="pc-card" style="text-align:center; color:#64748b; padding:32px;">Nenhum pré-cadastro encontrado.</div>`;
                return;
            }

            container.innerHTML = cachedList.map(item => {
                const podeEditar = item.status === 'RASCUNHO' || item.status === 'PENDENTE_CLIENTE';
                const podeConvidar = ['RASCUNHO', 'AGUARDANDO_CLIENTE', 'PENDENTE_CLIENTE', 'EXPIRADO'].includes(item.status);
                const motivoBanner = item.motivo_devolucao_recusa
                    ? `<div style="margin-top:8px; padding:8px 10px; border-radius:8px; background:#fff7ed; border:1px solid #fed7aa; font-size:12px; color:#9a3412;"><strong>Motivo / Observação:</strong> ${escapeHtml(item.motivo_devolucao_recusa)}</div>`
                    : '';
                return `
                    <div class="pc-card">
                        <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:10px;">
                            <div>
                                <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                                    <strong style="font-size:15px; color:#0f172a;">#${item.id} — ${escapeHtml(item.razao_social)}</strong>
                                    <span class="pc-badge pc-status-${escapeHtml(item.status)}">${escapeHtml(item.status.replace(/_/g, ' '))}</span>
                                    ${item.codigo_sankhya_gerado ? `<span class="pc-badge" style="background:#dcfce7; color:#14532d;">CODPARC #${escapeHtml(item.codigo_sankhya_gerado)}</span>` : ''}
                                    <span class="pc-badge" style="background:#eff6ff; color:#1d4ed8;">${escapeHtml(item.tipo_pessoa)}</span>
                                </div>
                                <div style="font-size:12.5px; color:#64748b; margin-top:4px;">
                                    Doc: <strong>${escapeHtml(item.cpf_cnpj)}</strong> • ${escapeHtml(item.cidade || '-')}/${escapeHtml(item.uf || '-')} • Docs: <strong>${item.documentos_count || 0}</strong>
                                </div>
                                ${motivoBanner}
                            </div>
                            <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                ${podeEditar ? `<button type="button" class="btn btn-outline" style="padding:6px 11px; font-size:12px;" onclick="openEditPrecadastro(${item.id})">Editar</button>` : ''}
                                <button type="button" class="btn btn-outline" style="padding:6px 11px; font-size:12px;" onclick="openActionsModal(${item.id})">${podeConvidar ? 'Docs & Enviar Link' : 'Detalhes / Docs'}</button>
                            </div>
                        </div>
                    </div>
                `;
            }).join('');
        } catch (e) {
            showToast('Erro de comunicação ao listar pré-cadastros.', 'error');
        }
    }

    function openPrecadastroModal() {
        document.getElementById('pc-form').reset();
        document.getElementById('pc-id').value = '';
        document.getElementById('pc-fonte-dados').value = 'MANUAL';
        document.getElementById('pc-codigo-ibge').value = '';
        document.getElementById('pc-tipo-pessoa').disabled = false;
        document.getElementById('pc-cpf-cnpj').disabled = false;
        document.getElementById('btn-consultar-doc').style.display = 'inline-block';
        document.getElementById('pc-consulta-alert').style.display = 'none';
        document.getElementById('pc-modal-title').innerText = 'Novo Pré-Cadastro';
        snapshotReceitaTemp = null;
        document.getElementById('precadastro-modal').classList.add('open');
    }

    function openEditPrecadastro(id) {
        const item = cachedList.find(x => x.id === id);
        if (!item) return;
        openPrecadastroModal();
        document.getElementById('pc-id').value = item.id;
        document.getElementById('pc-modal-title').innerText = `Editar Pré-Cadastro #${item.id}`;
        document.getElementById('pc-tipo-pessoa').value = item.tipo_pessoa;
        document.getElementById('pc-tipo-pessoa').disabled = true;
        document.getElementById('pc-cpf-cnpj').value = item.cpf_cnpj;
        document.getElementById('pc-cpf-cnpj').disabled = true;
        document.getElementById('btn-consultar-doc').style.display = 'none';
        document.getElementById('pc-fonte-dados').value = item.fonte_dados || 'MANUAL';
        document.getElementById('pc-razao-social').value = item.razao_social || '';
        document.getElementById('pc-nome-fantasia').value = item.nome_fantasia || '';
        document.getElementById('pc-ie').value = item.inscricao_estadual || '';
        document.getElementById('pc-contato-nome').value = item.contato_nome || '';
        document.getElementById('pc-whatsapp').value = item.whatsapp || '';
        document.getElementById('pc-email').value = item.email || '';
        document.getElementById('pc-telefone').value = item.telefone || '';
        document.getElementById('pc-cep').value = item.cep || '';
        document.getElementById('pc-logradouro').value = item.logradouro || '';
        document.getElementById('pc-numero').value = item.numero || '';
        document.getElementById('pc-complemento').value = item.complemento || '';
        document.getElementById('pc-bairro').value = item.bairro || '';
        document.getElementById('pc-cidade').value = item.cidade || '';
        document.getElementById('pc-uf').value = item.uf || '';
        document.getElementById('pc-codigo-ibge').value = item.codigo_ibge || '';
        document.getElementById('pc-obs').value = item.observacoes_representante || '';
    }

    function closePrecadastroModal() {
        document.getElementById('precadastro-modal').classList.remove('open');
    }

    function onTipoPessoaChange() {
        document.getElementById('pc-consulta-alert').style.display = 'none';
    }

    async function consultarDocumento() {
        const doc = document.getElementById('pc-cpf-cnpj').value.replace(/\D/g, '');
        if (!doc) {
            showToast('Informe o CPF ou CNPJ para consultar.', 'warning');
            return;
        }
        const alertBox = document.getElementById('pc-consulta-alert');
        alertBox.style.display = 'block';
        alertBox.style.background = '#f1f5f9';
        alertBox.style.color = '#334155';
        alertBox.innerText = 'Consultando documento...';

        try {
            const res = await fetch(`${PC_API}/parceiros/consulta-documento/${doc}`);
            const json = await res.json();
            if (!json.success) {
                alertBox.style.background = '#fee2e2';
                alertBox.style.color = '#991b1b';
                alertBox.innerText = json.message || 'Documento inválido.';
                return;
            }
            const data = json.data;
            if (data.tipo_documento === 'CNPJ') {
                document.getElementById('pc-tipo-pessoa').value = 'PJ';
            } else if (document.getElementById('pc-tipo-pessoa').value === 'PJ') {
                document.getElementById('pc-tipo-pessoa').value = 'PF';
            }

            if (data.duplicado) {
                alertBox.style.background = '#fef2f2';
                alertBox.style.color = '#991b1b';
                alertBox.innerHTML = `<strong>Atenção — Duplicidade detectada:</strong> ${escapeHtml(data.duplicidade?.mensagem || '')}`;
                return;
            }

            document.getElementById('pc-fonte-dados').value = data.fonte_dados || 'MANUAL';
            snapshotReceitaTemp = data.dados || null;

            if (data.dados) {
                const d = data.dados;
                document.getElementById('pc-razao-social').value = d.razao_social || '';
                document.getElementById('pc-nome-fantasia').value = d.nome_fantasia || '';
                document.getElementById('pc-cep').value = d.cep || '';
                document.getElementById('pc-logradouro').value = d.logradouro || '';
                document.getElementById('pc-numero').value = d.numero || '';
                document.getElementById('pc-complemento').value = d.complemento || '';
                document.getElementById('pc-bairro').value = d.bairro || '';
                document.getElementById('pc-cidade').value = d.cidade || '';
                document.getElementById('pc-uf').value = d.uf || '';
                document.getElementById('pc-codigo-ibge').value = d.codigo_ibge || '';
                if (d.telefone && !document.getElementById('pc-telefone').value) {
                    document.getElementById('pc-telefone').value = d.telefone;
                }
                if (d.email && !document.getElementById('pc-email').value) {
                    document.getElementById('pc-email').value = d.email;
                }
                alertBox.style.background = '#dcfce7';
                alertBox.style.color = '#166534';
                alertBox.innerHTML = `Dados carregados via <strong>${escapeHtml(d.provedor || 'Receita Federal')}</strong> (Situação: ${escapeHtml(d.situacao_cadastral || '-')}).`;
            } else {
                alertBox.style.background = '#eff6ff';
                alertBox.style.color = '#1e40af';
                alertBox.innerText = data.aviso || 'Preencha os dados manualmente e anexe os documentos obrigatórios.';
            }
        } catch (e) {
            alertBox.style.background = '#fff7ed';
            alertBox.style.color = '#9a3412';
            alertBox.innerText = 'Falha ao consultar serviço externo. Preencha os dados manualmente.';
        }
    }

    async function consultarCep() {
        const cep = document.getElementById('pc-cep').value.replace(/\D/g, '');
        if (cep.length !== 8) {
            showToast('Informe um CEP com 8 dígitos.', 'warning');
            return;
        }
        try {
            const res = await fetch(`${PC_API}/parceiros/consulta-cep/${cep}`);
            const json = await res.json();
            if (!json.success) {
                showToast(json.message || 'CEP não encontrado.', 'warning');
                return;
            }
            const d = json.data;
            document.getElementById('pc-logradouro').value = d.logradouro || '';
            document.getElementById('pc-bairro').value = d.bairro || '';
            document.getElementById('pc-cidade').value = d.cidade || '';
            document.getElementById('pc-uf').value = d.uf || '';
            document.getElementById('pc-codigo-ibge').value = d.codigo_ibge || '';
        } catch (e) {
            showToast('Erro ao consultar CEP.', 'error');
        }
    }

    async function savePrecadastro(e) {
        e.preventDefault();
        const id = document.getElementById('pc-id').value;
        const isEdit = id !== '';
        const btn = document.getElementById('btn-save-pc');
        btn.disabled = true;

        const gps = await captureQuickGps();
        const payload = {
            tipo_pessoa: document.getElementById('pc-tipo-pessoa').value,
            cpf_cnpj: document.getElementById('pc-cpf-cnpj').value,
            fonte_dados: document.getElementById('pc-fonte-dados').value,
            snapshot_receita: snapshotReceitaTemp,
            razao_social: document.getElementById('pc-razao-social').value,
            nome_fantasia: document.getElementById('pc-nome-fantasia').value || null,
            inscricao_estadual: document.getElementById('pc-ie').value || null,
            contato_nome: document.getElementById('pc-contato-nome').value || null,
            whatsapp: document.getElementById('pc-whatsapp').value || null,
            email: document.getElementById('pc-email').value || null,
            telefone: document.getElementById('pc-telefone').value || null,
            cep: document.getElementById('pc-cep').value || null,
            logradouro: document.getElementById('pc-logradouro').value || null,
            numero: document.getElementById('pc-numero').value || null,
            complemento: document.getElementById('pc-complemento').value || null,
            bairro: document.getElementById('pc-bairro').value || null,
            cidade: document.getElementById('pc-cidade').value || null,
            uf: document.getElementById('pc-uf').value || null,
            codigo_ibge: document.getElementById('pc-codigo-ibge').value || null,
            observacoes_representante: document.getElementById('pc-obs').value || null,
            fingerprint: getDeviceFingerprint(),
            ...gps
        };

        try {
            const url = isEdit ? `${PC_API}/precadastros/${id}` : `${PC_API}/precadastros`;
            const res = await fetch(url, {
                method: isEdit ? 'PATCH' : 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
                body: JSON.stringify(payload)
            });
            const json = await res.json();
            if (json.success) {
                showToast(json.message || 'Pré-cadastro salvo!', 'success');
                closePrecadastroModal();
                await loadPrecadastros();
                if (!isEdit && json.data?.id) {
                    openActionsModal(json.data.id);
                }
            } else {
                showToast(json.message || 'Erro ao salvar pré-cadastro.', 'error');
            }
        } catch (err) {
            showToast('Erro de conexão ao salvar.', 'error');
        } finally {
            btn.disabled = false;
        }
    }

    async function openActionsModal(id) {
        document.getElementById('pca-title').innerText = `Pré-Cadastro #${id}`;
        document.getElementById('pca-body').innerHTML = `<p style="color:#64748b;">Carregando detalhes...</p>`;
        document.getElementById('pc-actions-modal').classList.add('open');

        try {
            const res = await fetch(`${PC_API}/precadastros/${id}`);
            const json = await res.json();
            if (!json.success) {
                document.getElementById('pca-body').innerHTML = `<p style="color:#b91c1c;">${escapeHtml(json.message)}</p>`;
                return;
            }
            const item = json.data;
            const docsTypes = (metaConfig.docs_config && metaConfig.docs_config[item.tipo_pessoa]) || [];
            const docsHtml = (item.documentos || []).map(d => `
                <div style="display:flex; justify-content:space-between; align-items:center; padding:8px 10px; border:1px solid #e2e8f0; border-radius:8px; margin-bottom:6px; font-size:12.5px;">
                    <div>
                        <strong>${escapeHtml(d.rotulo_documento || d.tipo_documento)}</strong>
                        <div style="color:#64748b; font-size:11.5px;">${escapeHtml(d.nome_original)} (${Math.round((d.tamanho_bytes || 0)/1024)} KB)</div>
                    </div>
                    <div style="display:flex; gap:6px;">
                        <a href="${PC_API}/precadastros/${item.id}/documentos/${d.id}/download" target="_blank" class="btn btn-outline" style="padding:4px 9px; font-size:11.5px; text-decoration:none;">Abrir</a>
                        ${item.status === 'RASCUNHO' || item.status === 'PENDENTE_CLIENTE' ? `<button type="button" class="btn btn-outline" style="padding:4px 9px; font-size:11.5px; color:#dc2626; border-color:#fca5a5;" onclick="deleteDoc(${item.id}, ${d.id})">Excluir</button>` : ''}
                    </div>
                </div>
            `).join('') || `<p style="font-size:12.5px; color:#64748b;">Nenhum documento anexado ainda.</p>`;

            const docOptions = docsTypes.map(t => `<option value="${escapeHtml(t.codigo)}">${escapeHtml(t.label)}${t.obrigatorio ? ' *' : ''}</option>`).join('');
            const podeConvidar = ['RASCUNHO', 'AGUARDANDO_CLIENTE', 'PENDENTE_CLIENTE', 'EXPIRADO'].includes(item.status);
            const podeEditar = ['RASCUNHO', 'PENDENTE_CLIENTE'].includes(item.status);

            const histHtml = (item.historico || []).slice(0, 8).map(h => `
                <div style="font-size:12px; padding:6px 0; border-bottom:1px solid #f1f5f9;">
                    <strong>${escapeHtml(h.evento)}</strong> — ${escapeHtml(h.descricao || '')}
                    <div style="color:#94a3b8; font-size:11px;">${new Date(h.created_at).toLocaleString('pt-BR')}</div>
                </div>
            `).join('');

            document.getElementById('pca-body').innerHTML = `
                <div style="margin-bottom:14px; padding:12px; background:#f8fafc; border-radius:10px; border:1px solid #e2e8f0; font-size:13px;">
                    <div><strong>${escapeHtml(item.razao_social)}</strong> (${escapeHtml(item.cpf_cnpj)})</div>
                    <div style="color:#64748b; margin-top:4px;">Status: <strong>${escapeHtml(item.status)}</strong> • WhatsApp: ${escapeHtml(item.whatsapp || '-')} • E-mail: ${escapeHtml(item.email || '-')}</div>
                </div>

                <h4 style="font-size:14px; margin:0 0 8px 0;">Documentos (${(item.documentos || []).length})</h4>
                ${docsHtml}

                ${podeEditar ? `
                <div style="margin:12px 0 16px 0; padding:12px; border:1px dashed #cbd5e1; border-radius:10px;">
                    <div class="pc-grid-2" style="margin-bottom:8px;">
                        <div>
                            <label class="pc-label">Tipo de Documento</label>
                            <select id="pca-doc-tipo" class="pc-input">${docOptions}</select>
                        </div>
                        <div>
                            <label class="pc-label">Arquivo (PDF, JPG ou PNG até 10 MB)</label>
                            <input type="file" id="pca-doc-file" class="pc-input" accept=".pdf,.jpg,.jpeg,.png">
                        </div>
                    </div>
                    <button type="button" class="btn btn-outline" onclick="uploadDoc(${item.id})">Anexar Documento</button>
                </div>` : ''}

                ${podeConvidar ? `
                <div style="margin-bottom:16px; padding:14px; background:#eff6ff; border:1px solid #bfdbfe; border-radius:10px;">
                    <h4 style="font-size:14px; margin:0 0 8px 0; color:#1e3a8a;">Enviar Link Seguro para o Cliente</h4>
                    <div class="pc-grid-2" style="margin-bottom:10px;">
                        <div>
                            <label class="pc-label">Canal de Envio</label>
                            <select id="pca-canal" class="pc-input">
                                <option value="ambos">WhatsApp + E-mail</option>
                                <option value="whatsapp">Somente WhatsApp</option>
                                <option value="email">Somente E-mail</option>
                            </select>
                        </div>
                        <div>
                            <label class="pc-label">WhatsApp</label>
                            <input type="text" id="pca-whats" class="pc-input" value="${escapeHtml(item.whatsapp || item.telefone || '')}">
                        </div>
                    </div>
                    <div style="margin-bottom:10px;">
                        <label class="pc-label">E-mail</label>
                        <input type="email" id="pca-email" class="pc-input" value="${escapeHtml(item.email || '')}">
                    </div>
                    <div id="pca-convite-result" style="display:none; margin-bottom:10px; padding:8px 10px; border-radius:8px; background:#ffffff; font-size:12px; word-break:break-all;"></div>
                    <button type="button" id="btn-enviar-convite" class="btn btn-primary" onclick="sendInvite(${item.id})" style="font-weight:700;">Disparar Convite ao Cliente</button>
                </div>` : ''}

                ${item.status !== 'APROVADO' && item.status !== 'CANCELADO' ? `
                <div style="margin-bottom:14px; text-align:right;">
                    <button type="button" class="btn btn-outline" style="color:#dc2626; border-color:#fca5a5;" onclick="cancelPrecadastro(${item.id})">Cancelar Pré-Cadastro</button>
                </div>` : ''}

                <h4 style="font-size:13.5px; margin:12px 0 6px 0;">Histórico Recente</h4>
                ${histHtml || '<p style="font-size:12px; color:#64748b;">Sem eventos.</p>'}
            `;
        } catch (e) {
            document.getElementById('pca-body').innerHTML = `<p style="color:#b91c1c;">Erro ao carregar detalhes.</p>`;
        }
    }

    function closeActionsModal() {
        document.getElementById('pc-actions-modal').classList.remove('open');
    }

    async function uploadDoc(id) {
        const fileEl = document.getElementById('pca-doc-file');
        const tipoEl = document.getElementById('pca-doc-tipo');
        if (!fileEl.files || !fileEl.files[0]) {
            showToast('Selecione um arquivo.', 'warning');
            return;
        }
        const fd = new FormData();
        fd.append('arquivo', fileEl.files[0]);
        fd.append('tipo_documento', tipoEl.value);
        fd.append('rotulo_documento', tipoEl.options[tipoEl.selectedIndex].text.replace(/\s*\*$/, ''));

        const res = await fetch(`${PC_API}/precadastros/${id}/documentos`, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
            body: fd
        });
        const json = await res.json();
        if (json.success) {
            showToast('Documento enviado!', 'success');
            await openActionsModal(id);
            await loadPrecadastros();
        } else {
            showToast(json.message || 'Erro no upload.', 'error');
        }
    }

    async function deleteDoc(id, docId) {
        const res = await fetch(`${PC_API}/precadastros/${id}/documentos/${docId}`, {
            method: 'DELETE',
            headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' }
        });
        const json = await res.json();
        if (json.success) {
            showToast('Documento removido.', 'success');
            await openActionsModal(id);
            await loadPrecadastros();
        } else {
            showToast(json.message || 'Erro ao remover.', 'error');
        }
    }

    async function sendInvite(id) {
        const btn = document.getElementById('btn-enviar-convite');
        btn.disabled = true;
        const gps = await captureQuickGps();
        const payload = {
            canal: document.getElementById('pca-canal').value,
            destino_whatsapp: document.getElementById('pca-whats').value,
            destino_email: document.getElementById('pca-email').value,
            fingerprint: getDeviceFingerprint(),
            ...gps
        };

        try {
            const res = await fetch(`${PC_API}/precadastros/${id}/convite`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
                body: JSON.stringify(payload)
            });
            const json = await res.json();
            if (json.success) {
                showToast(json.message, 'success');
                const box = document.getElementById('pca-convite-result');
                if (box && json.data?.debug_link) {
                    box.style.display = 'block';
                    box.innerHTML = `<strong>Link de homologação (teste):</strong> <a href="${escapeHtml(json.data.debug_link)}" target="_blank">${escapeHtml(json.data.debug_link)}</a>`;
                }
                await loadPrecadastros();
            } else {
                showToast(json.message || 'Erro ao enviar convite.', 'error');
            }
        } finally {
            btn.disabled = false;
        }
    }

    async function cancelPrecadastro(id) {
        if (!confirm('Deseja realmente cancelar este pré-cadastro?')) return;
        const res = await fetch(`${PC_API}/precadastros/${id}/cancelar`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
            body: JSON.stringify({})
        });
        const json = await res.json();
        if (json.success) {
            showToast('Pré-cadastro cancelado.', 'success');
            closeActionsModal();
            await loadPrecadastros();
        } else {
            showToast(json.message || 'Erro ao cancelar.', 'error');
        }
    }
</script>
@endsection
