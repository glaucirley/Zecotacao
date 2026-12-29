@if(
    auth()->check()
    && auth()->user()->podeUsarAssistenteIa()
    && filter_var(\App\Models\ParametroSistema::getVal('ASSISTENTE_IA_ATIVO', true), FILTER_VALIDATE_BOOLEAN)
    && !request()->is('cotacoes/assistente*')
)
<style>
    /* =======================================================
       ZE COTACAO - FLOATING AI ASSISTANT WIDGET (aiw-*)
       ======================================================= */
    #aiw-launcher {
        position: fixed;
        right: 22px;
        bottom: 20px;
        z-index: 9400;
        display: inline-flex;
        align-items: center;
        gap: 10px;
        padding: 9px 15px 9px 10px;
        border: 1px solid rgba(255, 255, 255, 0.22);
        border-radius: 16px;
        background: linear-gradient(135deg, #065f46 0%, #10b981 100%);
        color: #ffffff;
        font-family: inherit;
        text-align: left;
        cursor: pointer;
        box-shadow: 0 12px 28px rgba(6, 95, 70, 0.36), 0 4px 10px rgba(16, 185, 129, 0.24);
        transition: transform 0.16s ease, box-shadow 0.16s ease, filter 0.16s ease;
    }
    #aiw-launcher:hover {
        transform: translateY(-2px);
        filter: brightness(1.04);
        box-shadow: 0 16px 34px rgba(6, 95, 70, 0.44), 0 6px 14px rgba(16, 185, 129, 0.3);
    }
    .aiw-launcher-icon {
        width: 34px;
        height: 34px;
        border-radius: 10px;
        background: rgba(255, 255, 255, 0.18);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .aiw-launcher-copy {
        display: flex;
        flex-direction: column;
        line-height: 1.15;
    }
    .aiw-launcher-title {
        font-size: 13.5px;
        font-weight: 800;
        letter-spacing: 0.01em;
    }
    .aiw-launcher-sub {
        font-size: 10.5px;
        font-weight: 600;
        color: rgba(255, 255, 255, 0.85);
        margin-top: 2px;
    }
    #aiw-launcher-badge {
        display: none;
        position: absolute;
        top: -7px;
        right: -7px;
        min-width: 22px;
        height: 22px;
        padding: 0 6px;
        border-radius: 999px;
        background: #0b1526;
        border: 2px solid #ffffff;
        color: #fbbf24;
        font-size: 11px;
        font-weight: 800;
        align-items: center;
        justify-content: center;
        box-shadow: 0 4px 10px rgba(11, 21, 38, 0.28);
    }

    #aiw-launcher.aiw-raised {
        bottom: 92px;
    }
    #aiw-launcher.aiw-rep-dashboard {
        bottom: 146px;
        right: max(16px, calc(50vw - 224px));
    }
    #aiw-popover {
        position: fixed;
        right: 22px;
        bottom: 82px;
        z-index: 9500;
        width: 420px;
        max-width: calc(100vw - 24px);
        height: 560px;
        max-height: calc(100vh - 104px);
        background: #ffffff;
        border-radius: 16px;
        box-shadow: 0 28px 65px rgba(11, 21, 38, 0.28), 0 0 0 1px rgba(15, 23, 42, 0.08);
        display: none;
        overflow: hidden;
        font-family: inherit;
        transition: width 0.22s ease;
    }
    #aiw-popover.aiw-raised {
        bottom: 154px;
        max-height: calc(100vh - 174px);
    }
    #aiw-popover.aiw-open {
        display: flex;
    }
    #aiw-popover.aiw-expanded {
        width: 790px;
    }

    /* Dark Left Drawer (Itens da Cotação) */
    #aiw-drawer {
        display: none;
        width: 345px;
        min-width: 345px;
        background: #0b1526;
        color: #ffffff;
        flex-direction: column;
        border-right: 1px solid rgba(255, 255, 255, 0.08);
    }
    #aiw-popover.aiw-expanded #aiw-drawer {
        display: flex;
    }
    .aiw-drawer-header {
        height: 50px;
        min-height: 50px;
        padding: 0 16px;
        display: flex;
        align-items: center;
        gap: 8px;
        border-bottom: 1px solid rgba(255, 255, 255, 0.08);
        font-size: 13.5px;
        font-weight: 700;
    }
    .aiw-drawer-count {
        min-width: 20px;
        height: 20px;
        padding: 0 6px;
        border-radius: 999px;
        background: rgba(148, 163, 184, 0.22);
        color: #e2e8f0;
        font-size: 11px;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }
    #aiw-drawer-items {
        flex: 1;
        overflow-y: auto;
        padding: 12px;
        display: flex;
        flex-direction: column;
        gap: 10px;
    }
    .aiw-d-empty {
        text-align: center;
        color: #94a3b8;
        font-size: 12.5px;
        padding: 36px 14px;
        line-height: 1.5;
    }
    .aiw-d-card {
        background: #111c30;
        border: 1px solid rgba(255, 255, 255, 0.08);
        border-radius: 10px;
        padding: 11px 12px;
    }
    .aiw-d-card-top {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 8px;
        margin-bottom: 9px;
    }
    .aiw-d-name {
        font-size: 12.2px;
        font-weight: 700;
        color: #f8fafc;
        line-height: 1.32;
        flex: 1;
    }
    .aiw-d-remove {
        border: none;
        background: transparent;
        color: #94a3b8;
        font-size: 16px;
        line-height: 1;
        cursor: pointer;
        padding: 0 2px;
    }
    .aiw-d-remove:hover {
        color: #f87171;
    }
    .aiw-d-card-bottom {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 6px;
    }
    .aiw-d-unit-btn {
        border: none;
        background: transparent;
        color: #94a3b8;
        font-size: 11.5px;
        padding: 2px 4px;
        border-radius: 4px;
        cursor: pointer;
        white-space: nowrap;
    }
    .aiw-d-unit-btn:hover {
        color: #e2e8f0;
        background: rgba(255,255,255,0.08);
    }
    .aiw-d-unit-input {
        width: 70px;
        background: #0b1526;
        border: 1px solid #38bdf8;
        color: #f8fafc;
        border-radius: 5px;
        padding: 2px 5px;
        font-size: 11.5px;
        text-align: right;
    }
    .aiw-d-stepper {
        display: inline-flex;
        align-items: center;
        background: #0b1526;
        border: 1px solid rgba(255, 255, 255, 0.14);
        border-radius: 7px;
        overflow: hidden;
    }
    .aiw-d-stepper button {
        width: 24px;
        height: 24px;
        border: none;
        background: transparent;
        color: #f8fafc;
        font-size: 14px;
        font-weight: 700;
        cursor: pointer;
        line-height: 1;
    }
    .aiw-d-stepper button:hover {
        background: rgba(255, 255, 255, 0.12);
    }
    .aiw-d-stepper span {
        min-width: 24px;
        text-align: center;
        font-size: 12px;
        font-weight: 700;
        color: #ffffff;
    }
    .aiw-d-sub {
        font-size: 12.5px;
        font-weight: 800;
        color: #ffffff;
        white-space: nowrap;
    }
    .aiw-drawer-footer {
        padding: 14px 14px 16px;
        border-top: 1px solid rgba(255, 255, 255, 0.08);
        background: #091220;
    }
    .aiw-total-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 11px;
        font-size: 12.5px;
        color: #cbd5e1;
    }
    .aiw-total-row strong {
        font-size: 16.5px;
        color: #ffffff;
        font-weight: 800;
    }
    #aiw-btn-save {
        width: 100%;
        border: none;
        border-radius: 9px;
        padding: 11px 14px;
        background: #10b981;
        color: #ffffff;
        font-size: 13.5px;
        font-weight: 700;
        cursor: pointer;
        transition: background 0.15s ease, opacity 0.15s ease;
    }
    #aiw-btn-save:hover:not(:disabled) {
        background: #059669;
    }
    #aiw-btn-save:disabled {
        opacity: 0.45;
        cursor: not-allowed;
    }

    /* Right White Chat Column */
    #aiw-chat-col {
        flex: 1;
        min-width: 0;
        display: flex;
        flex-direction: column;
        background: #ffffff;
        position: relative;
    }
    .aiw-chat-header {
        height: 50px;
        min-height: 50px;
        padding: 0 12px 0 10px;
        background: #0b1526;
        color: #ffffff;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
    }
    .aiw-h-left {
        display: flex;
        align-items: center;
        gap: 8px;
        min-width: 0;
    }
    .aiw-icon-btn {
        position: relative;
        width: 32px;
        height: 32px;
        border: none;
        border-radius: 7px;
        background: transparent;
        color: #e2e8f0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        flex-shrink: 0;
    }
    .aiw-icon-btn:hover {
        background: rgba(255, 255, 255, 0.12);
    }
    #aiw-drawer-toggle-badge {
        display: none;
        position: absolute;
        top: 1px;
        right: 1px;
        min-width: 15px;
        height: 15px;
        padding: 0 3px;
        border-radius: 999px;
        background: #10b981;
        color: #ffffff;
        font-size: 9.5px;
        font-weight: 800;
        align-items: center;
        justify-content: center;
    }
    .aiw-h-title {
        font-size: 14px;
        font-weight: 700;
        color: #ffffff;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    /* Header dropdown menu */
    #aiw-menu {
        display: none;
        position: absolute;
        top: 46px;
        right: 10px;
        z-index: 9520;
        width: 210px;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        box-shadow: 0 12px 28px rgba(15, 23, 42, 0.16);
        padding: 5px;
    }
    #aiw-menu.open {
        display: block;
    }
    .aiw-menu-item {
        width: 100%;
        border: none;
        background: transparent;
        color: #1e293b;
        font-size: 12.5px;
        font-weight: 600;
        text-align: left;
        padding: 8px 10px;
        border-radius: 7px;
        cursor: pointer;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .aiw-menu-item:hover {
        background: #f1f5f9;
    }
    .aiw-menu-meta {
        font-size: 11px;
        color: #64748b;
        padding: 6px 10px;
        border-top: 1px solid #f1f5f9;
        margin-top: 3px;
    }

    /* Client Picker */
    .aiw-client-box {
        padding: 11px 14px 10px;
        border-bottom: 1px solid #e2e8f0;
        background: #ffffff;
        position: relative;
    }
    .aiw-client-label {
        display: block;
        font-size: 10.5px;
        font-weight: 800;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        color: #64748b;
        margin-bottom: 6px;
    }
    #aiw-client-input {
        width: 100%;
        box-sizing: border-box;
        border: 1.5px solid #cbd5e1;
        border-radius: 8px;
        padding: 8px 11px;
        font-size: 13px;
        color: #0f172a;
        outline: none;
        transition: border-color 0.15s ease;
    }
    #aiw-client-input:focus {
        border-color: #0b1526;
    }
    #aiw-client-dropdown {
        display: none;
        position: absolute;
        left: 14px;
        right: 14px;
        top: calc(100% - 6px);
        z-index: 9530;
        background: #ffffff;
        border: 1px solid #cbd5e1;
        border-radius: 10px;
        max-height: 245px;
        overflow-y: auto;
        box-shadow: 0 16px 36px rgba(15, 23, 42, 0.18);
    }
    .aiw-client-opt {
        padding: 9px 12px;
        border-bottom: 1px solid #f1f5f9;
        cursor: pointer;
    }
    .aiw-client-opt:hover {
        background: #f0f9ff;
    }
    .aiw-client-opt-name {
        font-size: 12.5px;
        font-weight: 700;
        color: #0f172a;
    }
    .aiw-client-opt-sub {
        font-size: 11px;
        color: #64748b;
        margin-top: 1px;
    }
    #aiw-client-selected {
        display: none;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        padding: 7px 11px;
        border-radius: 8px;
        background: #e0f2fe;
        border: 1px solid #bae6fd;
    }
    #aiw-client-selected-name {
        font-size: 12.5px;
        font-weight: 700;
        color: #0369a1;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    #aiw-client-change-btn {
        border: none;
        background: transparent;
        color: #0f2d5e;
        font-size: 12px;
        font-weight: 700;
        cursor: pointer;
        flex-shrink: 0;
    }

    /* Chat Messages Area */
    #aiw-messages {
        flex: 1;
        overflow-y: auto;
        padding: 12px 14px;
        display: flex;
        flex-direction: column;
        gap: 10px;
        background: #ffffff;
    }
    .aiw-msg-user {
        align-self: flex-end;
        max-width: 82%;
        background: #0b1526;
        color: #ffffff;
        padding: 8px 13px;
        border-radius: 12px;
        border-bottom-right-radius: 4px;
        font-size: 13px;
        line-height: 1.4;
        white-space: pre-wrap;
        word-break: break-word;
    }
    .aiw-msg-ai {
        align-self: flex-start;
        width: 100%;
        max-width: 100%;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        color: #1e293b;
        padding: 10px 12px;
        border-radius: 12px;
        border-bottom-left-radius: 4px;
        font-size: 12.5px;
        line-height: 1.45;
        box-sizing: border-box;
    }
    .aiw-msg-ai-text {
        white-space: pre-wrap;
        word-break: break-word;
    }

    /* In-chat Confirmation Card */
    .aiw-confirm-box {
        margin-top: 9px;
        background: #ffffff;
        border: 1px solid #bbf7d0;
        border-radius: 10px;
        padding: 9px 10px;
    }
    .aiw-confirm-box.aiw-confirm-err {
        border-color: #fecaca;
        background: #fff1f2;
    }
    .aiw-confirm-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        margin-bottom: 7px;
    }
    .aiw-confirm-title {
        font-size: 12px;
        font-weight: 700;
        color: #0f172a;
    }
    .aiw-confirm-qty {
        font-size: 11px;
        font-weight: 700;
        color: #047857;
        background: #d1fae5;
        padding: 2px 7px;
        border-radius: 999px;
        white-space: nowrap;
    }
    .aiw-corr-opt {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 7px 9px;
        margin-top: 5px;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        background: #f8fafc;
        cursor: pointer;
        transition: all 0.14s ease;
    }
    .aiw-corr-opt:hover {
        border-color: #10b981;
        background: #f0fdf4;
    }
    .aiw-corr-opt.selected {
        border-color: #10b981;
        background: #ecfdf5;
    }
    .aiw-corr-opt.disabled {
        opacity: 0.58;
        cursor: not-allowed;
    }
    .aiw-corr-name {
        font-size: 11.8px;
        font-weight: 700;
        color: #334155;
        line-height: 1.3;
        flex: 1;
        min-width: 0;
    }
    .aiw-corr-opt.selected .aiw-corr-name {
        color: #065f46;
    }
    .aiw-corr-price {
        text-align: right;
        white-space: nowrap;
        flex-shrink: 0;
    }
    .aiw-corr-price strong {
        display: block;
        font-size: 12px;
        color: #0f172a;
    }
    .aiw-corr-price span {
        font-size: 10px;
        color: #64748b;
        font-weight: 600;
    }
    .aiw-other-link {
        margin-top: 7px;
        border: none;
        background: transparent;
        color: #1d4ed8;
        font-size: 11px;
        font-weight: 700;
        cursor: pointer;
        padding: 2px 0;
    }

    /* Compact Composer Bar */
    .aiw-composer {
        padding: 9px 11px;
        border-top: 1px solid #e2e8f0;
        background: #ffffff;
        display: flex;
        align-items: center;
        gap: 6px;
    }
    .aiw-tool-btn {
        width: 34px;
        height: 34px;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        background: #f8fafc;
        color: #64748b;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: not-allowed;
        flex-shrink: 0;
        transition: all 0.14s ease;
    }
    .aiw-tool-btn.aiw-tool-enabled {
        cursor: pointer;
        color: #0b1526;
        border-color: #cbd5e1;
        background: #f1f5f9;
    }
    .aiw-tool-btn.aiw-tool-enabled:hover:not(:disabled) {
        background: #e2e8f0;
        border-color: #0b1526;
    }
    .aiw-tool-btn.aiw-tool-enabled:disabled {
        opacity: 0.45;
        cursor: not-allowed;
    }
    #aiw-attachment-preview {
        display: none;
        padding: 7px 11px;
        border-top: 1px solid #e2e8f0;
        background: #f8fafc;
        align-items: center;
        gap: 9px;
    }
    #aiw-attachment-preview.show {
        display: flex;
    }
    .aiw-attach-thumb {
        width: 40px;
        height: 40px;
        border-radius: 7px;
        object-fit: cover;
        border: 1px solid #cbd5e1;
        flex-shrink: 0;
    }
    .aiw-attach-pdf-icon {
        width: 40px;
        height: 40px;
        border-radius: 7px;
        background: #fee2e2;
        color: #b91c1c;
        border: 1px solid #fecaca;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 11px;
        font-weight: 800;
        flex-shrink: 0;
    }
    .aiw-attach-meta {
        flex: 1;
        min-width: 0;
    }
    .aiw-attach-name {
        font-size: 11.8px;
        font-weight: 700;
        color: #0f172a;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .aiw-attach-size {
        font-size: 10.5px;
        color: #64748b;
    }
    .aiw-attach-remove {
        border: none;
        background: #e2e8f0;
        color: #334155;
        width: 24px;
        height: 24px;
        border-radius: 999px;
        cursor: pointer;
        font-size: 14px;
        line-height: 1;
        flex-shrink: 0;
    }
    .aiw-attach-remove:hover {
        background: #fecaca;
        color: #991b1b;
    }
    .aiw-msg-media-img {
        display: block;
        max-width: 210px;
        max-height: 160px;
        border-radius: 8px;
        border: 1px solid rgba(255, 255, 255, 0.2);
        cursor: pointer;
        object-fit: cover;
    }
    .aiw-msg-media-pdf {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 6px 10px;
        border-radius: 8px;
        background: rgba(255, 255, 255, 0.14);
        border: 1px solid rgba(255, 255, 255, 0.24);
        color: #ffffff;
        text-decoration: none;
        font-size: 11.8px;
        font-weight: 700;
    }
    .aiw-msg-media-pdf:hover {
        background: rgba(255, 255, 255, 0.24);
    }
    #aiw-input {
        flex: 1;
        min-width: 0;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        padding: 8px 10px;
        font-size: 12.5px;
        color: #0f172a;
        outline: none;
    }
    #aiw-input:focus {
        border-color: #0b1526;
    }
    #aiw-send-btn {
        border: none;
        border-radius: 8px;
        padding: 8px 14px;
        background: #0b1526;
        color: #ffffff;
        font-size: 12.5px;
        font-weight: 700;
        cursor: pointer;
        flex-shrink: 0;
    }
    #aiw-send-btn:disabled {
        opacity: 0.45;
        cursor: not-allowed;
    }

    /* Dark Floating Toast (matches Screenshot 3) */
    #aiw-toast {
        position: fixed;
        top: 18px;
        right: 22px;
        z-index: 9800;
        max-width: 360px;
        background: #0b1526;
        color: #f8fafc;
        border-radius: 10px;
        padding: 11px 14px;
        box-shadow: 0 18px 40px rgba(11, 21, 38, 0.35);
        border: 1px solid rgba(16, 185, 129, 0.35);
        display: none;
        align-items: flex-start;
        gap: 10px;
        font-size: 12.5px;
        line-height: 1.38;
    }
    #aiw-toast.show {
        display: flex;
    }
    #aiw-toast-icon {
        width: 22px;
        height: 22px;
        border-radius: 6px;
        background: rgba(16, 185, 129, 0.18);
        color: #34d399;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 13px;
        font-weight: 800;
        flex-shrink: 0;
    }
    #aiw-toast.err {
        border-color: rgba(239, 68, 68, 0.45);
    }
    #aiw-toast.err #aiw-toast-icon {
        background: rgba(239, 68, 68, 0.18);
        color: #f87171;
    }

    /* Manual Product Picker Modal */
    #aiw-manual-modal {
        display: none;
        position: fixed;
        inset: 0;
        z-index: 9900;
        background: rgba(15, 23, 42, 0.55);
        align-items: center;
        justify-content: center;
        padding: 16px;
    }
    #aiw-manual-modal.open {
        display: flex;
    }

    /* Mobile positioning & toggle */
    @media (max-width: 820px) {
        #aiw-launcher {
            right: 14px;
            bottom: 146px;
            padding: 8px 12px 8px 8px;
            border-radius: 14px;
            gap: 8px;
        }
        .aiw-launcher-icon {
            width: 30px;
            height: 30px;
            border-radius: 8px;
        }
        .aiw-launcher-sub {
            display: none;
        }
        #aiw-popover {
            left: 8px;
            right: 8px;
            bottom: 72px;
            width: auto !important;
            max-width: none;
            height: calc(100vh - 96px);
            max-height: calc(100vh - 96px);
        }
        #aiw-drawer {
            width: 100%;
            min-width: 0;
            border-right: none;
        }
        #aiw-popover.aiw-mobile-show-drawer #aiw-drawer {
            display: flex;
        }
        #aiw-popover.aiw-mobile-show-drawer #aiw-chat-col {
            display: none;
        }
        #aiw-popover:not(.aiw-mobile-show-drawer) #aiw-drawer {
            display: none !important;
        }
    }
</style>

@php
    $aiwIsRepDashboard = request()->is('painel-representante*');
    $aiwRaised = request()->is('cotacoes/id/*')
        || request()->is('cotacoes/token/*')
        || request()->is('r/*')
        || $aiwIsRepDashboard;
@endphp

<!-- Floating Launcher Button -->
<button type="button" id="aiw-launcher" class="{{ $aiwRaised ? 'aiw-raised' : '' }} {{ $aiwIsRepDashboard ? 'aiw-rep-dashboard' : '' }}" onclick="ZeAiWidget.toggle()" aria-label="Abrir Zé IA">
    <span class="aiw-launcher-icon">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M12 2l2.4 7.2L22 12l-7.6 2.8L12 22l-2.4-7.2L2 12l7.6-2.8z"/>
        </svg>
    </span>
    <span class="aiw-launcher-copy">
        <span class="aiw-launcher-title">Zé IA</span>
        <span class="aiw-launcher-sub">Cotar rápido</span>
    </span>
    <span id="aiw-launcher-badge">0</span>
</button>

<!-- Popover Window -->
<div id="aiw-popover" class="{{ $aiwRaised ? 'aiw-raised' : '' }}" role="dialog" aria-label="Assistente de Cotações IA">
    <!-- Left Dark Drawer: Itens da Cotação -->
    <aside id="aiw-drawer">
        <div class="aiw-drawer-header">
            <span>Itens da Cotação</span>
            <span class="aiw-drawer-count" id="aiw-drawer-count">0</span>
            <button type="button" class="aiw-icon-btn" style="margin-left:auto;" onclick="ZeAiWidget.toggleDrawer()" title="Recolher itens">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <div id="aiw-drawer-items">
            <div class="aiw-d-empty">Nenhum item confirmado ainda.<br>Envie o pedido no chat ou escolha uma opção correlata.</div>
        </div>
        <div class="aiw-drawer-footer">
            <div class="aiw-total-row">
                <span>Total estimado</span>
                <strong id="aiw-total-estimado">R$ 0,00</strong>
            </div>
            <button type="button" id="aiw-btn-save" onclick="ZeAiWidget.saveQuote()" disabled>Salvar Cotação</button>
        </div>
    </aside>

    <!-- Right White Chat Column -->
    <section id="aiw-chat-col">
        <div class="aiw-chat-header">
            <div class="aiw-h-left">
                <button type="button" class="aiw-icon-btn" onclick="ZeAiWidget.toggleDrawer()" title="Mostrar / Ocultar Itens da Cotação">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><line x1="9" y1="3" x2="9" y2="21"/></svg>
                    <span id="aiw-drawer-toggle-badge">0</span>
                </button>
                <span class="aiw-h-title">Assistente de Cotações IA</span>
            </div>
            <div style="display:flex; align-items:center; gap:2px;">
                <button type="button" class="aiw-icon-btn" onclick="ZeAiWidget.toggleMenu(event)" title="Opções">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
                </button>
            </div>
        </div>

        <div id="aiw-menu">
            <button type="button" class="aiw-menu-item" onclick="ZeAiWidget.newConversation()">✨ Nova conversa</button>
            <button type="button" class="aiw-menu-item" onclick="ZeAiWidget.toggleDrawer(); ZeAiWidget.closeMenu();">📋 Mostrar/ocultar itens</button>
            <a href="{{ url('/cotacoes/assistente') }}" class="aiw-menu-item" style="text-decoration:none;">↗ Abrir em tela cheia</a>
            <button type="button" class="aiw-menu-item" onclick="ZeAiWidget.close()">Minimizar</button>
            <div class="aiw-menu-meta" id="aiw-menu-model">Modelo: carregando...</div>
        </div>

        <!-- Client Picker -->
        <div class="aiw-client-box" id="aiw-client-box">
            <span class="aiw-client-label">Cliente da Cotação</span>
            <input type="text" id="aiw-client-input" placeholder="Buscar cliente por nome, código ou CNPJ..." autocomplete="off">
            <div id="aiw-client-dropdown"></div>
            <div id="aiw-client-selected">
                <span id="aiw-client-selected-name"></span>
                <button type="button" id="aiw-client-change-btn" onclick="ZeAiWidget.newConversation()">Trocar</button>
            </div>
        </div>

        <!-- Chat Messages -->
        <div id="aiw-messages">
            <div class="aiw-msg-ai">
                <div class="aiw-msg-ai-text">Selecione o <strong>cliente</strong> acima e envie os itens do pedido por <strong>texto, foto ou PDF</strong> (ou cole um print com <code>Ctrl+V</code>). Ex.: <em>5 aerocid prata 500ml, 10 mata bicheira</em>.</div>
            </div>
        </div>

        <!-- Attachment Preview Bar -->
        <div id="aiw-attachment-preview"></div>

        <!-- Composer -->
        <div class="aiw-composer">
            <input type="file" id="aiw-file-input" accept="image/jpeg,image/png,image/webp,application/pdf" style="display:none">
            <button type="button" id="aiw-attach-btn" class="aiw-tool-btn aiw-tool-enabled" title="Anexar foto (JPG/PNG/WEBP) ou PDF — ou cole um print com Ctrl+V" onclick="ZeAiWidget.triggerAttach()" disabled>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/></svg>
            </button>
            <button type="button" class="aiw-tool-btn" title="Áudio será ativado na Entrega 3" onclick="ZeAiWidget.toast('Envio por áudio será liberado na Entrega 3.', false)">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"/><path d="M19 10v2a7 7 0 0 1-14 0v-2"/><line x1="12" y1="19" x2="12" y2="23"/><line x1="8" y1="23" x2="16" y2="23"/></svg>
            </button>
            <input type="text" id="aiw-input" placeholder="Ex: 5 aerocid prata, ou cole um print (Ctrl+V)..." disabled>
            <button type="button" id="aiw-send-btn" onclick="ZeAiWidget.send()" disabled>Enviar</button>
        </div>
    </section>
</div>

<!-- Dark Floating Confirmation Toast -->
<div id="aiw-toast">
    <span id="aiw-toast-icon">✓</span>
    <div style="flex:1; min-width:0;">
        <div id="aiw-toast-title" style="font-weight:700; color:#ffffff;">Tudo certo</div>
        <div id="aiw-toast-msg" style="color:#cbd5e1; margin-top:2px;"></div>
    </div>
    <button type="button" onclick="document.getElementById('aiw-toast').classList.remove('show')" style="border:none; background:none; color:#94a3b8; cursor:pointer; font-size:15px; line-height:1;">&times;</button>
</div>

<!-- Quick Manual Product Modal -->
<div id="aiw-manual-modal" onclick="if (event.target === this) ZeAiWidget.closeManualModal()">
    <div style="background:#fff; border-radius:14px; width:100%; max-width:560px; max-height:82vh; display:flex; flex-direction:column; overflow:hidden; box-shadow:0 24px 50px rgba(15,23,42,0.3);">
        <div style="padding:12px 16px; background:#0b1526; color:#fff; display:flex; justify-content:space-between; align-items:center;">
            <strong style="font-size:13.5px;">🔍 Escolher Produto no Catálogo</strong>
            <button type="button" onclick="ZeAiWidget.closeManualModal()" style="border:none; background:none; color:#cbd5e1; font-size:20px; cursor:pointer;">&times;</button>
        </div>
        <div style="padding:12px 14px;">
            <input type="text" id="aiw-manual-input" class="form-control" placeholder="Buscar por código, descrição ou marca...">
        </div>
        <div id="aiw-manual-results" style="flex:1; overflow-y:auto; padding:0 14px 14px;"></div>
    </div>
</div>

<script>
(function () {
    const API = "{{ url('/api/v1') }}";
    const CSRF = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    let initialized = false;
    let session = null;
    let meta = null;
    let drawerOpen = false;
    let clientTimer = null;
    let manualTimer = null;
    let manualTargetUid = null;
    let toastTimer = null;
    let editingUnitUid = null;
    let pendingFile = null;
    let pendingPreviewUrl = null;
    const MAX_FILE_BYTES = 10 * 1024 * 1024;
    const ALLOWED_MIMES = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

    function formatBytes(bytes) {
        if (!bytes || bytes < 1024) return `${bytes || 0} B`;
        if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(0)} KB`;
        return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
    }

    function clearPendingAttachment() {
        if (pendingPreviewUrl) {
            URL.revokeObjectURL(pendingPreviewUrl);
            pendingPreviewUrl = null;
        }
        pendingFile = null;
        const inp = document.getElementById('aiw-file-input');
        if (inp) inp.value = '';
        const bar = document.getElementById('aiw-attachment-preview');
        if (bar) {
            bar.classList.remove('show');
            bar.innerHTML = '';
        }
    }

    async function compressImageIfNeeded(file) {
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

    async function handleSelectedFile(rawFile) {
        if (!rawFile) return;
        const mime = String(rawFile.type || '').toLowerCase();
        if (!ALLOWED_MIMES.includes(mime)) {
            showAiwToast('Formato não permitido. Envie JPG, PNG, WEBP ou PDF.', false);
            return;
        }
        if (rawFile.size > MAX_FILE_BYTES) {
            showAiwToast('O arquivo ultrapassa o limite de 10 MB.', false);
            return;
        }

        const processed = mime.startsWith('image/') ? await compressImageIfNeeded(rawFile) : rawFile;
        if (processed.size > MAX_FILE_BYTES) {
            showAiwToast('O arquivo comprimido ainda ultrapassa 10 MB.', false);
            return;
        }

        clearPendingAttachment();
        pendingFile = processed;
        const bar = document.getElementById('aiw-attachment-preview');
        if (!bar) return;

        if (processed.type === 'application/pdf') {
            bar.innerHTML = `
                <div class="aiw-attach-pdf-icon">PDF</div>
                <div class="aiw-attach-meta">
                    <div class="aiw-attach-name">${esc(processed.name || 'documento.pdf')}</div>
                    <div class="aiw-attach-size">${formatBytes(processed.size)} · Pronto para enviar</div>
                </div>
                <button type="button" class="aiw-attach-remove" title="Remover anexo" onclick="ZeAiWidget.clearAttachment()">&times;</button>
            `;
        } else {
            pendingPreviewUrl = URL.createObjectURL(processed);
            const compressedNote = processed.size < rawFile.size ? ` (otimizada de ${formatBytes(rawFile.size)})` : '';
            bar.innerHTML = `
                <img src="${pendingPreviewUrl}" alt="Prévia" class="aiw-attach-thumb">
                <div class="aiw-attach-meta">
                    <div class="aiw-attach-name">${esc(processed.name || 'imagem.jpg')}</div>
                    <div class="aiw-attach-size">${formatBytes(processed.size)}${compressedNote}</div>
                </div>
                <button type="button" class="aiw-attach-remove" title="Remover anexo" onclick="ZeAiWidget.clearAttachment()">&times;</button>
            `;
        }
        bar.classList.add('show');
        const sendBtn = document.getElementById('aiw-send-btn');
        if (sendBtn && session) sendBtn.disabled = false;
        document.getElementById('aiw-input')?.focus();
    }

    function esc(s) {
        return String(s ?? '')
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function money(v) {
        return (parseFloat(v || 0)).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function headers() {
        return {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': CSRF,
        };
    }

    function isMobile() {
        return window.innerWidth <= 820;
    }

    function showAiwToast(msg, ok = true, title = null) {
        const el = document.getElementById('aiw-toast');
        if (!el) return;
        el.classList.toggle('err', !ok);
        document.getElementById('aiw-toast-icon').innerText = ok ? '✓' : '!';
        document.getElementById('aiw-toast-title').innerText = title || (ok ? 'Tudo certo' : 'Atenção');
        document.getElementById('aiw-toast-msg').innerText = msg;
        el.classList.add('show');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => el.classList.remove('show'), 4200);
    }

    async function init() {
        if (initialized) return;
        initialized = true;

        try {
            const [metaRes, sessRes] = await Promise.all([
                fetch(`${API}/assistente-ia/meta`),
                fetch(`${API}/assistente-ia/sessao-ativa`),
            ]);
            const metaJson = await metaRes.json().catch(() => ({}));
            if (metaRes.ok && metaJson.success) {
                meta = metaJson.data;
                const rt = meta.roteamento || {};
                const shortLabel = (tipo) => {
                    const p = rt[tipo]?.provedor || 'simulado';
                    return p === 'simulado' ? 'Simulado' : p.toUpperCase();
                };
                document.getElementById('aiw-menu-model').innerText =
                    `Texto: ${shortLabel('texto')} · Foto: ${shortLabel('foto')} · PDF: ${shortLabel('pdf')}`;
            }

            const sessJson = await sessRes.json().catch(() => ({}));
            if (sessRes.ok && sessJson.success && sessJson.data) {
                session = sessJson.data;
                applySessionState(false);
                if ((session.resumo?.prontos || 0) > 0 && !isMobile()) {
                    setDrawerOpen(true);
                }
            }
        } catch (e) {}
    }

    function setDrawerOpen(open) {
        drawerOpen = !!open;
        const pop = document.getElementById('aiw-popover');
        if (!pop) return;
        if (isMobile()) {
            pop.classList.toggle('aiw-mobile-show-drawer', drawerOpen);
            pop.classList.toggle('aiw-expanded', false);
        } else {
            pop.classList.remove('aiw-mobile-show-drawer');
            pop.classList.toggle('aiw-expanded', drawerOpen);
        }
    }

    function applySessionState(autoScroll = true) {
        const clientInput = document.getElementById('aiw-client-input');
        const clientSel = document.getElementById('aiw-client-selected');
        const msgInput = document.getElementById('aiw-input');
        const sendBtn = document.getElementById('aiw-send-btn');
        const attachBtn = document.getElementById('aiw-attach-btn');

        if (session && session.parceiro) {
            clientInput.style.display = 'none';
            clientSel.style.display = 'flex';
            document.getElementById('aiw-client-selected-name').innerText = session.parceiro.razao_social;
            msgInput.disabled = false;
            sendBtn.disabled = false;
            if (attachBtn) attachBtn.disabled = false;
        } else {
            clientInput.style.display = 'block';
            clientSel.style.display = 'none';
            msgInput.disabled = true;
            sendBtn.disabled = true;
            if (attachBtn) attachBtn.disabled = true;
            clearPendingAttachment();
        }

        renderMessages(autoScroll);
        renderDrawer();
    }

    function renderMessages(autoScroll = true) {
        const el = document.getElementById('aiw-messages');
        if (!el) return;

        if (!session || !Array.isArray(session.mensagens) || session.mensagens.length === 0) {
            el.innerHTML = `<div class="aiw-msg-ai"><div class="aiw-msg-ai-text">Selecione o <strong>cliente</strong> acima e envie os itens do pedido por <strong>texto, foto ou PDF</strong> (ou cole um print com <code>Ctrl+V</code>). Ex.: <em>5 aerocid prata 500ml, 10 mata bicheira</em>.</div></div>`;
            return;
        }

        const allItems = Array.isArray(session.itens) ? session.itens : [];

        el.innerHTML = session.mensagens.map(m => {
            if (m.role === 'user') {
                let mediaHtml = '';
                const rawText = String(m.conteudo_texto || '');
                const isAutoLabel = /^(?:PDF|Foto)\s+enviad[oa]:/u.test(rawText);
                if (m.anexo_url) {
                    if (m.anexo_mime === 'application/pdf') {
                        mediaHtml = `<a href="${esc(m.anexo_url)}" target="_blank" rel="noopener" class="aiw-msg-media-pdf">📄 Abrir PDF${m.anexo_nome ? ` (${esc(m.anexo_nome)})` : ''}</a>`;
                    } else {
                        mediaHtml = `<a href="${esc(m.anexo_url)}" target="_blank" rel="noopener"><img src="${esc(m.anexo_url)}" alt="Anexo" class="aiw-msg-media-img"></a>`;
                    }
                }
                const captionHtml = (rawText && !(m.anexo_url && isAutoLabel))
                    ? `<div${mediaHtml ? ' style="margin-top:6px;"' : ''}>${esc(rawText)}</div>`
                    : '';
                return `<div class="aiw-msg-user">${mediaHtml}${captionHtml}</div>`;
            }

            // Show interactive confirmation cards inside the assistant message that created them
            const linkedItems = allItems.filter(it =>
                String(it.mensagem_id) === String(m.id) &&
                ((it.origin_status || it.status) !== 'ENCONTRADO')
            );

            const cardsHtml = linkedItems.map(it => {
                const ops = Array.isArray(it.opcoes) ? it.opcoes : [];
                const selId = it.produto_selecionado ? it.produto_selecionado.produto_id : null;
                const isErr = (it.status === 'NAO_ENCONTRADO' || it.status === 'BLOQUEADO') && ops.length === 0;
                const termLabel = String(it.termo_produto || it.linha_original || '').toUpperCase();

                const optsHtml = ops.map(op => {
                    const isSel = selId && String(selId) === String(op.produto_id);
                    const disabled = !op.cotavel_na_regiao;
                    const priceText = op.cotavel_na_regiao
                        ? `<strong>R$ ${money(op.preco_minimo)}</strong><span>${esc(op.unidade || 'UN')}</span>`
                        : `<strong style="color:#dc2626; font-size:10.5px;">Indisp.</strong><span>${esc(op.unidade || '')}</span>`;
                    const aliasBadge = op.origem_apelido
                        ? `<span style="display:inline-block; margin-left:5px; font-size:9.5px; font-weight:700; color:#92400e; background:#fef3c7; border:1px solid #fde68a; border-radius:999px; padding:1px 6px; vertical-align:middle;">⭐ ${esc(op.origem_apelido)}</span>`
                        : '';
                    return `
                        <div class="aiw-corr-opt ${isSel ? 'selected' : ''} ${disabled ? 'disabled' : ''}"
                             onclick="${disabled ? `ZeAiWidget.toast('${esc(op.motivo_indisponivel || 'Indisponível').replace(/'/g, '')}', false)` : `ZeAiWidget.pickOption('${esc(it.uid)}', ${op.produto_id})`}">
                            <div class="aiw-corr-name">${isSel ? '✓ ' : ''}${esc(op.descricao)}${aliasBadge}</div>
                            <div class="aiw-corr-price">${priceText}</div>
                        </div>
                    `;
                }).join('');

                return `
                    <div class="aiw-confirm-box ${isErr ? 'aiw-confirm-err' : ''}">
                        <div class="aiw-confirm-head">
                            <span class="aiw-confirm-title">Confirmar "${esc(termLabel)}"</span>
                            <span class="aiw-confirm-qty">✓ ${parseInt(it.qtd || 1, 10)}×</span>
                        </div>
                        ${ops.length === 0 ? `<div style="font-size:11.5px; color:#991b1b;">${esc(it.motivo || 'Nenhum produto encontrado.')}</div>` : optsHtml}
                        <button type="button" class="aiw-other-link" onclick="ZeAiWidget.openManualModal('${esc(it.uid)}', '${esc(it.termo_produto || '').replace(/'/g, '')}')">
                            🔍 Buscar outro produto
                        </button>
                    </div>
                `;
            }).join('');

            return `
                <div class="aiw-msg-ai">
                    <div class="aiw-msg-ai-text">${esc(m.conteudo_texto)}</div>
                    ${cardsHtml}
                </div>
            `;
        }).join('');

        if (autoScroll) {
            el.scrollTop = el.scrollHeight;
        }
    }

    function renderDrawer() {
        const listEl = document.getElementById('aiw-drawer-items');
        const countEl = document.getElementById('aiw-drawer-count');
        const toggleBadge = document.getElementById('aiw-drawer-toggle-badge');
        const launchBadge = document.getElementById('aiw-launcher-badge');
        const totalEl = document.getElementById('aiw-total-estimado');
        const saveBtn = document.getElementById('aiw-btn-save');

        const readyItems = (session?.itens || []).filter(it => it.status === 'ENCONTRADO' && it.produto_selecionado);
        const count = readyItems.length;

        countEl.innerText = String(count);
        toggleBadge.innerText = String(count);
        toggleBadge.style.display = count > 0 ? 'inline-flex' : 'none';
        launchBadge.innerText = String(count);
        launchBadge.style.display = count > 0 ? 'inline-flex' : 'none';
        totalEl.innerText = `R$ ${money(session?.resumo?.total_estimado || 0)}`;
        saveBtn.disabled = count === 0;

        if (count === 0) {
            listEl.innerHTML = `<div class="aiw-d-empty">Nenhum item confirmado ainda.<br>Envie o pedido no chat ou escolha uma opção correlata.</div>`;
            return;
        }

        listEl.innerHTML = readyItems.map(it => {
            const p = it.produto_selecionado;
            const qtd = parseInt(it.qtd || 1, 10);
            const prop = parseFloat(it.preco_unit_proposto ?? p.preco_inicial ?? 0);
            const sub = Math.ceil(Math.round(Math.round(qtd * prop * 10000) / 100)) / 100;
            const isEditingPrice = editingUnitUid === it.uid;
            const altCount = (Array.isArray(it.opcoes) ? it.opcoes : []).filter(o => String(o.produto_id) !== String(p.produto_id)).length;
            const swapLabel = altCount > 0 ? `⇄ Trocar (${altCount})` : '⇄ Trocar';

            return `
                <div class="aiw-d-card">
                    <div class="aiw-d-card-top">
                        <div class="aiw-d-name">
                            ${esc(p.descricao)}
                            <div style="margin-top:4px; display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                                ${it.resolvido_por_apelido && it.origem_apelido
                                    ? `<span style="display:inline-block; font-size:9.5px; font-weight:700; color:#fde68a; background:rgba(245,158,11,0.18); border:1px solid rgba(251,191,36,0.35); border-radius:999px; padding:1px 6px;">⚡ ${esc(it.origem_apelido)}</span>`
                                    : ''}
                                <button type="button" onclick="ZeAiWidget.openManualModal('${esc(it.uid)}', '${esc(it.termo_produto || '').replace(/'/g, '')}')"
                                        style="border:1px solid rgba(148,163,184,0.32); background:rgba(255,255,255,0.06); color:#93c5fd; font-size:10px; font-weight:700; border-radius:999px; padding:1px 7px; cursor:pointer;">${swapLabel}</button>
                            </div>
                        </div>
                        <button type="button" class="aiw-d-remove" onclick="ZeAiWidget.removeItem('${esc(it.uid)}')" title="Remover">&times;</button>
                    </div>
                    <div class="aiw-d-card-bottom">
                        ${isEditingPrice
                            ? `<input type="number" step="0.01" min="0.01" class="aiw-d-unit-input" value="${prop.toFixed(2)}"
                                 onblur="ZeAiWidget.commitUnitPrice('${esc(it.uid)}', this.value)"
                                 onkeydown="if(event.key==='Enter'){this.blur();} if(event.key==='Escape'){ZeAiWidget.cancelEditPrice();}" autofocus>`
                            : `<button type="button" class="aiw-d-unit-btn" onclick="ZeAiWidget.editUnitPrice('${esc(it.uid)}')" title="Clique para alterar o preço unitário (Mín: R$ ${money(p.preco_minimo)})">R$ ${money(prop)} / ${esc(p.unidade || 'UN')}</button>`}
                        <div class="aiw-d-stepper">
                            <button type="button" onclick="ZeAiWidget.stepQty('${esc(it.uid)}', -1)">−</button>
                            <span>${qtd}</span>
                            <button type="button" onclick="ZeAiWidget.stepQty('${esc(it.uid)}', 1)">+</button>
                        </div>
                        <div class="aiw-d-sub">R$ ${money(sub)}</div>
                    </div>
                </div>
            `;
        }).join('');
    }

    async function searchClients(q) {
        const dd = document.getElementById('aiw-client-dropdown');
        try {
            const res = await fetch(`${API}/clientes?search=${encodeURIComponent(q || '')}&status=ativo&limit=15`);
            const json = await res.json();
            const list = json.data || [];
            if (list.length === 0) {
                dd.innerHTML = `<div style="padding:10px 12px; font-size:12px; color:#94a3b8;">Nenhum cliente encontrado.</div>`;
            } else {
                dd.innerHTML = list.map(p => `
                    <div class="aiw-client-opt" onclick="ZeAiWidget.selectClient(${p.id})">
                        <div class="aiw-client-opt-name">${esc(p.razao_social)}</div>
                        <div class="aiw-client-opt-sub">${esc(p.email || p.telefone || p.codigo_sankhya || '')}</div>
                    </div>
                `).join('');
            }
            dd.style.display = 'block';
        } catch (e) {}
    }

    document.addEventListener('DOMContentLoaded', () => {
        // Defensive check: keep launcher & popover above sticky quote footers or FAB buttons
        const hasBottomObstruction = Boolean(
            document.querySelector('#fab-new-quote, .sticky-footer-quote-bar, .sticky-mobile-total-bar, .sticky-bottom-bar, .quote-sticky-footer, #sticky-footer-bar')
        );
        if (hasBottomObstruction) {
            document.getElementById('aiw-launcher')?.classList.add('aiw-raised');
            document.getElementById('aiw-popover')?.classList.add('aiw-raised');
        }

        const clientInput = document.getElementById('aiw-client-input');
        if (clientInput) {
            clientInput.addEventListener('input', () => {
                clearTimeout(clientTimer);
                clientTimer = setTimeout(() => searchClients(clientInput.value.trim()), 220);
            });
            clientInput.addEventListener('focus', () => {
                searchClients(clientInput.value.trim());
            });
        }

        const msgInput = document.getElementById('aiw-input');
        if (msgInput) {
            msgInput.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' && !e.shiftKey) {
                    e.preventDefault();
                    window.ZeAiWidget.send();
                }
            });
            msgInput.addEventListener('paste', (e) => {
                const items = e.clipboardData?.items;
                if (!items || !session) return;
                for (let i = 0; i < items.length; i++) {
                    if (items[i].type && items[i].type.startsWith('image/')) {
                        const file = items[i].getAsFile();
                        if (file) {
                            e.preventDefault();
                            handleSelectedFile(new File([file], `print-${Date.now()}.png`, { type: file.type }));
                            break;
                        }
                    }
                }
            });
        }

        const fileInput = document.getElementById('aiw-file-input');
        if (fileInput) {
            fileInput.addEventListener('change', () => {
                const f = fileInput.files && fileInput.files[0];
                if (f) handleSelectedFile(f);
            });
        }

        const manualInput = document.getElementById('aiw-manual-input');
        if (manualInput) {
            manualInput.addEventListener('input', () => {
                clearTimeout(manualTimer);
                manualTimer = setTimeout(() => searchManualProducts(manualInput.value.trim()), 240);
            });
        }

        document.addEventListener('click', (e) => {
            const box = document.getElementById('aiw-client-box');
            const dd = document.getElementById('aiw-client-dropdown');
            if (box && dd && !box.contains(e.target)) {
                dd.style.display = 'none';
            }
            const menu = document.getElementById('aiw-menu');
            if (menu && !menu.contains(e.target) && !e.target.closest('.aiw-icon-btn')) {
                menu.classList.remove('open');
            }
        });

        // Preload count badge silently so user sees pending draft across pages
        fetch(`${API}/assistente-ia/sessao-ativa`)
            .then(r => r.json())
            .then(j => {
                if (j && j.success && j.data) {
                    session = j.data;
                    const cnt = j.data.resumo?.prontos || 0;
                    const lb = document.getElementById('aiw-launcher-badge');
                    if (lb && cnt > 0) {
                        lb.innerText = String(cnt);
                        lb.style.display = 'inline-flex';
                    }
                }
            })
            .catch(() => {});
    });

    function renderManualVariationsPrefix(uid) {
        const it = (session?.itens || []).find(i => i.uid === uid);
        const curId = it?.produto_selecionado?.produto_id ? String(it.produto_selecionado.produto_id) : null;
        const ops = (Array.isArray(it?.opcoes) ? it.opcoes : []).filter(o => !curId || String(o.produto_id) !== curId);
        if (ops.length === 0) return '';
        return `
            <div style="margin-bottom:10px; padding-bottom:10px; border-bottom:1px solid #e2e8f0;">
                <div style="font-size:11px; font-weight:800; color:#0f2d5e; text-transform:uppercase; letter-spacing:0.03em; margin-bottom:6px;">⇄ Variações / opções parecidas</div>
                ${ops.map(op => {
                    const ok = op.cotavel_na_regiao !== false && parseFloat(op.preco_minimo || 0) > 0;
                    const aliasBadge = op.origem_apelido
                        ? `<span style="display:inline-block; margin-left:5px; font-size:9.5px; font-weight:700; color:#92400e; background:#fef3c7; border:1px solid #fde68a; border-radius:999px; padding:1px 6px;">⭐ ${esc(op.origem_apelido)}</span>`
                        : '';
                    return `
                        <div class="aiw-corr-opt ${ok ? '' : 'disabled'}" onclick="${ok ? `ZeAiWidget.pickManual(${op.produto_id})` : ''}">
                            <div class="aiw-corr-name">[${esc(op.codigo_sankhya)}] ${esc(op.descricao)}${aliasBadge}</div>
                            <div class="aiw-corr-price">
                                ${ok ? `<strong>R$ ${money(op.preco_minimo)}</strong><span>${esc(op.unidade || 'UN')}</span>` : `<strong style="color:#dc2626; font-size:10.5px;">Indisp.</strong>`}
                            </div>
                        </div>
                    `;
                }).join('')}
            </div>
        `;
    }

    async function searchManualProducts(q) {
        const resEl = document.getElementById('aiw-manual-results');
        if (!session?.parceiro) return;
        const prefixHtml = renderManualVariationsPrefix(manualTargetUid);
        resEl.innerHTML = prefixHtml + `<div style="padding:10px; font-size:12px; color:#64748b;">Buscando...</div>`;
        try {
            const res = await fetch(`${API}/produtos?parceiro_id=${session.parceiro.id}&search=${encodeURIComponent(q || '')}&limit=20`);
            const json = await res.json();
            const list = json.data || [];
            if (list.length === 0) {
                resEl.innerHTML = prefixHtml + `<div style="padding:10px; font-size:12px; color:#94a3b8;">Nenhum produto encontrado.</div>`;
                return;
            }
            const catHead = prefixHtml ? `<div style="font-size:11px; font-weight:800; color:#64748b; text-transform:uppercase; letter-spacing:0.03em; margin-bottom:4px;">Resultados do catálogo</div>` : '';
            resEl.innerHTML = prefixHtml + catHead + list.map(p => {
                const ok = p.cotavel !== false && parseFloat(p.preco_sugerido || 0) > 0;
                return `
                    <div class="aiw-corr-opt ${ok ? '' : 'disabled'}" onclick="${ok ? `ZeAiWidget.pickManual(${p.id})` : ''}">
                        <div class="aiw-corr-name">[${esc(p.codigo_sankhya)}] ${esc(p.descricao)}</div>
                        <div class="aiw-corr-price">
                            ${ok ? `<strong>R$ ${money(p.preco_minimo)}</strong><span>${esc(p.unidade || 'UN')}</span>` : `<strong style="color:#dc2626; font-size:10.5px;">Sem preço</strong>`}
                        </div>
                    </div>
                `;
            }).join('');
        } catch (e) {
            resEl.innerHTML = `<div style="padding:10px; font-size:12px; color:#dc2626;">Erro ao buscar produtos.</div>`;
        }
    }

    window.ZeAiWidget = {
        async open() {
            const pop = document.getElementById('aiw-popover');
            if (!pop) return;
            pop.classList.add('aiw-open');
            await init();
            if (session) {
                applySessionState(true);
                if ((session.resumo?.prontos || 0) > 0 && !isMobile()) {
                    setDrawerOpen(true);
                }
            }
        },
        close() {
            document.getElementById('aiw-popover')?.classList.remove('aiw-open');
            this.closeMenu();
        },
        toggle() {
            const pop = document.getElementById('aiw-popover');
            if (pop && pop.classList.contains('aiw-open')) {
                this.close();
            } else {
                this.open();
            }
        },
        toggleDrawer() {
            setDrawerOpen(!drawerOpen);
        },
        toggleMenu(e) {
            if (e) e.stopPropagation();
            document.getElementById('aiw-menu')?.classList.toggle('open');
        },
        closeMenu() {
            document.getElementById('aiw-menu')?.classList.remove('open');
        },
        toast: showAiwToast,
        triggerAttach() {
            if (!session) {
                showAiwToast('Selecione um cliente antes de anexar foto ou PDF.', false);
                return;
            }
            document.getElementById('aiw-file-input')?.click();
        },
        clearAttachment() {
            clearPendingAttachment();
        },

        async selectClient(parceiroId) {
            document.getElementById('aiw-client-dropdown').style.display = 'none';
            try {
                const res = await fetch(`${API}/assistente-ia/sessoes`, {
                    method: 'POST',
                    headers: headers(),
                    body: JSON.stringify({ parceiro_id: parceiroId }),
                });
                const json = await res.json();
                if (!res.ok || !json.success) {
                    showAiwToast(json.message || 'Erro ao selecionar cliente.', false);
                    return;
                }
                session = json.data;
                setDrawerOpen(false);
                applySessionState(true);
                document.getElementById('aiw-input')?.focus();
            } catch (e) {
                showAiwToast('Erro de conexão ao selecionar cliente.', false);
            }
        },

        async newConversation() {
            this.closeMenu();
            if (session && session.id) {
                await fetch(`${API}/assistente-ia/sessoes/${session.id}/descartar`, {
                    method: 'POST',
                    headers: headers(),
                }).catch(() => {});
            }
            session = null;
            clearPendingAttachment();
            setDrawerOpen(false);
            applySessionState(true);
            document.getElementById('aiw-client-input').value = '';
            document.getElementById('aiw-client-input').focus();
        },

        async send() {
            if (!session) {
                showAiwToast('Selecione um cliente antes de enviar.', false);
                return;
            }
            const input = document.getElementById('aiw-input');
            const btn = document.getElementById('aiw-send-btn');
            const attachBtn = document.getElementById('aiw-attach-btn');
            const texto = input.value.trim();
            const fileToSend = pendingFile;
            if (!fileToSend && texto.length < 2) return;

            btn.disabled = true;
            btn.innerText = fileToSend ? 'Lendo...' : '...';
            input.disabled = true;
            if (attachBtn) attachBtn.disabled = true;

            try {
                let res;
                if (fileToSend) {
                    const fd = new FormData();
                    if (texto !== '') fd.append('texto', texto);
                    fd.append('anexo', fileToSend, fileToSend.name || 'anexo');
                    res = await fetch(`${API}/assistente-ia/sessoes/${session.id}/mensagens`, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': CSRF,
                        },
                        body: fd,
                    });
                } else {
                    res = await fetch(`${API}/assistente-ia/sessoes/${session.id}/mensagens`, {
                        method: 'POST',
                        headers: headers(),
                        body: JSON.stringify({ texto }),
                    });
                }
                const json = await res.json();
                if (json.data) {
                    session = json.data;
                    applySessionState(true);
                    if ((session.resumo?.prontos || 0) > 0 && !isMobile()) {
                        setDrawerOpen(true);
                    }
                }
                if (res.ok && json.success) {
                    input.value = '';
                    clearPendingAttachment();
                } else {
                    showAiwToast(json.message || 'Erro ao processar mensagem.', false);
                }
            } catch (e) {
                showAiwToast('Erro de conexão com o assistente.', false);
            } finally {
                btn.disabled = false;
                btn.innerText = 'Enviar';
                input.disabled = false;
                if (attachBtn) attachBtn.disabled = false;
                input.focus();
            }
        },

        async pickOption(uid, produtoId) {
            if (!session) return;
            try {
                const res = await fetch(`${API}/assistente-ia/sessoes/${session.id}/itens/${uid}`, {
                    method: 'PATCH',
                    headers: headers(),
                    body: JSON.stringify({ produto_id: produtoId }),
                });
                const json = await res.json();
                if (res.ok && json.success) {
                    session = json.data;
                    const chosen = (session.itens || []).find(i => i.uid === uid);
                    const name = chosen?.produto_selecionado?.descricao || 'Produto';
                    renderMessages(false);
                    renderDrawer();
                    if (!isMobile()) setDrawerOpen(true);
                    showAiwToast(
                        `${name} adicionado à cotação${json.apelido_aprendido ? ' (apelido salvo para próximas buscas)' : ''}.`,
                        true,
                        'Tudo certo'
                    );
                } else {
                    showAiwToast(json.message || 'Não foi possível adicionar o item.', false);
                }
            } catch (e) {
                showAiwToast('Erro de conexão ao escolher produto.', false);
            }
        },

        async stepQty(uid, delta) {
            if (!session) return;
            const it = (session.itens || []).find(i => i.uid === uid);
            if (!it) return;
            const nextQty = Math.max(1, (parseInt(it.qtd || 1, 10) + delta));
            const res = await fetch(`${API}/assistente-ia/sessoes/${session.id}/itens/${uid}`, {
                method: 'PATCH',
                headers: headers(),
                body: JSON.stringify({ qtd: nextQty }),
            });
            const json = await res.json();
            if (res.ok && json.success) {
                session = json.data;
                renderDrawer();
                renderMessages(false);
            }
        },

        editUnitPrice(uid) {
            editingUnitUid = uid;
            renderDrawer();
            const inp = document.querySelector('.aiw-d-unit-input');
            if (inp) inp.select();
        },
        cancelEditPrice() {
            editingUnitUid = null;
            renderDrawer();
        },
        async commitUnitPrice(uid, rawVal) {
            editingUnitUid = null;
            const val = parseFloat(String(rawVal || '').replace(',', '.'));
            if (!session || !(val > 0)) {
                renderDrawer();
                return;
            }
            const res = await fetch(`${API}/assistente-ia/sessoes/${session.id}/itens/${uid}`, {
                method: 'PATCH',
                headers: headers(),
                body: JSON.stringify({ preco_unit_proposto: val }),
            });
            const json = await res.json();
            if (res.ok && json.success) {
                session = json.data;
            }
            renderDrawer();
        },

        async removeItem(uid) {
            if (!session) return;
            const res = await fetch(`${API}/assistente-ia/sessoes/${session.id}/itens/${uid}`, {
                method: 'DELETE',
                headers: headers(),
            });
            const json = await res.json();
            if (res.ok && json.success) {
                session = json.data;
                renderDrawer();
                renderMessages(false);
            }
        },

        openManualModal(uid, term) {
            manualTargetUid = uid;
            document.getElementById('aiw-manual-modal').classList.add('open');
            const inp = document.getElementById('aiw-manual-input');
            inp.value = term || '';
            inp.focus();
            searchManualProducts(inp.value);
        },
        closeManualModal() {
            document.getElementById('aiw-manual-modal').classList.remove('open');
            manualTargetUid = null;
        },
        async pickManual(prodId) {
            if (!manualTargetUid) return;
            const uid = manualTargetUid;
            this.closeManualModal();
            await this.pickOption(uid, prodId);
        },

        async saveQuote() {
            if (!session) return;
            const btn = document.getElementById('aiw-btn-save');
            btn.disabled = true;
            btn.innerText = 'Salvando...';
            try {
                const res = await fetch(`${API}/assistente-ia/sessoes/${session.id}/salvar-cotacao`, {
                    method: 'POST',
                    headers: headers(),
                    body: JSON.stringify({ ignorar_pendentes: true }),
                });
                const json = await res.json();
                if (res.ok && json.success) {
                    showAiwToast(json.message || 'Cotação criada! Abrindo...', true, 'Cotação salva');
                    session = null;
                    setTimeout(() => { window.location.href = json.redirect_url; }, 450);
                    return;
                }
                showAiwToast(json.message || 'Erro ao salvar cotação.', false);
            } catch (e) {
                showAiwToast('Erro de conexão ao salvar cotação.', false);
            } finally {
                btn.disabled = false;
                btn.innerText = 'Salvar Cotação';
            }
        },
    };
})();
</script>
@endif
