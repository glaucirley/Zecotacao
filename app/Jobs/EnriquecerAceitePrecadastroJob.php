<?php

namespace App\Jobs;

use App\Models\ParceiroAceite;
use App\Services\Precadastro\AntifraudCheckinService;
use App\Services\Precadastro\Credito\CreditAnalysisService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class EnriquecerAceitePrecadastroJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;
    public int $timeout = 30;

    public function __construct(public int $aceiteId)
    {
    }

    public function handle(AntifraudCheckinService $antifraud, CreditAnalysisService $creditService): void
    {
        $aceite = ParceiroAceite::with('precadastro')->find($this->aceiteId);
        if (!$aceite || !$aceite->precadastro) {
            return;
        }

        $precadastro = $aceite->precadastro;

        // 1. Enriquece IP público (pula IPs privados/Docker/localhost)
        if (!empty($aceite->ip) && filter_var($aceite->ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            try {
                $resp = Http::timeout(3)->acceptJson()->get("http://ip-api.com/json/{$aceite->ip}?fields=status,region,city,isp");
                if ($resp->successful()) {
                    $json = $resp->json();
                    if (($json['status'] ?? '') === 'success') {
                        $aceite->isp = mb_substr((string) ($json['isp'] ?? ''), 0, 150) ?: null;
                        $aceite->ip_cidade = mb_substr((string) ($json['city'] ?? ''), 0, 120) ?: null;
                        $aceite->ip_uf = mb_substr((string) ($json['region'] ?? ''), 0, 10) ?: null;
                    }
                }
            } catch (\Throwable $e) {
                Log::info("Falha ao enriquecer IP {$aceite->ip}: " . $e->getMessage());
            }
        }

        // 2. Geocodifica endereço cadastrado (Nominatim / OpenStreetMap)
        if ($aceite->endereco_latitude === null && (!empty($precadastro->cidade) || !empty($precadastro->cep))) {
            $queries = array_filter([
                trim(implode(', ', array_filter([
                    trim(($precadastro->logradouro ?? '') . ' ' . ($precadastro->numero ?? '')),
                    $precadastro->bairro,
                    $precadastro->cidade,
                    $precadastro->uf,
                    'Brasil',
                ]))),
                trim(implode(', ', array_filter([$precadastro->cidade, $precadastro->uf, 'Brasil']))),
            ]);

            foreach ($queries as $q) {
                try {
                    $geo = Http::timeout(4)
                        ->withHeaders(['User-Agent' => 'ZeCotacao/1.0 (precadastro-antifraude)'])
                        ->acceptJson()
                        ->get('https://nominatim.openstreetmap.org/search', [
                            'q' => $q,
                            'format' => 'json',
                            'limit' => 1,
                        ]);

                    if ($geo->successful()) {
                        $items = $geo->json();
                        if (!empty($items[0]['lat']) && !empty($items[0]['lon'])) {
                            $aceite->endereco_latitude = (float) $items[0]['lat'];
                            $aceite->endereco_longitude = (float) $items[0]['lon'];
                            break;
                        }
                    }
                } catch (\Throwable $e) {
                    Log::info("Nominatim falhou para consulta '{$q}': " . $e->getMessage());
                }
            }
        }

        // 3. Calcula distância entre GPS do cliente e endereço
        if ($aceite->gps_latitude && $aceite->gps_longitude && $aceite->endereco_latitude && $aceite->endereco_longitude) {
            $aceite->distancia_km = AntifraudCheckinService::calcularDistanciaKm(
                (float) $aceite->gps_latitude,
                (float) $aceite->gps_longitude,
                (float) $aceite->endereco_latitude,
                (float) $aceite->endereco_longitude
            );
        }

        // 4. Reavalia alertas completos
        $resultado = $antifraud->avaliarAceite($precadastro, $aceite);
        $aceite->nivel_alerta = $resultado['nivel_alerta'];
        $aceite->alertas_json = $resultado['alertas'];
        $aceite->enriquecido_em = now();
        $aceite->save();

        // 5. Dispara análise de crédito gratuita inicial em segundo plano
        try {
            $creditService->executarAnalise($precadastro, null, false);
        } catch (\Throwable $e) {
            Log::info("Análise de crédito automática falhou para pré-cadastro #{$precadastro->id}: " . $e->getMessage());
        }
    }
}
