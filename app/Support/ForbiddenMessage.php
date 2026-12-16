<?php

namespace App\Support;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Texte d'un refus 403 lisible par l'utilisateur.
 *
 * Un `abort(403)` sans texte, un droit Spatie manquant ou une policy refusée
 * arrivaient à l'écran vides ou en anglais technique : l'écran affichait alors
 * son message générique (« Erreur lors de la création de la commande ») et
 * l'utilisateur ne savait pas qu'il s'agissait d'un droit.
 */
class ForbiddenMessage
{
    /** Messages anglais par défaut des paquets, remplacés par le nôtre. */
    private const DEFAULT_MESSAGES = [
        '',
        'Forbidden',
        'This action is unauthorized.',
        'User does not have the right permissions.',
        'User does not have the right roles.',
        'User does not have the right roles or permissions.',
        'User is not logged in.',
    ];

    public static function isForbidden(Throwable $e): bool
    {
        return $e instanceof AuthorizationException
            || ($e instanceof HttpExceptionInterface && $e->getStatusCode() === 403);
    }

    public static function for(Throwable $e): string
    {
        if ($e instanceof UnauthorizedException && $e->getRequiredPermissions() !== []) {
            $names = collect($e->getRequiredPermissions())
                ->map(function (string $name) {
                    $key = 'permissions.descriptions.' . $name;
                    $description = __($key);
                    if ($description === $key) {
                        return '« ' . $name . ' »';
                    }

                    // Première proposition seulement : « Menu Devis ; affiche aussi… » → « Menu Devis ».
                    return '« ' . $name . ' » (' . rtrim(trim(Str::before($description, ';')), '.') . ')';
                })
                ->implode(__('forbidden.or'));

            return __('forbidden.permission', ['permissions' => $names]);
        }

        $message = trim($e->getMessage());
        if (! in_array($message, self::DEFAULT_MESSAGES, true)) {
            // Texte écrit par notre code (abort(403, '…'), Response::deny('…')) : déjà explicite.
            return $message;
        }

        return __('forbidden.generic');
    }
}
