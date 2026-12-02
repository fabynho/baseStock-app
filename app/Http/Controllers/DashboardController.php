<?php

namespace App\Http\Controllers;

use App\Enums\StockMovementType;
use App\Http\Resources\FloorResource;
use App\Http\Resources\StockMovementResource;
use App\Models\Floor;
use App\Models\Sale;
use App\Models\StockMovement;
use Inertia\Inertia;
use Inertia\Response;

/** Visão geral: indicadores, pendências e atividade recente. */
class DashboardController extends Controller
{
    public function index(): Response
    {
        $totals = Floor::active()
            ->selectRaw('COALESCE(SUM(physical_stock), 0) as physical, COALESCE(SUM(committed_stock), 0) as committed')
            ->first();

        $physical = (string) $totals->physical;
        $committed = (string) $totals->committed;

        $outToday = StockMovement::query()
            ->where('type', StockMovementType::SaleDeliveryOut->value)
            ->where('created_at', '>=', today())
            ->sum('quantity_m2');

        $pendingQuery = Sale::query()->pendingDelivery();

        $pending = (clone $pendingQuery)
            ->with('seller:id,name')
            ->withSum('items as total_m2', 'quantity_m2')
            ->orderBy('sold_at')
            ->limit(4)
            ->get()
            ->map(fn (Sale $sale) => [
                'id' => $sale->id,
                'document_number' => $sale->document_number,
                'customer_name' => $sale->customer_name,
                'seller' => $sale->seller?->name,
                'delivery_type' => ['value' => $sale->delivery_type->value, 'label' => $sale->delivery_type->label()],
                'sold_at' => $sale->sold_at?->toIso8601String(),
                'total_m2' => (string) ($sale->total_m2 ?? 0),
            ]);

        $belowMinimum = Floor::active()->belowMinimum();

        return Inertia::render('Dashboard', [
            'stats' => [
                'physical' => $physical,
                'committed' => $committed,
                'available' => bcsub($physical, $committed, 4),
                'pending_deliveries' => $pendingQuery->count(),
                'below_minimum' => (clone $belowMinimum)->count(),
                'out_today' => (string) $outToday,
            ],
            'pending' => $pending,
            'lowStock' => FloorResource::collection(
                $belowMinimum->orderByRaw('(physical_stock - committed_stock)')->limit(3)->get(),
            )->resolve(),
            'recentMovements' => StockMovementResource::collection(
                StockMovement::with(['floor:id,code,description,reference', 'user:id,name'])
                    ->latest('id')
                    ->limit(8)
                    ->get(),
            )->resolve(),
        ]);
    }
}