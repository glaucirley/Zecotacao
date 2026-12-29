@extends($useMobileLayout ? 'layouts.representative' : 'layouts.app')

@section('title', 'Assistente de IA — Nova Cotação')
@section('page_title', 'Assistente de IA — Nova Cotação')
@if($useMobileLayout)
@section('hide_tab_bar', '1')
@endif

@section('styles')
<style>
    .ai-shell {
        display: flex;
        flex-direction: column;
        gap: 12px;
        max-width: 1440px;
        margin: 0 auto;
    }
    .ai-topbar {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 12px 16px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        flex-wrap: wrap;
        box-shadow: 0 1px 3px rgba(0,0,0,0.04);
    }
    .ai-client-picker {
        position: relative;
        flex: 1;
        min-width: 240px;
        max-width: 480px;
    }
    .ai-client-dropdown {
        position: absolute;
        top: 100%;
        left: 0;
        right: 0;
        z-index: 900;
        background: #ffffff;
        border: 1px solid #cbd5e1;
        border-radius: 10px;
        margin-top: 4px;
        max-height: 260px;
        overflow-y: auto;
        box-shadow: 0 14px 30px rgba(15,23,42,0.14);
        display: none;
    }
    .ai-client-option {
        padding: 10px 12px;
        border-bottom: 1px solid #f1f5f9;
        cursor: pointer;
        font-size: 13px;
    }
    .ai-client-option:hover {
        background: #f0fdf4;
    }
    .ai-model-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 5px 10px;
        border-radius: 999px;
        font-size: 11.5px;
        font-weight: 700;
        background: #f1f5f9;
        color: #334155;
        border: 1px solid #e2e8f0;
        white-space: nowrap;
    }
    .ai-model-pill.simulado {
        background: #fef3c7;
        color: #92400e;
        border-color: #fde68a;
    }
    .ai-model-pill.gemini, .ai-model-pill.openai, .ai-model-pill.claude {
        background: #ecfdf5;
        color: #065f46;
        border-color: #a7f3d0;
    }
    .ai-mobile-tabs {
        display: none;
        gap: 8px;
        background: #f1f5f9;
        padding: 4px;
        border-radius: 10px;
    }
    .ai-mobile-tab {
        flex: 1;
        border: none;
        background: transparent;
        padding: 8px 12px;
        border-radius: 8px;
        font-size: 13px;
        font-weight: 700;
        color: #475569;
        cursor: pointer;
    }
    .ai-mobile-tab.active {
        background: #ffffff;
        color: #0f2d5e;
        box-shadow: 0 1px 3px rgba(0,0,0,0.08);
    }
    .ai-grid {
        display: grid;
        grid-template-columns: minmax(0, 1.02fr) minmax(0, 1.18fr);
        gap: 14px;
        align-items: start;
    }
    .ai-pane {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        box-shadow: 0 2px 6px rgba(15,23,42,0.04);
        display: flex;
        flex-direction: column;
        overflow: hidden;
        min-height: 600px;
        max-height: calc(100vh - 190px);
    }
    .ai-pane-header {
        padding: 12px 16px;
        border-bottom: 1px solid #e2e8f0;
        background: #f8fafc;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        flex-wrap: wrap;
    }
    .ai-chat-body {
        flex: 1;
        overflow-y: auto;
        padding: 14px 16px;
        display: flex;
        flex-direction: column;
        gap: 10px;
        background: #f8fafc;
    }
    .ai-bubble {
        max-width: 88%;
        padding: 10px 13px;
        border-radius: 12px;
        font-size: 13px;
        line-height: 1.45;
        white-space: pre-wrap;
        word-break: break-word;
    }
    .ai-bubble.user {
        align-self: flex-end;
        background: #0f2d5e;
        color: #ffffff;
        border-bottom-right-radius: 4px;
    }
    .ai-bubble.assistant {
        align-self: flex-start;
        background: #ffffff;
        color: #1e293b;
        border: 1px solid #e2e8f0;
        border-bottom-left-radius: 4px;
    }
    .ai-bubble-meta {
        font-size: 10.5px;
        opacity: 0.7;
        margin-top: 5px;
    }
    .ai-chip {
        display: inline-block;
        padding: 6px 10px;
        border-radius: 999px;
        background: #eff6ff;
        border: 1px solid #bfdbfe;
        color: #1e40af;
        font-size: 11.5px;
        font-weight: 600;
        cursor: pointer;
        margin: 2px 4px 2px 0;
    }
    .ai-chip:hover {
        background: #dbeafe;
    }
    .ai-composer {
        padding: 12px 14px;
        border-top: 1px solid #e2e8f0;
        background: #ffffff;
        display: flex;
        flex-direction: column;
        gap: 8px;
    }
    .ai-composer-tools {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        flex-wrap: wrap;
    }
    .ai-disabled-tool {
        font-size: 11px;
        color: #64748b;
        background: #f1f5f9;
        border: 1px dashed #cbd5e1;
        border-radius: 6px;
        padding: 4px 8px;
        cursor: not-allowed;
    }
    .ai-attach-btn {
        font-size: 11.5px;
        font-weight: 700;
        color: #0f2d5e;
        background: #eff6ff;
        border: 1px solid #bfdbfe;
        border-radius: 6px;
        padding: 5px 10px;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        transition: all 0.14s ease;
    }
    .ai-attach-btn:hover:not(:disabled) {
        background: #dbeafe;
        border-color: #60a5fa;
    }
    .ai-attach-btn:disabled {
        opacity: 0.45;
        cursor: not-allowed;
    }
    #ai-attachment-preview {
        display: none;
        align-items: center;
        gap: 10px;
        padding: 8px 10px;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        background: #f8fafc;
    }
    #ai-attachment-preview.show {
        display: flex;
    }
    .ai-attach-thumb {
        width: 44px;
        height: 44px;
        border-radius: 7px;
        object-fit: cover;
        border: 1px solid #cbd5e1;
        flex-shrink: 0;
    }
    .ai-attach-pdf-icon {
        width: 44px;
        height: 44px;
        border-radius: 7px;
        background: #fee2e2;
        color: #b91c1c;
        border: 1px solid #fecaca;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 11.5px;
        font-weight: 800;
        flex-shrink: 0;
    }
    .ai-msg-media-img {
        display: block;
        max-width: 240px;
        max-height: 180px;
        border-radius: 8px;
        border: 1px solid rgba(255,255,255,0.22);
        object-fit: cover;
    }
    .ai-msg-media-pdf {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 6px 11px;
        border-radius: 8px;
        background: rgba(255,255,255,0.16);
        border: 1px solid rgba(255,255,255,0.28);
        color: #ffffff;
        text-decoration: none;
        font-size: 12px;
        font-weight: 700;
    }
    .ai-msg-media-pdf:hover {
        background: rgba(255,255,255,0.26);
    }
    .ai-items-body {
        flex: 1;
        overflow-y: auto;
        padding: 12px 14px;
        display: flex;
        flex-direction: column;
        gap: 10px;
    }
    .ai-item-card {
        border: 1px solid #e2e8f0;
        border-left: 4px solid #cbd5e1;
        border-radius: 10px;
        padding: 10px 12px;
        background: #ffffff;
    }
    .ai-item-card.ENCONTRADO {
        border-left-color: #10b981;
        background: #f0fdf4;
    }
    .ai-item-card.DUVIDA {
        border-left-color: #f59e0b;
        background: #fffbeb;
    }
    .ai-item-card.BLOQUEADO, .ai-item-card.NAO_ENCONTRADO {
        border-left-color: #ef4444;
        background: #fff1f2;
    }
    .ai-option-card {
        background: #ffffff;
        border: 1px solid #fcd34d;
        border-radius: 8px;
        padding: 8px 10px;
        margin-top: 6px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        cursor: pointer;
        transition: all 0.15s ease;
    }
    .ai-option-card:hover {
        border-color: #059669;
        background: #ecfdf5;
    }
    .ai-footer {
        padding: 12px 14px;
        border-top: 1px solid #e2e8f0;
        background: #f8fafc;
        display: flex;
        flex-direction: column;
        gap: 10px;
    }
    .ai-counters {
        display: flex;
        gap: 6px;
        flex-wrap: wrap;
        font-size: 11.5px;
        font-weight: 700;
    }
    .ai-cnt {
        padding: 2px 8px;
        border-radius: 999px;
    }
    .ai-cnt.ok { background: #d1fae5; color: #065f46; }
    .ai-cnt.warn { background: #fef3c7; color: #92400e; }
    .ai-cnt.err { background: #fee2e2; color: #991b1b; }

    @media (max-width: 960px) {
        .ai-mobile-tabs { display: flex; }
        .ai-grid { grid-template-columns: 1fr; }
        .ai-pane { max-height: none; min-height: 460px; }
        .ai-pane.mobile-hidden { display: none; }
    }
</style>
@endsection

@section('content')
<div class="ai-shell">
    <!-- Top bar: Client Selection + Active AI Model + Reset -->
    <div class="ai-topbar">
        <div class="ai-client-picker">
            <label style="display:block; font-size:11px; font-weight:700; color:#64748b; text-transform:uppercase; margin-bottom:4px;">
                1. Cliente da Cotação
            </label>
            <input type="text" id="ai-client-search" class="form-control"
                   placeholder="🔍 Buscar cliente por nome, código ou CNPJ..."
                   autocomplete="off" oninput="onAiClientSearch(this.value)" onfocus="onAiClientSearch(this.value)">
            <div id="ai-client-dropdown" class="ai-client-dropdown"></div>
            <div id="ai-selected-client-bar" style="display:none; margin-top:6px; font-size:12px; color:#065f46; background:#ecfdf5; border:1px solid #a7f3d0; border-radius:6px; padding:4px 8px; justify-content:space-between; align-items:center; gap:8px;">
                <span id="ai-selected-client-label" style="font-weight:700;"></span>
                <button type="button" onclick="resetClientAndSession()" style="border:none; background:none; color:#047857; font-size:11.5px; font-weight:700; cursor:pointer; text-decoration:underline;">Trocar</button>
            </div>
        </div>

        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
            <span id="ai-model-badge" class="ai-model-pill simulado">⏳ Carregando IA...</span>
            <span id="ai-usage-badge" style="font-size:11.5px; color:#64748b;"></span>
            <button type="button" class="btn btn-outline" onclick="resetClientAndSession()" style="padding:6px 12px; font-size:12px; font-weight:600;">
                + Nova Conversa
            </button>
        </div>
    </div>

    <!-- Mobile Tab Switcher -->
    <div class="ai-mobile-tabs">
        <button type="button" class="ai-mobile-tab active" id="mobile-tab-chat" onclick="switchAiMobileTab('chat')">💬 Chat</button>
        <button type="button" class="ai-mobile-tab" id="mobile-tab-items" onclick="switchAiMobileTab('items')">📋 Itens <span id="mobile-items-badge">(0)</span></button>
    </div>

    <!-- Split Screen -->
    <div class="ai-grid">
        <!-- LEFT: CHAT -->
        <div class="ai-pane" id="ai-pane-chat">
            <div class="ai-pane-header">
                <div>
                    <strong style="font-size:13.5px; color:#0f2d5e;">✨ 2. Envie o pedido no chat</strong>
                    <div style="font-size:11.5px; color:#64748b;">A IA extrai produto e quantidade; o Zé decide preço mínimo e regras.</div>
                </div>
            </div>

            <div class="ai-chat-body" id="ai-chat-messages">
                <div class="ai-bubble assistant">
                    <strong>Olá! Sou o Assistente de IA do Zé Cotação.</strong><br>
                    Primeiro selecione o <strong>cliente</strong> acima. Depois cole ou digite o pedido que eu listo tudo ao lado para você conferir antes de salvar.
                    <div style="margin-top:8px;">
                        <span style="font-size:11px; color:#64748b; display:block; margin-bottom:4px;">Exemplos rápidos (clique após escolher o cliente):</span>
                        <span class="ai-chip" onclick="fillExampleOrder('5 aerocid prata 500ml\n10 mata bicheira\n2 produto 88001\n3 item inexistente xyz')">Pedido misto (exato + dúvida + não encontrado)</span>
                        <span class="ai-chip" onclick="fillExampleOrder('2 cod 88001\n4 #88002\n10 vacina aftosa')">Pedido por código + descrição</span>
                    </div>
                </div>
            </div>

            <div class="ai-composer">
                <div id="ai-attachment-preview"></div>
                <textarea id="ai-message-input" class="form-control" rows="3" disabled
                          placeholder="Selecione um cliente acima para iniciar..."
                          onkeydown="if (event.key === 'Enter' && !event.shiftKey) { event.preventDefault(); sendAiMessage(); }"
                          style="resize:vertical; font-size:13px;"></textarea>
                <div class="ai-composer-tools">
                    <div style="display:flex; gap:6px; flex-wrap:wrap; align-items:center;">
                        <input type="file" id="ai-file-input" accept="image/jpeg,image/png,image/webp,application/pdf" style="display:none">
                        <button type="button" id="btn-ai-attach" class="ai-attach-btn" disabled onclick="triggerAiAttach()" title="Anexar foto (JPG/PNG/WEBP) ou PDF até 10 MB — ou cole print com Ctrl+V">
                            📎 Foto / PDF
                        </button>
                        <span class="ai-disabled-tool" title="Disponível na Entrega 3">🎤 Áudio (em breve)</span>
                    </div>
                    <button type="button" id="btn-ai-send" class="btn btn-primary" onclick="sendAiMessage()" disabled
                            style="padding:8px 18px; font-weight:700; font-size:13px;">
                        Enviar ➤
                    </button>
                </div>
            </div>
        </div>

        <!-- RIGHT: SIDE-BY-SIDE ITEM VERIFICATION -->
        <div class="ai-pane mobile-hidden" id="ai-pane-items">
            <div class="ai-pane-header">
                <strong style="font-size:13.5px; color:#0f2d5e;">📋 3. Conferência dos Itens</strong>
                <div class="ai-counters" id="ai-counters">
                    <span class="ai-cnt ok">🟢 0 prontos</span>
                    <span class="ai-cnt warn">🟡 0 dúvidas</span>
                    <span class="ai-cnt err">🔴 0 pendentes</span>
                </div>
            </div>

            <div class="ai-items-body" id="ai-items-list">
                <div style="text-align:center; padding:48px 20px; color:#94a3b8; font-size:13px;">
                    Os itens interpretados pela IA aparecerão aqui para conferência.<br>
                    Você pode escolher opções parecidas, ajustar quantidade/preço e só então salvar a cotação.
                </div>
            </div>

            <div class="ai-footer">
                <div style="display:grid; grid-template-columns:1.2fr 0.7fr; gap:8px;">
                    <div>
                        <label style="display:block; font-size:11px; font-weight:700; color:#475569; margin-bottom:2px;">Forma de Pagamento *</label>
                        <select id="ai-forma-pagamento" class="form-control" style="font-size:12.5px; padding:6px 8px;">
                            <option value="Selecione">Selecione...</option>
                        </select>
                    </div>
                    <div>
                        <label style="display:block; font-size:11px; font-weight:700; color:#475569; margin-bottom:2px;">Frete</label>
                        <select id="ai-frete-tipo" class="form-control" style="font-size:12.5px; padding:6px 8px;">
                            <option value="CIF">CIF</option>
                            <option value="FOB">FOB</option>
                        </select>
                    </div>
                </div>
                <input type="text" id="ai-obs-cliente" class="form-control" placeholder="Observação para o cliente (opcional)" style="font-size:12.5px; padding:6px 10px;">
                <div style="display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap;">
                    <div>
                        <span style="font-size:11px; color:#64748b; display:block;">Total estimado (itens prontos)</span>
                        <strong id="ai-total-estimado" style="font-size:18px; color:#0f2d5e;">R$ 0,00</strong>
                    </div>
                    <button type="button" id="btn-ai-save-quote" class="btn btn-primary" onclick="saveAiQuote(false)" disabled
                            style="background:#059669; border-color:#059669; padding:10px 18px; font-weight:700; font-size:13.5px;">
                        ✓ Salvar Cotação
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Busca Manual no Catálogo -->
<div id="ai-manual-search-modal" onclick="if (event.target === this) closeAiManualSearchModal()"
     style="display:none; position:fixed; inset:0; background:rgba(15,23,42,0.55); z-index:9999; align-items:center; justify-content:center; padding:16px;">
    <div style="background:#fff; border-radius:14px; width:100%; max-width:640px; max-height:86vh; display:flex; flex-direction:column; overflow:hidden; box-shadow:0 25px 50px -12px rgba(0,0,0,0.3);">
        <div style="padding:12px 16px; border-bottom:1px solid #e2e8f0; display:flex; justify-content:space-between; align-items:center; background:#f8fafc;">
            <strong style="font-size:14px; color:#0f2d5e;">🔍 Escolher Produto no Catálogo</strong>
            <button type="button" onclick="closeAiManualSearchModal()" style="border:none; background:none; font-size:22px; color:#64748b; cursor:pointer;">&times;</button>
        </div>
        <div style="padding:12px 16px;">
            <input type="text" id="ai-manual-prod-input" class="form-control" placeholder="Buscar por código, nome ou marca..." oninput="onAiManualProdSearch(this.value)">
        </div>
        <div id="ai-manual-prod-results" style="flex:1; overflow-y:auto; padding:0 16px 16px;"></div>
    </div>
</div>
@endsection

@section('scripts')
<script>
    const AI_API = "{{ url('/api/v1') }}";
    const AI_CSRF = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    let aiMeta = null;
    let aiSession = null;
    let aiClientTimer = null;
    let aiManualProdTimer = null;
    let aiManualTargetUid = null;
    let aiPendingFile = null;
    let aiPendingPreviewUrl = null;
    const AI_MAX_FILE_BYTES = 10 * 1024 * 1024;
    const AI_ALLOWED_MIMES = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

    function aiFormatBytes(bytes) {
        if (!bytes || bytes < 1024) return `${bytes || 0} B`;
        if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(0)} KB`;
        return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
    }

    function clearAiAttachment() {
        if (aiPendingPreviewUrl) {
            URL.revokeObjectURL(aiPendingPreviewUrl);
            aiPendingPreviewUrl = null;
        }
        aiPendingFile = null;
        const inp = document.getElementById('ai-file-input');
        if (inp) inp.value = '';
        const bar = document.getElementById('ai-attachment-preview');
        if (bar) {
            bar.classList.remove('show');
            bar.innerHTML = '';
        }
    }

    function triggerAiAttach() {
        if (!aiSession) {
            aiToast('Selecione um cliente antes de anexar foto ou PDF.', 'warning');
            return;
        }
        document.getElementById('ai-file-input')?.click();
    }

    async function aiCompressImageIfNeeded(file) {
        if (!file.type.startsWith('image/')) return file;
        const needsResize = file.size > 1.5 * 1024 * 1024;

        return new Promise((resolve) => {
            const img = new Image();
            const objUrl = URL.createObjectURL(file);
            img.onload = () => {
                URL.revokeObjectURL(objUrl);
                const maxDim = 1600;
                const scale = Math.min(1, maxDim / Math.max(img.width || 1, img.height || 1));
                if (scale >= 1 && !needsResize) {
                    resolve(file);
                    return;
                }
                try {
                    const canvas = document.createElement('canvas');
                    canvas.width = Math.max(1, Math.round(img.width * scale));
                    canvas.height = Math.max(1, Math.round(img.height * scale));
                    const ctx = canvas.getContext('2d');
                    ctx.fillStyle = '#ffffff';
                    ctx.fillRect(0, 0, canvas.width, canvas.height);
                    ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
                    canvas.toBlob((blob) => {
                        if (blob && blob.size > 0 && blob.size < file.size) {
                            const baseName = (file.name || 'foto').replace(/\.[^.]+$/, '');
                            resolve(new File([blob], `${baseName}.jpg`, { type: 'image/jpeg' }));
                        } else {
                            resolve(file);
                        }
                    }, 'image/jpeg', 0.82);
                } catch (err) {
                    resolve(file);
                }
            };
            img.onerror = () => {
                URL.revokeObjectURL(objUrl);
                resolve(file);
            };
            img.src = objUrl;
        });
    }

    async function handleAiSelectedFile(rawFile) {
        if (!rawFile) return;
        const mime = String(rawFile.type || '').toLowerCase();
        if (!AI_ALLOWED_MIMES.includes(mime)) {
            aiToast('Formato não permitido. Envie apenas JPG, PNG, WEBP ou PDF.', 'warning');
            return;
        }
        if (rawFile.size > AI_MAX_FILE_BYTES) {
            aiToast('O arquivo ultrapassa o limite máximo de 10 MB.', 'warning');
            return;
        }
        const processed = mime.startsWith('image/') ? await aiCompressImageIfNeeded(rawFile) : rawFile;
        if (processed.size > AI_MAX_FILE_BYTES) {
            aiToast('O arquivo comprimido ainda ultrapassa 10 MB.', 'warning');
            return;
        }
        clearAiAttachment();
        aiPendingFile = processed;
        const bar = document.getElementById('ai-attachment-preview');
        if (!bar) return;

        if (processed.type === 'application/pdf') {
            bar.innerHTML = `
                <div class="ai-attach-pdf-icon">PDF</div>
                <div style="flex:1; min-width:0;">
                    <div style="font-size:12.5px; font-weight:700; color:#0f172a; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">${aiEscape(processed.name || 'documento.pdf')}</div>
                    <div style="font-size:11px; color:#64748b;">${aiFormatBytes(processed.size)} · Pronto para enviar (legenda opcional)</div>
                </div>
                <button type="button" onclick="clearAiAttachment()" style="border:none; background:#e2e8f0; color:#334155; width:26px; height:26px; border-radius:999px; cursor:pointer; font-size:15px;">&times;</button>
            `;
        } else {
            aiPendingPreviewUrl = URL.createObjectURL(processed);
            const note = processed.size < rawFile.size ? ` (otimizada de ${aiFormatBytes(rawFile.size)})` : '';
            bar.innerHTML = `
                <img src="${aiPendingPreviewUrl}" alt="Prévia" class="ai-attach-thumb">
                <div style="flex:1; min-width:0;">
                    <div style="font-size:12.5px; font-weight:700; color:#0f172a; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">${aiEscape(processed.name || 'imagem.jpg')}</div>
                    <div style="font-size:11px; color:#64748b;">${aiFormatBytes(processed.size)}${note} · Legenda opcional</div>
                </div>
                <button type="button" onclick="clearAiAttachment()" style="border:none; background:#e2e8f0; color:#334155; width:26px; height:26px; border-radius:999px; cursor:pointer; font-size:15px;">&times;</button>
            `;
        }
        bar.classList.add('show');
        if (aiSession) document.getElementById('btn-ai-send').disabled = false;
        document.getElementById('ai-message-input')?.focus();
    }

    function aiEscape(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function aiMoney(val) {
        const n = parseFloat(val || 0);
        return n.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function aiHeaders() {
        return {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': AI_CSRF,
        };
    }

    function aiToast(msg, type = 'info') {
        if (typeof showToast === 'function') {
            showToast(msg, type);
        } else {
            alert(msg);
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        loadAiMeta();

        const fileInput = document.getElementById('ai-file-input');
        if (fileInput) {
            fileInput.addEventListener('change', () => {
                const f = fileInput.files && fileInput.files[0];
                if (f) handleAiSelectedFile(f);
            });
        }

        const msgInput = document.getElementById('ai-message-input');
        if (msgInput) {
            msgInput.addEventListener('paste', (e) => {
                const items = e.clipboardData?.items;
                if (!items || !aiSession) return;
                for (let i = 0; i < items.length; i++) {
                    if (items[i].type && items[i].type.startsWith('image/')) {
                        const file = items[i].getAsFile();
                        if (file) {
                            e.preventDefault();
                            handleAiSelectedFile(new File([file], `print-${Date.now()}.png`, { type: file.type }));
                            break;
                        }
                    }
                }
            });
        }
    });

    async function loadAiMeta() {
        try {
            const res = await fetch(`${AI_API}/assistente-ia/meta`);
            const json = await res.json();
            if (!res.ok || !json.success) {
                aiToast(json.message || 'Erro ao carregar Assistente de IA.', 'error');
                return;
            }
            aiMeta = json.data;
            const badge = document.getElementById('ai-model-badge');
            const rt = aiMeta.roteamento || {};
            const prov = aiMeta.provedor_texto || 'simulado';
            const lbl = (t) => {
                const p = rt[t]?.provedor || 'simulado';
                return p === 'simulado' ? 'Simulado' : p.toUpperCase();
            };
            badge.className = `ai-model-pill ${prov}`;
            badge.innerText = `✨ Texto: ${lbl('texto')} · Foto: ${lbl('foto')} · PDF: ${lbl('pdf')}`;

            document.getElementById('ai-usage-badge').innerText = `Uso hoje: ${aiMeta.usadas_hoje}/${aiMeta.limite_diario}`;

            const sel = document.getElementById('ai-forma-pagamento');
            sel.innerHTML = '<option value="Selecione">Selecione...</option>';
            (aiMeta.condicoes_pagamento || []).forEach(c => {
                const opt = document.createElement('option');
                opt.value = c.descricao;
                opt.dataset.condId = c.id;
                opt.innerText = c.descricao;
                sel.appendChild(opt);
            });
            if (!aiMeta.condicoes_pagamento || aiMeta.condicoes_pagamento.length === 0) {
                ['À Vista', 'Boleto 28 dias', 'Boleto 30/60'].forEach(desc => {
                    const opt = document.createElement('option');
                    opt.value = desc;
                    opt.innerText = desc;
                    sel.appendChild(opt);
                });
            }
        } catch (e) {
            aiToast('Erro de conexão ao carregar metadados da IA.', 'error');
        }
    }

    function onAiClientSearch(val) {
        clearTimeout(aiClientTimer);
        const dd = document.getElementById('ai-client-dropdown');
        aiClientTimer = setTimeout(async () => {
            try {
                const q = (val || '').trim();
                const res = await fetch(`${AI_API}/clientes?search=${encodeURIComponent(q)}&status=ativo&limit=15`);
                const json = await res.json();
                const list = json.data || [];
                if (list.length === 0) {
                    dd.innerHTML = '<div style="padding:10px; font-size:12px; color:#94a3b8;">Nenhum cliente encontrado na sua carteira.</div>';
                    dd.style.display = 'block';
                    return;
                }
                dd.innerHTML = list.map(p => `
                    <div class="ai-client-option" onclick="selectAiClient(${p.id})">
                        <div style="font-weight:700; color:#0f172a;">${aiEscape(p.razao_social)}</div>
                        <div style="font-size:11.5px; color:#64748b;">
                            Cód: ${aiEscape(p.codigo_sankhya || 'S/C')} · ${aiEscape(p.cidade || '')}/${aiEscape(p.uf || '')}
                            · Tabela: <strong>${aiEscape(p.codigo_tabela_preco || 'Sem tabela')}</strong>
                        </div>
                    </div>
                `).join('');
                dd.style.display = 'block';
            } catch (e) {}
        }, 220);
    }

    document.addEventListener('click', (e) => {
        const picker = document.querySelector('.ai-client-picker');
        const dd = document.getElementById('ai-client-dropdown');
        if (picker && dd && !picker.contains(e.target)) {
            dd.style.display = 'none';
        }
    });

    async function selectAiClient(parceiroId) {
        document.getElementById('ai-client-dropdown').style.display = 'none';
        try {
            const res = await fetch(`${AI_API}/assistente-ia/sessoes`, {
                method: 'POST',
                headers: aiHeaders(),
                body: JSON.stringify({ parceiro_id: parceiroId }),
            });
            const json = await res.json();
            if (!res.ok || !json.success) {
                aiToast(json.message || 'Não foi possível iniciar sessão.', 'error');
                return;
            }
            aiSession = json.data;
            const input = document.getElementById('ai-client-search');
            input.style.display = 'none';
            const bar = document.getElementById('ai-selected-client-bar');
            bar.style.display = 'flex';
            document.getElementById('ai-selected-client-label').innerText =
                `${aiSession.parceiro.razao_social} (Tab. ${aiSession.parceiro.codigo_tabela_preco || 'S/T'})`;

            const msgInput = document.getElementById('ai-message-input');
            msgInput.disabled = false;
            msgInput.placeholder = 'Ex.: 5 aerocid prata 500ml — ou cole um print (Ctrl+V) / anexe foto ou PDF';
            document.getElementById('btn-ai-send').disabled = false;
            document.getElementById('btn-ai-attach').disabled = false;
            msgInput.focus();

            renderSession();
        } catch (e) {
            aiToast('Erro de conexão ao iniciar conversa.', 'error');
        }
    }

    function resetClientAndSession() {
        aiSession = null;
        clearAiAttachment();
        document.getElementById('ai-client-search').style.display = 'block';
        document.getElementById('ai-client-search').value = '';
        document.getElementById('ai-selected-client-bar').style.display = 'none';
        const msgInput = document.getElementById('ai-message-input');
        msgInput.value = '';
        msgInput.disabled = true;
        msgInput.placeholder = 'Selecione um cliente acima para iniciar...';
        document.getElementById('btn-ai-send').disabled = true;
        document.getElementById('btn-ai-attach').disabled = true;
        document.getElementById('btn-ai-save-quote').disabled = true;
        document.getElementById('ai-chat-messages').innerHTML = `
            <div class="ai-bubble assistant">
                <strong>Nova conversa iniciada.</strong><br>
                Selecione um cliente acima e envie os itens do pedido.
                <div style="margin-top:8px;">
                    <span class="ai-chip" onclick="fillExampleOrder('5 aerocid prata 500ml\\n10 mata bicheira\\n2 produto 88001\\n3 item inexistente xyz')">Pedido misto</span>
                    <span class="ai-chip" onclick="fillExampleOrder('2 cod 88001\\n4 #88002\\n10 vacina aftosa')">Por código + descrição</span>
                </div>
            </div>
        `;
        document.getElementById('ai-items-list').innerHTML = `
            <div style="text-align:center; padding:48px 20px; color:#94a3b8; font-size:13px;">
                Selecione um cliente e envie o pedido no chat para conferir os itens aqui.
            </div>
        `;
        updateCountersAndTotal({ prontos: 0, duvidas: 0, pendentes: 0, total_estimado: 0 });
    }

    function fillExampleOrder(text) {
        if (!aiSession) {
            aiToast('Selecione um cliente primeiro antes de enviar o exemplo.', 'warning');
            document.getElementById('ai-client-search').focus();
            return;
        }
        const input = document.getElementById('ai-message-input');
        input.value = text;
        input.focus();
    }

    async function sendAiMessage() {
        if (!aiSession) {
            aiToast('Selecione um cliente primeiro.', 'warning');
            return;
        }
        const input = document.getElementById('ai-message-input');
        const texto = input.value.trim();
        const fileToSend = aiPendingFile;
        if (!fileToSend && texto.length < 2) return;

        const btn = document.getElementById('btn-ai-send');
        const attachBtn = document.getElementById('btn-ai-attach');
        btn.disabled = true;
        btn.innerText = fileToSend ? '⏳ Lendo anexo...' : '⏳ Processando...';
        input.disabled = true;
        attachBtn.disabled = true;

        try {
            let res;
            if (fileToSend) {
                const fd = new FormData();
                if (texto !== '') fd.append('texto', texto);
                fd.append('anexo', fileToSend, fileToSend.name || 'anexo');
                res = await fetch(`${AI_API}/assistente-ia/sessoes/${aiSession.id}/mensagens`, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': AI_CSRF,
                    },
                    body: fd,
                });
            } else {
                res = await fetch(`${AI_API}/assistente-ia/sessoes/${aiSession.id}/mensagens`, {
                    method: 'POST',
                    headers: aiHeaders(),
                    body: JSON.stringify({ texto }),
                });
            }
            const json = await res.json();
            if (json.data) {
                aiSession = json.data;
                renderSession();
            }
            if (res.ok && json.success) {
                input.value = '';
                clearAiAttachment();
                loadAiMeta();
            } else {
                aiToast(json.message || 'Erro ao processar mensagem.', 'error');
            }
        } catch (e) {
            aiToast('Erro de conexão ao enviar mensagem.', 'error');
        } finally {
            btn.disabled = false;
            btn.innerText = 'Enviar ➤';
            input.disabled = false;
            attachBtn.disabled = false;
            input.focus();
        }
    }

    function renderSession() {
        if (!aiSession) return;

        const chatEl = document.getElementById('ai-chat-messages');
        chatEl.innerHTML = (aiSession.mensagens || []).map(m => {
            const metaParts = [];
            if (m.role === 'assistant' && m.provedor && m.provedor !== 'sistema') {
                metaParts.push(`${m.provedor} / ${m.modelo}`);
                if (m.latencia_ms) metaParts.push(`${m.latencia_ms}ms`);
            }
            let mediaHtml = '';
            const rawText = String(m.conteudo_texto || '');
            const isAutoLabel = /^(?:PDF|Foto)\s+enviad[oa]:/u.test(rawText);
            if (m.anexo_url) {
                if (m.anexo_mime === 'application/pdf') {
                    mediaHtml = `<a href="${aiEscape(m.anexo_url)}" target="_blank" rel="noopener" class="ai-msg-media-pdf">📄 Abrir PDF${m.anexo_nome ? ` (${aiEscape(m.anexo_nome)})` : ''}</a>`;
                } else {
                    mediaHtml = `<a href="${aiEscape(m.anexo_url)}" target="_blank" rel="noopener"><img src="${aiEscape(m.anexo_url)}" alt="Anexo" class="ai-msg-media-img"></a>`;
                }
            }
            const textHtml = (rawText && !(m.anexo_url && isAutoLabel))
                ? `<div${mediaHtml ? ' style="margin-top:6px;"' : ''}>${aiEscape(rawText)}</div>`
                : '';
            return `
                <div class="ai-bubble ${m.role}">
                    ${mediaHtml}${textHtml}
                    ${metaParts.length ? `<div class="ai-bubble-meta">${aiEscape(metaParts.join(' · '))}</div>` : ''}
                </div>
            `;
        }).join('');
        chatEl.scrollTop = chatEl.scrollHeight;

        renderItemsList();
        updateCountersAndTotal(aiSession.resumo || { prontos: 0, duvidas: 0, pendentes: 0, total_estimado: 0 });
    }

    function renderItemsList() {
        const listEl = document.getElementById('ai-items-list');
        const items = aiSession?.itens || [];

        if (items.length === 0) {
            listEl.innerHTML = `<div style="text-align:center; padding:40px 20px; color:#94a3b8; font-size:13px;">Nenhum item na conferência ainda. Envie o pedido no chat ao lado.</div>`;
            return;
        }

        listEl.innerHTML = items.map(it => {
            const st = it.status || 'NAO_ENCONTRADO';
            const sel = it.produto_selecionado;
            const badge = st === 'ENCONTRADO'
                ? '<span style="background:#d1fae5; color:#065f46; padding:2px 7px; border-radius:999px; font-size:10.5px; font-weight:700;">🟢 Pronto</span>'
                : (st === 'DUVIDA'
                    ? '<span style="background:#fef3c7; color:#92400e; padding:2px 7px; border-radius:999px; font-size:10.5px; font-weight:700;">🟡 Em dúvida</span>'
                    : (st === 'BLOQUEADO'
                        ? '<span style="background:#fee2e2; color:#991b1b; padding:2px 7px; border-radius:999px; font-size:10.5px; font-weight:700;">🔴 Indisponível</span>'
                        : '<span style="background:#fee2e2; color:#991b1b; padding:2px 7px; border-radius:999px; font-size:10.5px; font-weight:700;">🔴 Não encontrado</span>'));

            let bodyHtml = '';
            if (st === 'ENCONTRADO' && sel) {
                const prop = parseFloat(it.preco_unit_proposto ?? sel.preco_inicial ?? 0);
                const sub = prop * (parseInt(it.qtd, 10) || 1);
                bodyHtml = `
                    <div style="font-weight:700; color:#064e3b; font-size:13px; margin-top:4px;">
                        [${aiEscape(sel.codigo_sankhya)}] ${aiEscape(sel.descricao)}
                        ${it.resolvido_por_apelido && it.origem_apelido
                            ? `<span style="display:inline-block; margin-left:6px; font-size:10px; font-weight:700; color:#92400e; background:#fef3c7; border:1px solid #fde68a; border-radius:999px; padding:1px 7px;">⚡ ${aiEscape(it.origem_apelido)}</span>`
                            : ''}
                    </div>
                    <div style="font-size:11.5px; color:#047857; margin-top:2px;">
                        Sug: R$ ${aiMoney(sel.preco_sugerido)} · Mín: R$ ${aiMoney(sel.preco_minimo)}
                        ${sel.estoque !== null ? ` · Estoque: <strong>${aiEscape(sel.estoque_formatado || sel.estoque)} ${aiEscape(sel.unidade || 'UN')}</strong>` : ''}
                    </div>
                    <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; margin-top:8px; flex-wrap:wrap;">
                        <div style="display:flex; align-items:center; gap:8px;">
                            <label style="font-size:11px; color:#475569;">Qtd
                                <input type="number" min="1" value="${it.qtd}" onchange="updateAiItem('${it.uid}', { qtd: this.value })"
                                       class="form-control" style="width:72px; padding:4px 6px; font-size:12.5px; display:inline-block;">
                            </label>
                            <label style="font-size:11px; color:#475569;">Unit R$
                                <input type="number" step="0.01" min="0.01" value="${prop.toFixed(2)}" onchange="updateAiItem('${it.uid}', { preco_unit_proposto: this.value })"
                                       class="form-control" style="width:94px; padding:4px 6px; font-size:12.5px; display:inline-block; text-align:right;">
                            </label>
                        </div>
                        <div style="display:flex; align-items:center; gap:8px;">
                            <strong style="font-size:13px; color:#0f2d5e;">R$ ${aiMoney(sub)}</strong>
                            <button type="button" class="btn btn-outline" style="padding:3px 8px; font-size:11px;" onclick="openAiManualSearchModal('${it.uid}', '${aiEscape(it.termo_produto).replace(/'/g, '')}')">Trocar</button>
                        </div>
                    </div>
                `;
            } else {
                const optionsHtml = (it.opcoes || []).map(op => `
                    <div class="ai-option-card" onclick="updateAiItem('${it.uid}', { produto_id: ${op.produto_id} })">
                        <div style="min-width:0; flex:1;">
                            <div style="font-weight:700; font-size:12.5px; color:#0f172a;">
                                [${aiEscape(op.codigo_sankhya)}] ${aiEscape(op.descricao)}
                                ${op.origem_apelido
                                    ? `<span style="display:inline-block; margin-left:5px; font-size:10px; font-weight:700; color:#92400e; background:#fef3c7; border:1px solid #fde68a; border-radius:999px; padding:1px 6px;">⭐ ${aiEscape(op.origem_apelido)}</span>`
                                    : ''}
                            </div>
                            <div style="font-size:11px; color:#64748b;">
                                ${op.cotavel_na_regiao
                                    ? `Mín: <strong style="color:#059669;">R$ ${aiMoney(op.preco_minimo)}</strong> · Sug: R$ ${aiMoney(op.preco_sugerido)} · Est: ${aiEscape(op.estoque_formatado || op.estoque ?? 0)} ${aiEscape(op.unidade || 'UN')}`
                                    : `<span style="color:#dc2626;">${aiEscape(op.motivo_indisponivel || 'Indisponível')}</span>`}
                            </div>
                        </div>
                        <span style="background:#059669; color:#fff; border-radius:6px; padding:4px 9px; font-size:11px; font-weight:700; white-space:nowrap;">Escolher</span>
                    </div>
                `).join('');

                bodyHtml = `
                    <div style="font-size:12px; color:#78350f; margin-top:4px;">${aiEscape(it.motivo || 'Selecione um produto do catálogo.')}</div>
                    ${sel && st === 'BLOQUEADO' ? `<div style="font-size:11.5px; font-weight:700; color:#991b1b; margin-top:4px;">[${aiEscape(sel.codigo_sankhya)}] ${aiEscape(sel.descricao)}</div>` : ''}
                    ${optionsHtml}
                    <div style="margin-top:8px; display:flex; align-items:center; justify-content:space-between; gap:8px;">
                        <span style="font-size:11.5px; color:#475569;">Qtd solicitada: <strong>${it.qtd}</strong></span>
                        <button type="button" class="btn btn-outline" style="padding:4px 10px; font-size:11.5px; font-weight:700; color:#1d4ed8; border-color:#93c5fd;" onclick="openAiManualSearchModal('${it.uid}', '${aiEscape(it.termo_produto).replace(/'/g, '')}')">🔍 Buscar outro produto</button>
                    </div>
                `;
            }

            return `
                <div class="ai-item-card ${st}">
                    <div style="display:flex; align-items:flex-start; justify-content:space-between; gap:8px;">
                        <div style="min-width:0;">
                            <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                                ${badge}
                                <span style="font-size:11.5px; color:#64748b;">Pedido: "<strong>${aiEscape(it.linha_original || it.termo_produto)}</strong>"</span>
                            </div>
                        </div>
                        <button type="button" onclick="removeAiItem('${it.uid}')" title="Remover item" style="border:none; background:none; color:#94a3b8; font-size:16px; cursor:pointer; line-height:1;">🗑️</button>
                    </div>
                    ${bodyHtml}
                </div>
            `;
        }).join('');
    }

    function updateCountersAndTotal(resumo) {
        const p = resumo.prontos || 0;
        const d = resumo.duvidas || 0;
        const e = resumo.pendentes || 0;
        document.getElementById('ai-counters').innerHTML = `
            <span class="ai-cnt ok">🟢 ${p} prontos</span>
            <span class="ai-cnt warn">🟡 ${d} dúvidas</span>
            <span class="ai-cnt err">🔴 ${e} pendentes</span>
        `;
        document.getElementById('mobile-items-badge').innerText = `(${p + d + e})`;
        document.getElementById('ai-total-estimado').innerText = `R$ ${aiMoney(resumo.total_estimado || 0)}`;
        document.getElementById('btn-ai-save-quote').disabled = !(aiSession && p > 0);
    }

    async function updateAiItem(uid, patch) {
        if (!aiSession) return;
        try {
            const res = await fetch(`${AI_API}/assistente-ia/sessoes/${aiSession.id}/itens/${uid}`, {
                method: 'PATCH',
                headers: aiHeaders(),
                body: JSON.stringify(patch),
            });
            const json = await res.json();
            if (res.ok && json.success) {
                aiSession = json.data;
                renderItemsList();
                updateCountersAndTotal(aiSession.resumo);
            } else {
                aiToast(json.message || 'Não foi possível atualizar o item.', 'error');
            }
        } catch (e) {
            aiToast('Erro de conexão ao atualizar item.', 'error');
        }
    }

    async function removeAiItem(uid) {
        if (!aiSession) return;
        try {
            const res = await fetch(`${AI_API}/assistente-ia/sessoes/${aiSession.id}/itens/${uid}`, {
                method: 'DELETE',
                headers: aiHeaders(),
            });
            const json = await res.json();
            if (res.ok && json.success) {
                aiSession = json.data;
                renderItemsList();
                updateCountersAndTotal(aiSession.resumo);
            }
        } catch (e) {
            aiToast('Erro ao remover item.', 'error');
        }
    }

    async function saveAiQuote(ignorarPendentes = false) {
        if (!aiSession) return;
        const sel = document.getElementById('ai-forma-pagamento');
        const forma = sel.value;
        if (!forma || forma === 'Selecione') {
            aiToast('Escolha a Forma de Pagamento antes de salvar.', 'warning');
            sel.focus();
            return;
        }
        const selectedOpt = sel.options[sel.selectedIndex];
        const condId = selectedOpt?.dataset?.condId ? parseInt(selectedOpt.dataset.condId, 10) : null;

        const btn = document.getElementById('btn-ai-save-quote');
        btn.disabled = true;
        btn.innerText = '⏳ Salvando...';

        try {
            const res = await fetch(`${AI_API}/assistente-ia/sessoes/${aiSession.id}/salvar-cotacao`, {
                method: 'POST',
                headers: aiHeaders(),
                body: JSON.stringify({
                    forma_pagamento: forma,
                    condicao_pagamento_id: condId,
                    frete_tipo: document.getElementById('ai-frete-tipo').value,
                    observacao_cliente: document.getElementById('ai-obs-cliente').value.trim() || null,
                    ignorar_pendentes: ignorarPendentes,
                }),
            });
            const json = await res.json();
            if (res.ok && json.success) {
                aiToast(json.message || 'Cotação criada com sucesso!', 'success');
                setTimeout(() => { window.location.href = json.redirect_url; }, 600);
                return;
            }
            if (json.code === 'TEM_ITENS_DUVIDA' && !ignorarPendentes) {
                if (confirm(`${json.message}\n\nDeseja salvar mesmo assim apenas os itens 🟢 prontos?`)) {
                    btn.disabled = false;
                    btn.innerText = '✓ Salvar Cotação';
                    return saveAiQuote(true);
                }
            } else {
                aiToast(json.message || 'Não foi possível salvar a cotação.', 'error');
            }
        } catch (e) {
            aiToast('Erro de conexão ao salvar cotação.', 'error');
        } finally {
            btn.disabled = false;
            btn.innerText = '✓ Salvar Cotação';
        }
    }

    function openAiManualSearchModal(uid, initialTerm) {
        aiManualTargetUid = uid;
        const modal = document.getElementById('ai-manual-search-modal');
        const input = document.getElementById('ai-manual-prod-input');
        modal.style.display = 'flex';
        input.value = initialTerm || '';
        input.focus();
        onAiManualProdSearch(input.value);
    }

    function closeAiManualSearchModal() {
        document.getElementById('ai-manual-search-modal').style.display = 'none';
        aiManualTargetUid = null;
    }

    function renderAiManualVariationsPrefix(uid) {
        const it = (aiSession?.itens || []).find(i => i.uid === uid);
        const curId = it?.produto_selecionado?.produto_id ? String(it.produto_selecionado.produto_id) : null;
        const ops = (Array.isArray(it?.opcoes) ? it.opcoes : []).filter(o => !curId || String(o.produto_id) !== curId);
        if (ops.length === 0) return '';
        return `
            <div style="margin-bottom:10px; padding-bottom:10px; border-bottom:1px solid #e2e8f0;">
                <div style="font-size:11px; font-weight:800; color:#0f2d5e; text-transform:uppercase; letter-spacing:0.03em; margin-bottom:6px;">⇄ Variações / opções parecidas</div>
                ${ops.map(op => {
                    const ok = op.cotavel_na_regiao !== false && parseFloat(op.preco_minimo || 0) > 0;
                    const aliasBadge = op.origem_apelido
                        ? `<span style="display:inline-block; margin-left:5px; font-size:9.5px; font-weight:700; color:#92400e; background:#fef3c7; border:1px solid #fde68a; border-radius:999px; padding:1px 6px;">⭐ ${aiEscape(op.origem_apelido)}</span>`
                        : '';
                    return `
                        <div class="ai-option-card" style="border-color:#bfdbfe; background:#eff6ff; ${ok ? '' : 'opacity:0.6; cursor:not-allowed;'}" onclick="${ok ? `pickManualProduct(${op.produto_id})` : ''}">
                            <div>
                                <div style="font-weight:700; font-size:12.5px; color:#0f172a;">[${aiEscape(op.codigo_sankhya)}] ${aiEscape(op.descricao)}${aliasBadge}</div>
                                <div style="font-size:11px; color:#475569;">
                                    ${ok ? `Mín: <strong style="color:#059669;">R$ ${aiMoney(op.preco_minimo)}</strong> · Sug: R$ ${aiMoney(op.preco_sugerido)} · Est: ${aiEscape(op.estoque_formatado || op.estoque ?? 0)} ${aiEscape(op.unidade || 'UN')}` : `<span style="color:#dc2626;">${aiEscape(op.motivo_indisponivel || 'Indisponível')}</span>`}
                                </div>
                            </div>
                            <span style="background:#059669; color:#fff; border-radius:6px; padding:4px 9px; font-size:11px; font-weight:700;">Trocar</span>
                        </div>
                    `;
                }).join('')}
            </div>
        `;
    }

    function onAiManualProdSearch(q) {
        clearTimeout(aiManualProdTimer);
        const container = document.getElementById('ai-manual-prod-results');
        aiManualProdTimer = setTimeout(async () => {
            if (!aiSession?.parceiro) return;
            const prefixHtml = renderAiManualVariationsPrefix(aiManualTargetUid);
            container.innerHTML = prefixHtml + '<div style="padding:12px; color:#64748b; font-size:12px;">Buscando produtos...</div>';
            try {
                const res = await fetch(`${AI_API}/produtos?parceiro_id=${aiSession.parceiro.id}&search=${encodeURIComponent(q || '')}&limit=20`);
                const json = await res.json();
                const list = json.data || [];
                if (list.length === 0) {
                    container.innerHTML = prefixHtml + '<div style="padding:12px; color:#94a3b8; font-size:12px;">Nenhum produto encontrado.</div>';
                    return;
                }
                const catHead = prefixHtml ? '<div style="font-size:11px; font-weight:800; color:#64748b; text-transform:uppercase; letter-spacing:0.03em; margin-bottom:4px;">Resultados do catálogo</div>' : '';
                container.innerHTML = prefixHtml + catHead + list.map(p => `
                    <div class="ai-option-card" style="border-color:#e2e8f0;" onclick="pickManualProduct(${p.id})">
                        <div>
                            <div style="font-weight:700; font-size:12.5px;">[${aiEscape(p.codigo_sankhya)}] ${aiEscape(p.descricao)}</div>
                            <div style="font-size:11px; color:#64748b;">
                                ${p.cotavel !== false && parseFloat(p.preco_sugerido || 0) > 0
                                    ? `Mín: <strong style="color:#059669;">R$ ${aiMoney(p.preco_minimo)}</strong> · Sug: R$ ${aiMoney(p.preco_sugerido)} · Est: ${aiEscape(p.estoque_formatado || p.estoque ?? 0)} ${aiEscape(p.unidade || 'UN')}`
                                    : '<span style="color:#dc2626;">Sem preço na tabela da região</span>'}
                            </div>
                        </div>
                        <span style="background:#2563eb; color:#fff; border-radius:6px; padding:4px 9px; font-size:11px; font-weight:700;">Selecionar</span>
                    </div>
                `).join('');
            } catch (e) {
                container.innerHTML = '<div style="padding:12px; color:#dc2626; font-size:12px;">Erro ao buscar produtos.</div>';
            }
        }, 250);
    }

    async function pickManualProduct(prodId) {
        if (!aiManualTargetUid) return;
        const uid = aiManualTargetUid;
        closeAiManualSearchModal();
        await updateAiItem(uid, { produto_id: prodId });
    }

    function switchAiMobileTab(tab) {
        const chatPane = document.getElementById('ai-pane-chat');
        const itemsPane = document.getElementById('ai-pane-items');
        const btnChat = document.getElementById('mobile-tab-chat');
        const btnItems = document.getElementById('mobile-tab-items');
        if (tab === 'chat') {
            chatPane.classList.remove('mobile-hidden');
            itemsPane.classList.add('mobile-hidden');
            btnChat.classList.add('active');
            btnItems.classList.remove('active');
        } else {
            chatPane.classList.add('mobile-hidden');
            itemsPane.classList.remove('mobile-hidden');
            btnChat.classList.remove('active');
            btnItems.classList.add('active');
        }
    }
</script>
@endsection
