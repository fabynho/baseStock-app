<?php

use App\Models\Floor;
use App\Models\Sale;
use App\Models\Seller;
use App\Models\User;

function stockPayload(Floor $floor, string $qty, array $extra = []): array
{
    $seller = Seller::create(['name' => 'Vendedor Teste']);

    return [
        'document_number' => 'DOC-HTTP-1',
        'customer_name' => 'Cliente Teste',
        'seller_id' => $seller->id,
        'delivery_type' => 'customer_pickup',
        'items' => [['floor_id' => $floor->id, 'quantity_m2' => $qty]],
    ] + $extra;
}

function stockHttpFloor(string $physical, string $committed): Floor
{
    $floor = Floor::create(['code' => 'HTTP-'.uniqid(), 'description' => 'PISO HTTP']);
    $floor->forceFill(['physical_stock' => $physical, 'committed_stock' => $committed])->save();

    return $floor->refresh();
}

test('venda acima do disponível sem confirmação volta com o aviso e não grava', function () {
    $user = User::factory()->create();
    $floor = stockHttpFloor('50', '40');

    $this->actingAs($user)
        ->from(route('sales.create'))
        ->post(route('sales.store'), stockPayload($floor, '20'))
        ->assertSessionHasErrors('over_available')
        ->assertSessionHas('over_available');

    expect(Sale::count())->toBe(0);
});

test('venda acima do disponível com confirmação é gravada', function () {
    $user = User::factory()->create();
    $floor = stockHttpFloor('50', '40');

    $this->actingAs($user)
        ->post(route('sales.store'), stockPayload($floor, '20', ['confirm_over_available' => true]))
        ->assertSessionHasNoErrors();

    expect(Sale::count())->toBe(1);
    expect($floor->refresh()->committed_stock)->toBe('60.0000');
});

test('venda acima do físico volta com erro de estoque', function () {
    $user = User::factory()->create();
    $floor = stockHttpFloor('50', '40');

    $this->actingAs($user)
        ->from(route('sales.create'))
        ->post(route('sales.store'), stockPayload($floor, '60', ['confirm_over_available' => true]))
        ->assertSessionHasErrors('stock');

    expect(Sale::count())->toBe(0);
});