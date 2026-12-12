<?php

use App\Models\Floor;
use App\Models\Sale;
use App\Models\Seller;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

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

test('venda pendente pode ser atualizada pela rota resource', function () {
    $user = User::factory()->create();
    $floor = stockHttpFloor('50', '0');

    $this->actingAs($user)
        ->post(route('sales.store'), stockPayload($floor, '10'))
        ->assertSessionHasNoErrors();

    $sale = Sale::firstOrFail();
    $payload = array_replace(stockPayload($floor, '15'), ['document_number' => 'DOC-HTTP-UPDATED']);

    $this->actingAs($user)
        ->put(route('sales.update', $sale), $payload)
        ->assertRedirect(route('sales.show', $sale))
        ->assertSessionHasNoErrors();

    expect($sale->refresh()->document_number)->toBe('DOC-HTTP-UPDATED');
    expect($floor->refresh()->committed_stock)->toBe('15.0000');
});

test('atualização acima do disponível pede confirmação sem alterar a venda', function () {
    $user = User::factory()->create();
    $floor = stockHttpFloor('50', '40');

    $this->actingAs($user)
        ->post(route('sales.store'), stockPayload($floor, '5'))
        ->assertSessionHasNoErrors();

    $sale = Sale::firstOrFail();
    $payload = stockPayload($floor, '15');

    $this->actingAs($user)
        ->from(route('sales.show', $sale))
        ->put(route('sales.update', $sale), $payload)
        ->assertSessionHasErrors('over_available')
        ->assertSessionHas('over_available');

    expect($sale->refresh()->items()->first()->quantity_m2)->toBe('5.0000');
    expect($floor->refresh()->committed_stock)->toBe('45.0000');

    $this->actingAs($user)
        ->put(route('sales.update', $sale), $payload + ['confirm_over_available' => true])
        ->assertRedirect(route('sales.show', $sale))
        ->assertSessionHasNoErrors();

    expect($sale->refresh()->items()->first()->quantity_m2)->toBe('15.0000');
    expect($floor->refresh()->committed_stock)->toBe('55.0000');
});

test('atualização não permite converter uma venda pendente em retirada imediata', function () {
    $user = User::factory()->create();
    $floor = stockHttpFloor('50', '0');

    $this->actingAs($user)
        ->post(route('sales.store'), stockPayload($floor, '10'))
        ->assertSessionHasNoErrors();

    $sale = Sale::firstOrFail();
    $payload = array_replace(stockPayload($floor, '10'), ['delivery_type' => 'immediate']);

    $this->actingAs($user)
        ->from(route('sales.show', $sale))
        ->put(route('sales.update', $sale), $payload)
        ->assertSessionHasErrors('delivery_type');

    expect($sale->refresh()->status->value)->toBe('pending_delivery');
    expect($floor->refresh()->committed_stock)->toBe('10.0000');
});

test('página de edição carrega venda, pisos completos e somente tipos reservados', function () {
    $user = User::factory()->create();
    $floor = stockHttpFloor('50', '0');

    $this->actingAs($user)
        ->post(route('sales.store'), stockPayload($floor, '10'))
        ->assertSessionHasNoErrors();

    $sale = Sale::firstOrFail();

    $this->actingAs($user)
        ->get(route('sales.edit', $sale))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('sales/Edit')
            ->where('sale.id', $sale->id)
            ->where('sale.items.0.floor.available_stock', '40.0000')
            ->has('deliveryTypes', 2),
        );
});

test('venda entregue não pode abrir a página de edição', function () {
    $user = User::factory()->create();
    $floor = stockHttpFloor('50', '0');
    $payload = array_replace(stockPayload($floor, '10'), ['delivery_type' => 'immediate']);

    $this->actingAs($user)
        ->post(route('sales.store'), $payload)
        ->assertSessionHasNoErrors();

    $sale = Sale::firstOrFail();

    $this->actingAs($user)
        ->get(route('sales.edit', $sale))
        ->assertNotFound();
});