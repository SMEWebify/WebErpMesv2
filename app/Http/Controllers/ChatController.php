<?php

namespace App\Http\Controllers;

use App\Models\Chat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Fil de discussion d'un document avec le client (aujourd'hui : le devis, montré aussi
 * sur la page publique du devis). Lecture et écriture exigent le droit du module du
 * document, et le document doit exister (AKAR-2027-139 : `has.role` seul laissait toute
 * l'usine lire et écrire au client).
 */
class ChatController extends Controller
{
    /** Types de document acceptés (`related_type`) → [modèle, droit du module]. */
    private const DOCUMENTS = [
        'Quotes' => [\App\Models\Workflow\Quotes::class, 'quotes-menu'],
    ];

    public function index(Request $request)
    {
        $request->validate([
            'related_id'   => 'required|integer',
            'related_type' => 'required|string',
        ]);
        $this->authorizeDocument($request->related_type, (int) $request->related_id);

        $messages = Chat::with('User')
            ->where('related_id', $request->related_id)
            ->where('related_type', $request->related_type)
            ->orderBy('id')
            ->get()
            ->map(fn ($m) => [
                'id'         => $m->id,
                'label'      => $m->label,
                'user_id'    => $m->user_id,
                'user_name'  => $m->user_id ? $m->User->name : 'Guest',
                'created_at' => $m->GetPrettyCreatedAttribute(),
            ]);

        return response()->json($messages);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'label'        => 'required|string|max:1000',
            'related_id'   => 'required|integer',
            'related_type' => 'required|string',
        ]);
        $this->authorizeDocument($data['related_type'], (int) $data['related_id']);

        $message = Chat::create([
            'label'        => $data['label'],
            'user_id'      => Auth::id(),
            'related_id'   => $data['related_id'],
            'related_type' => $data['related_type'],
        ]);

        $message->load('User');

        return response()->json([
            'id'         => $message->id,
            'label'      => $message->label,
            'user_id'    => $message->user_id,
            'user_name'  => $message->user_id ? $message->User->name : 'Guest',
            'created_at' => $message->GetPrettyCreatedAttribute(),
        ], 201);
    }

    /**
     * Type inconnu → 422 ; droit du module absent → 403 (message lisible) ; document
     * inexistant → 404. Une trame de devis reste un devis (même droit).
     */
    private function authorizeDocument(string $type, int $id): void
    {
        if (! isset(self::DOCUMENTS[$type])) {
            abort(422, __('validation.in', ['attribute' => 'related_type']));
        }
        [$model, $permission] = self::DOCUMENTS[$type];

        if (! Auth::user()?->can($permission)) {
            throw \Spatie\Permission\Exceptions\UnauthorizedException::forPermissions([$permission]);
        }

        $query = method_exists($model, 'withTemplates') ? $model::withTemplates() : $model::query();
        abort_unless($query->whereKey($id)->exists(), 404);
    }
}
