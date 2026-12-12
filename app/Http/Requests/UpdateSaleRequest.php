<?php

namespace App\Http\Requests;

use App\Enums\DeliveryType;
use App\Http\Requests\Concerns\ValidatesStockItems;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class UpdateSaleRequest extends FormRequest
{
    use ValidatesStockItems;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeItemQuantities();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'document_number' => ['required', 'string', 'max:60'],
            'customer_name' => ['required', 'string', 'max:150'],
            'seller_id' => ['required', 'integer', Rule::exists('sellers', 'id')->where('is_active', true)],
            'delivery_type' => [
                'required',
                Rule::in([DeliveryType::ScheduledDelivery->value, DeliveryType::CustomerPickup->value]),
            ],
            'sold_at' => ['nullable', 'date', 'before_or_equal:now'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'confirm_over_available' => ['sometimes', 'boolean'],
        ] + $this->itemRules();
    }

    public function messages(): array
    {
        return [
            'seller_id.exists' => 'O vendedor selecionado não existe ou está inativo.',
            'delivery_type.in' => 'Uma venda pendente não pode ser alterada para retirada imediata.',
            'sold_at.before_or_equal' => 'A data da venda não pode ser futura.',
        ] + $this->itemMessages();
    }

    public function attributes(): array
    {
        return [
            'document_number' => 'número do documento',
            'customer_name' => 'cliente',
            'seller_id' => 'vendedor',
            'delivery_type' => 'tipo de entrega',
            'sold_at' => 'data da venda',
            'notes' => 'observações',
        ] + $this->itemAttributes();
    }

    /**
     * @return array{
     *     document_number: string,
     *     customer_name: string,
     *     seller_id: int,
     *     delivery_type: string,
     *     sold_at?: string|null,
     *     notes?: string|null
     * }
     */
    public function saleData(): array
    {
        $data = Arr::only($this->validated(), [
            'document_number', 'customer_name', 'seller_id', 'delivery_type', 'sold_at', 'notes',
        ]);

        $data['seller_id'] = (int) $data['seller_id'];

        return $data;
    }

    public function confirmsOverAvailable(): bool
    {
        return $this->boolean('confirm_over_available');
    }
}
