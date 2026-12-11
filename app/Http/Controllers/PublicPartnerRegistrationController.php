<?php

namespace App\Http\Controllers;

use App\Jobs\EnriquecerAceitePrecadastroJob;
use App\Models\Notificacao;
use App\Models\ParametroSistema;
use App\Models\ParceiroAceite;
use App\Models\ParceiroConvite;
use App\Models\ParceiroDocumento;
use App\Models\ParceiroOtp;
use App\Models\ParceiroPrecadastro;
use App\Models\ParceiroTermo;
use App\Models\User;
use App\Services\Precadastro\AntifraudCheckinService;
use App\Services\Precadastro\ConsultaDocumentoService;
use App\Services\Precadastro\PartnerDocumentService;
use App\Services\Precadastro\PartnerMessagingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class PublicPartnerRegistrationController extends Controller
{
    public function __construct(
        protected ConsultaDocumentoService $consultaService,
        protected PartnerDocumentService $documentService,
        protected PartnerMessagingService $messagingService,
        protected AntifraudCheckinService $antifraudService
    ) {
    }

    protected function resolveConvite(string $token): ?ParceiroConvite
    {
        $hash = hash('sha256', $token);
        return ParceiroConvite::with(['precadastro.documentos'])->where('token_hash', $hash)->first();
    }

    public function show(string $token)
    {
        $convite = $this->resolveConvite($token);
        $isLoggedInStaff = Auth::check();
        $termoVigente = ParceiroTermo::vigente();
        $termoTitulo = $termoVigente?->titulo ?: 'TERMO DE ACEITE E CONFIRMAÇÃO DE CADASTRO';
        $termoVersao = $termoVigente?->versao ?: (string) ParametroSistema::getVal('TERMO_CADASTRO_VERSAO', 'v1.0');
        $termoTexto = $termoVigente?->conteudo ?: (string) ParametroSistema::getVal('TERMO_CADASTRO_TEXTO', '');
        $termoCheckbox = $termoVigente?->texto_checkbox ?: 'Li e estou de acordo com as declarações acima.';

        if (!$convite || !$convite->precadastro) {
            return response()->view('public.partner_registration', [
                'estadoTela' => 'INVALIDO',
                'mensagemEstado' => 'Este link de cadastro é inválido ou não foi encontrado.',
                'token' => $token,
                'convite' => null,
                'precadastro' => null,
                'docsConfig' => [],
                'termoVigente' => $termoVigente,
                'termoTitulo' => $termoTitulo,
                'termoVersao' => $termoVersao,
                'termoTexto' => $termoTexto,
                'termoCheckbox' => $termoCheckbox,
                'isLoggedInStaff' => $isLoggedInStaff,
                'loggedUser' => Auth::user(),
            ], 404);
        }

        $precadastro = $convite->precadastro;

        if ($precadastro->status === ParceiroPrecadastro::STATUS_NAO_RECONHECIDO) {
            return view('public.partner_registration', [
                'estadoTela' => 'NAO_RECONHECIDO',
                'mensagemEstado' => 'Este cadastro foi marcado como NÃO RECONHECIDO e bloqueado por segurança. Nossa equipe já foi notificada.',
                'token' => $token,
                'convite' => $convite,
                'precadastro' => $precadastro,
                'docsConfig' => [],
                'termoVigente' => $termoVigente,
                'termoTitulo' => $termoTitulo,
                'termoVersao' => $termoVersao,
                'termoTexto' => $termoTexto,
                'termoCheckbox' => $termoCheckbox,
                'isLoggedInStaff' => $isLoggedInStaff,
                'loggedUser' => Auth::user(),
            ]);
        }

        if ($convite->usado_em || in_array($precadastro->status, [
            ParceiroPrecadastro::STATUS_CLIENTE_CONFIRMOU,
            ParceiroPrecadastro::STATUS_APROVADO,
        ], true)) {
            return view('public.partner_registration', [
                'estadoTela' => 'JA_CONCLUIDO',
                'mensagemEstado' => 'Este cadastro já foi confirmado por você e está em análise ou aprovado pela nossa equipe.',
                'token' => $token,
                'convite' => $convite,
                'precadastro' => $precadastro,
                'docsConfig' => $this->consultaService->getDocumentosConfig($precadastro->tipo_pessoa),
                'termoVigente' => $termoVigente,
                'termoTitulo' => $termoTitulo,
                'termoVersao' => $termoVersao,
                'termoTexto' => $termoTexto,
                'termoCheckbox' => $termoCheckbox,
                'isLoggedInStaff' => $isLoggedInStaff,
                'loggedUser' => Auth::user(),
            ]);
        }

        if ($convite->revogado_em || ($convite->expira_em && $convite->expira_em->isPast()) || in_array($precadastro->status, [
            ParceiroPrecadastro::STATUS_CANCELADO,
            ParceiroPrecadastro::STATUS_RECUSADO,
            ParceiroPrecadastro::STATUS_EXPIRADO,
        ], true)) {
            return view('public.partner_registration', [
                'estadoTela' => 'EXPIRADO',
                'mensagemEstado' => 'Este convite expirou ou foi cancelado. Solicite um novo link ao seu representante comercial.',
                'token' => $token,
                'convite' => $convite,
                'precadastro' => $precadastro,
                'docsConfig' => [],
                'termoVigente' => $termoVigente,
                'termoTitulo' => $termoTitulo,
                'termoVersao' => $termoVersao,
                'termoTexto' => $termoTexto,
                'termoCheckbox' => $termoCheckbox,
                'isLoggedInStaff' => $isLoggedInStaff,
                'loggedUser' => Auth::user(),
            ]);
        }

        return view('public.partner_registration', [
            'estadoTela' => 'ATIVO',
            'mensagemEstado' => null,
            'token' => $token,
            'convite' => $convite,
            'precadastro' => $precadastro,
            'docsConfig' => $this->consultaService->getDocumentosConfig($precadastro->tipo_pessoa),
            'termoVigente' => $termoVigente,
            'termoTitulo' => $termoTitulo,
            'termoVersao' => $termoVersao,
            'termoTexto' => $termoTexto,
            'termoCheckbox' => $termoCheckbox,
            'isLoggedInStaff' => $isLoggedInStaff,
            'loggedUser' => Auth::user(),
        ]);
    }

    public function saveData(Request $request, string $token)
    {
        if (Auth::check()) {
            return response()->json([
                'success' => false,
                'message' => 'Acesso em modo somente leitura: usuários logados no Zé Cotação não podem preencher ou confirmar o link público do cliente.',
            ], 403);
        }

        $convite = $this->resolveConvite($token);
        if (!$convite || !$convite->estaValido() || !$convite->precadastro) {
            return response()->json(['success' => false, 'message' => 'Convite inválido ou expirado.'], 410);
        }

        $validator = Validator::make($request->all(), [
            'razao_social' => 'required|string|max:255',
            'nome_fantasia' => 'nullable|string|max:255',
            'inscricao_estadual' => 'nullable|string|max:50',
            'email' => 'required|email|max:255',
            'telefone' => 'nullable|string|max:50',
            'whatsapp' => 'required|string|max:50',
            'contato_nome' => 'required|string|max:150',
            'cep' => 'required|string|max:12',
            'logradouro' => 'required|string|max:255',
            'numero' => 'required|string|max:40',
            'complemento' => 'nullable|string|max:120',
            'bairro' => 'required|string|max:120',
            'cidade' => 'required|string|max:120',
            'uf' => 'required|string|size:2',
            'codigo_ibge' => 'nullable|string|max:12',
            'observacoes_cliente' => 'nullable|string|max:2000',
        ], [
            'razao_social.required' => 'Informe a Razão Social / Nome Completo.',
            'email.required' => 'Informe um e-mail válido.',
            'whatsapp.required' => 'Informe o WhatsApp de contato.',
            'contato_nome.required' => 'Informe o nome do responsável pelo cadastro.',
            'cep.required' => 'Informe o CEP.',
            'logradouro.required' => 'Informe o logradouro/endereço.',
            'numero.required' => 'Informe o número.',
            'bairro.required' => 'Informe o bairro.',
            'cidade.required' => 'Informe a cidade.',
            'uf.required' => 'Informe a UF.',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        $precadastro = $convite->precadastro;
        $precadastro->update([
            'razao_social' => $request->input('razao_social'),
            'nome_fantasia' => $request->input('nome_fantasia'),
            'inscricao_estadual' => $request->input('inscricao_estadual'),
            'email' => $request->input('email'),
            'telefone' => $request->input('telefone'),
            'whatsapp' => $request->input('whatsapp'),
            'contato_nome' => $request->input('contato_nome'),
            'cep' => ConsultaDocumentoService::limparDocumento($request->input('cep')),
            'logradouro' => $request->input('logradouro'),
            'numero' => $request->input('numero'),
            'complemento' => $request->input('complemento'),
            'bairro' => $request->input('bairro'),
            'cidade' => $request->input('cidade'),
            'uf' => strtoupper((string) $request->input('uf')),
            'codigo_ibge' => $request->input('codigo_ibge'),
            'observacoes_cliente' => $request->input('observacoes_cliente'),
        ]);

        $precadastro->registrarHistorico(
            'CLIENTE_ATUALIZOU_DADOS',
            $precadastro->status,
            $precadastro->status,
            null,
            'CLIENTE',
            'Cliente revisou/atualizou os dados cadastrais no link público.',
            null,
            $request->ip()
        );

        return response()->json([
            'success' => true,
            'message' => 'Dados conferidos e salvos com sucesso!',
            'data' => $precadastro->fresh(),
        ]);
    }

    public function uploadDocument(Request $request, string $token)
    {
        if (Auth::check()) {
            return response()->json(['success' => false, 'message' => 'Modo somente leitura para usuários logados no Zé Cotação.'], 403);
        }

        $convite = $this->resolveConvite($token);
        if (!$convite || !$convite->estaValido() || !$convite->precadastro) {
            return response()->json(['success' => false, 'message' => 'Convite inválido ou expirado.'], 410);
        }

        $validator = Validator::make($request->all(), [
            'arquivo' => 'required|file|max:10240',
            'tipo_documento' => 'required|string|max:60',
            'rotulo_documento' => 'nullable|string|max:120',
        ], [
            'arquivo.max' => 'O arquivo deve ter no máximo 10 MB.',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        try {
            $doc = $this->documentService->armazenar(
                $convite->precadastro,
                $request->file('arquivo'),
                $request->input('tipo_documento'),
                $request->input('rotulo_documento'),
                'CLIENTE',
                null
            );

            $convite->precadastro->registrarHistorico(
                'CLIENTE_ENVIOU_DOCUMENTO',
                $convite->precadastro->status,
                $convite->precadastro->status,
                null,
                'CLIENTE',
                "Cliente anexou documento '{$doc->nome_original}' ({$doc->tipo_documento}).",
                ['documento_id' => $doc->id],
                $request->ip()
            );

            return response()->json([
                'success' => true,
                'message' => 'Documento enviado com sucesso!',
                'data' => $doc,
            ], 201);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function deleteDocument(Request $request, string $token, int $docId)
    {
        if (Auth::check()) {
            return response()->json(['success' => false, 'message' => 'Modo somente leitura para usuários logados no Zé Cotação.'], 403);
        }

        $convite = $this->resolveConvite($token);
        if (!$convite || !$convite->estaValido() || !$convite->precadastro) {
            return response()->json(['success' => false, 'message' => 'Convite inválido ou expirado.'], 410);
        }

        $doc = ParceiroDocumento::where('precadastro_id', $convite->precadastro->id)
            ->where('enviado_por', 'CLIENTE')
            ->findOrFail($docId);

        $this->documentService->remover($doc);

        return response()->json(['success' => true, 'message' => 'Documento removido.']);
    }

    public function sendOtp(Request $request, string $token)
    {
        if (Auth::check()) {
            return response()->json(['success' => false, 'message' => 'Modo somente leitura: usuários logados não podem solicitar OTP de aceite do cliente.'], 403);
        }

        $convite = $this->resolveConvite($token);
        if (!$convite || !$convite->estaValido() || !$convite->precadastro) {
            return response()->json(['success' => false, 'message' => 'Convite inválido ou expirado.'], 410);
        }

        // Cooldown de 60 segundos entre envios
        $ultimoOtp = ParceiroOtp::where('convite_id', $convite->id)->latest('id')->first();
        if ($ultimoOtp && $ultimoOtp->created_at && $ultimoOtp->created_at->gt(now()->subSeconds(60))) {
            $restante = 60 - (int) now()->diffInSeconds($ultimoOtp->created_at, true);
            $restante = max(1, $restante);
            return response()->json([
                'success' => false,
                'retry_after' => $restante,
                'message' => "Aguarde {$restante}s para solicitar um novo código OTP.",
            ], 429);
        }

        // Máximo de 3 OTPs por hora por convite
        $countHora = ParceiroOtp::where('convite_id', $convite->id)
            ->where('created_at', '>=', now()->subHour())
            ->count();

        if ($countHora >= 3) {
            return response()->json([
                'success' => false,
                'message' => 'Limite máximo de 3 códigos por hora atingido para este convite. Tente novamente mais tarde.',
            ], 429);
        }

        $precadastro = $convite->precadastro;
        $canalSolicitado = $request->input('canal');
        if (!in_array($canalSolicitado, ['whatsapp', 'email'], true)) {
            $canalSolicitado = !empty($precadastro->whatsapp) ? 'whatsapp' : 'email';
        }
        $destino = $canalSolicitado === 'whatsapp'
            ? ($precadastro->whatsapp ?: $convite->destino_whatsapp)
            : ($precadastro->email ?: $convite->destino_email);

        if (empty($destino)) {
            $canalSolicitado = !empty($precadastro->email) ? 'email' : 'whatsapp';
            $destino = $canalSolicitado === 'email' ? $precadastro->email : $precadastro->whatsapp;
        }

        if (empty($destino)) {
            return response()->json([
                'success' => false,
                'message' => 'Nenhum WhatsApp ou E-mail cadastrado para envio do código OTP.',
            ], 422);
        }

        $plainCode = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $otp = ParceiroOtp::create([
            'convite_id' => $convite->id,
            'precadastro_id' => $precadastro->id,
            'codigo_hash' => Hash::make($plainCode),
            'canal' => $canalSolicitado,
            'destino' => $destino,
            'tentativas' => 0,
            'max_tentativas' => 5,
            'expira_em' => now()->addMinutes(10),
            'ip_solicitacao' => $request->ip(),
        ]);

        $envio = $this->messagingService->enviarOtp($otp, $plainCode, $precadastro);
        if (!($envio['ok'] ?? false)) {
            return response()->json([
                'success' => false,
                'message' => 'Falha ao enviar código OTP: ' . ($envio['erro'] ?? 'verifique os canais configurados.'),
            ], 422);
        }

        $precadastro->registrarHistorico(
            'OTP_ENVIADO',
            $precadastro->status,
            $precadastro->status,
            null,
            'CLIENTE',
            "Código OTP solicitado e enviado via {$otp->canal}.",
            ['otp_id' => $otp->id, 'canal' => $otp->canal],
            $request->ip()
        );

        $destinoMascarado = $this->maskDestino($otp->canal, (string) $otp->destino);
        $canalLabel = $otp->canal === 'email' ? 'E-MAIL' : 'WHATSAPP';
        $fallbackUsado = !empty($envio['fallback']);
        $msg = $fallbackUsado
            ? "WhatsApp indisponível; código de 6 dígitos enviado por fallback via E-MAIL para {$destinoMascarado}!"
            : "Código de 6 dígitos enviado via {$canalLabel} para {$destinoMascarado}!";

        return response()->json([
            'success' => true,
            'message' => $msg,
            'data' => [
                'canal' => $otp->canal,
                'destino_mascarado' => $destinoMascarado,
                'fallback' => $fallbackUsado,
                'expira_em' => $otp->expira_em->toIso8601String(),
                'cooldown_segundos' => 60,
            ],
        ]);
    }

    protected function maskDestino(string $canal, string $destino): string
    {
        if ($canal === 'email' && str_contains($destino, '@')) {
            [$user, $domain] = explode('@', $destino, 2);
            $prefix = mb_substr($user, 0, min(2, mb_strlen($user)));
            return $prefix . '***@' . $domain;
        }
        $digits = preg_replace('/\D/', '', $destino);
        if (strlen($digits) >= 4) {
            return str_repeat('*', max(4, strlen($digits) - 4)) . substr($digits, -4);
        }
        return '***';
    }

    public function accept(Request $request, string $token)
    {
        if (Auth::check()) {
            return response()->json([
                'success' => false,
                'message' => 'Bloqueio antifraude: usuários autenticados no Zé Cotação não podem concluir o aceite no link público do cliente.',
            ], 403);
        }

        $convite = $this->resolveConvite($token);
        if (!$convite || !$convite->estaValido() || !$convite->precadastro) {
            return response()->json(['success' => false, 'message' => 'Convite inválido ou expirado.'], 410);
        }

        $precadastro = $convite->precadastro;

        $validator = Validator::make($request->all(), [
            'aceite_termo' => 'required|accepted',
            'confirmante_nome' => 'required|string|min:3|max:150',
            'confirmante_cpf' => 'required|string|min:11|max:20',
            'codigo_otp' => 'required|string|size:6',
            'fingerprint' => 'nullable|string|max:128',
            'gps_latitude' => 'nullable|numeric|between:-90,90',
            'gps_longitude' => 'nullable|numeric|between:-180,180',
            'gps_precisao_m' => 'nullable|numeric|min:0',
        ], [
            'aceite_termo.accepted' => 'É obrigatório marcar "Li e estou de acordo com as declarações acima.".',
            'confirmante_nome.required' => 'Informe o Nome de quem confirma o cadastro.',
            'confirmante_nome.min' => 'Informe o nome completo de quem confirma.',
            'confirmante_cpf.required' => 'Informe o CPF de quem confirma o cadastro.',
            'codigo_otp.required' => 'Informe o código OTP de 6 dígitos.',
            'codigo_otp.size' => 'O código OTP deve conter exatamente 6 dígitos.',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        $confirmanteCpf = ConsultaDocumentoService::limparDocumento($request->input('confirmante_cpf'));
        if (!ConsultaDocumentoService::validarCpf($confirmanteCpf)) {
            return response()->json([
                'success' => false,
                'message' => 'CPF de quem confirma inválido. Confira os dígitos informados.',
            ], 422);
        }
        $confirmanteNome = trim((string) $request->input('confirmante_nome'));

        // 1. Verifica documentos obrigatórios configurados para o tipo de pessoa
        $docsConfig = $this->consultaService->getDocumentosConfig($precadastro->tipo_pessoa);
        $tiposEnviados = $precadastro->documentos()->pluck('tipo_documento')->unique()->all();
        $faltantes = [];
        foreach ($docsConfig as $docConf) {
            if (!empty($docConf['obrigatorio']) && !in_array($docConf['codigo'], $tiposEnviados, true)) {
                $faltantes[] = $docConf['label'];
            }
        }
        if (!empty($faltantes)) {
            return response()->json([
                'success' => false,
                'message' => 'Envie os documentos obrigatórios antes de confirmar: ' . implode(', ', $faltantes) . '.',
            ], 422);
        }

        // 2. Valida código OTP
        $otp = ParceiroOtp::where('convite_id', $convite->id)
            ->whereNull('verificado_em')
            ->where('expira_em', '>', now())
            ->latest('id')
            ->first();

        if (!$otp) {
            return response()->json([
                'success' => false,
                'message' => 'Código OTP expirado ou inexistente. Solicite um novo código.',
            ], 422);
        }

        if ($otp->tentativas >= $otp->max_tentativas) {
            return response()->json([
                'success' => false,
                'message' => 'Número máximo de tentativas excedido para este código. Solicite um novo OTP.',
            ], 422);
        }

        if (!Hash::check(trim((string) $request->input('codigo_otp')), $otp->codigo_hash)) {
            $otp->increment('tentativas');
            $restantes = max(0, $otp->max_tentativas - $otp->tentativas);
            return response()->json([
                'success' => false,
                'message' => "Código OTP incorreto. Tentativas restantes: {$restantes}.",
            ], 422);
        }

        $termoVigente = ParceiroTermo::vigente();
        $termoVersao = $termoVigente?->versao ?: (string) ParametroSistema::getVal('TERMO_CADASTRO_VERSAO', 'v1.0');
        $termoHash = $termoVigente?->hash_sha256 ?: hash('sha256', (string) ParametroSistema::getVal('TERMO_CADASTRO_TEXTO', ''));

        $aceite = DB::transaction(function () use ($precadastro, $convite, $otp, $request, $termoVigente, $termoVersao, $termoHash, $confirmanteNome, $confirmanteCpf) {
            $otp->update(['verificado_em' => now()]);
            $convite->update(['usado_em' => now()]);

            $aceite = ParceiroAceite::create([
                'precadastro_id' => $precadastro->id,
                'convite_id' => $convite->id,
                'termo_id' => $termoVigente?->id,
                'termo_versao' => $termoVersao,
                'termo_texto_hash' => $termoHash,
                'confirmante_nome' => $confirmanteNome,
                'confirmante_cpf' => $confirmanteCpf,
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'fingerprint' => $request->input('fingerprint'),
                'gps_latitude' => $request->input('gps_latitude'),
                'gps_longitude' => $request->input('gps_longitude'),
                'gps_precisao_m' => $request->input('gps_precisao_m'),
                'aceito_em' => now(),
            ]);

            $avaliacaoInicial = $this->antifraudService->avaliarAceite($precadastro, $aceite);
            $aceite->update([
                'nivel_alerta' => $avaliacaoInicial['nivel_alerta'],
                'alertas_json' => $avaliacaoInicial['alertas'],
            ]);

            $statusAnterior = $precadastro->status;
            $precadastro->update([
                'status' => ParceiroPrecadastro::STATUS_CLIENTE_CONFIRMOU,
                'cliente_confirmou_em' => now(),
            ]);

            $precadastro->registrarHistorico(
                'CLIENTE_CONFIRMOU_ACEITE',
                $statusAnterior,
                ParceiroPrecadastro::STATUS_CLIENTE_CONFIRMOU,
                null,
                'CLIENTE',
                "Cliente {$confirmanteNome} (CPF {$confirmanteCpf}) confirmou cadastro via OTP ({$termoVersao}) — Alerta inicial: {$avaliacaoInicial['nivel_alerta']}.",
                ['aceite_id' => $aceite->id, 'termo_id' => $termoVigente?->id, 'nivel_alerta' => $avaliacaoInicial['nivel_alerta']],
                $request->ip()
            );

            // Notifica aprovadores ativos (exceto o criador)
            $aprovadores = User::where('ativo', true)
                ->where('pode_aprovar_cadastro', true)
                ->where('id', '!=', $precadastro->criado_por_id)
                ->pluck('id');

            foreach ($aprovadores as $aprovadorId) {
                Notificacao::create([
                    'usuario_id' => $aprovadorId,
                    'titulo' => 'Novo cadastro aguardando aprovação',
                    'mensagem' => "{$precadastro->razao_social} ({$precadastro->cpf_cnpj}) confirmou o pré-cadastro #{$precadastro->id}.",
                    'link' => "/aprovacoes-parceiros/{$precadastro->id}",
                    'lida' => false,
                ]);
            }

            return $aceite;
        });

        EnriquecerAceitePrecadastroJob::dispatch($aceite->id);

        return response()->json([
            'success' => true,
            'message' => 'Cadastro confirmado com sucesso! Nossa equipe comercial fará a validação final.',
            'data' => [
                'status' => ParceiroPrecadastro::STATUS_CLIENTE_CONFIRMOU,
            ],
        ]);
    }

    public function requestCorrection(Request $request, string $token)
    {
        if (Auth::check()) {
            return response()->json(['success' => false, 'message' => 'Modo somente leitura para usuários logados no Zé Cotação.'], 403);
        }

        $convite = $this->resolveConvite($token);
        if (!$convite || !$convite->estaValido() || !$convite->precadastro) {
            return response()->json(['success' => false, 'message' => 'Convite inválido ou expirado.'], 410);
        }

        $validator = Validator::make($request->all(), [
            'mensagem' => 'required|string|min:5|max:1000',
        ], [
            'mensagem.required' => 'Descreva o que precisa ser corrigido no cadastro.',
            'mensagem.min' => 'Informe pelo menos 5 caracteres descrevendo a correção desejada.',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        $precadastro = $convite->precadastro;
        $statusAnterior = $precadastro->status;
        $mensagem = trim((string) $request->input('mensagem'));

        DB::transaction(function () use ($precadastro, $statusAnterior, $mensagem, $request) {
            $precadastro->update([
                'status' => ParceiroPrecadastro::STATUS_PENDENTE_CLIENTE,
                'motivo_devolucao_recusa' => 'Solicitação do cliente: ' . $mensagem,
            ]);

            $precadastro->registrarHistorico(
                'CLIENTE_SOLICITOU_CORRECAO',
                $statusAnterior,
                ParceiroPrecadastro::STATUS_PENDENTE_CLIENTE,
                null,
                'CLIENTE',
                "Cliente solicitou correção ao representante: {$mensagem}",
                null,
                $request->ip()
            );

            Notificacao::create([
                'usuario_id' => $precadastro->criado_por_id,
                'titulo' => 'Cliente solicitou correção de cadastro',
                'mensagem' => "No pré-cadastro #{$precadastro->id} ({$precadastro->razao_social}), o cliente informou: {$mensagem}",
                'link' => '/precadastros',
                'lida' => false,
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Solicitação de correção enviada ao representante comercial.',
        ]);
    }

    public function unrecognized(Request $request, string $token)
    {
        if (Auth::check()) {
            return response()->json(['success' => false, 'message' => 'Modo somente leitura para usuários logados no Zé Cotação.'], 403);
        }

        $convite = $this->resolveConvite($token);
        if (!$convite || !$convite->precadastro) {
            return response()->json(['success' => false, 'message' => 'Convite inválido.'], 404);
        }

        $precadastro = $convite->precadastro;
        if (in_array($precadastro->status, [ParceiroPrecadastro::STATUS_APROVADO, ParceiroPrecadastro::STATUS_NAO_RECONHECIDO], true)) {
            return response()->json(['success' => false, 'message' => 'Este cadastro já foi finalizado.'], 422);
        }

        $obs = trim((string) $request->input('motivo', 'Cliente clicou em "Não reconheço este cadastro".'));
        $statusAnterior = $precadastro->status;

        DB::transaction(function () use ($precadastro, $statusAnterior, $obs, $request) {
            ParceiroConvite::where('precadastro_id', $precadastro->id)
                ->whereNull('revogado_em')
                ->whereNull('usado_em')
                ->update(['revogado_em' => now()]);

            $precadastro->update([
                'status' => ParceiroPrecadastro::STATUS_NAO_RECONHECIDO,
                'motivo_devolucao_recusa' => $obs,
            ]);

            $precadastro->registrarHistorico(
                'CLIENTE_NAO_RECONHECEU',
                $statusAnterior,
                ParceiroPrecadastro::STATUS_NAO_RECONHECIDO,
                null,
                'CLIENTE',
                "ALERTA DE SEGURANÇA: {$obs}",
                ['user_agent' => $request->userAgent()],
                $request->ip()
            );

            $destinatarios = User::where('ativo', true)
                ->where(function ($q) use ($precadastro) {
                    $q->where('pode_aprovar_cadastro', true)
                        ->orWhereIn('papel', ['administrador', 'diretor'])
                        ->orWhere('id', $precadastro->criado_por_id);
                })
                ->pluck('id')
                ->unique();

            foreach ($destinatarios as $uid) {
                Notificacao::create([
                    'usuario_id' => $uid,
                    'titulo' => 'ALERTA: Cadastro NÃO RECONHECIDO pelo destinatário',
                    'mensagem' => "O destinatário do link #{$precadastro->id} ({$precadastro->razao_social} - {$precadastro->cpf_cnpj}) clicou em 'Não reconheço este cadastro'. O link foi bloqueado.",
                    'link' => "/aprovacoes-parceiros/{$precadastro->id}",
                    'lida' => false,
                ]);
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Registro de não reconhecimento salvo com sucesso. Este link foi bloqueado por segurança.',
            'data' => ['status' => ParceiroPrecadastro::STATUS_NAO_RECONHECIDO],
        ]);
    }
}
