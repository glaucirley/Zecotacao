<?php

namespace App\Services\Precadastro;

use App\Models\ParametroSistema;
use App\Models\ParceiroConvite;
use App\Models\ParceiroOtp;
use App\Models\ParceiroPrecadastro;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class PartnerMessagingService
{
    public function enviarConvite(ParceiroConvite $convite, string $plainToken, ParceiroPrecadastro $precadastro): array
    {
        $link = url("/cadastro/{$plainToken}");
        $canal = $convite->canal;
        $erros = [];
        $sucessos = [];

        if (in_array($canal, ['whatsapp', 'ambos'], true) && !empty($convite->destino_whatsapp)) {
            $res = $this->dispararWhatsApp([
                'evento' => 'CONVITE_CADASTRO',
                'precadastro_id' => $precadastro->id,
                'razao_social' => $precadastro->razao_social,
                'cpf_cnpj' => $precadastro->cpf_cnpj,
                'telefone' => $convite->destino_whatsapp,
                'link' => $link,
                'expira_em' => $convite->expira_em?->toIso8601String(),
                'mensagem' => "Olá! Para concluir seu cadastro na nossa empresa via Zé Cotação, acesse o link seguro (válido por 7 dias): {$link}",
            ]);

            if ($res['ok']) {
                $sucessos[] = 'whatsapp';
            } else {
                $erros[] = 'WhatsApp: ' . $res['erro'];
            }
        }

        if (in_array($canal, ['email', 'ambos'], true) && !empty($convite->destino_email)) {
            try {
                $assunto = "Complete seu cadastro comercial — Zé Cotação";
                $corpo = "Olá, {$precadastro->razao_social}!\n\n"
                    . "Um pré-cadastro foi iniciado para sua empresa/produtor.\n"
                    . "Para conferir seus dados, anexar os documentos necessários e confirmar o termo cadastral, acesse o link seguro abaixo (válido até {$convite->expira_em->format('d/m/Y H:i')}):\n\n"
                    . "{$link}\n\n"
                    . "Caso você não reconheça esta solicitação, desconsidere este e-mail.";

                Mail::raw($corpo, function ($message) use ($convite, $assunto) {
                    $message->to($convite->destino_email)->subject($assunto);
                });
                $sucessos[] = 'email';
            } catch (\Throwable $e) {
                Log::error("Falha ao enviar convite por e-mail: " . $e->getMessage());
                $erros[] = 'E-mail: ' . $e->getMessage();
            }
        }

        $status = !empty($sucessos) ? 'ENVIADO' : (!empty($erros) ? 'ERRO' : 'PENDENTE');

        $convite->update([
            'status_envio' => $status,
            'erro_envio' => !empty($erros) ? implode(' | ', $erros) : null,
            'enviado_em' => !empty($sucessos) ? now() : null,
        ]);

        return [
            'status' => $status,
            'sucessos' => $sucessos,
            'erros' => $erros,
            'link' => $link,
        ];
    }

    public function enviarOtp(ParceiroOtp $otp, string $plainCode, ParceiroPrecadastro $precadastro): array
    {
        $canal = $otp->canal;
        $destino = $otp->destino;

        if ($canal === 'whatsapp') {
            $res = $this->dispararWhatsApp([
                'evento' => 'OTP_CADASTRO',
                'precadastro_id' => $precadastro->id,
                'razao_social' => $precadastro->razao_social,
                'telefone' => $destino,
                'codigo_otp' => $plainCode,
                'expira_em' => $otp->expira_em?->toIso8601String(),
                'mensagem' => "Zé Cotação: seu código de confirmação cadastral é {$plainCode}. Válido por 10 minutos. Não compartilhe com terceiros.",
            ]);

            if ($res['ok']) {
                return ['ok' => true, 'canal' => 'whatsapp'];
            }

            // Fallback automático para e-mail do cadastro se WhatsApp não estiver configurado
            if (!empty($precadastro->email)) {
                $emailRes = $this->enviarOtpEmail($precadastro->email, $plainCode, $precadastro);
                if ($emailRes['ok']) {
                    $otp->update(['canal' => 'email', 'destino' => $precadastro->email]);
                    return ['ok' => true, 'canal' => 'email', 'fallback' => true];
                }
            }

            return $res;
        }

        return $this->enviarOtpEmail($destino ?: (string) $precadastro->email, $plainCode, $precadastro);
    }

    protected function enviarOtpEmail(string $email, string $plainCode, ParceiroPrecadastro $precadastro): array
    {
        if (empty($email)) {
            return ['ok' => false, 'erro' => 'Nenhum e-mail disponível para envio do código OTP.'];
        }

        try {
            $corpo = "Olá, {$precadastro->razao_social}!\n\n"
                . "Seu código de verificação para confirmar seu pré-cadastro no Zé Cotação é:\n\n"
                . "    {$plainCode}\n\n"
                . "Este código expira em 10 minutos e não deve ser compartilhado com terceiros.";

            Mail::raw($corpo, function ($message) use ($email) {
                $message->to($email)->subject('Código de confirmação cadastral — Zé Cotação');
            });

            return ['ok' => true, 'canal' => 'email'];
        } catch (\Throwable $e) {
            Log::error("Falha ao enviar OTP por e-mail: " . $e->getMessage());
            return ['ok' => false, 'erro' => $e->getMessage()];
        }
    }

    protected function dispararWhatsApp(array $payload): array
    {
        $url = trim((string) ParametroSistema::getVal('PRECADASTRO_WEBHOOK_WHATSAPP_URL', ''));
        $token = trim((string) ParametroSistema::getVal('PRECADASTRO_WEBHOOK_WHATSAPP_TOKEN', ''));

        if ($url === '') {
            Log::info('PRECADASTRO_WEBHOOK_WHATSAPP_URL não configurado. Payload registrado apenas em log.', [
                'evento' => $payload['evento'] ?? null,
                'precadastro_id' => $payload['precadastro_id'] ?? null,
            ]);
            return ['ok' => false, 'erro' => 'Webhook WhatsApp N8N não configurado em Parâmetros do Sistema.'];
        }

        try {
            $req = Http::timeout(8)->acceptJson();
            if ($token !== '') {
                $req = $req->withToken($token);
            }

            $resp = $req->post($url, $payload);
            if ($resp->successful()) {
                return ['ok' => true];
            }

            return ['ok' => false, 'erro' => "HTTP {$resp->status()} ao chamar webhook N8N."];
        } catch (\Throwable $e) {
            Log::warning('Erro ao chamar webhook WhatsApp N8N: ' . $e->getMessage());
            return ['ok' => false, 'erro' => $e->getMessage()];
        }
    }
}
