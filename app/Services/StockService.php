<?php

namespace App\Services;

use App\Enums\DeliveryType;
use App\Enums\SaleStatus;
use App\Enums\StockMovementType;
use App\Exceptions\StockException;
use App\Exceptions\OverAvailableConfirmationRequired;
use App\Models\CustomerReturn;
use App\Models\CustomerReturnItem;
use App\Models\Deliverer;
use App\Models\Floor;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Único ponto de alteração de saldos de estoque.
 *
 * Regras:
 *  - Toda operação roda em DB::transaction() com lockForUpdate() nos pisos envolvidos
 *    (travados em ordem crescente de id para evitar deadlock entre vendas concorrentes).
 *  - Aritmética em BigDecimal (escala 4); nunca float.
 *  - Toda alteração de saldo gera exatamente um StockMovement por piso.
 *  - Invariantes garantidas: 0 <= committed_stock <= physical_stock.
 *
 * Quantidades devem ser passadas como string ("12.5000") ou int. Evite float.
 */
class StockService
{
    private const SCALE = 4;

    // =====================================================================
    // Fluxo A — Entradas (compras e devoluções)
    // =====================================================================

    /**
     * Entrada por compra de fornecedor (cabeçalho + itens), no mesmo molde de createSale().
     * Soma cada item em physical_stock e gera um purchase_in por piso.
     *
     * @param array{
     *     document_number: string,
     *     supplier_name: string,
     *     document_date?: \DateTimeInterface|string|null,
     *     received_at?: \DateTimeInterface|string|null,
     *     notes?: ?string,
     * } $data
     * @param array<int, array{floor_id: int, quantity_m2: string|int|float}> $items
     */
    public function createPurchase(array $data, array $items, User $user): Purchase
    {
        $this->requireFilled($data['document_number'] ?? null, 'Número do documento');
        $this->requireFilled($data['supplier_name'] ?? null, 'Fornecedor');

        $lines = $this->consolidateItems($items);

        return DB::transaction(function () use ($data, $lines, $user) {
            $floors = $this->lockFloors(array_keys($lines));

            foreach ($lines as $floorId => $qty) {
                if (! $floors[$floorId]->is_active) {
                    throw StockException::inactiveFloor($floors[$floorId]);
                }
            }

            $purchase = Purchase::create([
                'document_number' => trim($data['document_number']),
                'supplier_name' => trim($data['supplier_name']),
                'document_date' => $data['document_date'] ?? null,
                'received_at' => $data['received_at'] ?? now(),
                'notes' => $data['notes'] ?? null,
                'created_by' => $user->id,
            ]);

            foreach ($lines as $floorId => $qty) {
                PurchaseItem::create([
                    'purchase_id' => $purchase->id,
                    'floor_id' => $floorId,
                    'quantity_m2' => (string) $qty,
                ]);

                $this->apply(
                    $floors[$floorId],
                    StockMovementType::PurchaseIn,
                    $qty,
                    physicalDelta: $qty,
                    committedDelta: $this->zero(),
                    user: $user,
                    documentNumber: $purchase->document_number,
                    purchaseId: $purchase->id,
                );
            }

            return $purchase->load('items.floor');
        });
    }

    /**
     * Saldo devolvível por piso de uma venda: vendido − já devolvido.
     *
     * @return array<int, array{sold: BigDecimal, returned: BigDecimal, returnable: BigDecimal}> indexado por floor_id
     */
    public function returnSummary(Sale $sale): array
    {
        $returned = CustomerReturnItem::query()
            ->whereHas('customerReturn', fn ($q) => $q->where('sale_id', $sale->id))
            ->get()
            ->groupBy('floor_id');

        $summary = [];

        foreach ($sale->items()->get() as $item) {
            $sold = $this->decimal($item->quantity_m2);

            $already = $returned->get($item->floor_id, collect())
                ->reduce(fn (BigDecimal $carry, CustomerReturnItem $r) => $carry->plus($this->decimal($r->quantity_m2)), $this->zero());

            $summary[$item->floor_id] = [
                'sold' => $sold,
                'returned' => $already,
                'returnable' => $sold->minus($already)->toScale(self::SCALE),
            ];
        }

        return $summary;
    }

    /**
     * Devolução de cliente, avulsa (sem sale_id) ou vinculada a uma venda ENTREGUE.
     * Vinculada: só pisos da venda e quantidade <= vendido − já devolvido.
     *
     * @param array{
     *     document_number: string,
     *     reason: string,
     *     sale_id?: ?int,
     *     customer_name?: ?string,
     * } $data
     * @param array<int, array{floor_id: int, quantity_m2: string|int|float}> $items
     */
    public function createCustomerReturn(array $data, array $items, User $user): CustomerReturn
    {
        $this->requireFilled($data['document_number'] ?? null, 'Número do documento');
        $this->requireFilled($data['reason'] ?? null, 'Motivo da devolução');

        $lines = $this->consolidateItems($items);
        $saleId = $data['sale_id'] ?? null;

        return DB::transaction(function () use ($data, $lines, $saleId, $user) {
            $sale = null;
            $summary = [];

            if ($saleId) {
                // Trava a venda primeiro: serializa devoluções concorrentes da mesma venda.
                $sale = $this->lockSale($saleId);

                if (! $sale->isDelivered()) {
                    throw StockException::saleNotDelivered($sale);
                }

                $summary = $this->returnSummary($sale);
            }

            $floors = $this->lockFloors(array_keys($lines));

            if ($sale) {
                foreach ($lines as $floorId => $qty) {
                    if (! isset($summary[$floorId])) {
                        throw StockException::floorNotInSale($floors[$floorId], $sale);
                    }

                    if ($qty->isGreaterThan($summary[$floorId]['returnable'])) {
                        throw StockException::returnExceedsSold($floors[$floorId], $qty, $summary[$floorId]['returnable']);
                    }
                }
            }

            $return = CustomerReturn::create([
                'document_number' => trim($data['document_number']),
                'sale_id' => $sale?->id,
                'customer_name' => $sale?->customer_name ?? ($data['customer_name'] ?? null),
                'reason' => trim($data['reason']),
                'returned_at' => now(),
                'created_by' => $user->id,
            ]);

            foreach ($lines as $floorId => $qty) {
                CustomerReturnItem::create([
                    'customer_return_id' => $return->id,
                    'floor_id' => $floorId,
                    'quantity_m2' => (string) $qty,
                ]);

                $this->apply(
                    $floors[$floorId],
                    StockMovementType::CustomerReturnIn,
                    $qty,
                    physicalDelta: $qty,
                    committedDelta: $this->zero(),
                    user: $user,
                    documentNumber: $return->document_number,
                    saleId: $sale?->id,
                    reason: $return->reason,
                );
            }

            return $return->load('items.floor');
        });
    }

    // =====================================================================
    // Fluxo C — Quebras e avarias
    // =====================================================================

    public function registerBreakage(
        Floor|int $floor,
        string|int|float $quantityM2,
        User $user,
        string $reason,
    ): StockMovement {
        $this->requireFilled($reason, 'Motivo');
        $qty = $this->positive($quantityM2);

        return DB::transaction(function () use ($floor, $qty, $user, $reason) {
            $locked = $this->lockFloor($floor);
            $this->assertPhysical($locked, $qty);

            return $this->apply(
                $locked,
                StockMovementType::BreakageOut,
                $qty,
                physicalDelta: $qty->negated(),
                committedDelta: $this->zero(),
                user: $user,
                reason: $reason,
            );
        });
    }

    // =====================================================================
    // Ajuste manual (somente admin)
    // =====================================================================

    /**
     * @param string|int|float $deltaM2 Variação com sinal sobre o estoque físico (ex.: "-3.5" ou "10").
     *                                  Gravada com sinal em stock_movements.quantity_m2.
     */
    public function adjustManually(
        Floor|int $floor,
        string|int|float $deltaM2,
        User $user,
        string $reason,
    ): StockMovement {
        $this->assertAdmin($user);
        $this->requireFilled($reason, 'Motivo');

        $delta = $this->decimal($deltaM2);
        if ($delta->isZero()) {
            throw StockException::zeroAdjustment();
        }

        return DB::transaction(fn () => $this->apply(
            $this->lockFloor($floor),
            StockMovementType::ManualAdjustment,
            $delta,
            physicalDelta: $delta,
            committedDelta: $this->zero(),
            user: $user,
            reason: $reason,
        ));
    }

    // =====================================================================
    // Fluxo B — Vendas e entregas
    // =====================================================================

    /**
     * @param array{
     *     document_number: string,
     *     customer_name: string,
     *     seller_id: int,
     *     delivery_type: DeliveryType|string,
     *     sold_at?: \DateTimeInterface|string|null,
     *     notes?: ?string,
     * } $data
     * @param array<int, array{floor_id: int, quantity_m2: string|int|float}> $items
     */
    public function createSale(array $data, array $items, User $user, bool $confirmOverAvailable = false): Sale
    {
        $type = $data['delivery_type'] instanceof DeliveryType
            ? $data['delivery_type']
            : DeliveryType::from($data['delivery_type']);

        $lines = $this->consolidateItems($items);

        return DB::transaction(function () use ($data, $type, $lines, $user, $confirmOverAvailable) {
            $floors = $this->lockFloors(array_keys($lines));

            // Valida TODOS os itens antes de gravar qualquer coisa.
            $overAvailable = []; // floor_id => disponível no momento

            foreach ($lines as $floorId => $qty) {
                $floor = $floors[$floorId];

                if (! $floor->is_active) {
                    throw StockException::inactiveFloor($floor);
                }

                $physical = $this->decimal($floor->physical_stock);
                $available = $physical->minus($this->decimal($floor->committed_stock));

                // Bloqueio: nunca vender mais que o físico.
                if ($qty->isGreaterThan($physical)) {
                    throw StockException::insufficientPhysical($floor, $qty, $physical);
                }

                // Aviso: acima do disponível (já prometido a outros), mas dentro do físico.
                if ($qty->isGreaterThan($available)) {
                    $overAvailable[$floorId] = $available;
                }
            }

            if ($overAvailable !== [] && ! $confirmOverAvailable) {
                throw $this->overAvailableWarning($floors, $lines, $overAvailable);
            }

            $immediate = ! $type->requiresReservation();

            $sale = Sale::create([
                'document_number' => $data['document_number'],
                'customer_name' => $data['customer_name'],
                'seller_id' => $data['seller_id'],
                'deliverer_id' => null,
                'delivery_type' => $type,
                'status' => $immediate ? SaleStatus::Delivered : SaleStatus::PendingDelivery,
                'sold_at' => $data['sold_at'] ?? now(),
                'delivered_at' => $immediate ? now() : null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $user->id,
            ]);

            foreach ($lines as $floorId => $qty) {
                SaleItem::create([
                    'sale_id' => $sale->id,
                    'floor_id' => $floorId,
                    'quantity_m2' => (string) $qty,
                ]);

                // Auditoria: registra no kardex que o usuário confirmou vender acima do disponível.
                $reason = isset($overAvailable[$floorId])
                    ? $this->overAvailableReason($overAvailable[$floorId], $qty)
                    : null;

                if ($immediate) {
                    $this->apply(
                        $floors[$floorId],
                        StockMovementType::SaleDeliveryOut,
                        $qty,
                        physicalDelta: $qty->negated(),
                        committedDelta: $this->zero(),
                        user: $user,
                        documentNumber: $sale->document_number,
                        saleId: $sale->id,
                        reason: $reason,
                    );
                } else {
                    $this->apply(
                        $floors[$floorId],
                        StockMovementType::SaleReservation,
                        $qty,
                        physicalDelta: $this->zero(),
                        committedDelta: $qty,
                        user: $user,
                        documentNumber: $sale->document_number,
                        saleId: $sale->id,
                        reason: $reason,
                    );
                }
            }

            return $sale->load('items.floor');
        });
    }

    /**
     * Atualiza cabeçalho e reservas de uma venda pendente de forma atômica.
     *
     * @param array{
     *     document_number: string,
     *     customer_name: string,
     *     seller_id: int,
     *     delivery_type: DeliveryType|string,
     *     sold_at?: \DateTimeInterface|string|null,
     *     notes?: ?string,
     * } $data
     * @param array<int, array{floor_id: int, quantity_m2: string|int|float}> $items
     */
    public function updateSale(
        Sale|int $sale,
        array $data,
        array $items,
        User $user,
        bool $confirmOverAvailable = false,
    ): Sale {
        $type = $data['delivery_type'] instanceof DeliveryType
            ? $data['delivery_type']
            : DeliveryType::from($data['delivery_type']);

        $lines = $this->consolidateItems($items);

        return DB::transaction(function () use ($sale, $data, $type, $lines, $user, $confirmOverAvailable) {
            $locked = $this->lockSale($sale);

            if (! $locked->isPending()) {
                throw StockException::saleNotPending($locked);
            }
            if (! $type->requiresReservation()) {
                throw StockException::pendingSaleCannotBeImmediate();
            }

            $oldItems = $locked->items()->orderBy('floor_id')->get();
            $oldLines = [];

            foreach ($oldItems as $item) {
                $oldLines[$item->floor_id] = $this->decimal($item->quantity_m2);
            }

            $floorIds = array_values(array_unique([...array_keys($oldLines), ...array_keys($lines)]));
            $floors = $this->lockFloors($floorIds);
            $overAvailable = [];

            // A disponibilidade é calculada excluindo a reserva atual desta venda.
            foreach ($lines as $floorId => $qty) {
                $floor = $floors[$floorId];

                if (! $floor->is_active) {
                    throw StockException::inactiveFloor($floor);
                }

                $physical = $this->decimal($floor->physical_stock);
                if ($qty->isGreaterThan($physical)) {
                    throw StockException::insufficientPhysical($floor, $qty, $physical);
                }

                $oldQty = $oldLines[$floorId] ?? $this->zero();
                $otherCommitted = $this->decimal($floor->committed_stock)->minus($oldQty);
                if ($otherCommitted->isNegative()) {
                    throw StockException::negativeCommitted($floor);
                }

                $available = $physical->minus($otherCommitted);

                // Só uma nova reserva que aumenta o comprometimento exige confirmação.
                if ($qty->isGreaterThan($oldQty) && $qty->isGreaterThan($available)) {
                    $overAvailable[$floorId] = $available;
                }
            }

            if ($overAvailable !== [] && ! $confirmOverAvailable) {
                throw $this->overAvailableWarning($floors, $lines, $overAvailable);
            }

            foreach ($floorIds as $floorId) {
                $oldQty = $oldLines[$floorId] ?? $this->zero();
                $newQty = $lines[$floorId] ?? $this->zero();
                $delta = $newQty->minus($oldQty);

                if ($delta->isZero()) {
                    continue;
                }

                if ($delta->isPositive()) {
                    $this->apply(
                        $floors[$floorId],
                        StockMovementType::SaleUpdateReservation,
                        $delta,
                        physicalDelta: $this->zero(),
                        committedDelta: $delta,
                        user: $user,
                        documentNumber: $data['document_number'],
                        saleId: $locked->id,
                        reason: isset($overAvailable[$floorId])
                            ? $this->overAvailableReason($overAvailable[$floorId], $newQty)
                            : null,
                    );

                    continue;
                }

                $released = $delta->negated();

                $this->apply(
                    $floors[$floorId],
                    StockMovementType::SaleUpdateRelease,
                    $released,
                    physicalDelta: $this->zero(),
                    committedDelta: $delta,
                    user: $user,
                    documentNumber: $data['document_number'],
                    saleId: $locked->id,
                );
            }

            $locked->fill([
                'document_number' => $data['document_number'],
                'customer_name' => $data['customer_name'],
                'seller_id' => $data['seller_id'],
                'delivery_type' => $type,
                'sold_at' => $data['sold_at'] ?? now(),
                'notes' => $data['notes'] ?? null,
            ])->save();

            $locked->items()->delete();
            foreach ($lines as $floorId => $qty) {
                SaleItem::create([
                    'sale_id' => $locked->id,
                    'floor_id' => $floorId,
                    'quantity_m2' => (string) $qty,
                ]);
            }

            return $locked->load('items.floor');
        });
    }
    
    /**
     * Cenário 2 / etapa 2: baixa física de venda pendente.
     * Entrega futura (scheduled_delivery) exige entregador; retirada pelo cliente não.
     */
    public function confirmDelivery(Sale|int $sale, User $user, ?int $delivererId = null): Sale
    {
        return DB::transaction(function () use ($sale, $user, $delivererId) {
            $locked = $this->lockSale($sale);

            if (! $locked->isPending()) {
                throw StockException::saleNotPending($locked);
            }

            if ($locked->delivery_type === DeliveryType::ScheduledDelivery && ! $delivererId) {
                throw StockException::delivererRequired();
            }
            if ($delivererId && ! Deliverer::query()->whereKey($delivererId)->where('is_active', true)->exists()) {
                throw StockException::delivererInvalid();
            }

            $items = $locked->items()->orderBy('floor_id')->get();
            $floors = $this->lockFloors($items->pluck('floor_id')->all());

            // Bloqueio: o físico nunca pode ficar negativo na entrega.
            foreach ($items as $item) {
                $qty = $this->decimal($item->quantity_m2);
                $physical = $this->decimal($floors[$item->floor_id]->physical_stock);

                if ($qty->isGreaterThan($physical)) {
                    throw StockException::deliveryWithoutStock($locked, $floors[$item->floor_id], $qty, $physical);
                }
            }

            foreach ($items as $item) {
                $qty = $this->decimal($item->quantity_m2);

                $this->apply(
                    $floors[$item->floor_id],
                    StockMovementType::SaleDeliveryOut,
                    $qty,
                    physicalDelta: $qty->negated(),
                    committedDelta: $qty->negated(),
                    user: $user,
                    documentNumber: $locked->document_number,
                    saleId: $locked->id,
                );
            }

            $locked->forceFill([
                'status' => SaleStatus::Delivered,
                'delivered_at' => now(),
                'deliverer_id' => $delivererId,
            ])->save();

            return $locked->load('items.floor', 'deliverer');
        });
    }

    /**
     * Cancela venda PENDENTE e libera o estoque comprometido. Somente admin.
     * Venda já entregue não é cancelável aqui: use registerCustomerReturn().
     */
    public function cancelSale(Sale|int $sale, User $user, string $reason): Sale
    {
        $this->assertAdmin($user);
        $this->requireFilled($reason, 'Motivo do cancelamento');

        return DB::transaction(function () use ($sale, $user, $reason) {
            $locked = $this->lockSale($sale);

            if (! $locked->isPending()) {
                throw StockException::saleNotPending($locked);
            }

            $items = $locked->items()->orderBy('floor_id')->get();
            $floors = $this->lockFloors($items->pluck('floor_id')->all());

            foreach ($items as $item) {
                $qty = $this->decimal($item->quantity_m2);

                $this->apply(
                    $floors[$item->floor_id],
                    StockMovementType::SaleCancelRelease,
                    $qty,
                    physicalDelta: $this->zero(),
                    committedDelta: $qty->negated(),
                    user: $user,
                    documentNumber: $locked->document_number,
                    saleId: $locked->id,
                    reason: $reason,
                );
            }

            $locked->forceFill([
                'status' => SaleStatus::Canceled,
                'notes' => trim(($locked->notes ? $locked->notes."\n" : '').'[Cancelada] '.$reason),
            ])->save();

            return $locked->load('items.floor');
        });
    }

    // =====================================================================
    // Núcleo: aplica deltas, valida invariantes, grava piso + kardex
    // =====================================================================

    /**
     * Deve ser chamado DENTRO de transação, com $floor já travado (lockForUpdate).
     */
    private function apply(
        Floor $floor,
        StockMovementType $type,
        BigDecimal $quantity,
        BigDecimal $physicalDelta,
        BigDecimal $committedDelta,
        User $user,
        ?string $documentNumber = null,
        ?int $saleId = null,
        ?string $reason = null,
        ?int $purchaseId = null,
    ): StockMovement {
        $physical = $this->decimal($floor->physical_stock)->plus($physicalDelta)->toScale(self::SCALE);
        $committed = $this->decimal($floor->committed_stock)->plus($committedDelta)->toScale(self::SCALE);

        if ($physical->isNegative()) {
            throw StockException::negativePhysical($floor);
        }
        if ($committed->isNegative()) {
            throw StockException::negativeCommitted($floor);
        }
        // if ($committed->isGreaterThan($physical)) {
        //     throw StockException::belowCommitted($floor);
        // }

        $floor->forceFill([
            'physical_stock' => (string) $physical,
            'committed_stock' => (string) $committed,
        ])->save();

        return StockMovement::create([
            'floor_id' => $floor->id,
            'user_id' => $user->id,
            'type' => $type,
            'quantity_m2' => (string) $quantity,
            'physical_balance_after' => (string) $physical,
            'committed_balance_after' => (string) $committed,
            'document_number' => filled($documentNumber) ? trim($documentNumber) : null,
            'sale_id' => $saleId,
            'purchase_id' => $purchaseId,
            'reason' => filled($reason) ? trim($reason) : null,
        ]);
    }

    // =====================================================================
    // Helpers
    // =====================================================================

    private function lockFloor(Floor|int $floor): Floor
    {
        return Floor::query()
            ->whereKey($floor instanceof Floor ? $floor->id : $floor)
            ->lockForUpdate()
            ->firstOr(fn () => throw StockException::floorNotFound());
    }

    /**
     * Trava vários pisos em ordem crescente de id (evita deadlock).
     *
     * @param  array<int, int>  $ids
     * @return Collection<int, Floor>  indexado por id
     */
    private function lockFloors(array $ids): Collection
    {
        $ids = array_values(array_unique($ids));

        $floors = Floor::query()
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        if ($floors->count() !== count($ids)) {
            throw StockException::floorNotFound();
        }

        return $floors;
    }

    private function lockSale(Sale|int $sale): Sale
    {
        return Sale::query()
            ->whereKey($sale instanceof Sale ? $sale->id : $sale)
            ->lockForUpdate()
            ->firstOrFail();
    }

    /** quantity <= physical - committed */
    // private function assertAvailable(Floor $floor, BigDecimal $qty): void
    // {
    //     $available = $this->decimal($floor->physical_stock)->minus($this->decimal($floor->committed_stock));

    //     if ($qty->isGreaterThan($available)) {
    //         throw StockException::insufficientStock($floor, $qty, $available);
    //     }
    // }

    /** quantity <= physical */
    private function assertPhysical(Floor $floor, BigDecimal $qty): void
    {
        $physical = $this->decimal($floor->physical_stock);

        if ($qty->isGreaterThan($physical)) {
            throw StockException::insufficientPhysical($floor, $qty, $physical);
        }
    }

    private function overAvailableReason(BigDecimal $available, BigDecimal $qty): string
    {
        return sprintf(
            'Confirmado acima do disponível (disp. %s m², vendido %s m²).',
            $available->toScale(self::SCALE),
            $qty->toScale(self::SCALE),
        );
    }

    /**
     * @param  Collection<int, Floor>  $floors
     * @param  array<int, BigDecimal>  $lines
     * @param  array<int, BigDecimal>  $overAvailable
     */
    private function overAvailableWarning(Collection $floors, array $lines, array $overAvailable): OverAvailableConfirmationRequired
    {
        $items = [];

        foreach ($overAvailable as $floorId => $available) {
            $floor = $floors[$floorId];

            $items[] = [
                'floor_id' => $floorId,
                'code' => $floor->code,
                'description' => $floor->description,
                'requested' => (string) $lines[$floorId]->toScale(self::SCALE),
                'available' => (string) $available->toScale(self::SCALE),
                'physical' => (string) $this->decimal($floor->physical_stock),
            ];
        }

        return new OverAvailableConfirmationRequired($items);
    }

    /**
     * Soma itens repetidos do mesmo piso e ordena por floor_id.
     *
     * @return array<int, BigDecimal>  [floor_id => quantidade]
     */
    private function consolidateItems(array $items): array
    {
        $lines = [];

        foreach ($items as $item) {
            $floorId = (int) ($item['floor_id'] ?? 0);
            if ($floorId <= 0) {
                throw StockException::floorNotFound();
            }

            $qty = $this->positive($item['quantity_m2'] ?? 0);
            $lines[$floorId] = isset($lines[$floorId]) ? $lines[$floorId]->plus($qty) : $qty;
        }

        if ($lines === []) {
            throw StockException::emptySale();
        }

        ksort($lines);

        return $lines;
    }

    private function decimal(string|int|float $value): BigDecimal
    {
        try {
            return BigDecimal::of((string) $value)->toScale(self::SCALE);
        } catch (MathException) {
            // formato inválido ou mais de 4 casas decimais
            throw StockException::invalidQuantity();
        }
    }

    private function positive(string|int|float $value): BigDecimal
    {
        $decimal = $this->decimal($value);

        if (! $decimal->isPositive()) {
            throw StockException::invalidQuantity();
        }

        return $decimal;
    }

    private function zero(): BigDecimal
    {
        return BigDecimal::zero()->toScale(self::SCALE);
    }

    private function requireFilled(?string $value, string $label): void
    {
        if (blank($value)) {
            throw StockException::missingField($label);
        }
    }

    private function assertAdmin(User $user): void
    {
        if (! $user->isAdmin()) {
            throw new AuthorizationException('Apenas administradores podem executar esta operação.');
        }
    }
}
