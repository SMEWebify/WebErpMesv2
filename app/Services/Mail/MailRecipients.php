<?php

namespace App\Services\Mail;

use App\Models\User;
use Illuminate\Support\Facades\Validator;

/**
 * Copie (Cc) et copie cachée (Cci) de l'écran d'envoi des documents.
 *
 * Les champs arrivent en texte (« a@x.fr, b@y.fr » : Tom Select ou saisie
 * sans JavaScript) ; virgule, point-virgule ou espace séparent les adresses.
 */
class MailRecipients
{
    /** Au-delà, la saisie est refusée (un e-mail de document n'est pas un publipostage). */
    public const MAX_PER_FIELD = 20;

    /**
     * Adresses distinctes (casse ignorée), dans l'ordre de saisie.
     *
     * @return list<string>
     */
    public static function parse(?string $value): array
    {
        $seen = [];
        $list = [];
        foreach (preg_split('/[\s,;]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY) as $address) {
            $key = mb_strtolower($address);
            if (! isset($seen[$key])) {
                $seen[$key] = true;
                $list[] = $address;
            }
        }

        return $list;
    }

    /**
     * Adresses invalides de la liste.
     *
     * @param  list<string>  $addresses
     * @return list<string>
     */
    public static function invalid(array $addresses): array
    {
        return array_values(array_filter(
            $addresses,
            fn (string $address) => Validator::make(['m' => $address], ['m' => 'email'])->fails(),
        ));
    }

    /**
     * Liste sans les adresses déjà présentes dans `$exclude` (casse ignorée) :
     * le destinataire principal n'a pas à recevoir l'e-mail deux fois.
     *
     * @param  list<string>  $addresses
     * @param  list<string>  $exclude
     * @return list<string>
     */
    public static function without(array $addresses, array $exclude): array
    {
        $excluded = array_flip(array_map('mb_strtolower', $exclude));

        return array_values(array_filter($addresses, fn (string $a) => ! isset($excluded[mb_strtolower($a)])));
    }

    /**
     * Saisie rapide : soi-même, les collègues, puis les contacts de la société du document.
     *
     * @return list<array{value: string, text: string, group: string}>
     */
    public static function suggestions(object $document, ?User $user): array
    {
        $options = [];
        $seen = [];
        $add = function (?string $mail, string $text, string $group) use (&$options, &$seen) {
            $mail = trim((string) $mail);
            if ($mail === '' || isset($seen[mb_strtolower($mail)])
                || Validator::make(['m' => $mail], ['m' => 'email'])->fails()) {
                return;
            }
            $seen[mb_strtolower($mail)] = true;
            $options[] = ['value' => $mail, 'text' => $text, 'group' => $group];
        };

        if ($user) {
            $add($user->email, __('email_copy.me', ['name' => $user->name]), 'colleagues');
        }

        User::query()
            ->whereNotNull('email')
            ->when($user, fn ($q) => $q->whereKeyNot($user->id))
            ->orderBy('name')
            ->limit(200)
            ->get(['id', 'name', 'email'])
            ->each(fn (User $colleague) => $add($colleague->email, $colleague->name, 'colleagues'));

        $company = method_exists($document, 'companie') ? $document->companie : null;
        if ($company) {
            $company->Contacts()
                ->whereNotNull('mail')
                ->orderBy('name')
                ->get(['first_name', 'name', 'mail'])
                ->each(fn ($contact) => $add(
                    $contact->mail,
                    trim($contact->first_name . ' ' . $contact->name) ?: $contact->mail,
                    'contacts',
                ));
        }

        return $options;
    }
}
