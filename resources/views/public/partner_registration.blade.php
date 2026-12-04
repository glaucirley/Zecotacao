@extends('layouts.public')

@section('head_meta')
<meta name="robots" content="noindex,nofollow">
@endsection

@section('public_badge', 'Cadastro Seguro')

@section('styles')
<style>
    .pub-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        padding: 20px;
        margin-bottom: 16px;
        box-shadow: 0 2px 6px rgba(0,0,0,0.03);
    }
    .pub-grid-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px;
    }
    @media (max-width: 640px) {
        .pub-grid-2 { grid-template-columns: 1fr; }
    }
    .pub-label {
        display: block;
        font-size: 12px;
        font-weight: 600;
        color: #334155;
        margin-bottom: 4px;
    }
    .pub-input {
        width: 100%;
        padding: 10px 12px;
        border-radius: 10px;
        border: 1px solid #cbd5e1;
        font-size: 14px;
        color: #0f172a;
        background: #ffffff;
        outline: none;
    }
    .pub-input:focus {
        border-color: #2563eb;
        box-shadow: 0 0 0 2px rgba(37,99,235,0.12);
    }
    .pub-input:disabled {
        background: #f1f5f9;
        color: #64748b;
    }
    .pub-doc-slot {
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 12px;
        margin-bottom: 10px;
        background: #f8fafc;
    }
</style>
@endsection

@section('content')
<div style="max-width: 780px; margin: 0 auto;">
    @if($isLoggedInStaff)
        <div style="background:#fef3c7; border:1px solid #f59e0b; color:#92400e; border-radius:12px; padding:14px 16px; margin-bottom:16px; font-size:13.5px;">
            <strong>Modo Somente Leitura (Usuário Logado no Zé Cotação):</strong> você está autenticado como <strong>{{ $loggedUser->nome ?? 'colaborador' }}</strong>. Por regra antifraude, este link público só pode ser preenchido e confirmado diretamente pelo cliente sem sessão ativa no painel.
        </div>
    @endif

    @if($estadoTela === 'INVALIDO' || $estadoTela === 'EXPIRADO')
        <div class="pub-card" style="text-align:center; padding:36px 20px;">
            <div style="font-size:34px; margin-bottom:10px;">⚠️</div>
            <h2 style="margin:0 0 8px 0; color:#0f172a;">Link Indisponível</h2>
            <p style="margin:0; color:#64748b;">{{ $mensagemEstado }}</p>
        </div>
    @elseif($estadoTela === 'JA_CONCLUIDO')
        <div class="pub-card" style="text-align:center; padding:36px 20px;">
            <div style="font-size:36px; margin-bottom:10px;">✅</div>
            <h2 style="margin:0 0 8px 0; color:#15803d;">Cadastro Confirmado!</h2>
            <p style="margin:0 0 12px 0; color:#475569;">{{ $mensagemEstado }}</p>
            @if($precadastro)
                <div style="font-size:13px; color:#64748b;">Protocolo: <strong>#{{ $precadastro->id }}</strong> — {{ $precadastro->razao_social }}</div>
            @endif
        </div>
    @else
        <div class="pub-card">
            <h2 style="margin:0 0 6px 0; font-size:20px; color:#0f172a;">Confirmação de Cadastro Comercial</h2>
            <p style="margin:0; font-size:13px; color:#64748b;">
                Documento: <strong>{{ $precadastro->cpf_cnpj }}</strong> ({{ $precadastro->tipo_pessoa }})
            </p>
        </div>

        <!-- Etapa 1: Conferência de Dados -->
        <div class="pub-card">
            <h3 style="margin:0 0 12px 0; font-size:16px; color:#0f172a;">1. Confira e complete seus dados</h3>
            <form id="pub-dados-form" onsubmit="saveClientData(event)">
                <div class="pub-grid-2" style="margin-bottom:12px;">
                    <div>
                        <label class="pub-label">Razão Social / Nome Completo *</label>
                        <input type="text" id="c-razao" class="pub-input" value="{{ $precadastro->razao_social }}" required {{ $isLoggedInStaff ? 'disabled' : '' }}>
                    </div>
                    <div>
                        <label class="pub-label">Nome Fantasia / Apelido</label>
                        <input type="text" id="c-fantasia" class="pub-input" value="{{ $precadastro->nome_fantasia }}" {{ $isLoggedInStaff ? 'disabled' : '' }}>
                    </div>
                </div>

                <div class="pub-grid-2" style="margin-bottom:12px;">
                    <div>
                        <label class="pub-label">Inscrição Estadual / CAR</label>
                        <input type="text" id="c-ie" class="pub-input" value="{{ $precadastro->inscricao_estadual }}" {{ $isLoggedInStaff ? 'disabled' : '' }}>
                    </div>
                    <div>
                        <label class="pub-label">Nome do Responsável *</label>
                        <input type="text" id="c-contato" class="pub-input" value="{{ $precadastro->contato_nome }}" required {{ $isLoggedInStaff ? 'disabled' : '' }}>
                    </div>
                </div>

                <div class="pub-grid-2" style="margin-bottom:12px;">
                    <div>
                        <label class="pub-label">WhatsApp *</label>
                        <input type="text" id="c-whatsapp" class="pub-input" value="{{ $precadastro->whatsapp ?: $precadastro->telefone }}" required {{ $isLoggedInStaff ? 'disabled' : '' }}>
                    </div>
                    <div>
                        <label class="pub-label">E-mail *</label>
                        <input type="email" id="c-email" class="pub-input" value="{{ $precadastro->email }}" required {{ $isLoggedInStaff ? 'disabled' : '' }}>
                    </div>
                </div>

                <div class="pub-grid-2" style="margin-bottom:12px;">
                    <div>
                        <label class="pub-label">CEP *</label>
                        <input type="text" id="c-cep" class="pub-input" value="{{ $precadastro->cep }}" required {{ $isLoggedInStaff ? 'disabled' : '' }}>
                    </div>
                    <div>
                        <label class="pub-label">Telefone Secundário</label>
                        <input type="text" id="c-telefone" class="pub-input" value="{{ $precadastro->telefone }}" {{ $isLoggedInStaff ? 'disabled' : '' }}>
                    </div>
                </div>

                <div class="pub-grid-2" style="margin-bottom:12px;">
                    <div>
                        <label class="pub-label">Logradouro *</label>
                        <input type="text" id="c-logradouro" class="pub-input" value="{{ $precadastro->logradouro }}" required {{ $isLoggedInStaff ? 'disabled' : '' }}>
                    </div>
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
                        <div>
                            <label class="pub-label">Número *</label>
                            <input type="text" id="c-numero" class="pub-input" value="{{ $precadastro->numero }}" required {{ $isLoggedInStaff ? 'disabled' : '' }}>
                        </div>
                        <div>
                            <label class="pub-label">Complemento</label>
                            <input type="text" id="c-complemento" class="pub-input" value="{{ $precadastro->complemento }}" {{ $isLoggedInStaff ? 'disabled' : '' }}>
                        </div>
                    </div>
                </div>

                <div class="pub-grid-2" style="margin-bottom:12px;">
                    <div>
                        <label class="pub-label">Bairro *</label>
                        <input type="text" id="c-bairro" class="pub-input" value="{{ $precadastro->bairro }}" required {{ $isLoggedInStaff ? 'disabled' : '' }}>
                    </div>
                    <div style="display:grid; grid-template-columns:2fr 1fr; gap:8px;">
                        <div>
                            <label class="pub-label">Cidade *</label>
                            <input type="text" id="c-cidade" class="pub-input" value="{{ $precadastro->cidade }}" required {{ $isLoggedInStaff ? 'disabled' : '' }}>
                        </div>
                        <div>
                            <label class="pub-label">UF *</label>
                            <input type="text" id="c-uf" class="pub-input" maxlength="2" value="{{ $precadastro->uf }}" required {{ $isLoggedInStaff ? 'disabled' : '' }}>
                        </div>
                    </div>
                </div>

                <div style="margin-bottom:12px;">
                    <label class="pub-label">Observações Adicionais</label>
                    <textarea id="c-obs" class="pub-input" rows="2" {{ $isLoggedInStaff ? 'disabled' : '' }}>{{ $precadastro->observacoes_cliente }}</textarea>
                </div>

                @if(!$isLoggedInStaff)
                <button type="submit" id="btn-save-dados" class="btn btn-primary" style="font-weight:700;">Salvar Dados Conferidos</button>
                @endif
            </form>
        </div>

        <!-- Etapa 2: Documentos -->
        <div class="pub-card">
            <h3 style="margin:0 0 6px 0; font-size:16px; color:#0f172a;">2. Documentos (PDF, JPG ou PNG — máx. 10 MB por arquivo)</h3>
            <p style="margin:0 0 12px 0; font-size:12.5px; color:#64748b;">Anexe os documentos obrigatórios marcados com *.</p>

            @foreach($docsConfig as $docConf)
                <div class="pub-doc-slot">
                    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:6px;">
                        <strong style="font-size:13.5px; color:#1e293b;">
                            {{ $docConf['label'] }} @if(!empty($docConf['obrigatorio']))<span style="color:#dc2626;">*</span>@endif
                        </strong>
                    </div>
                    @if(!$isLoggedInStaff)
                    <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
                        <input type="file" id="file-{{ $docConf['codigo'] }}" accept=".pdf,.jpg,.jpeg,.png" style="font-size:12.5px; flex:1 1 220px;">
                        <button type="button" class="btn btn-outline" style="padding:6px 12px; font-size:12px;" onclick="uploadClientDoc('{{ $docConf['codigo'] }}', '{{ addslashes($docConf['label']) }}')">Enviar</button>
                    </div>
                    @endif
                </div>
            @endforeach

            <div id="docs-uploaded-list" style="margin-top:12px;">
                @foreach($precadastro->documentos as $d)
                    <div data-doc-id="{{ $d->id }}" style="display:flex; justify-content:space-between; align-items:center; padding:8px 10px; border:1px solid #bbf7d0; background:#f0fdf4; border-radius:8px; margin-bottom:6px; font-size:12.5px;">
                        <span>✓ <strong>{{ $d->rotulo_documento ?: $d->tipo_documento }}</strong> — {{ $d->nome_original }}</span>
                        @if(!$isLoggedInStaff && $d->enviado_por === 'CLIENTE')
                            <button type="button" class="btn btn-outline" style="padding:3px 8px; font-size:11px; color:#dc2626; border-color:#fca5a5;" onclick="deleteClientDoc({{ $d->id }})">Remover</button>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>

        <!-- Etapa 3: Termo, Check-in & OTP -->
        <div class="pub-card">
            <h3 style="margin:0 0 10px 0; font-size:16px; color:#0f172a;">3. Termo ({{ $termoVersao }}) e Confirmação por Código (OTP)</h3>
            <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:12px; font-size:12.5px; white-space:pre-line; max-height:200px; overflow-y:auto; margin-bottom:12px; color:#334155;">{{ $termoTexto }}</div>

            <label style="display:flex; align-items:flex-start; gap:8px; font-size:13px; font-weight:600; color:#0f172a; margin-bottom:14px; cursor:pointer;">
                <input type="checkbox" id="c-aceite-termo" style="margin-top:3px;" {{ $isLoggedInStaff ? 'disabled' : '' }}>
                <span>Li e aceito integralmente os termos de veracidade cadastral e tratamento de dados acima ({{ $termoVersao }}).</span>
            </label>

            @if(!$isLoggedInStaff)
            <div style="display:flex; flex-wrap:wrap; gap:8px; align-items:center; margin-bottom:10px; padding:12px; background:#eff6ff; border-radius:10px;">
                <select id="c-otp-canal" class="pub-input" style="max-width:190px;">
                    @if($precadastro->whatsapp || $convite->destino_whatsapp)
                        <option value="whatsapp">Enviar OTP via WhatsApp</option>
                    @endif
                    <option value="email">Enviar OTP via E-mail</option>
                </select>
                <button type="button" id="btn-send-otp" class="btn btn-outline" onclick="requestOtp()" style="font-weight:700;">Solicitar Código (6 dígitos)</button>
                <span id="otp-timer-label" style="font-size:12px; color:#1e40af; font-weight:600;"></span>
            </div>
            <div id="otp-feedback-box" style="display:none; padding:10px 12px; border-radius:10px; font-size:13px; margin-bottom:14px;"></div>

            <div class="pub-grid-2" style="align-items:end;">
                <div>
                    <label class="pub-label" for="c-otp-code">Código de Verificação (OTP) *</label>
                    <input type="text" id="c-otp-code" class="pub-input" maxlength="6" placeholder="000000" inputmode="numeric">
                </div>
                <div>
                    <button type="button" id="btn-accept-final" class="btn btn-primary" onclick="submitFinalAccept()" style="width:100%; padding:11px; font-weight:700;">Confirmar e Finalizar Cadastro</button>
                </div>
            </div>
            <div id="accept-feedback-box" style="display:none; padding:10px 12px; border-radius:10px; font-size:13px; margin-top:10px;"></div>
            <div style="font-size:11.5px; color:#64748b; margin-top:8px;">Ao confirmar, o navegador pode solicitar sua localização (GPS opcional) para validação antifraude.</div>
            @endif
        </div>
    @endif
</div>
@endsection

@section('scripts')
@if($estadoTela === 'ATIVO' && !$isLoggedInStaff)
<script>
    const PUB_BASE = "/cadastro/{{ $token }}";
    const CSRF = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const IS_STAGING = {{ app()->environment(['local', 'staging']) ? 'true' : 'false' }};
    let otpCooldownTimer = null;

    function setFeedbackBox(boxId, message, type = 'info') {
        const box = document.getElementById(boxId);
        if (!box) return;
        const palette = {
            success: { bg: '#dcfce7', border: '#86efac', color: '#166534' },
            error: { bg: '#fee2e2', border: '#fca5a5', color: '#991b1b' },
            warning: { bg: '#fef3c7', border: '#fcd34d', color: '#92400e' },
            info: { bg: '#eff6ff', border: '#bfdbfe', color: '#1e40af' }
        }[type] || { bg: '#eff6ff', border: '#bfdbfe', color: '#1e40af' };
        box.style.display = 'block';
        box.style.background = palette.bg;
        box.style.border = `1px solid ${palette.border}`;
        box.style.color = palette.color;
        box.innerHTML = message;
    }

    async function parseResponseSafe(res) {
        if (res.status === 419) {
            return { ok: false, status: 419, json: { success: false, message: 'Sua sessão desta página expirou. Recarregue a página (F5) e tente novamente.' } };
        }
        const text = await res.text();
        try {
            return { ok: res.ok, status: res.status, json: JSON.parse(text) };
        } catch (e) {
            return { ok: false, status: res.status, json: { success: false, message: `Resposta inesperada do servidor (HTTP ${res.status}).` } };
        }
    }

    function getClientFingerprint() {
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

    function captureOptionalGps() {
        return new Promise((resolve) => {
            if (!navigator.geolocation) return resolve({});
            navigator.geolocation.getCurrentPosition(
                (pos) => resolve({
                    gps_latitude: pos.coords.latitude,
                    gps_longitude: pos.coords.longitude,
                    gps_precisao_m: pos.coords.accuracy
                }),
                () => resolve({}),
                { enableHighAccuracy: true, timeout: 4500, maximumAge: 60000 }
            );
        });
    }

    async function saveClientData(e) {
        e.preventDefault();
        const btn = document.getElementById('btn-save-dados');
        btn.disabled = true;
        try {
            const payload = {
                razao_social: document.getElementById('c-razao').value,
                nome_fantasia: document.getElementById('c-fantasia').value,
                inscricao_estadual: document.getElementById('c-ie').value,
                contato_nome: document.getElementById('c-contato').value,
                whatsapp: document.getElementById('c-whatsapp').value,
                email: document.getElementById('c-email').value,
                telefone: document.getElementById('c-telefone').value,
                cep: document.getElementById('c-cep').value,
                logradouro: document.getElementById('c-logradouro').value,
                numero: document.getElementById('c-numero').value,
                complemento: document.getElementById('c-complemento').value,
                bairro: document.getElementById('c-bairro').value,
                cidade: document.getElementById('c-cidade').value,
                uf: document.getElementById('c-uf').value,
                observacoes_cliente: document.getElementById('c-obs').value,
            };
            const res = await fetch(`${PUB_BASE}/dados`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
                body: JSON.stringify(payload)
            });
            const { json } = await parseResponseSafe(res);
            showToast(json.message || (json.success ? 'Dados salvos!' : 'Erro ao salvar.'), json.success ? 'success' : 'error');
        } catch (err) {
            showToast('Erro de conexão ao salvar os dados.', 'error');
        } finally {
            btn.disabled = false;
        }
    }

    async function uploadClientDoc(codigo, label) {
        const input = document.getElementById(`file-${codigo}`);
        if (!input || !input.files || !input.files[0]) {
            showToast('Selecione um arquivo antes de clicar em Enviar.', 'warning');
            return;
        }
        const fd = new FormData();
        fd.append('arquivo', input.files[0]);
        fd.append('tipo_documento', codigo);
        fd.append('rotulo_documento', label);

        try {
            const res = await fetch(`${PUB_BASE}/documentos`, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
                body: fd
            });
            const { json } = await parseResponseSafe(res);
            if (json.success && json.data) {
                showToast('Documento anexado com sucesso!', 'success');
                input.value = '';
                const list = document.getElementById('docs-uploaded-list');
                const d = json.data;
                list.insertAdjacentHTML('beforeend', `
                    <div data-doc-id="${d.id}" style="display:flex; justify-content:space-between; align-items:center; padding:8px 10px; border:1px solid #bbf7d0; background:#f0fdf4; border-radius:8px; margin-bottom:6px; font-size:12.5px;">
                        <span>✓ <strong>${escapeHtml(d.rotulo_documento || d.tipo_documento)}</strong> — ${escapeHtml(d.nome_original)}</span>
                        <button type="button" class="btn btn-outline" style="padding:3px 8px; font-size:11px; color:#dc2626; border-color:#fca5a5;" onclick="deleteClientDoc(${d.id})">Remover</button>
                    </div>
                `);
            } else {
                showToast(json.message || 'Erro ao enviar documento.', 'error');
            }
        } catch (err) {
            showToast('Erro de conexão ao enviar documento.', 'error');
        }
    }

    async function deleteClientDoc(docId) {
        const res = await fetch(`${PUB_BASE}/documentos/${docId}`, {
            method: 'DELETE',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF }
        });
        const json = await res.json();
        if (json.success) {
            document.querySelector(`[data-doc-id="${docId}"]`)?.remove();
            showToast('Documento removido.', 'info');
        } else {
            showToast(json.message || 'Erro ao remover.', 'error');
        }
    }

    function startCooldown(seconds) {
        const btn = document.getElementById('btn-send-otp');
        const lbl = document.getElementById('otp-timer-label');
        clearInterval(otpCooldownTimer);
        let rem = seconds;
        btn.disabled = true;
        lbl.innerText = `Reenvio disponível em ${rem}s`;
        otpCooldownTimer = setInterval(() => {
            rem--;
            if (rem <= 0) {
                clearInterval(otpCooldownTimer);
                btn.disabled = false;
                lbl.innerText = '';
            } else {
                lbl.innerText = `Reenvio disponível em ${rem}s`;
            }
        }, 1000);
    }

    async function requestOtp() {
        const canal = document.getElementById('c-otp-canal').value;
        const btn = document.getElementById('btn-send-otp');
        const originalText = 'Solicitar Código (6 dígitos)';
        btn.disabled = true;
        btn.innerText = 'Enviando...';
        setFeedbackBox('otp-feedback-box', 'Enviando código de verificação...', 'info');

        try {
            const res = await fetch(`${PUB_BASE}/otp`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
                body: JSON.stringify({ canal })
            });
            const { json } = await parseResponseSafe(res);
            btn.innerText = originalText;

            if (json.success) {
                let extra = IS_STAGING && json.data?.canal === 'email'
                    ? ' <br><small>Ambiente de homologação: confira o código na caixa de testes em <strong>http://localhost:8025</strong> (Mailpit).</small>'
                    : '';
                setFeedbackBox('otp-feedback-box', `✓ <strong>${escapeHtml(json.message)}</strong>${extra}`, 'success');
                showToast(json.message, 'success');
                startCooldown(json.data?.cooldown_segundos || 60);
                document.getElementById('c-otp-code')?.focus();
            } else {
                const msg = json.message || 'Não foi possível enviar o OTP.';
                setFeedbackBox('otp-feedback-box', `⚠️ ${escapeHtml(msg)}`, res.status === 429 ? 'warning' : 'error');
                showToast(msg, res.status === 429 ? 'warning' : 'error');
                if (json.retry_after) {
                    startCooldown(json.retry_after);
                } else {
                    btn.disabled = false;
                }
            }
        } catch (e) {
            btn.innerText = originalText;
            btn.disabled = false;
            const errMsg = 'Erro de conexão ao solicitar OTP. Verifique sua internet e tente novamente.';
            setFeedbackBox('otp-feedback-box', `⚠️ ${errMsg}`, 'error');
            showToast(errMsg, 'error');
        }
    }

    async function submitFinalAccept() {
        if (!document.getElementById('c-aceite-termo').checked) {
            const m = 'Marque o aceite do termo antes de confirmar.';
            setFeedbackBox('accept-feedback-box', `⚠️ ${m}`, 'warning');
            showToast(m, 'warning');
            return;
        }
        const codigo = document.getElementById('c-otp-code').value.trim();
        if (codigo.length !== 6) {
            const m = 'Informe o código OTP de 6 dígitos.';
            setFeedbackBox('accept-feedback-box', `⚠️ ${m}`, 'warning');
            showToast(m, 'warning');
            return;
        }
        const btn = document.getElementById('btn-accept-final');
        btn.disabled = true;
        btn.innerText = 'Confirmando...';

        try {
            const gps = await captureOptionalGps();
            const res = await fetch(`${PUB_BASE}/aceite`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
                body: JSON.stringify({
                    aceite_termo: true,
                    codigo_otp: codigo,
                    fingerprint: getClientFingerprint(),
                    ...gps
                })
            });
            const { json } = await parseResponseSafe(res);
            if (json.success) {
                setFeedbackBox('accept-feedback-box', `✓ ${escapeHtml(json.message)}`, 'success');
                showToast(json.message, 'success');
                setTimeout(() => window.location.reload(), 1200);
            } else {
                const msg = json.message || 'Não foi possível confirmar o cadastro.';
                setFeedbackBox('accept-feedback-box', `⚠️ ${escapeHtml(msg)}`, 'error');
                showToast(msg, 'error');
            }
        } catch (e) {
            const errMsg = 'Erro de conexão ao confirmar cadastro.';
            setFeedbackBox('accept-feedback-box', `⚠️ ${errMsg}`, 'error');
            showToast(errMsg, 'error');
        } finally {
            btn.disabled = false;
            btn.innerText = 'Confirmar e Finalizar Cadastro';
        }
    }
</script>
@endif
@endsection
