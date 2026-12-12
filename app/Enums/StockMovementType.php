<?php

namespace App\Enums;

enum StockMovementType: string
{
    use \App\Enums\Concerns\HasOptions;

    case PurchaseIn = 'purchase_in';
    case CustomerReturnIn = 'customer_return_in';
    case SaleReservation = 'sale_reservation';
    case SaleUpdateReservation = 'sale_update_reservation';
    case SaleUpdateRelease = 'sale_update_release';
    case SaleDeliveryOut = 'sale_delivery_out';
    case SaleCancelRelease = 'sale_cancel_release';
    case BreakageOut = 'breakage_out';
    case ManualAdjustment = 'manual_adjustment';

    public function label(): string
    {
        return match ($this) {
            self::PurchaseIn => 'Entrada por compra',
            self::CustomerReturnIn => 'Devolução de cliente',
            self::SaleReservation => 'Reserva por venda',
            self::SaleUpdateReservation => 'Aumento de reserva por edição',
            self::SaleUpdateRelease => 'Liberação de reserva por edição',
            self::SaleDeliveryOut => 'Baixa por entrega/retirada',
            self::SaleCancelRelease => 'Liberação por cancelamento',
            self::BreakageOut => 'Baixa por quebra/avaria',
            self::ManualAdjustment => 'Ajuste manual',
        };
    }

    /** Agrupamento usado nos filtros de histórico: in | out | commit. */
    public static function valuesForKind(string $kind): array
    {
        $types = match ($kind) {
            'in'     => [self::PurchaseIn, self::CustomerReturnIn],
            'out'    => [self::SaleDeliveryOut, self::BreakageOut],
            'commit' => [self::SaleReservation, self::SaleUpdateReservation, self::SaleUpdateRelease, self::SaleCancelRelease],
            default  => [],
        };

        return array_map(fn (self $t) => $t->value, $types);
    }
}
