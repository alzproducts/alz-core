# Linnworks Infrastructure

## Tinker Usage

```php
// Use interface bindings (direct class instantiation fails)
$client = app(InventoryClientInterface::class);
```

## Client Patterns

**Type Safety:**
- Use `Guid` value objects internally (not raw strings)
- Public interface methods accept `Guid|Sku` for flexibility
- Private/internal methods use `Guid` only

**Bulk vs Single Operations:**
- Private methods for array-based API endpoints: `deleteInventoryItems(array $stockItemIds)`
- Public methods for single-item operations: `deleteInventoryItem(Guid $stockItemId)`
- Public delegates to private, enabling future bulk exposure if needed

**Response Parsing:**
- Use `LinnworksResponseParserTrait` for consistent parsing
- `parseWrappedArrayToDomain()` / `parseDirectArrayToDomain()` for collections
- `parseSingleToDomain()` for single objects
- Always use `@var` annotations for PHPStan when calling trait methods

**ID Generation:**
- Linnworks requires UUIDs for new resources (StockItemId, etc.) — generate UUID v4 client-side before API call

## API Format Reference

**Linnworks docs are often wrong.** The legacy `alz-connect` project has working implementations.

**Legacy location:** `legacy/src/` in a local checkout of the `alz-connect` repo
- `Alz/ProductsA.php` - Stock/inventory endpoints
- `Linnworks/LinnFactory.php` - HTTP transport

## Request Formats

Linnworks uses inconsistent formats across endpoints:

| Format | Transport Method | Example |
|--------|------------------|---------|
| JSON wrapper | `post()` | `request={JSON}` |
| Raw form params | `postFormParams()` | `key=val&arr=["json"]` |
| JSON body (GET-like reads) | `postJson()` | `Content-Type: application/json` |

Purchase-order write endpoints (`/api/PurchaseOrder/*`, verified working; code deleted as unwired, last present at `a4290b31`):

| Format | Endpoints |
|--------|-----------|
| Raw form params | `Create_PurchaseOrder_Initial`, `Add_PurchaseOrderItem`, `Change_PurchaseOrderStatus`, `Update_PurchaseOrderHeader`, `Add_PurchaseOrderNote`, `Delete_PurchaseOrder` |
| JSON wrapper | `Add_PurchaseOrderExtendedProperty`, `Update_PurchaseOrderExtendedProperty`, `Delete_PurchaseOrderExtendedProperty`, `Modify_AdditionalCost` |

**When 400 Bad Request**: Check legacy project for correct format.

**Null values**: Linnworks write endpoints (Update/Create) reject `null` in payloads — filter them out with `array_filter`. See `UpdateStockSupplierStatRequest::toArray()` and legacy `AbstractStockItemSupplierStat::extract()`.

## Test Product

Canonical safe product for manual API calls during development: `config('shopwired.test_product')` — defined in `config/shopwired.php`. Returns `product_id` and `sku`. Use this SKU for smoke-testing any Linnworks write endpoint (inventory updates, cost prices, etc.) without asking the user to supply one.

## Known Quirks

- `ProperyName` typo in Extended Properties response (missing 't')
- `ItemExtendedProperties` vs `ExtendedProperties` varies by endpoint
- Default location ID: `00000000-0000-0000-0000-000000000000`
- Inventory field updates split across two endpoints by field scope (and they use **different param casing**):
  - `/api/Inventory/UpdateInventoryItemLocationField` — **camelCase** (`inventoryItemId`, `fieldName`, `fieldValue`, `locationId`). Location-scoped fields: `MinimumLevel`, `JIT`, `BinRack`.
  - `/api/Inventory/UpdateInventoryItemField` — **PascalCase** (`InventoryItemId`, `FieldName`, `FieldValue`). Item-level fields: `Title`, `Category`, `Barcode`, `Weight`, `RetailPrice`, `PurchasePrice`. Each rejects the other scope's fields with mirrored "field requiring location" / "field requiring operationPlace" errors.
