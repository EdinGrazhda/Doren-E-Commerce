<?php

namespace App\Http\Controllers\Api\Admin;

use App\Actions\Inventory\RefundCounterSale;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreInventoryRefundRequest;
use App\Models\InventoryMovement;
use App\Models\ProductVariant;
use Illuminate\Http\JsonResponse;

class InventoryRefundController extends Controller
{
    public function index(ProductVariant $productVariant): JsonResponse
    {
        $sales = $productVariant->inventoryMovements()
            ->unrefundedSales()
            ->select(['id', 'quantity', 'refunded_quantity', 'unit_amount_cents', 'reference', 'created_at'])
            ->latest()
            ->latest('id')
            ->limit(50)
            ->get();

        return response()->json(['data' => $sales]);
    }

    public function store(
        StoreInventoryRefundRequest $request,
        InventoryMovement $inventoryMovement,
        RefundCounterSale $refundCounterSale,
    ): JsonResponse {
        $refund = $refundCounterSale->execute(
            user: $request->user(),
            sale: $inventoryMovement,
            quantity: $request->integer('quantity'),
            note: $request->validated('note'),
        );

        return response()->json([
            'data' => $refund->load('user:id,name'),
            'message' => 'Refund recorded.',
        ], 201);
    }
}
