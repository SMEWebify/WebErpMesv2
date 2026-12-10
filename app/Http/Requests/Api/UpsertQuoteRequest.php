<?php

namespace App\Http\Requests\Api;

use App\Enums\TaskDependencyLagUnit;
use App\Enums\TaskDependencyType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpsertQuoteRequest extends FormRequest
{
    /** Capacité du jeton + permission métier (même règle que le middleware api.ability). */
    public function authorize(): bool
    {
        return \App\Http\Middleware\RequireTokenAbility::allows($this->user(), 'quotes:write');
    }

    public function rules(): array
    {
        return [
            // Quote header — code est optionnel : généré automatiquement si absent
            'code'                               => 'nullable|string|max:255',
            'label'                              => 'required|string|max:255',
            'companies_id'                       => 'required|exists:companies,id',
            'companies_contacts_id'              => 'nullable|exists:companies_contacts,id',
            'companies_addresses_id'             => 'nullable|exists:companies_addresses,id',
            'accounting_payment_conditions_id'   => 'nullable|exists:accounting_payment_conditions,id',
            'accounting_payment_methods_id'      => 'nullable|exists:accounting_payment_methods,id',
            'accounting_deliveries_id'           => 'nullable|exists:accounting_deliveries,id',
            'customer_reference'                 => 'nullable|string|max:255',
            'validity_date'                      => 'nullable|date',
            // 1 ouvert, 2 envoyé : gagner, perdre ou clore un devis se fait dans l'ERP
            // (motif de perte, signature, conversion en commande).
            'statu'                              => 'nullable|integer|in:1,2',
            'comment'                            => 'nullable|string',
            // Note interne, jamais imprimée ; absente = inchangée (comme `comment`).
            'internal_comment'                   => 'nullable|string',
            'opportunities_id'                   => 'nullable|exists:opportunities,id',

            // Référence du devis chez le logiciel appelant : un nouvel envoi du même couple
            // met à jour ce devis au lieu d'en créer un second.
            'system'                             => ['nullable', 'required_with:external_id', 'string', 'max:50', 'regex:/^[a-z0-9_-]+$/'],
            'external_id'                        => 'nullable|string|max:191',

            // Lines — `"lines": []` ne vide le devis qu'avec replace_lines: true
            'lines'                              => 'nullable|array',
            'replace_lines'                      => 'nullable|boolean',
            'lines.*.id'                         => 'nullable|integer|exists:quote_lines,id',
            'lines.*.ordre'                      => 'required_with:lines|integer',
            'lines.*.code'                       => 'nullable|string|max:255',
            'lines.*.product_id'                 => 'nullable|exists:products,id',
            // Code article de l'ERP (catalogue de l'appelant) : rattache la ligne
            // à cet article ; inconnu = ligne gardée sans article + `warnings`.
            'lines.*.product_code'               => 'nullable|string|max:255',
            'lines.*.label'                      => 'required_with:lines|string|max:255',
            'lines.*.qty'                        => 'required_with:lines|numeric|min:0',
            'lines.*.methods_units_id'           => 'nullable|exists:methods_units,id',
            'lines.*.selling_price'              => 'nullable|numeric|min:0',
            'lines.*.discount'                   => 'nullable|numeric|min:0|max:100',
            'lines.*.accounting_vats_id'         => 'nullable|exists:accounting_vats,id',
            'lines.*.ind'                        => 'nullable|string|max:50',
            'lines.*.delivery_date'              => 'nullable|date',
            'lines.*.statu'                      => 'nullable|integer',
            'lines.*.use_calculated_price'       => 'nullable|boolean',

            // Line detail
            'lines.*.detail'                     => 'nullable|array',
            'lines.*.detail.x_size'              => 'nullable|numeric',
            'lines.*.detail.y_size'              => 'nullable|numeric',
            'lines.*.detail.z_size'              => 'nullable|numeric',
            'lines.*.detail.x_oversize'          => 'nullable|numeric',
            'lines.*.detail.y_oversize'          => 'nullable|numeric',
            'lines.*.detail.z_oversize'          => 'nullable|numeric',
            'lines.*.detail.diameter'            => 'nullable|numeric',
            'lines.*.detail.diameter_oversize'   => 'nullable|numeric',
            'lines.*.detail.material'            => 'nullable|string|max:255',
            'lines.*.detail.thickness'           => 'nullable|numeric',
            'lines.*.detail.finishing'           => 'nullable|string|max:255',
            'lines.*.detail.weight'              => 'nullable|numeric',
            'lines.*.detail.bend_count'          => 'nullable|integer',
            'lines.*.detail.material_loss_rate'  => 'nullable|numeric',
            'lines.*.detail.internal_comment'    => 'nullable|string',
            'lines.*.detail.external_comment'    => 'nullable|string',
            'lines.*.detail.custom_requirements' => 'nullable|array',
            'lines.*.detail.picture_base64'      => 'nullable|string',
            'lines.*.detail.cad_file'            => 'nullable|string|max:255',
            'lines.*.detail.cam_file'            => 'nullable|string|max:255',
            'lines.*.detail.cad_file_path'       => 'nullable|string|max:255',
            'lines.*.detail.cam_file_path'       => 'nullable|string|max:255',

            // Tasks
            'lines.*.tasks'                      => 'nullable|array',
            'lines.*.tasks.*.id'                 => 'nullable|integer|exists:tasks,id',
            'lines.*.tasks.*.code'               => 'nullable|string|max:255',
            'lines.*.tasks.*.operation_code'     => 'nullable|string|max:255',
            'lines.*.tasks.*.label'              => 'required_with:lines.*.tasks|string|max:255',
            'lines.*.tasks.*.ordre'              => 'nullable|integer',
            'lines.*.tasks.*.type'               => 'nullable|integer',
            'lines.*.tasks.*.qty'                => 'nullable|numeric|min:0',
            'lines.*.tasks.*.qty_init'           => 'nullable|numeric|min:0',
            'lines.*.tasks.*.qty_aviable'        => 'nullable|integer|min:0',
            'lines.*.tasks.*.methods_services_id'=> 'nullable|exists:methods_services,id',
            'lines.*.tasks.*.methods_units_id'   => 'nullable|exists:methods_units,id',
            'lines.*.tasks.*.methods_tools_id'   => 'nullable|exists:methods_tools,id',
            'lines.*.tasks.*.products_id'        => 'nullable|exists:products,id',
            // Article matière d'une ligne de nomenclature : id, sinon code, sinon
            // recherche par matière + épaisseur + format (QuoteComponentResolver).
            'lines.*.tasks.*.component_id'       => 'nullable|exists:products,id',
            'lines.*.tasks.*.component'          => 'nullable|array',
            'lines.*.tasks.*.component.code'     => 'nullable|string|max:255',
            'lines.*.tasks.*.component.x_size'   => 'nullable|numeric|min:0',
            'lines.*.tasks.*.component.y_size'   => 'nullable|numeric|min:0',
            'lines.*.tasks.*.seting_time'        => 'nullable|numeric|min:0',
            'lines.*.tasks.*.unit_time'          => 'nullable|numeric|min:0',
            'lines.*.tasks.*.remaining_time'     => 'nullable|numeric|min:0',
            'lines.*.tasks.*.unit_cost'          => 'nullable|numeric|min:0',
            'lines.*.tasks.*.unit_price'         => 'nullable|numeric|min:0',
            'lines.*.tasks.*.status_id'          => 'nullable|exists:statuses,id',
            'lines.*.tasks.*.priority'           => 'nullable|integer|in:1,2,3',
            'lines.*.tasks.*.delay'              => 'nullable|date',
            'lines.*.tasks.*.due_date'           => 'nullable|date',
            'lines.*.tasks.*.material'           => 'nullable|string|max:255',
            'lines.*.tasks.*.thickness'          => 'nullable|numeric',
            'lines.*.tasks.*.weight'             => 'nullable|numeric',
            'lines.*.tasks.*.x_size'             => 'nullable|numeric',
            'lines.*.tasks.*.y_size'             => 'nullable|numeric',
            'lines.*.tasks.*.z_size'             => 'nullable|numeric',
            'lines.*.tasks.*.x_oversize'         => 'nullable|numeric',
            'lines.*.tasks.*.y_oversize'         => 'nullable|numeric',
            'lines.*.tasks.*.z_oversize'         => 'nullable|numeric',
            'lines.*.tasks.*.diameter'           => 'nullable|numeric',
            'lines.*.tasks.*.diameter_oversize'  => 'nullable|numeric',
            'lines.*.tasks.*.to_schedule'        => 'nullable|boolean',
            'lines.*.tasks.*.not_recalculate'    => 'nullable|boolean',
            'lines.*.tasks.*.planned_qty'        => 'nullable|numeric|min:0',

            // Liens vers les opérations amont, désignées par leur `ordre` dans la ligne
            'lines.*.tasks.*.predecessors'              => 'nullable|array',
            'lines.*.tasks.*.predecessors.*.ordre'      => 'required|integer',
            'lines.*.tasks.*.predecessors.*.type'       => ['nullable', Rule::enum(TaskDependencyType::class)],
            'lines.*.tasks.*.predecessors.*.lag_value'  => 'nullable|numeric|min:0',
            'lines.*.tasks.*.predecessors.*.lag_unit'   => ['nullable', Rule::enum(TaskDependencyLagUnit::class)],

            // Sous-ensembles multi-niveau (Phase 5 : import Nest4Quote / Radquote).
            // Règles stricte au niveau 1, acceptées comme array au-delà : la récursion
            // (profondeur ≤ SubAssemblyTree::MAX_DEPTH) applique les mêmes contraintes
            // dans le service, et un niveau trop profond est logué puis ignoré.
            'lines.*.sub_assemblies'                      => 'nullable|array',
            'lines.*.sub_assemblies.*.id'                 => 'nullable|integer|exists:sub_assemblies,id',
            'lines.*.sub_assemblies.*.ordre'              => 'nullable|integer',
            'lines.*.sub_assemblies.*.child_id'           => 'nullable|exists:products,id',
            // Code de l'article dans le catalogue de l'appelant : rattache au Product
            // de même code, sinon ligne ad hoc avec `code` conservé pour matching
            // ultérieur (écran de résolution post-import à venir).
            'lines.*.sub_assemblies.*.child_code'         => 'nullable|string|max:255',
            'lines.*.sub_assemblies.*.code'               => 'nullable|string|max:50',
            'lines.*.sub_assemblies.*.label'              => 'nullable|string|max:255',
            'lines.*.sub_assemblies.*.qty'                => 'nullable|numeric|min:0',
            'lines.*.sub_assemblies.*.unit_cost'          => 'nullable|numeric|min:0',
            'lines.*.sub_assemblies.*.unit_price'         => 'nullable|numeric|min:0',
            'lines.*.sub_assemblies.*.origin'             => 'nullable|string|max:2',
            // Indice du plan et repères d'équipement (nucléaire) : symétrique
            // aux lignes de devis. Récursif dans les niveaux inférieurs (règles
            // appliquées par le service côté serveur).
            'lines.*.sub_assemblies.*.ind'                => 'nullable|string|max:50',
            'lines.*.sub_assemblies.*.equipment_tag'      => 'nullable',
            // Détails techniques : cotes, matière, plans CAO/CAM, commentaires,
            // exigences. Mêmes champs que `lines.*.detail`, structure identique.
            'lines.*.sub_assemblies.*.detail'                      => 'nullable|array',
            'lines.*.sub_assemblies.*.detail.x_size'               => 'nullable|numeric',
            'lines.*.sub_assemblies.*.detail.y_size'               => 'nullable|numeric',
            'lines.*.sub_assemblies.*.detail.z_size'               => 'nullable|numeric',
            'lines.*.sub_assemblies.*.detail.x_oversize'           => 'nullable|numeric',
            'lines.*.sub_assemblies.*.detail.y_oversize'           => 'nullable|numeric',
            'lines.*.sub_assemblies.*.detail.z_oversize'           => 'nullable|numeric',
            'lines.*.sub_assemblies.*.detail.diameter'             => 'nullable|numeric',
            'lines.*.sub_assemblies.*.detail.diameter_oversize'    => 'nullable|numeric',
            'lines.*.sub_assemblies.*.detail.material'             => 'nullable|string|max:255',
            'lines.*.sub_assemblies.*.detail.thickness'            => 'nullable|numeric',
            'lines.*.sub_assemblies.*.detail.finishing'            => 'nullable|string|max:255',
            'lines.*.sub_assemblies.*.detail.weight'               => 'nullable|numeric',
            'lines.*.sub_assemblies.*.detail.bend_count'           => 'nullable|integer',
            'lines.*.sub_assemblies.*.detail.material_loss_rate'   => 'nullable|numeric',
            'lines.*.sub_assemblies.*.detail.cad_file'             => 'nullable|string|max:255',
            'lines.*.sub_assemblies.*.detail.cam_file'             => 'nullable|string|max:255',
            'lines.*.sub_assemblies.*.detail.cad_file_path'        => 'nullable|string|max:255',
            'lines.*.sub_assemblies.*.detail.cam_file_path'        => 'nullable|string|max:255',
            'lines.*.sub_assemblies.*.detail.internal_comment'     => 'nullable|string',
            'lines.*.sub_assemblies.*.detail.external_comment'     => 'nullable|string',
            'lines.*.sub_assemblies.*.detail.custom_requirements'  => 'nullable|array',
            // Vignette de pièce comme sur une ligne (même traitement côté API).
            // Enregistrée par savePictureFromBase64 puis attachée au SubAssemblyDetail.
            'lines.*.sub_assemblies.*.detail.picture_base64'       => 'nullable|string',
            'lines.*.sub_assemblies.*.tasks'              => 'nullable|array',
            'lines.*.sub_assemblies.*.sub_assemblies'     => 'nullable|array',
        ];
    }

    /** Une liste de lignes vide supprimerait toutes les lignes : il faut le demander explicitement. */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($this->has('lines') && $this->input('lines') === [] && ! $this->boolean('replace_lines')) {
                $validator->errors()->add('lines', __('api_quotes.empty_lines'));
            }
        });
    }
}
