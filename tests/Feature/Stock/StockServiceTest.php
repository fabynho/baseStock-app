<?php

use App\Enums\SaleStatus;
use App\Enums\StockMovementType;
use App\Exceptions\OverAvailableConfirmationRequired;
use App\Exceptions\StockException;
use App\Models\Floor;
use App\Models\Sale;
use App\Models\Seller;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Auth\Access\AuthorizationException;

function stockUser(string $role = 'user'): User
{
    return User::factory()->create(['role' => $role]);
}

function stockFloor(string $physical = '0', string $committed = '0'): Floor
{
    static $n = 0;
    $n++;

    $floor = Floor::create([
        'code' => "PISO-{$n}",
        'description' => "PISO TESTE {$n}",
    ]);

    $floor->forceFill(['physical_stock' => $physical, 'committed_stock' => $committed])->save();

    return $floor->refresh();
}

/** @param array<int, array{floor_id: int, quantity_m2: string}> $items */
function stockSale(array $items, string $type = 'customer_pickup', bool $confirm = false, ?User $user = null): Sale
{
    $seller = Seller::create(['name' => 'Vendedor Teste']);

    return app(StockService::class)->createSale([
        'document_number' => 'DOC-1',
        'customer_name' => 'Cliente Teste',
        'seller_id' => $seller->id,
        'delivery_type' => $type,
    ], $items, $user ?? stockUser(), $confirm);
}

function stockItem(Floor $floor, string $qty): array
{
    return ['floor_id' => $floor->id, 'quantity_m2' => $qty];
}

function saleUpdateData(Sale $sale, array $overrides = []): array
{
    return array_replace([
        'document_number' => $sale->document_number,
        'customer_name' => $sale->customer_name,
        'seller_id' => $sale->seller_id,
        'delivery_type' => $sale->delivery_type,
        'sold_at' => $sale->sold_at,
        'notes' => $sale->notes,
    ], $overrides);
}

/** Resolve o SaleResource com as relações que os controllers sempre carregam. */
function stockCover(Sale $sale): ?array
{
    $sale = $sale->refresh()->load(['seller', 'items.floor']);

    return \App\Http\Resources\SaleResource::make($sale)->resolve()['stock_cover'];
}

// ---------------------------------------------------------------------
// Venda: dentro do disponível, aviso e bloqueio
// ---------------------------------------------------------------------

test('venda dentro do disponível reserva sem exigir confirmação', function () {
    $floor = stockFloor('50', '40');

    $sale = stockSale([stockItem($floor, '10')]);

    expect($sale->status)->toBe(SaleStatus::PendingDelivery);
    expect($floor->refresh()->committed_stock)->toBe('50.0000');
    expect($floor->physical_stock)->toBe('50.0000');

    $movement = StockMovement::where('sale_id', $sale->id)->first();
    expect($movement->type)->toBe(StockMovementType::SaleReservation);
    expect($movement->reason)->toBeNull();
});

test('venda acima do disponível sem confirmação devolve aviso e não grava nada', function () {
    $floor = stockFloor('50', '40');

    $warning = null;

    try {
        stockSale([stockItem($floor, '20')]);
    } catch (OverAvailableConfirmationRequired $e) {
        $warning = $e;
    }

    expect($warning)->not->toBeNull();
    expect($warning->items)->toHaveCount(1);
    expect($warning->items[0]['floor_id'])->toBe($floor->id);
    expect($warning->items[0]['requested'])->toBe('20.0000');
    expect($warning->items[0]['available'])->toBe('10.0000');
    expect($warning->items[0]['physical'])->toBe('50.0000');

    expect(Sale::count())->toBe(0);
    expect(StockMovement::count())->toBe(0);
    expect($floor->refresh()->committed_stock)->toBe('40.0000');
});

test('venda acima do disponível confirmada grava, ultrapassa o físico e audita no kardex', function () {
    $floor = stockFloor('50', '40');

    $sale = stockSale([stockItem($floor, '20')], confirm: true);

    $floor->refresh();
    expect($floor->committed_stock)->toBe('60.0000');
    expect($floor->physical_stock)->toBe('50.0000');
    expect($floor->available_stock)->toBe('-10.0000');
    expect($floor->uncovered_stock)->toBe('10.0000');

    $movement = StockMovement::where('sale_id', $sale->id)->first();
    expect($movement->type)->toBe(StockMovementType::SaleReservation);
    expect($movement->reason)->toContain('Confirmado acima do disponível');
});

test('retirada imediata acima do disponível confirmada baixa o físico e audita', function () {
    $floor = stockFloor('50', '40');

    $sale = stockSale([stockItem($floor, '20')], type: 'immediate', confirm: true);

    expect($sale->status)->toBe(SaleStatus::Delivered);
    expect($floor->refresh()->physical_stock)->toBe('30.0000');
    expect($floor->committed_stock)->toBe('40.0000');

    $movement = StockMovement::where('sale_id', $sale->id)->first();
    expect($movement->type)->toBe(StockMovementType::SaleDeliveryOut);
    expect($movement->reason)->toContain('Confirmado acima do disponível');
});

test('venda acima do estoque físico é bloqueada mesmo com confirmação', function () {
    $floor = stockFloor('50', '40');

    expect(fn () => stockSale([stockItem($floor, '60')], confirm: true))
        ->toThrow(StockException::class, 'físico insuficiente');

    expect(Sale::count())->toBe(0);
    expect($floor->refresh()->committed_stock)->toBe('40.0000');
});

test('piso com físico zerado não pode ser vendido (sem encomenda)', function () {
    $floor = stockFloor('0', '0');

    expect(fn () => stockSale([stockItem($floor, '1')], confirm: true))
        ->toThrow(StockException::class);

    expect(Sale::count())->toBe(0);
});

test('venda com vários itens é atômica: um item bloqueado cancela a venda inteira', function () {
    $ok = stockFloor('50', '0');
    $short = stockFloor('5', '0');

    expect(fn () => stockSale([stockItem($ok, '10'), stockItem($short, '10')]))
        ->toThrow(StockException::class);

    expect(Sale::count())->toBe(0);
    expect(StockMovement::count())->toBe(0);
    expect($ok->refresh()->committed_stock)->toBe('0.0000');
});

// ---------------------------------------------------------------------
// Atualização da venda pendente
// ---------------------------------------------------------------------

test('atualizar itens aplica apenas os deltas de reserva e audita cada piso afetado', function () {
    $increase = stockFloor('50', '0');
    $decrease = stockFloor('40', '0');
    $added = stockFloor('30', '0');
    $sale = stockSale([stockItem($increase, '10'), stockItem($decrease, '8')]);

    $updated = app(StockService::class)->updateSale(
        $sale,
        saleUpdateData($sale, ['document_number' => 'DOC-UPDATED']),
        [stockItem($increase, '15'), stockItem($decrease, '3'), stockItem($added, '4')],
        stockUser(),
    );

    expect($updated->document_number)->toBe('DOC-UPDATED');
    expect($updated->items->pluck('quantity_m2', 'floor_id')->all())->toBe([
        $increase->id => '15.0000',
        $decrease->id => '3.0000',
        $added->id => '4.0000',
    ]);
    expect($increase->refresh()->committed_stock)->toBe('15.0000');
    expect($decrease->refresh()->committed_stock)->toBe('3.0000');
    expect($added->refresh()->committed_stock)->toBe('4.0000');

    expect(StockMovement::where('sale_id', $sale->id)->where('type', StockMovementType::SaleUpdateReservation->value)->count())->toBe(2);
    expect(StockMovement::where('sale_id', $sale->id)->where('type', StockMovementType::SaleUpdateRelease->value)->count())->toBe(1);
    expect(StockMovementType::valuesForKind('commit'))->toContain(
        StockMovementType::SaleUpdateReservation->value,
        StockMovementType::SaleUpdateRelease->value,
    );
});

test('atualizar somente o cabeçalho não altera estoque nem exige confirmar uma reserva já existente', function () {
    $floor = stockFloor('50', '40');
    $sale = stockSale([stockItem($floor, '20')], confirm: true);
    $movementCount = StockMovement::where('sale_id', $sale->id)->count();

    $updated = app(StockService::class)->updateSale(
        $sale,
        saleUpdateData($sale, ['customer_name' => 'Cliente Atualizado']),
        [stockItem($floor, '20')],
        stockUser(),
    );

    expect($updated->customer_name)->toBe('CLIENTE ATUALIZADO');
    expect($floor->refresh()->committed_stock)->toBe('60.0000');
    expect(StockMovement::where('sale_id', $sale->id)->count())->toBe($movementCount);
});

test('aumentar reserva acima do disponível exige confirmação e não altera dados antes dela', function () {
    $floor = stockFloor('50', '40');
    $sale = stockSale([stockItem($floor, '5')]);
    $movementCount = StockMovement::where('sale_id', $sale->id)->count();

    $warning = null;
    try {
        app(StockService::class)->updateSale(
            $sale,
            saleUpdateData($sale),
            [stockItem($floor, '15')],
            stockUser(),
        );
    } catch (OverAvailableConfirmationRequired $e) {
        $warning = $e;
    }

    expect($warning)->not->toBeNull();
    expect($warning->items[0]['requested'])->toBe('15.0000');
    expect($warning->items[0]['available'])->toBe('10.0000');
    expect($floor->refresh()->committed_stock)->toBe('45.0000');
    expect($sale->items()->first()->quantity_m2)->toBe('5.0000');
    expect(StockMovement::where('sale_id', $sale->id)->count())->toBe($movementCount);

    app(StockService::class)->updateSale(
        $sale,
        saleUpdateData($sale),
        [stockItem($floor, '15')],
        stockUser(),
        confirmOverAvailable: true,
    );

    expect($floor->refresh()->committed_stock)->toBe('55.0000');
    expect(StockMovement::where('sale_id', $sale->id)
        ->where('type', StockMovementType::SaleUpdateReservation->value)
        ->first()->reason)->toContain('Confirmado acima do disponível');
});

test('atualização acima do físico falha atomicamente mesmo com confirmação', function () {
    $first = stockFloor('50', '0');
    $second = stockFloor('50', '0');
    $sale = stockSale([stockItem($first, '10'), stockItem($second, '10')]);
    $movementCount = StockMovement::where('sale_id', $sale->id)->count();
    $second->forceFill(['physical_stock' => '5'])->save();

    expect(fn () => app(StockService::class)->updateSale(
        $sale,
        saleUpdateData($sale),
        [stockItem($first, '15'), stockItem($second, '6')],
        stockUser(),
        confirmOverAvailable: true,
    ))->toThrow(StockException::class, 'físico insuficiente');

    expect($first->refresh()->committed_stock)->toBe('10.0000');
    expect($second->refresh()->committed_stock)->toBe('10.0000');
    expect($sale->items()->pluck('quantity_m2', 'floor_id')->all())->toBe([
        $first->id => '10.0000',
        $second->id => '10.0000',
    ]);
    expect(StockMovement::where('sale_id', $sale->id)->count())->toBe($movementCount);
});

test('somente vendas pendentes podem ser atualizadas e não podem virar retirada imediata', function () {
    $floor = stockFloor('50', '0');
    $service = app(StockService::class);
    $pending = stockSale([stockItem($floor, '5')]);

    expect(fn () => $service->updateSale(
        $pending,
        saleUpdateData($pending, ['delivery_type' => 'immediate']),
        [stockItem($floor, '5')],
        stockUser(),
    ))->toThrow(StockException::class, 'não pode ser alterada para retirada imediata');

    $service->cancelSale($pending, stockUser('admin'), 'Cancelamento para teste');
    expect(fn () => $service->updateSale(
        $pending,
        saleUpdateData($pending),
        [stockItem($floor, '5')],
        stockUser(),
    ))->toThrow(StockException::class, 'não está pendente');

    $delivered = stockSale([stockItem($floor, '5')], type: 'immediate');
    expect(fn () => $service->updateSale(
        $delivered,
        saleUpdateData($delivered, ['delivery_type' => 'customer_pickup']),
        [stockItem($floor, '5')],
        stockUser(),
    ))->toThrow(StockException::class, 'não está pendente');
});

// ---------------------------------------------------------------------
// Entrega
// ---------------------------------------------------------------------

test('entrega com físico suficiente baixa comprometido e físico', function () {
    $floor = stockFloor('50', '0');
    $sale = stockSale([stockItem($floor, '30')]);

    app(StockService::class)->confirmDelivery($sale, stockUser());

    expect($floor->refresh()->physical_stock)->toBe('20.0000');
    expect($floor->committed_stock)->toBe('0.0000');
    expect($sale->refresh()->status)->toBe(SaleStatus::Delivered);
});

test('entrega sem físico suficiente é bloqueada e nada muda', function () {
    $floor = stockFloor('50', '0');

    $a = stockSale([stockItem($floor, '40')]);
    $b = stockSale([stockItem($floor, '40')], confirm: true); // acima do disponível (10)

    expect($floor->refresh()->committed_stock)->toBe('80.0000');

    $service = app(StockService::class);
    $service->confirmDelivery($a, stockUser());

    expect($floor->refresh()->physical_stock)->toBe('10.0000');
    expect($floor->committed_stock)->toBe('40.0000');

    expect(fn () => $service->confirmDelivery($b, stockUser()))
        ->toThrow(StockException::class, 'Não é possível entregar');

    expect($floor->refresh()->physical_stock)->toBe('10.0000');
    expect($floor->committed_stock)->toBe('40.0000');
    expect($b->refresh()->status)->toBe(SaleStatus::PendingDelivery);
});

// ---------------------------------------------------------------------
// Cancelamento, avaria e ajuste manual
// ---------------------------------------------------------------------

test('cancelar venda feita acima do disponível libera o comprometido e mantém o físico', function () {
    $floor = stockFloor('50', '40');
    $sale = stockSale([stockItem($floor, '20')], confirm: true);

    app(StockService::class)->cancelSale($sale, stockUser('admin'), 'Cliente desistiu');

    expect($floor->refresh()->committed_stock)->toBe('40.0000');
    expect($floor->physical_stock)->toBe('50.0000');
    expect($sale->refresh()->status)->toBe(SaleStatus::Canceled);
});

test('avaria valida contra o físico, não contra o disponível', function () {
    $floor = stockFloor('50', '40'); // disponível 10

    app(StockService::class)->registerBreakage($floor, '30', stockUser(), 'Caixas quebradas');

    expect($floor->refresh()->physical_stock)->toBe('20.0000');
    expect($floor->committed_stock)->toBe('40.0000');
    expect($floor->uncovered_stock)->toBe('20.0000');
});

test('avaria acima do físico é bloqueada', function () {
    $floor = stockFloor('50', '40');

    expect(fn () => app(StockService::class)->registerBreakage($floor, '60', stockUser(), 'Teste'))
        ->toThrow(StockException::class, 'físico insuficiente');

    expect($floor->refresh()->physical_stock)->toBe('50.0000');
});

test('ajuste manual pode deixar o físico abaixo do comprometido, mas não negativo', function () {
    $floor = stockFloor('50', '40');
    $admin = stockUser('admin');
    $service = app(StockService::class);

    $service->adjustManually($floor, '-30', $admin, 'Inventário');
    expect($floor->refresh()->physical_stock)->toBe('20.0000');
    expect($floor->committed_stock)->toBe('40.0000');

    expect(fn () => $service->adjustManually($floor, '-30', $admin, 'Inventário'))
        ->toThrow(StockException::class);
    expect($floor->refresh()->physical_stock)->toBe('20.0000');
});

test('ajuste manual exige administrador', function () {
    $floor = stockFloor('50', '0');

    expect(fn () => app(StockService::class)->adjustManually($floor, '5', stockUser(), 'Teste'))
        ->toThrow(AuthorizationException::class);
});

// ---------------------------------------------------------------------
// Saldos derivados e selo de cobertura
// ---------------------------------------------------------------------

test('falta cobrir só existe quando o comprometido passa do físico', function () {
    expect(stockFloor('50', '40')->uncovered_stock)->toBe('0.0000');
    expect(stockFloor('50', '50')->uncovered_stock)->toBe('0.0000');
    expect(stockFloor('50', '60')->uncovered_stock)->toBe('10.0000');
});

test('selo de cobertura: pronta quando o físico cobre, aguardando quando falta', function () {
    $floor = stockFloor('50', '0');

    $a = stockSale([stockItem($floor, '40')]);
    $b = stockSale([stockItem($floor, '40')], confirm: true);

    // Duas vendas disputando o mesmo físico: ambas aparecem como prontas.
    expect(stockCover($a)['ready'])->toBeTrue();
    expect(stockCover($b)['ready'])->toBeTrue();

    // Após entregar A, o físico cai para 10 e B passa a aguardar estoque.
    app(StockService::class)->confirmDelivery($a, stockUser());

    $coverB = stockCover($b);
    expect($coverB['ready'])->toBeFalse();
    expect($coverB['shortages'])->toHaveCount(1);
    expect($coverB['shortages'][0]['missing'])->toBe('30.0000');
});

test('venda já entregue não tem selo de cobertura', function () {
    $floor = stockFloor('50', '0');
    $sale = stockSale([stockItem($floor, '10')], type: 'immediate');

    expect(stockCover($sale))->toBeNull();
});