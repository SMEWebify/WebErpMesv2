<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Image d'un poste de charge, d'une ressource ou d'un outil (écrans Méthodes) :
 * stockée sur le disque public, seul le nom du fichier est gardé dans `picture`.
 */
trait StoresMethodsPicture
{
    /** Range l'image envoyée ; faux si la requête n'en porte pas. */
    protected function storeMethodsPicture(Request $request, Model $model, string $directory): bool
    {
        if (! $request->hasFile('picture')) {
            return false;
        }

        $model->update(['picture' => basename($request->file('picture')->store($directory, 'public'))]);

        return true;
    }
}
