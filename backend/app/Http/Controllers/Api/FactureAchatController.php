<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FactureAchat;
use App\Models\Devise;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class FactureAchatController extends Controller
{
    /**
     * Liste des factures d'achat.
     */
    public function index(Request $request): JsonResponse
    {
        // On utilise bien le modèle FactureAchat (qui pointe vers factures_achats)
        $query = FactureAchat::with(['fournisseur:id,societe', 'receptionNotes:br.id,br.numero'])
            ->when($request->fournisseur_id, fn($q, $v) => $q->where('fournisseur_id', $v))
            ->when($request->statut, fn($q, $v) => $q->where('statut', $v))
            ->when($request->boolean('impayees'), function ($q) {
                $q->where(function ($sub) {
                    $sub->whereNull('statut')
                        ->orWhere('statut', '!=', 'annule');
                })
                ->where(function ($sub) {
                    $sub->where('reste_a_payer', '>', 0)
                        ->orWhereRaw('(montant_ttc - COALESCE(montant_paye, 0)) > 0');
                });
            })
            ->when($request->search, fn($q, $v) => $q->where(function($sq) use ($v) {
                $sq->where('numero', 'like', "%{$v}%")
                   ->orWhereHas('fournisseur', fn($cq) => $cq->where('societe', 'like', "%{$v}%"))
                   ->orWhereHas('receptionNotes', fn($rq) => $rq->where('numero', 'like', "%{$v}%"));
            }))
            ->orderBy($request->sort_by ?? 'date_facture', $request->sort_dir ?? 'desc');

        return response()->json($query->paginate($request->per_page ?? 20));
    }

    /**
     * Détail d'une facture d'achat.
     */
    public function show($id): JsonResponse
    {
        $facture = FactureAchat::with(['fournisseur', 'lignes.produit', 'receptionNotes'])->findOrFail($id);
        return response()->json($facture);
    }

    /**
     * Création d'une facture d'achat (manuelle) .
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'fournisseur_id' => 'required|exists:fournisseurs,id',
            'date_facture'   => 'required|date',
            'lignes'         => 'required|array|min:1',
            'devise_id'      => 'nullable|integer',
            'taux_change_document' => 'nullable|numeric',
        ]);

        $tenantId = $request->get('current_tenant')->id;

        // Gestion Devise & Taux
        $deviseId = $validated['devise_id'] ?? null;
        $taux = $validated['taux_change_document'] ?? null;

        if (empty($deviseId)) {
            $devise = Devise::where('tenant_id', $tenantId)->where('is_principale', true)->first();
            $deviseId = $devise?->id;
            $taux = 1.0;
        } elseif (empty($taux)) {
            $devise = Devise::find($deviseId);
            $taux = $devise?->taux_change ?? 1.0;
        }

        $facture = FactureAchat::create([
            'tenant_id'      => $tenantId,
            'numero'         => $request->input('numero') ?? 'FA-TEMP',
            'fournisseur_id' => $validated['fournisseur_id'],
            'date_facture'   => $validated['date_facture'],
            'date_echeance'  => $request->input('date_echeance'),
            'devise_id'      => $deviseId,
            'taux_change_document' => $taux,
            'statut'         => $request->input('statut', 'brouillon'),
            'montant_paye'   => $request->input('montant_paye', 0),
            'created_by'     => auth()->id(),
        ]);

        foreach ($request->input('lignes') as $ligne) {
            $facture->lignes()->create($ligne);
        }

        // Calcule les sommes classiques (HT, TVA, TTC)
        $facture->recalculerTotaux();
        // Force la logique métier pour les paiements
        $this->syncPaiementStatus($facture);

        return response()->json($facture, 201);
    }

    /**
     * Mise à jour d'une facture d'achat.
     */
    public function update(Request $request, $id): JsonResponse
    {
        $facture = FactureAchat::findOrFail($id);
        
        $facture->update($request->only([
            'date_facture',
            'date_echeance',
            'observations',
            'statut',
            'devise_id',
            'taux_change_document',
            'montant_paye'
        ]));

        if ($request->has('lignes')) {
            $facture->lignes()->delete();
            foreach ($request->input('lignes') as $ligne) {
                $facture->lignes()->create($ligne);
            }
        }

        // Calcule les sommes classiques (HT, TVA, TTC)
        $facture->recalculerTotaux();
        // Force la logique métier pour les paiements
        $this->syncPaiementStatus($facture);

        return response()->json($facture);
    }

    /**
     * Suppression d'une facture d'achat.
     */
    public function destroy($id): JsonResponse
    {
        return DB::connection('tenant')->transaction(function () use ($id) {
            $facture = FactureAchat::lockForUpdate()->findOrFail($id);

            if ($this->hasPayments($facture)) {
                return response()->json([
                    'message' => 'Impossible de supprimer cette facture d\'achat car elle a déjà fait l\'objet d\'un paiement ou règlement.'
                ], 422);
            }

            // Nettoyer les dettes liées, le lien pivot br_facture et les lignes
            DB::connection('tenant')->table('dettes_fournisseur')
                ->where('facture_id', $facture->id)
                ->delete();

            $facture->receptionNotes()->detach();
            $facture->lignes()->delete();
            $facture->delete();

            return response()->json(['message' => 'Facture d\'achat supprimée avec succès']);
        });
    }

    /**
     * Vérifie si la facture ou sa dette associée a déjà reçu un paiement / règlement.
     */
    private function hasPayments(FactureAchat $facture): bool
    {
        if ((float) $facture->montant_paye > 0) {
            return true;
        }

        $hasPaiementDirect = DB::connection('tenant')->table('paiements_fournisseurs')
            ->where('facture_achat_id', $facture->id)
            ->exists();
        if ($hasPaiementDirect) {
            return true;
        }

        $hasDetteReglee = DB::connection('tenant')->table('dettes_fournisseur')
            ->where('facture_id', $facture->id)
            ->whereNull('deleted_at')
            ->where('montant_regle', '>', 0)
            ->exists();
        if ($hasDetteReglee) {
            return true;
        }

        $allDetteIds = DB::connection('tenant')->table('dettes_fournisseur')
            ->where('facture_id', $facture->id)
            ->pluck('id');

        if ($allDetteIds->isNotEmpty()) {
            $hasReglement = DB::connection('tenant')->table('reglements')
                ->where('payable_type', 'App\\Models\\DetteFournisseur')
                ->whereIn('payable_id', $allDetteIds)
                ->whereNull('deleted_at')
                ->exists();
            if ($hasReglement) {
                return true;
            }
        }

        return false;
    }

    /**
     * Logique métier centralisée pour synchroniser l'état et les paiements
     */
    private function syncPaiementStatus(FactureAchat $facture)
    {
        // 1. Si l'utilisateur a cliqué sur "Payé" depuis le frontend, on solde les chiffres
        if ($facture->statut === 'paye') {
            $facture->montant_paye = $facture->montant_ttc;
            $facture->reste_a_payer = 0;
        } 
        // 2. Si le reste à payer tombe mathématiquement à 0 (via un paiement partiel final)
        elseif ($facture->reste_a_payer <= 0 && $facture->montant_ttc > 0) {
            $facture->statut = 'paye';
            $facture->reste_a_payer = 0;
            $facture->montant_paye = $facture->montant_ttc;
        }
        // 3. Si la facture est repassée en "Valide" ou "Brouillon" alors qu'elle était soldée (Annulation)
        else {
            if ($facture->montant_paye >= $facture->montant_ttc && $facture->statut !== 'paye') {
                $facture->montant_paye = 0;
                $facture->reste_a_payer = $facture->montant_ttc;
            }
        }

        $facture->save();
    }

    /**
     * Annule une facture d'achat.
     */
    public function annuler(Request $request, int $id): JsonResponse
    {
        $tenantId = $request->get('current_tenant')->id;

        return DB::connection('tenant')->transaction(function () use ($id, $tenantId) {
            $facture = FactureAchat::where('tenant_id', $tenantId)->lockForUpdate()->findOrFail($id);

            if ($facture->statut === 'annule') {
                return response()->json([
                    'message' => 'Cette facture d\'achat est déjà annulée.'
                ], 422);
            }

            if ($this->hasPayments($facture)) {
                return response()->json([
                    'message' => 'Impossible d\'annuler cette facture d\'achat car elle a déjà fait l\'objet d\'un paiement ou règlement.'
                ], 422);
            }

            $etatAnnule = \App\Models\EtatDocument::firstOrCreate(
                ['tenant_id' => $tenantId, 'type_document' => 'facture_achat', 'code' => 'ANN'],
                ['libelle' => 'Annulée', 'couleur' => '#EF4444', 'is_system' => true]
            );

            $facture->update([
                'statut' => 'annule',
                'etat_id' => $etatAnnule->id,
                'montant_paye' => 0,
                'reste_a_payer' => $facture->montant_ttc
            ]);

            // Soft-delete la dette associée pour qu'elle ne reste plus ouverte en Dettes Fournisseur
            DB::connection('tenant')->table('dettes_fournisseur')
                ->where('facture_id', $facture->id)
                ->whereNull('deleted_at')
                ->update([
                    'deleted_at' => now(),
                    'updated_at' => now(),
                ]);

            return response()->json([
                'message' => 'Facture d\'achat annulée avec succès.',
                'facture' => $facture
            ]);
        });
    }
}