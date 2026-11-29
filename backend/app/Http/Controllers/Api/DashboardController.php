<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DashboardService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function __construct(private DashboardService $dashboard) {}

    public function kpis(Request $request): JsonResponse
    {
        // On passe maintenant le filtre de période envoyé par Vue.js
        return response()->json($this->dashboard->getKPIs($request->get('periode', 'Ce mois')));
    }

    public function caMensuel(): JsonResponse
    {
        return response()->json($this->dashboard->caMensuel());
    }

    public function topVentes(Request $request): JsonResponse
    {
        return response()->json($this->dashboard->topVentes($request->get('periode', 'Ce mois')));
    }

    public function topClients(Request $request): JsonResponse
    {
        return response()->json($this->dashboard->topClients($request->get('periode', 'Ce mois')));
    }

    public function echeances(): JsonResponse
    {
        return response()->json($this->dashboard->echeancesProchaines());
    }

    public function alertesStock(): JsonResponse
    {
        return response()->json($this->dashboard->alertesStock());
    }

    public function stockStats(): JsonResponse
    {
        return response()->json($this->dashboard->stockDistribution());
    }
}