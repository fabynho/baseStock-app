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