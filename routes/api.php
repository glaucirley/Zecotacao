<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\IntegrationController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\QuoteController;
use App\Http\Controllers\Api\ApprovalController;
use App\Http\Controllers\Api\BillingController;
use App\Http\Controllers\Api\ParameterController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\PartnerController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ChatLogController;
use App\Http\Controllers\Api\QuoteDeliveryController;
use App\Http\Controllers\Api\PartnerPreRegistrationController;
use App\Http\Controllers\Api\PartnerTermController;
use App\Http\Controllers\Api\AiQuoteAssistantController;

Route::prefix('v1')->group(function () {
    // 1. Webhook N8N API Route
    Route::middleware('api.key')->group(function () {
        Route::post('/cotacoes', [IntegrationController::class, 'store']);
        Route::post('/chat/logs', [ChatLogController::class, 'store']);
        Route::post('/integracao/clientes/lote', [IntegrationController::class, 'importPartnersBatch']);
    });

    // 2. Session-based Auth Routes
    Route::middleware([
        \Illuminate\Cookie\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
    ])->group(function () {
        Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me']);
        
        // Protected by session auth (Gestor, Diretor, Faturamento)
        Route::middleware('auth')->group(function () {
            // 4. Approval Routes (Gestor / Diretor)
            Route::get('/aprovacoes', [ApprovalController::class, 'index']);
            Route::get('/aprovacoes/avaliadas', [ApprovalController::class, 'getEvaluatedByMe']);
            Route::get('/aprovacoes/{cotacao_id}', [ApprovalController::class, 'show']);
            Route::get('/cotacoes/todas', [QuoteController::class, 'listAll']);
            Route::get('/cotacoes/meta', [QuoteController::class, 'getMeta']);
            Route::get('/cotacoes/{id}/pdf', [QuoteController::class, 'generatePdf']);
            Route::post('/cotacoes/manual', [QuoteController::class, 'storeManual']);
            Route::get('/produtos', [QuoteController::class, 'listProducts']);
            Route::get('/restricoes/pre-aquecer', [QuoteController::class, 'prewarmRestrictions']);
            Route::get('/condicoes-pagamento', [QuoteController::class, 'listPaymentConditions']);
            Route::delete('/cotacoes/{id}', [QuoteController::class, 'destroy']);
            Route::patch('/aprovacoes/{cotacao_id}/itens/{item_id}', [ApprovalController::class, 'simulatePrice']);
            Route::post('/aprovacoes/{cotacao_id}/vincular', [ApprovalController::class, 'bindItems']);
            Route::post('/aprovacoes/{cotacao_id}/decisao', [ApprovalController::class, 'decide']);

            // 5. Billing Routes (Faturamento)
            Route::get('/faturamento/fila', [BillingController::class, 'index']);
            Route::get('/faturamento/{cotacao_id}', [BillingController::class, 'show']);
            Route::post('/faturamento/{cotacao_id}/pedido', [BillingController::class, 'createExternalOrder']);
            Route::patch('/faturamento/{cotacao_id}/conferencia', [BillingController::class, 'updateConference']);
            Route::post('/faturamento/{cotacao_id}/divergencia', [BillingController::class, 'logDivergence']);
            Route::post('/faturamento/{cotacao_id}/faturar', [BillingController::class, 'bill']);

            // 10. Notification Routes
            Route::get('/notificacoes', [NotificationController::class, 'index']);
            Route::get('/notificacoes/unread-count', [NotificationController::class, 'unreadCount']);
            Route::patch('/notificacoes/{id}/ler', [NotificationController::class, 'markAsRead']);
            Route::post('/notificacoes/marcar-lidas', [NotificationController::class, 'markBatchAsRead']);
            Route::post('/notificacoes/ler-tudo', [NotificationController::class, 'markAllAsRead']);

            // 11. Dashboard Route
            Route::get('/dashboard/stats', [DashboardController::class, 'getStats']);
            Route::get('/dashboard/queue', [DashboardController::class, 'getQueue']);
            Route::get('/dashboard/search', [DashboardController::class, 'globalSearch']);

            // 12. WhatsApp Chat Logs Routes
            Route::get('/chat/contatos', [ChatLogController::class, 'listContacts']);
            Route::get('/chat/historico/{telefone}', [ChatLogController::class, 'getHistory']);

            // 6. System Parameters Routes (Director only)
            Route::get('/parametros', [ParameterController::class, 'index']);
            Route::patch('/parametros/{chave}', [ParameterController::class, 'update']);
            Route::post('/parametros/sankhya/conexao', [ParameterController::class, 'saveSankhyaSettings']);
            Route::post('/parametros/sankhya/testar', [ParameterController::class, 'testSankhyaConnection']);
            Route::post('/parametros/sankhya/sincronizar', [ParameterController::class, 'syncSankhyaCatalog']);
            Route::post('/parametros/sankhya/sincronizar-precos', [ParameterController::class, 'syncSankhyaPricesOnly']);

            // 7. User Management Routes (Administrator only)
            Route::get('/usuarios', [UserController::class, 'index']);
            Route::post('/usuarios', [UserController::class, 'store']);
            Route::post('/usuarios/sincronizar-sankhya', [UserController::class, 'syncSankhyaRepresentatives']);
            Route::patch('/usuarios/{id}', [UserController::class, 'update']);
            Route::delete('/usuarios/{id}', [UserController::class, 'destroy']);
            Route::post('/equipes', [UserController::class, 'storeTeam']);

            // 13. Representative Check-in Routes
            Route::post('/checkin', [\App\Http\Controllers\Api\CheckinController::class, 'store']);
            Route::get('/checkin/recentes', [\App\Http\Controllers\Api\CheckinController::class, 'listRecents']);
            Route::get('/checkin/todos', [\App\Http\Controllers\Api\CheckinController::class, 'listAll']);

            // 8. Client Management Routes (Administrator only)
            Route::get('/clientes', [PartnerController::class, 'index']);
            Route::post('/clientes', [PartnerController::class, 'store']);
            Route::post('/clientes/sincronizar-vendedores', [PartnerController::class, 'syncAllSellers']);
            Route::post('/clientes/{id}/sincronizar-sankhya', [PartnerController::class, 'syncFromSankhya']);
            Route::post('/clientes/importar-arquivo', [PartnerController::class, 'importFile']);
            Route::patch('/clientes/{id}', [PartnerController::class, 'update']);
            Route::delete('/clientes/{id}', [PartnerController::class, 'destroy']);

            // 9. Product Catalog CRUD Routes (Administrator only)
            Route::get('/produtos/consulta-retaguarda', [ProductController::class, 'queryCatalog']);
            Route::get('/produtos-admin', [ProductController::class, 'index']);
            Route::post('/produtos-admin', [ProductController::class, 'store']);
            Route::patch('/produtos-admin/{id}', [ProductController::class, 'update']);
            Route::delete('/produtos-admin/{id}', [ProductController::class, 'destroy']);

            // Inativar contato de cliente
            Route::patch('/cliente-contatos/{id}/inativar', [QuoteDeliveryController::class, 'inactivateContact']);

            // 14. Partner Pre-Registrations & Approval Workflow
            Route::get('/precadastros/termos', [PartnerTermController::class, 'index']);
            Route::post('/precadastros/termos', [PartnerTermController::class, 'store']);
            Route::post('/precadastros/configuracoes', [PartnerTermController::class, 'updateSettings']);
            Route::post('/precadastros/sankhya/testar-escrita', [PartnerTermController::class, 'testSankhyaWrite']);
            Route::get('/parceiros/consulta-documento/{doc}', [PartnerPreRegistrationController::class, 'consultaDocumento']);
            Route::get('/parceiros/consulta-cep/{cep}', [PartnerPreRegistrationController::class, 'consultaCep']);
            Route::get('/precadastros/meta', [PartnerPreRegistrationController::class, 'meta']);
            Route::get('/precadastros', [PartnerPreRegistrationController::class, 'index']);
            Route::post('/precadastros', [PartnerPreRegistrationController::class, 'store']);
            Route::get('/precadastros/{id}', [PartnerPreRegistrationController::class, 'show']);
            Route::patch('/precadastros/{id}', [PartnerPreRegistrationController::class, 'update']);
            Route::post('/precadastros/{id}/documentos', [PartnerPreRegistrationController::class, 'uploadDocumento']);
            Route::delete('/precadastros/{id}/documentos/{docId}', [PartnerPreRegistrationController::class, 'removerDocumento']);
            Route::get('/precadastros/{id}/documentos/{docId}/download', [PartnerPreRegistrationController::class, 'downloadDocumento']);
            Route::post('/precadastros/{id}/convite', [PartnerPreRegistrationController::class, 'enviarConvite']);
            Route::post('/precadastros/{id}/cancelar', [PartnerPreRegistrationController::class, 'cancelar']);
            Route::post('/precadastros/{id}/confirmacao-telefonica', [PartnerPreRegistrationController::class, 'registrarConfirmacaoTelefonica']);
            Route::post('/precadastros/{id}/analise-credito', [PartnerPreRegistrationController::class, 'executarAnaliseCredito']);
            Route::post('/precadastros/{id}/aprovar', [PartnerPreRegistrationController::class, 'aprovar']);
            Route::post('/precadastros/{id}/reprocessar-sankhya', [PartnerPreRegistrationController::class, 'reprocessarSankhya']);
            Route::post('/precadastros/{id}/vincular-codparc', [PartnerPreRegistrationController::class, 'vincularCodparc']);
            Route::post('/precadastros/{id}/devolver', [PartnerPreRegistrationController::class, 'devolver']);
            Route::post('/precadastros/{id}/recusar', [PartnerPreRegistrationController::class, 'recusar']);

            // 15. Embedded AI Quote Assistant (Homologação - Entregas 1, 2 e 4)
            Route::get('/assistente-ia/configuracoes', [AiQuoteAssistantController::class, 'getConfig']);
            Route::post('/assistente-ia/configuracoes', [AiQuoteAssistantController::class, 'saveConfig']);
            Route::post('/assistente-ia/testar-provedor', [AiQuoteAssistantController::class, 'testProvider']);
            Route::get('/assistente-ia/apelidos', [AiQuoteAssistantController::class, 'listAliases']);
            Route::post('/assistente-ia/apelidos', [AiQuoteAssistantController::class, 'storeAlias']);
            Route::delete('/assistente-ia/apelidos/{aliasId}', [AiQuoteAssistantController::class, 'deleteAlias']);
            Route::get('/assistente-ia/meta', [AiQuoteAssistantController::class, 'meta']);
            Route::get('/assistente-ia/sessao-ativa', [AiQuoteAssistantController::class, 'activeSession']);
            Route::post('/assistente-ia/sessoes', [AiQuoteAssistantController::class, 'createSession']);
            Route::get('/assistente-ia/sessoes/{id}', [AiQuoteAssistantController::class, 'showSession']);
            Route::post('/assistente-ia/sessoes/{id}/descartar', [AiQuoteAssistantController::class, 'discardSession']);
            Route::post('/assistente-ia/sessoes/{id}/mensagens', [AiQuoteAssistantController::class, 'sendMessage']);
            Route::get('/assistente-ia/mensagens/{msgId}/anexo', [AiQuoteAssistantController::class, 'downloadAttachment']);
            Route::patch('/assistente-ia/sessoes/{id}/itens/{itemUid}', [AiQuoteAssistantController::class, 'updateItem']);
            Route::delete('/assistente-ia/sessoes/{id}/itens/{itemUid}', [AiQuoteAssistantController::class, 'removeItem']);
            Route::post('/assistente-ia/sessoes/{id}/salvar-cotacao', [AiQuoteAssistantController::class, 'saveQuote']);
        });
    });

    // 3. Representative Token & ID Quote Routes
    Route::middleware([
        \Illuminate\Cookie\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
        'token.auth',
    ])->group(function () {
        // Token routes (Public link or Authenticated session)
        Route::get('/cotacoes/token/{token}', [QuoteController::class, 'show']);
        Route::patch('/cotacoes/token/{token}', [QuoteController::class, 'update']);
        Route::post('/cotacoes/token/{token}/itens', [QuoteController::class, 'addItem']);
        Route::post('/cotacoes/token/{token}/itens/aceitar-sugestoes', [QuoteController::class, 'acceptSuggestionsBatch']);
        Route::post('/cotacoes/token/{token}/itens/excluir-lote', [QuoteController::class, 'removeItemsBatch']);
        Route::delete('/cotacoes/token/{token}/itens/{item_id}', [QuoteController::class, 'removeItem']);
        Route::post('/cotacoes/token/{token}/justificativa', [QuoteController::class, 'addJustification']);
        Route::post('/cotacoes/token/{token}/enviar', [QuoteController::class, 'submit']);
        Route::post('/cotacoes/token/{token}/reabrir', [QuoteController::class, 'reopen']);
        Route::post('/cotacoes/token/{token}/perdida', [QuoteController::class, 'markAsLost']);
        Route::post('/cotacoes/token/{token}/faturar', [QuoteController::class, 'releaseForBilling']);
        Route::get('/cotacoes/token/{token}/pdf', [QuoteController::class, 'generatePdf']);
        Route::get('/cotacoes/token/{token}/produtos', [QuoteController::class, 'listProducts']);
        Route::get('/cotacoes/token/{token}/restricoes/pre-aquecer', [QuoteController::class, 'prewarmRestrictions']);
        Route::get('/cotacoes/token/{token}/contatos-envio', [QuoteDeliveryController::class, 'getDeliveryData']);
        Route::post('/cotacoes/token/{token}/envios', [QuoteDeliveryController::class, 'send']);

        // Authenticated ID routes (Direct access by quote ID without writing token to client)
        Route::get('/cotacoes/{id}', [QuoteController::class, 'show']);
        Route::patch('/cotacoes/{id}', [QuoteController::class, 'update']);
        Route::post('/cotacoes/{id}/itens', [QuoteController::class, 'addItem']);
        Route::post('/cotacoes/{id}/itens/aceitar-sugestoes', [QuoteController::class, 'acceptSuggestionsBatch']);
        Route::post('/cotacoes/{id}/itens/excluir-lote', [QuoteController::class, 'removeItemsBatch']);
        Route::delete('/cotacoes/{id}/itens/{item_id}', [QuoteController::class, 'removeItem']);
        Route::post('/cotacoes/{id}/justificativa', [QuoteController::class, 'addJustification']);
        Route::post('/cotacoes/{id}/enviar', [QuoteController::class, 'submit']);
        Route::post('/cotacoes/{id}/reabrir', [QuoteController::class, 'reopen']);
        Route::post('/cotacoes/{id}/perdida', [QuoteController::class, 'markAsLost']);
        Route::post('/cotacoes/{id}/faturar', [QuoteController::class, 'releaseForBilling']);
        Route::get('/cotacoes/{id}/pdf', [QuoteController::class, 'generatePdf']);
        Route::get('/cotacoes/{id}/produtos', [QuoteController::class, 'listProducts']);
        Route::get('/cotacoes/{id}/restricoes/pre-aquecer', [QuoteController::class, 'prewarmRestrictions']);
        Route::get('/cotacoes/{id}/contatos-envio', [QuoteDeliveryController::class, 'getDeliveryData']);
        Route::post('/cotacoes/{id}/envios', [QuoteDeliveryController::class, 'send']);
    });
});
