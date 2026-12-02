<?php

namespace App\Services\Mcp;

use App\Services\AI\AISettingsResolver;

/**
 * Profil de données du connecteur MCP, appliqué au résultat d'un outil avant
 * qu'il parte vers le LLM choisi par l'utilisateur (et non le fournisseur réglé
 * dans l'ERP).
 *
 * Noms des contacts retirés tant que l'entreprise n'a pas autorisé l'envoi de
 * données personnelles à l'IA (`ai_settings.allow_personal_data`, carte
 * Intégrations → IA). Prix d'achat et remises : laissés, comme à l'écran
 * (décision du 2026-12-01). Le filtre porte sur le résultat, pas sur l'outil :
 * un outil ajouté plus tard au registre y passe aussi.
 */
class McpDataProfile
{
    /** Clés portant le nom ou les coordonnées d'une personne, à toute profondeur. */
    public const PERSONAL_KEYS = ['contact', 'contact_name', 'contact_email', 'contact_phone'];

    public function __construct(private readonly AISettingsResolver $settings) {}

    public function apply(array $result): array
    {
        return $this->settings->allowsPersonalData() ? $result : $this->strip($result);
    }

    private function strip(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array($key, self::PERSONAL_KEYS, true)) {
                unset($data[$key]);
            } elseif (is_array($value)) {
                $data[$key] = $this->strip($value);
            }
        }

        return $data;
    }
}
