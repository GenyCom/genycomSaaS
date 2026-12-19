<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Stock;
use App\Models\MouvementStock;
use App\Models\Produit;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class StockController extends Controller
{
    protected $stockService;

    public function __construct(\App\Services\StockService $stockService)
    {
        $this->stockService = $stockService;
    }

    public function index(Request $request): JsonResponse
    {
        $perPage = min(max((int) ($request->per_page ?? 25), 1), 1000);
        $allowedSorts = ['quantite', 'updated_at', 'id'];
        $sortBy = in_array($request->sort_by, $allowedSorts, true) ? $request->sort_by : 'id';
        $sortDir = strtolower((string) $request->sort_dir) === 'asc' ? 'asc' : 'desc';
        $deletedFilter = in_array($request->deleted_filter, ['actifs', 'supprimes', 'tous'], true)
            ? $request->deleted_filter
            : 'actifs';

        $baseQuery = Stock::with([
                'produit' => function ($pq) {
                    $pq->withTrashed()
                       ->select('id', 'reference', 'designation', 'unite', 'is_service', 'seuil_alerte', 'deleted_at');
                },
                'entrepot'
            ])
            ->whereHas('produit', function ($pq) use ($request, $deletedFilter) {
                if ($deletedFilter === 'supprimes') {
                    $pq->onlyTrashed();
                } elseif ($deletedFilter === 'tous') {
                    $pq->withTrashed();
                }

                $pq->where('is_service', false);
                if ($request->filled('search')) {
                    $v = trim((string) $request->search);
                    $pq->where(function ($sq) use ($v) {
                        $sq->where('designation', 'like', "%{$v}%")
                           ->orWhere('reference', 'like', "%{$v}%")
                           ->orWhere('code_barre', 'like', "%{$v}%");
                    });
                }
            })
            ->when($request->entrepot_id, fn($q, $v) => $q->where('entrepot_id', $v));

        // Statistiques globales sur le périmètre filtré (hors filtre statut pour garder les compteurs visibles)
        $statsRow = (clone $baseQuery)
            ->setEagerLoads([])
            ->join('produits as p_stat', 'p_stat.id', '=', 'stocks.produit_id')
            ->toBase()
            ->selectRaw("
                COALESCE(SUM(stocks.quantite), 0) as total_physique,
                SUM(CASE WHEN stocks.quantite <= 0 THEN 1 ELSE 0 END) as rupture_count,
                SUM(CASE WHEN stocks.quantite > 0 AND stocks.quantite <= COALESCE(p_stat.seuil_alerte, 0) THEN 1 ELSE 0 END) as alerte_count
            ")
            ->first();

        $query = (clone $baseQuery)
            ->when($request->statut, function ($q, $statut) {
                if ($statut === 'rupture') {
                    $q->where('quantite', '<=', 0);
                } elseif ($statut === 'alerte') {
                    $q->where('quantite', '>', 0)
                      ->whereHas('produit', fn($pq) => $pq->withTrashed()->whereColumn('stocks.quantite', '<=', 'produits.seuil_alerte'));
                } elseif ($statut === 'disponible') {
                    $q->where('quantite', '>', 0)
                      ->whereHas('produit', fn($pq) => $pq->withTrashed()->whereColumn('stocks.quantite', '>', 'produits.seuil_alerte'));
                }
            })
            ->orderBy($sortBy, $sortDir)
            ->orderBy('id', 'desc');

        $paginated = $query->paginate($perPage);
        $response = $paginated->toArray();
        $response['summary'] = [
            'total_physique' => (float) ($statsRow->total_physique ?? 0),
            'rupture_count'  => (int) ($statsRow->rupture_count ?? 0),
            'alerte_count'   => (int) ($statsRow->alerte_count ?? 0),
        ];

        return response()->json($response);
    }

    public function adjust(Request $request): JsonResponse
    {
        $data = $request->validate([
            'produit_id' => 'required|exists:tenant.produits,id',
            'entrepot_id' => 'nullable|exists:tenant.entrepots,id',
            'quantite' => 'required|numeric|min:0.001',
            'type' => 'required|in:ajustement_positif,ajustement_negatif',
            'motif' => 'nullable|string|max:255'
        ]);

        $tenantId = $request->get('current_tenant')->id;

        $this->stockService->ajusterManual(
            $data['produit_id'],
            $data['entrepot_id'] ?? null,
            $data['quantite'],
            $data['type'],
            auth()->id(),
            $tenantId
        );

        return response()->json(['message' => 'Stock ajusté avec succès']);
    }

    public function transfer(Request $request): JsonResponse
    {
        $data = $request->validate([
            'produit_id' => 'required|exists:tenant.produits,id',
            'entrepot_source_id' => 'required|exists:tenant.entrepots,id',
            'entrepot_dest_id' => 'required|exists:tenant.entrepots,id|different:entrepot_source_id',
            'quantite' => 'required|numeric|min:0.001',
            'motif' => 'nullable|string|max:255'
        ]);

        try {
            $tenantId = $request->get('current_tenant')->id;
            
            // Logique de transfert (directement via service pour transaction atomique)
            DB::transaction(function() use ($data, $tenantId) {
                $this->stockService->enregistrerMouvement(
                    $data['produit_id'], $data['quantite'], 'transfert_out', 'TRANSFER', null, auth()->id(), $tenantId, $data['entrepot_source_id']
                );
                $this->stockService->enregistrerMouvement(
                    $data['produit_id'], $data['quantite'], 'transfert_in', 'TRANSFER', null, auth()->id(), $tenantId, $data['entrepot_dest_id']
                );
            });
            return response()->json(['message' => 'Transfert effectué']);
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function show($id): JsonResponse
    {
        $stock = Stock::with([
            'produit' => fn($q) => $q->withTrashed(),
            'entrepot',
        ])->findOrFail($id);
        
        $mouvements = MouvementStock::with('auteur:id,nom,prenom')
            ->where('produit_id', $stock->produit_id)
            ->latest('id')
            ->limit(100)
            ->get();

        return response()->json([
            'stock' => $stock,
            'mouvements' => $mouvements
        ]);
    }

    public function getUninitializedProducts(Request $request): JsonResponse
    {
        $produits = Produit::where('is_service', false)
            ->whereDoesntHave('stocks')
            ->orderBy('designation', 'asc')
            ->get(['id', 'reference', 'designation', 'unite', 'seuil_alerte', 'emplacement_stock', 'stock_actuel', 'created_at']);

        return response()->json([
            'total' => $produits->count(),
            'data'  => $produits
        ]);
    }

    public function initialize(Request $request): JsonResponse
    {
        $data = $request->validate([
            'entrepot_id' => 'required|exists:tenant.entrepots,id',
            'items' => 'required|array|min:1',
            'items.*.produit_id' => 'required|exists:tenant.produits,id',
            'items.*.quantite' => 'required|numeric|min:0',
            'items.*.seuil_alerte' => 'nullable|numeric|min:0',
            'items.*.stock_min' => 'nullable|numeric|min:0',
            'items.*.stock_max' => 'nullable|numeric|min:0',
            'items.*.emplacement_stock' => 'nullable|string|max:100',
            'motif' => 'nullable|string|max:255',
        ]);

        $tenantId = $request->get('current_tenant')->id;
        $entrepotId = $data['entrepot_id'];
        $userId = auth()->id();

        $count = 0;
        $motif = !empty($data['motif']) ? $data['motif'] : 'Initialisation manuelle du stock';

        DB::connection('tenant')->transaction(function () use ($data, $tenantId, $entrepotId, $userId, $motif, &$count) {
            foreach ($data['items'] as $item) {
                $produit = Produit::where('id', $item['produit_id'])
                    ->where('tenant_id', $tenantId)
                    ->firstOrFail();

                // Ignorer les services
                if ($produit->is_service) {
                    continue;
                }

                // 1. Mettre à jour métadonnées du produit si spécifiées
                $updateMeta = [];
                if (isset($item['seuil_alerte']) && $item['seuil_alerte'] !== null) {
                    $updateMeta['seuil_alerte'] = $item['seuil_alerte'];
                }
                if (isset($item['stock_min']) && $item['stock_min'] !== null) {
                    $updateMeta['stock_min'] = $item['stock_min'];
                }
                if (isset($item['stock_max']) && $item['stock_max'] !== null) {
                    $updateMeta['stock_max'] = $item['stock_max'];
                }
                if (isset($item['emplacement_stock']) && $item['emplacement_stock'] !== null) {
                    $updateMeta['emplacement_stock'] = $item['emplacement_stock'];
                }
                if (!empty($updateMeta)) {
                    $produit->update($updateMeta);
                }

                // 2. Traiter le niveau de stock pour l'entrepôt sélectionné
                $stockLine = Stock::firstOrCreate(
                    ['produit_id' => $produit->id, 'entrepot_id' => $entrepotId, 'tenant_id' => $tenantId],
                    ['quantite' => 0]
                );

                $currentQty = (float) $stockLine->quantite;
                $targetQty = (float) $item['quantite'];
                $delta = $targetQty - $currentQty;

                if ($delta != 0) {
                    $typeMouvement = $delta > 0 ? 'ajustement_positif' : 'ajustement_negatif';
                    $qtyToRecord = abs($delta);

                    $this->stockService->enregistrerMouvement(
                        $produit->id,
                        $qtyToRecord,
                        $typeMouvement,
                        'INITIALISATION',
                        null,
                        $userId,
                        $tenantId,
                        $entrepotId,
                        $motif
                    );
                } else {
                    $totalStock = (float) Stock::where('tenant_id', $tenantId)
                        ->where('produit_id', $produit->id)
                        ->sum('quantite');
                    if ((float) $produit->stock_actuel !== $totalStock) {
                        $produit->update(['stock_actuel' => $totalStock]);
                    }
                }

                $count++;
            }
        });

        return response()->json([
            'message' => "Stock initialisé avec succès pour {$count} produit(s)."
        ]);
    }

    public function getFullInitData(Request $request): JsonResponse
    {
        $tenantId = $request->get('current_tenant')->id;
        $defaultEntrepotId = $this->stockService->getDefaultEntrepotId($tenantId);
        $defaultEntrepot = \App\Models\Entrepot::find($defaultEntrepotId);
        $defaultEntrepotNom = $defaultEntrepot ? $defaultEntrepot->nom : 'Dépôt Principal';

        $produits = Produit::where('is_service', false)
            ->with(['stocks.entrepot'])
            ->orderBy('designation', 'asc')
            ->get();

        $items = [];

        foreach ($produits as $produit) {
            if ($produit->stocks && $produit->stocks->count() > 0) {
                foreach ($produit->stocks as $stock) {
                    $items[] = [
                        'produit_id'        => $produit->id,
                        'entrepot_id'       => $stock->entrepot_id,
                        'reference'         => $produit->reference,
                        'designation'       => $produit->designation,
                        'entrepot_nom'      => $stock->entrepot ? $stock->entrepot->nom : 'Dépôt Inconnu',
                        'quantite_actuelle' => (float) $stock->quantite,
                        'quantite'          => 0, // Défaut à 0 comme demandé
                        'seuil_alerte'      => $produit->seuil_alerte ?? 5,
                        'emplacement_stock' => $produit->emplacement_stock ?? '',
                        'selected'          => true,
                    ];
                }
            } else {
                // Aucun stock encore créé pour ce produit -> Associer au dépôt principal par défaut
                $items[] = [
                    'produit_id'        => $produit->id,
                    'entrepot_id'       => $defaultEntrepotId,
                    'reference'         => $produit->reference,
                    'designation'       => $produit->designation,
                    'entrepot_nom'      => $defaultEntrepotNom,
                    'quantite_actuelle' => 0,
                    'quantite'          => 0, // Défaut à 0 comme demandé
                    'seuil_alerte'      => $produit->seuil_alerte ?? 5,
                    'emplacement_stock' => $produit->emplacement_stock ?? '',
                    'selected'          => true,
                ];
            }
        }

        return response()->json([
            'total' => count($items),
            'data'  => $items
        ]);
    }

    public function fullInitialize(Request $request): JsonResponse
    {
        $data = $request->validate([
            'items'                     => 'required|array|min:1',
            'items.*.produit_id'        => 'required|exists:tenant.produits,id',
            'items.*.entrepot_id'       => 'required|exists:tenant.entrepots,id',
            'items.*.quantite'          => 'required|numeric|min:0',
            'items.*.seuil_alerte'      => 'nullable|numeric|min:0',
            'items.*.emplacement_stock' => 'nullable|string|max:100',
            'motif'                     => 'nullable|string|max:255',
        ]);

        $tenantId = $request->get('current_tenant')->id;
        $userId = auth()->id();

        $updatedLinesCount = 0;
        $productsSet = [];
        $motif = !empty($data['motif']) ? $data['motif'] : 'Initialisation complète du stock';

        DB::connection('tenant')->transaction(function () use ($data, $tenantId, $userId, $motif, &$updatedLinesCount, &$productsSet) {
            foreach ($data['items'] as $item) {
                $entrepotId = $item['entrepot_id'];
                $produit = Produit::where('id', $item['produit_id'])
                    ->where('tenant_id', $tenantId)
                    ->first();

                if (!$produit || $produit->is_service) {
                    continue;
                }

                // Métadonnées du produit
                $updateMeta = [];
                if (isset($item['seuil_alerte']) && $item['seuil_alerte'] !== null) {
                    $updateMeta['seuil_alerte'] = $item['seuil_alerte'];
                }
                if (isset($item['emplacement_stock']) && $item['emplacement_stock'] !== null) {
                    $updateMeta['emplacement_stock'] = $item['emplacement_stock'];
                }
                if (!empty($updateMeta)) {
                    $produit->update($updateMeta);
                }

                // Ligne de stock
                $stockLine = Stock::firstOrCreate(
                    ['produit_id' => $produit->id, 'entrepot_id' => $entrepotId, 'tenant_id' => $tenantId],
                    ['quantite' => 0]
                );

                $currentQty = (float) $stockLine->quantite;
                $targetQty = (float) $item['quantite'];
                $delta = $targetQty - $currentQty;

                if ($delta != 0) {
                    $typeMouvement = $delta > 0 ? 'ajustement_positif' : 'ajustement_negatif';
                    $qtyToRecord = abs($delta);

                    $this->stockService->enregistrerMouvement(
                        $produit->id,
                        $qtyToRecord,
                        $typeMouvement,
                        'INITIALISATION_COMPLETE',
                        null,
                        $userId,
                        $tenantId,
                        $entrepotId,
                        $motif
                    );
                }

                $updatedLinesCount++;
                $productsSet[$produit->id] = true;
            }
        });

        $distinctProductsCount = count($productsSet);

        return response()->json([
            'message' => "Initialisation complète du stock réalisée avec succès pour {$updatedLinesCount} ligne(s) dans {$distinctProductsCount} produit(s).",
            'lines_count' => $updatedLinesCount,
            'products_count' => $distinctProductsCount
        ]);
    }

    /**
     * Déconditionnement / Fractionnement de produit pour vente au détail / vrac.
     * Exemple : Sac de 25 kg déconditionné en 25 kg de Vrac, ou Carton de 12 pièces déballé en 12 unités.
     */
    public function deconditionner(Request $request): JsonResponse
    {
        $data = $request->validate([
            'produit_source_id' => 'required|exists:tenant.produits,id|different:produit_dest_id',
            'produit_dest_id'   => 'required|exists:tenant.produits,id',
            'entrepot_id'       => 'nullable|exists:tenant.entrepots,id',
            'quantite_source'   => 'required|numeric|min:0.001',
            'quantite_dest'     => 'required|numeric|min:0.001',
            'motif'             => 'nullable|string|max:255',
        ]);

        $tenantId = $request->get('current_tenant')->id;
        $userId   = auth()->id();
        $entrepotId = $data['entrepot_id'] ?? $this->stockService->getDefaultEntrepotId($tenantId);

        return \Illuminate\Support\Facades\DB::connection('tenant')->transaction(function () use ($data, $tenantId, $userId, $entrepotId) {
            $pSource = \App\Models\Produit::find($data['produit_source_id']);
            $pDest   = \App\Models\Produit::find($data['produit_dest_id']);

            // 1. Sortie du produit source (conditionné)
            $this->stockService->enregistrerMouvement(
                $pSource->id,
                (float) $data['quantite_source'],
                'ajustement_negatif',
                'DECONDITIONNEMENT',
                $pDest->id,
                $userId,
                $tenantId,
                $entrepotId
            );

            // 2. Entrée du produit destination (vrac / détail)
            $this->stockService->enregistrerMouvement(
                $pDest->id,
                (float) $data['quantite_dest'],
                'ajustement_positif',
                'DECONDITIONNEMENT',
                $pSource->id,
                $userId,
                $tenantId,
                $entrepotId
            );

            // 3. Recalculer les stocks actuels
            $stockSourceTotal = (float) \App\Models\Stock::where('tenant_id', $tenantId)->where('produit_id', $pSource->id)->sum('quantite');
            $pSource->update(['stock_actuel' => $stockSourceTotal]);

            $stockDestTotal = (float) \App\Models\Stock::where('tenant_id', $tenantId)->where('produit_id', $pDest->id)->sum('quantite');
            $pDest->update(['stock_actuel' => $stockDestTotal]);

            $uSource = $pSource->unite ?: 'unité';
            $uDest   = $pDest->unite ?: 'unité';

            return response()->json([
                'success' => true,
                'message' => "Déconditionnement effectué avec succès : {$data['quantite_source']} {$uSource} de \"{$pSource->designation}\" transformé(s) en {$data['quantite_dest']} {$uDest} de \"{$pDest->designation}\".",
                'stock_source' => $stockSourceTotal,
                'stock_dest'   => $stockDestTotal,
            ]);
        });
    }
}
