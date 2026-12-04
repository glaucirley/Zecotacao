<?php

namespace App\Services\Precadastro;

use App\Models\ParceiroAceite;
use App\Models\ParceiroPrecadastro;

class AntifraudCheckinService
{
    private const SEVERITY_ORDER = [
        'OK' => 0,
        'INFO' => 1,
        'MEDIO' => 2,
        'ALTO' => 3,
    ];

    public static function calcularDistanciaKm(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadiusKm = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLon / 2) * sin($dLon / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        return round($earthRadiusKm * $c, 2);
    }

    public function avaliarAceite(ParceiroPrecadastro $precadastro, ParceiroAceite $aceite): array
    {
        $alertas = [];
        $repCheckin = $precadastro->checkinsRepresentante()->latest('id')->first();

        // 1. Mesmo dispositivo (fingerprint) que o representante usou
        if ($repCheckin && !empty($aceite->fingerprint) && $repCheckin->fingerprint === $aceite->fingerprint) {
            $alertas[] = [
                'nivel' => 'ALTO',
                'codigo' => 'MESMO_DISPOSITIVO_REPRESENTANTE',
                'titulo' => 'Mesmo navegador/dispositivo do representante',
                'detalhe' => 'O aceite do cliente foi enviado a partir do mesmo fingerprint de dispositivo registrado pelo representante.',
            ];
        }

        // 2. Cruzamento IP / GPS próximo do representante
        if ($repCheckin && !empty($aceite->ip) && $repCheckin->ip === $aceite->ip) {
            $mesmoGpsProximo = false;
            if ($aceite->gps_latitude && $aceite->gps_longitude && $repCheckin->gps_latitude && $repCheckin->gps_longitude) {
                $distRep = self::calcularDistanciaKm(
                    (float) $aceite->gps_latitude,
                    (float) $aceite->gps_longitude,
                    (float) $repCheckin->gps_latitude,
                    (float) $repCheckin->gps_longitude
                );
                if ($distRep <= 0.15) {
                    $mesmoGpsProximo = true;
                }
            }

            if ($mesmoGpsProximo && $aceite->aceito_em && $repCheckin->created_at && abs($aceite->aceito_em->diffInMinutes($repCheckin->created_at)) <= 30) {
                $alertas[] = [
                    'nivel' => 'ALTO',
                    'codigo' => 'MESMO_IP_E_GPS_REPRESENTANTE',
                    'titulo' => 'Aceite com mesmo IP e mesma posição do representante',
                    'detalhe' => 'O aceite ocorreu a menos de 150m e no mesmo IP do check-in do representante em janela inferior a 30 minutos.',
                ];
            } else {
                $alertas[] = [
                    'nivel' => 'MEDIO',
                    'codigo' => 'MESMO_IP_REPRESENTANTE',
                    'titulo' => 'Mesmo endereço IP do representante',
                    'detalhe' => "IP {$aceite->ip} coincide com o IP usado pelo representante (pode ocorrer quando ambos usam o mesmo Wi-Fi na visita).",
                ];
            }
        }

        // 3. GPS vs endereço do cadastro
        if ($aceite->gps_latitude === null || $aceite->gps_longitude === null) {
            $alertas[] = [
                'nivel' => 'MEDIO',
                'codigo' => 'SEM_GPS_CLIENTE',
                'titulo' => 'Localização GPS não compartilhada pelo cliente',
                'detalhe' => 'O cliente não autorizou ou o aparelho não informou coordenadas GPS no momento do aceite.',
            ];
        } elseif ($aceite->distancia_km !== null) {
            if ($aceite->distancia_km > 50) {
                $alertas[] = [
                    'nivel' => 'ALTO',
                    'codigo' => 'DISTANCIA_ACIMA_50KM',
                    'titulo' => "Aceite realizado a {$aceite->distancia_km} km do endereço cadastrado",
                    'detalhe' => 'Distância entre o GPS do cliente e o endereço geocodificado supera 50 km.',
                ];
            } elseif ($aceite->distancia_km > 10) {
                $alertas[] = [
                    'nivel' => 'MEDIO',
                    'codigo' => 'DISTANCIA_ENTRE_10_50KM',
                    'titulo' => "Aceite realizado a {$aceite->distancia_km} km do endereço cadastrado",
                    'detalhe' => 'Distância entre o GPS do cliente e o endereço ficou entre 10 km e 50 km.',
                ];
            }
        }

        // 4. UF do IP diferente da UF do cadastro
        if (!empty($aceite->ip_uf) && !empty($precadastro->uf) && strtoupper($aceite->ip_uf) !== strtoupper($precadastro->uf)) {
            $alertas[] = [
                'nivel' => 'MEDIO',
                'codigo' => 'UF_IP_DIVERGENTE',
                'titulo' => "UF do IP ({$aceite->ip_uf}) diverge da UF do cadastro ({$precadastro->uf})",
                'detalhe' => 'Operadoras móveis às vezes roteiam IP por outro estado, mas requer atenção.',
            ];
        }

        // 5. PJ preenchido manualmente
        if ($precadastro->tipo_pessoa === ParceiroPrecadastro::TIPO_PJ && $precadastro->fonte_dados === 'MANUAL') {
            $alertas[] = [
                'nivel' => 'MEDIO',
                'codigo' => 'PJ_SEM_RECEITA',
                'titulo' => 'CNPJ preenchido manualmente sem validação automática da Receita',
                'detalhe' => 'Conferir os documentos anexados com atenção redobrada.',
            ];
        }

        // 6. Divergências informativas com snapshot da Receita
        $snapshot = $precadastro->snapshot_receita;
        if (is_array($snapshot)) {
            if (!empty($snapshot['nome_fantasia']) && !empty($precadastro->nome_fantasia)
                && mb_strtolower(trim($snapshot['nome_fantasia'])) !== mb_strtolower(trim($precadastro->nome_fantasia))) {
                $alertas[] = [
                    'nivel' => 'INFO',
                    'codigo' => 'DIVERGENCIA_FANTASIA',
                    'titulo' => 'Nome Fantasia ajustado em relação à Receita',
                    'detalhe' => "Receita: {$snapshot['nome_fantasia']} | Informado: {$precadastro->nome_fantasia}",
                ];
            }
        }

        $maxNivel = 'OK';
        foreach ($alertas as $alerta) {
            $n = $alerta['nivel'] ?? 'INFO';
            if ((self::SEVERITY_ORDER[$n] ?? 0) > (self::SEVERITY_ORDER[$maxNivel] ?? 0)) {
                $maxNivel = $n;
            }
        }

        return [
            'nivel_alerta' => $maxNivel,
            'alertas' => $alertas,
        ];
    }
}
