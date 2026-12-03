<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Brick\Math\BigDecimal;

class SaleResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'document_number' => $this->document_number,
            'customer_name' => $this->customer_name,
            'delivery_type' => ['value' => $this->delivery_type->value, 'label' => $this->delivery_type->label()],
            'status' => ['value' => $this->status->value, 'label' => $this->status->label()],
            'sold_at' => $this->sold_at?->toIso8601String(),
            'delivered_at' => $this->delivered_at?->toIso8601String(),
            'notes' => $this->notes,
            'seller' => SellerResource::make($this->whenLoaded('seller'))->resolve(),
            'deliverer' => $this->whenLoaded('deliverer', fn ($deliverer) => $deliverer
                ? DelivererResource::make($deliverer)->resolve()
                : null),
            'creator' => $this->whenLoaded('creator', fn () => ['id' => $this->creator->id, 'name' => $this->creator->name]),
            // 'items' => SaleItemResource::collection($this->whenLoaded('items')),
            'items' => $this->whenLoaded('items'),
            'stock_cover' => $this->whenLoaded('items', fn () => $this->stockCover()),
            // Flags prontas para a UI (a autorização real continua no backend)
            'can_confirm' => $this->isPending(),
            'can_cancel' => $this->isPending(),
            'can_return' => $this->isDelivered(),
            // 'can_cancel' => $this->isPending() && ($request->user()->isAdmin()),
        ];
    }

    /**
     * Cobertura simples por venda (apenas informativa): compara cada item com o estoque físico atual.
     * Só se aplica a vendas pendentes e exige items.floor carregado (senão devolve null, sem N+1).
     *
     * @return array{ready: bool, shortages: array<int, array<string, mixed>>}|null
     */
    private function stockCover(): ?array
    {
        if (! $this->isPending()) {
            return null;
        }

        $shortages = [];

        foreach ($this->items as $item) {
            if (! $item->relationLoaded('floor') || $item->floor === null) {
                return null;
            }

            $requested = BigDecimal::of($item->quantity_m2);
            $physical = BigDecimal::of($item->floor->physical_stock);

            if ($requested->isGreaterThan($physical)) {
                $shortages[] = [
                    'floor_id' => $item->floor_id,
                    'code' => $item->floor->code,
                    'requested' => (string) $requested->toScale(4),
                    'physical' => (string) $physical->toScale(4),
                    'missing' => (string) $requested->minus($physical)->toScale(4),
                ];
            }
        }

        return ['ready' => $shortages === [], 'shortages' => $shortages];
    }
}