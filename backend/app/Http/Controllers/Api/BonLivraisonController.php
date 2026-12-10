<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BonLivraison;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class BonLivraisonController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = BonLivraison::with([
                'client:id,societe,code_client',
                'etat',
                'bonCommande:id,numero',
                'devis:id,numero',
                'facture:id,numero',
            ])
            ->withSum('lignes as lignes_ttc_sum', 'montant_ttc')
            ->when($request->search, function($q, $v) {
                $q->where(function($sq) use ($v) {
                    $sq->where('numero', 'like', "%{$v}%")
                       ->orWhereHas('client', fn($cq) => $cq->where('societe', 'like', "%{$v}%"))
                       ->orWhereHas('bonCommande', fn($bq) => $bq->where('numero', 'like', "%{$v}%"))
                       ->orWhereHas('devis', fn($dq) => $dq->where('numero', 'like', "%{$v}%"))
                       ->orWhereHas('facture', fn($fq) => $fq->where('numero', 'like', "%{$v}%"));
                });
            })
            ->when($request->statut, fn($q, $v) => $q->where('statut', $v))
            ->orderBy('id', 'desc');
        return response()->json($query->paginate($request->per_page ?? 20));
    }

    public function show($id): JsonResponse
    {
        $bl = BonLivraison::with(['lignes.produit', 'client', 'devis', 'bonCommande', 'facture', 'etat', 'entrepot'])->findOrFail($id);
        return response()->json($bl);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'client_id'              => 'required|integer',
            'date_livraison'         => 'required|date',
            'entrepot_id'            => 'required|integer',
            'bon_commande_client_id' => 'nullable|integer',
            'devis_id'               => 'nullable|integer',
            'projet_id'              => 'nullable|integer',
            'observations'           => 'nullable|string',
            'lignes'                 => 'required|array|min:1',
            'lignes.*.produit_id'    => 'nullable|integer',
            'lignes.*.produit_fini_id' => 'nullable|integer',
            'lignes.*.is_produit_fini' => 'nullable|boolean',
            'lignes.*.designation'   => 'required|string|max:255',
            'lignes.*.quantite_livree' => 'required|numeric|min:0.001',
            'lignes.*.unite'         => 'nullable|string|max:50',
            'lignes.*.prix_unitaire' => 'required|numeric|min:0',
            'lignes.*.taux_tva'      => 'nullable|numeric|min:0|max:100',
        ]);

        $tenantId = $request->get('current_tenant')->id;
        $userId   = auth()->id();

        return \DB::transaction(function () use ($data, $tenantId, $userId, $request) {
            // 1. Vérification disponibilité stock (si non forcé)
            if (!$request->boolean('force')) {
                $lignesStock = collect($data['lignes'])->map(fn($l) => [
                    'produit_id' => $l['produit_id'] ?? null,
                    'is_produit_fini' => $l['is_produit_fini'] ?? false,
                    'produit_fini_id' => $l['produit_fini_id'] ?? null,
                    'quantite' => $l['quantite_livree']
                ])->toArray();

                $manquants = app(\App\Services\StockService::class)->checkDisponibilite($lignesStock, $tenantId, $data['entrepot_id']);

                if (!empty($manquants)) {
                    return response()->json([
                        'error' => 'INSUFFICIENT_STOCK',
                        'message' => 'Stock insuffisant pour certains articles.',
                        'manquants' => $manquants
                    ], 422);
                }
            }

            $numero = app(\App\Services\NumerotationService::class)->generer($tenantId, 'BL');
            
            $bl = BonLivraison::create([
                'tenant_id'              => $tenantId,
                'numero'                 => $numero,
                'date_livraison'         => $data['date_livraison'],
                'client_id'              => $data['client_id'],
                'bon_commande_client_id' => $data['bon_commande_client_id'] ?? null,
                'devis_id'               => $data['devis_id'] ?? null,
                'projet_id'              => $data['projet_id'] ?? null,
                'entrepot_id'            => $data['entrepot_id'],
                'observations'           => $data['observations'] ?? null,
                'statut'                 => 'valide',
                'created_by'             => $userId
            ]);

            $totalHt = 0; $totalTva = 0;
            $defaultTva = (float) (\App\Models\TauxTva::where('is_default', true)->value('taux')
                ?? \App\Models\TauxTva::value('taux')
                ?? 0);

            foreach ($data['lignes'] as $index => $ligne) {
                $pu = (float)$ligne['prix_unitaire'];
                $qty = (float)$ligne['quantite_livree'];
                $ht = $pu * $qty;

                $tauxTva = isset($ligne['taux_tva']) && $ligne['taux_tva'] !== ''
                    ? (float) $ligne['taux_tva']
                    : (!empty($ligne['produit_id'])
                        ? (float) (\App\Models\Produit::where('id', $ligne['produit_id'])->value('taux_tva') ?? $defaultTva)
                        : (!empty($ligne['produit_fini_id'])
                            ? (float) (\App\Models\ProduitFini::where('id', $ligne['produit_fini_id'])->value('taux_tva') ?? $defaultTva)
                            : $defaultTva));

                $tva = $ht * ($tauxTva / 100);

                $lbl = \App\Models\LigneBonLivraison::create([
                    'tenant_id'        => $tenantId,
                    'bon_livraison_id' => $bl->id,
                    'produit_id'       => $ligne['produit_id'] ?? null,
                    'produit_fini_id'  => $ligne['produit_fini_id'] ?? null,
                    'is_produit_fini'  => $ligne['is_produit_fini'] ?? false,
                    'designation'      => $ligne['designation'],
                    'quantite_prevue'  => $qty,
                    'quantite_livree'  => $qty,
                    'unite'            => $ligne['unite'] ?? null,
                    'prix_unitaire'    => $pu,
                    'taux_tva'         => $tauxTva,
                    'montant_ht'       => $ht,
                    'montant_tva'      => $tva,
                    'montant_ttc'      => $ht + $tva,
                    'ordre'            => $index + 1
                ]);

                $totalHt += $ht;
                $totalTva += $tva;

                if ($lbl->is_produit_fini && $lbl->produit_fini_id) {
                    $produitFini = \App\Models\ProduitFini::with('nomenclature.produit')->find($lbl->produit_fini_id);
                    if ($produitFini) {
                        foreach ($produitFini->nomenclature as $nomItem) {
                            $comp = $nomItem->produit;
                            if ($comp && !$comp->is_service) {
                                $qtyToMvt = $qty * $nomItem->quantite;
                                app(\App\Services\StockService::class)->enregistrerMouvement(
                                    $comp->id,
                                    $qtyToMvt,
                                    'sortie_vente',
                                    'BL',
                                    $bl->id,
                                    $userId,
                                    $tenantId,
                                    $data['entrepot_id']
                                );
                            }
                        }
                    }
                } else if (!empty($ligne['produit_id'])) {
                    app(\App\Services\StockService::class)->enregistrerMouvement(
                        $ligne['produit_id'],
                        $qty,
                        'sortie_vente',
                        'BL',
                        $bl->id,
                        $userId,
                        $tenantId,
                        $data['entrepot_id']
                    );
                }
            }

            $bl->update([
                'total_ht' => $totalHt,
                'total_tva' => $totalTva,
                'total_ttc' => $totalHt + $totalTva
            ]);

            return response()->json(['id' => $bl->id, 'numero' => $numero, 'message' => 'Bon de livraison créé'], 201);
        });
    }

    public function destroy($id): JsonResponse
    {
        $bl = BonLivraison::findOrFail($id);
        if ($bl->facture_id) {
            return response()->json(['message' => 'Impossible de supprimer un bon de livraison déjà facturé.'], 422);
        }
        $bl->delete();
        return response()->json(['message' => 'Bon de livraison supprimé avec succès.']);
    }

    /**
     * Annule un BL  et ses mouvements de stock.
     */
    public function annuler(Request $request, int $id): JsonResponse
    {
        $tenantId = $request->get('current_tenant')->id;

        return \DB::transaction(function () use ($id, $tenantId) {
            $bl = BonLivraison::where('tenant_id', $tenantId)->findOrFail($id);
            
            // 1. Restaurer les stocks
            $stockService = app(\App\Services\StockService::class);
            $stockService->annulerMouvementsDocument('BL', $bl->id, $tenantId);

            // 2. Changer l'état
            $etatAnnule = \App\Models\EtatDocument::firstOrCreate(
                ['tenant_id' => $tenantId, 'type_document' => 'bl', 'code' => 'ANN'],
                ['libelle' => 'Annulé', 'couleur' => '#EF4444', 'is_system' => true]
            );

            $bl->update([
                'statut' => 'annule',
                'etat_id' => $etatAnnule->id
            ]);

            return response()->json([
                'message' => 'Bon de livraison annulé et stocks restaurés.',
                'bl' => $bl->load('etat')
            ]);
        });
    }
}
