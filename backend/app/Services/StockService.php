<?php
namespace App\Services;

use App\Models\Stock;
use App\Models\MouvementStock;
use App\Models\Entrepot;
use App\Models\LigneBonReception;
use App\Models\LigneBonLivraison;
use App\Models\LigneAvoirClient;
use App\Models\LigneAvoirFournisseur;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Exception;

/**
 * StockService - Gestion centralisée des stocks par entrepôt
 */
class StockService
{
    /**
     * Obtenir ou créer l'entrepôt par défaut
     */
    public function getDefaultEntrepotId($tenantId)
    {
        // 1. Chercher d'abord un entrepôt marqué comme par défaut (tenant courant, sinon sur la base tenant isolée)
        $entrepot = Entrepot::where('tenant_id', $tenantId)->where('is_default', true)->first()
            ?? Entrepot::where('is_default', true)->first();
        
        if (!$entrepot) {
            // 2. Si aucun n'est marqué par défaut, promouvoir un entrepôt existant (priorité DEP-PPAL puis premier trouvé)
            $entrepot = Entrepot::where('code', 'DEP-PPAL')->first()
                ?? Entrepot::orderBy('id', 'asc')->first();
            
            if ($entrepot) {
                $entrepot->update(['is_default' => true]);
            } else {
                // 3. Sinon seulement on le crée
                $entrepot = Entrepot::create([
                    'tenant_id' => $tenantId,
                    'code' => 'DEP-PPAL',
                    'nom' => 'Dépôt Principal',
                    'is_default' => true
                ]);
            }
        }
        return $entrepot->id;
    }

    /**
     * Enregistrer un mouvement de stock
     */
    public function enregistrerMouvement($produitId, $quantite, $typeMouvement, $documentType, $documentId, $userId, $tenantId, $entrepotId = null, ?string $libelle = null)
    {
        // Debugging logs to identify who is calling this method
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 3);
        $caller = isset($trace[1]['class']) ? "{$trace[1]['class']}@{$trace[1]['function']}" : "unknown";
        \Log::info("STOCK_MVT: Calling enregistrerMouvement", [
            'caller'   => $caller,
            'produit'  => $produitId,
            'qty'      => $quantite,
            'entrepot' => $entrepotId,
            'doc'      => "$documentType #$documentId"
        ]);

        return DB::connection('tenant')->transaction(function () use ($produitId, $quantite, $typeMouvement, $documentType, $documentId, $userId, $tenantId, $entrepotId, $caller, $libelle) {
            
            // Si aucun entrepôt n'est spécifié, on lève une exception pour forcer la sélection
            if (!$entrepotId) {
                throw new Exception("ERREUR CRITIQUE : entrepot_id manquant pour le mouvement de stock (Doc: $documentType #$documentId).");
            }

            // 1. Récupérer ou créer la ligne de stock pour cet entrepôt spécifique
            $stock = Stock::firstOrCreate(
                ['produit_id' => $produitId, 'entrepot_id' => $entrepotId, 'tenant_id' => $tenantId],
                ['quantite' => 0]
            );

            // 2. Gestion de la variation
            $isSortie = in_array($typeMouvement, ['sortie_vente', 'sortie_retour', 'ajustement_negatif', 'transfert_out']);
            $variation = $isSortie ? -$quantite : $quantite;

            // 3. Mise à jour physique
            $stock->quantite += $variation;
            $stock->save();

            $finalLibelle = $libelle
                ? trim($libelle)
                : "Mouvement via $documentType #$documentId (" . ($isSortie ? 'Sortie' : 'Entrée') . ") - Caller: $caller";

            // 4. Traçabilité (Mouvement)
            // Note: On n'utilise pas entrepot_source_id/dest_id car les colonnes n'existent probablement pas encore en base
            return MouvementStock::create([
                'tenant_id'          => $tenantId,
                'stock_id'           => $stock->id,
                'produit_id'         => $produitId,
                'type_mouvement'     => $typeMouvement,
                'quantite'           => $quantite,
                'document_type'      => $documentType,
                'document_id'        => $documentId,
                'created_by'         => $userId,
                'libelle'            => $finalLibelle
            ]);
        });
    }

    /**
     * [OBSOLÈTE] Préférer appeler enregistrerMouvement directement depuis les contrôleurs pour passer l'entrepot_id.
     */
    public function validerBonReception($brId, $userId)
    {
        \Log::warning("DEPRECATED validerBonReception called for BR #$brId");
        $lignes = LigneBonReception::where('br_id', $brId)->get();
        foreach ($lignes as $ligne) {
            $this->enregistrerMouvement($ligne->produit_id, $ligne->quantite_recue, 'entree_achat', 'BR', $brId, $userId, $ligne->tenant_id);
        }
    }

    /**
     * [OBSOLÈTE] Préférer appeler enregistrerMouvement directement depuis les contrôleurs pour passer l'entrepot_id.
     */
    public function _CRASH_TEST_validerBonLivraison($blId, $userId)
    {
        \Log::warning("DEPRECATED validerBonLivraison called for BL #$blId");
        $lignes = LigneBonLivraison::where('bon_livraison_id', $blId)->get();
        foreach ($lignes as $ligne) {
            $this->enregistrerMouvement($ligne->produit_id, $ligne->quantite_livree, 'sortie_vente', 'BL', $blId, $userId, $ligne->tenant_id);
        }
    }

    public function validerAvoirClient($avoirId, $userId)
    {
        $avoir = \App\Models\AvoirClient::findOrFail($avoirId);
        $lignes = LigneAvoirClient::where('avoir_id', $avoirId)->get();
        // NOTE: Les avoirs n'ont pas encore de colonne entrepot_id, on utilise le défaut
        $entrepotId = $this->getDefaultEntrepotId($avoir->tenant_id);

        foreach ($lignes as $ligne) {
            if (!$ligne->produit_id) continue;
            $this->enregistrerMouvement($ligne->produit_id, $ligne->quantite, 'entree_retour', 'AVOIR_CLIENT', $avoirId, $userId, $avoir->tenant_id, $entrepotId);
        }
    }

    public function validerAvoirFournisseur($avoirId, $userId)
    {
        $avoir = \App\Models\AvoirFournisseur::findOrFail($avoirId);
        $lignes = LigneAvoirFournisseur::where('avoir_achat_id', $avoirId)->get();
        // NOTE: Les avoirs n'ont pas encore de colonne entrepot_id, on utilise le défaut
        $entrepotId = $this->getDefaultEntrepotId($avoir->tenant_id);

        foreach ($lignes as $ligne) {
            if (!$ligne->produit_id) continue;
            $this->enregistrerMouvement($ligne->produit_id, $ligne->quantite, 'sortie_retour', 'AVOIR_FOURNISSEUR', $avoirId, $userId, $avoir->tenant_id, $entrepotId);
        }
    }

    public function ajusterManual($produitId, $entrepotId, $quantite, $type, $userId, $tenantId)
    {
        return $this->enregistrerMouvement($produitId, $quantite, $type, 'MANUAL', null, $userId, $tenantId, $entrepotId);
    }

    /**
     * Annuler tous les mouvements liés à un document et restaurer les stocks physiques.
     */
    public function annulerMouvementsDocument($documentType, $documentId, $tenantId)
    {
        return DB::connection('tenant')->transaction(function () use ($documentType, $documentId, $tenantId) {
            $movements = MouvementStock::where('tenant_id', $tenantId)
                ->where('document_type', $documentType)
                ->where('document_id', $documentId)
                ->get();

            foreach ($movements as $mvt) {
                $stock = Stock::find($mvt->stock_id);
                if ($stock) {
                    $isSortie = in_array($mvt->type_mouvement, ['sortie_vente', 'sortie_retour', 'ajustement_negatif', 'transfert_out']);
                    // Si c'était une sortie (variation négative), on rajoute la quantité pour annuler.
                    // Si c'était une entrée (variation positive), on soustrait la quantité pour annuler.
                    $variationAInverser = $isSortie ? $mvt->quantite : -$mvt->quantite;
                    $stock->quantite += $variationAInverser;
                    $stock->save();
                }
                $mvt->delete();
            }
        });
	}
    /**
     * Vérifier la disponibilité du stock pour une liste de produits
     */
    public function checkDisponibilite(array $lignes, $tenantId, $entrepotId): array
    {
        $manquants = [];

        foreach ($lignes as $ligne) {
            $isFini = !empty($ligne['is_produit_fini']) || !empty($ligne['produit_fini_id']);

            if ($isFini) {
                $pfId = $ligne['produit_fini_id'] ?? null;
                if (!$pfId) continue;
                $produitFini = \App\Models\ProduitFini::with('nomenclature.produit')->find($pfId);
                if (!$produitFini) continue;

                $compositeQty = (float) $ligne['quantite'];
                foreach ($produitFini->nomenclature as $nomItem) {
                    $comp = $nomItem->produit;
                    if ($comp && !$comp->is_service) {
                        $stock = Stock::where('produit_id', $comp->id)
                            ->where('entrepot_id', $entrepotId)
                            ->where('tenant_id', $tenantId)
                            ->first();

                        $quantiteDisponible = $stock ? $stock->quantite : 0;
                        $quantiteRequise = $nomItem->quantite * $compositeQty;

                        if ($quantiteDisponible < $quantiteRequise) {
                            $manquants[] = [
                                'produit_id'  => $comp->id,
                                'designation' => "{$comp->designation} (Composant de {$produitFini->designation})",
                                'disponible'  => $quantiteDisponible,
                                'requis'      => $quantiteRequise,
                                'manquant'    => $quantiteRequise - $quantiteDisponible
                            ];
                        }
                    }
                }
            } else {
                if (empty($ligne['produit_id'])) continue;

                $stock = Stock::where('produit_id', $ligne['produit_id'])
                    ->where('entrepot_id', $entrepotId)
                    ->where('tenant_id', $tenantId)
                    ->first();

                $quantiteDisponible = $stock ? $stock->quantite : 0;
                $quantiteRequise = (float) $ligne['quantite'];

                if ($quantiteDisponible < $quantiteRequise) {
                    $produit = \App\Models\Produit::find($ligne['produit_id']);
                    $manquants[] = [
                        'produit_id'  => $ligne['produit_id'],
                        'designation' => $produit ? $produit->designation : "Produit inconnu",
                        'disponible'  => $quantiteDisponible,
                        'requis'      => $quantiteRequise,
                        'manquant'    => $quantiteRequise - $quantiteDisponible
                    ];
                }
            }
        }

        return $manquants;
    }
}
