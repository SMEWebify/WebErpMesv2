<?php

namespace App\Services\AI\Tools;

use Mcamara\LaravelLocalization\Facades\LaravelLocalization;

/**
 * Lien vers une fiche de l'ERP renvoyé par un outil de l'assistant ou du
 * connecteur MCP. Préfixe de langue explicite : l'appel MCP (/mcp/erp) n'en a
 * pas, et la fiche doit s'ouvrir directement dans la langue courante (ou par
 * défaut) de l'instance.
 */
final class ToolLinks
{
    public static function to(string $path): string
    {
        $locale = LaravelLocalization::getCurrentLocale() ?: config('app.locale');

        return url($locale . '/' . ltrim($path, '/'));
    }
}
