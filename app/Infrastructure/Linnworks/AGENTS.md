# Linnworks Infrastructure

- In tinker, resolve clients through their interface bindings (`app(InventoryClientInterface::class)`); direct instantiation fails.
- Use `Guid` internally, never raw strings.
- Keep array-based bulk API calls private and have the public single-item methods delegate to them.
- Parse responses with `LinnworksResponseParserTrait` and add `@var` annotations for PHPStan at each call.
- Generate a UUID v4 client-side for every new resource (StockItemId and similar).
- Strip `null` from write payloads with `array_filter`; Linnworks write endpoints reject it (`UpdateStockSupplierStatRequest::toArray()`).
- Linnworks docs are often wrong. The legacy `alz-connect` repo has working implementations in `legacy/src/Alz/ProductsA.php` (stock and inventory) and `legacy/src/Linnworks/LinnFactory.php` (HTTP transport); check them on a 400 Bad Request.
- Purchase-order write endpoints (code deleted as unwired, last present at `a4290b31`): `Create_PurchaseOrder_Initial`, `Add_PurchaseOrderItem`, `Change_PurchaseOrderStatus`, `Update_PurchaseOrderHeader`, `Add_PurchaseOrderNote` and `Delete_PurchaseOrder` take raw form params; the `*_PurchaseOrderExtendedProperty` endpoints and `Modify_AdditionalCost` take the JSON wrapper.
- Smoke-test Linnworks writes against the SKU from `config('shopwired.test_product')` without asking the user for one.
