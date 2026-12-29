---
paths:
  - '{app/Actions/Inventory/**,app/Http/Controllers/Api/Admin/InventoryController.php,resources/js/pages/admin/inventory/**}'
---

# Inventory

## Keep product variants as the inventory source of truth
Manual receipts and counter sales must go through RecordInventoryMovement. Lock the ProductVariant row, update stock_quantity, and create the InventoryMovement ledger entry in one database transaction. Sales may only consume stock_quantity minus reserved_quantity.

## Refund counter sales through RefundCounterSale
Refunds are admin only and always reference the original sale. In one transaction, lock the ProductVariant then the sale, restock, raise the sale's refunded_quantity, and create a refunded ledger entry at the price paid. Sales totals use quantity minus refunded_quantity, so a refund counts against the day of the original sale.
