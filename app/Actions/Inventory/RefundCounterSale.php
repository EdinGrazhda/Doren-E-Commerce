<?php

namespace App\Actions\Inventory;

use App\InventoryMovementType;
use App\Models\InventoryMovement;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RefundCounterSale
{
    public function execute(User $user, InventoryMovement $sale, int $quantity, ?string $note): InventoryMovement
    {
        return DB::transaction(function () use ($user, $sale, $quantity, $note): InventoryMovement {
            $variant = ProductVariant::query()->lockForUpdate()->find($sale->product_variant_id);
            $sale = InventoryMovement::query()->lockForUpdate()->findOrFail($sale->id);

            if ($sale->type !== InventoryMovementType::Sold) {
                throw ValidationException::withMessages([
                    'quantity' => 'Only counter sales can be refunded.',
                ]);
            }

            if ($variant === null) {
                throw ValidationException::withMessages([
                    'quantity' => 'This product was deleted, so the item cannot be put back in stock.',
                ]);
            }

            $refundableQuantity = $sale->netQuantity();

            if ($quantity > $refundableQuantity) {
                throw ValidationException::withMessages([
                    'quantity' => $refundableQuantity === 0
                        ? 'This sale has already been fully refunded.'
                        : "Only {$refundableQuantity} left to refund on this sale.",
                ]);
            }

            $balanceAfter = $variant->stock_quantity + $quantity;

            $variant->update(['stock_quantity' => $balanceAfter]);
            $sale->update(['refunded_quantity' => $sale->refunded_quantity + $quantity]);

            return InventoryMovement::query()->create([
                'product_variant_id' => $variant->id,
                'user_id' => $user->id,
                'refunded_movement_id' => $sale->id,
                'type' => InventoryMovementType::Refunded,
                'quantity' => $quantity,
                'balance_after' => $balanceAfter,
                'unit_amount_cents' => $sale->unit_amount_cents,
                'product_name' => $sale->product_name,
                'variant_name' => $sale->variant_name,
                'sku' => $sale->sku,
                'reference' => $sale->reference,
                'note' => $note,
            ]);
        });
    }
}
