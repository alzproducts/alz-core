# Product Profit Report API — Dashboard Contract

API contract for the staff dashboard's product profit report: profit per SKU for a range of order dates.

| Method | Path | Purpose |
|--------|------|---------|
| `GET` | `/api/reports/product-profit` | Per-SKU sales, cost, absorbed delivery and profit for orders placed in a date range, with totals |

- **Authentication**: a Supabase JWT for an approved user at the staff role tier or above, as for `GET /api/products`.
- **Rate limited**: `throttle:api`.

## Request

```
GET /api/reports/product-profit?from=2026-11-01&to=2026-11-30&payment_type=checkout&skus[]=1001&skus[]=1002
Authorization: Bearer <jwt>
```

| Parameter | Type | Default | Meaning |
|-----------|------|---------|---------|
| `from` | `Y-m-d` | required | First day of the range, inclusive |
| `to` | `Y-m-d` | required | Last day of the range, inclusive; not before `from` |
| `payment_type` | `checkout`, `account`, `all` | `all` | Orders of that payment type only; `all` applies no filter, so orders with no known payment type appear only under it |
| `include_absorbed_delivery_estimate` | `1`, `0`, `true`, `false` | `true` | When false, `absorbed_delivery_estimate` is `0.00` everywhere and takes nothing off `profit` |
| `skus[]` | list of strings | every SKU | Only these SKUs; absent or empty means every SKU |
| `page` | integer ≥ 1 | `1` | Page of SKU rows |
| `per_page` | integer 1–1000 | `500` | SKU rows per page |
| `sort_by` | `profit`, `net_sales`, `units`, `margin_pct`, `sku` | `profit` | Row order |
| `sort_direction` | `asc`, `desc` | `desc` | Applied to `sort_by`; ties break on `sku` ascending, and a null `margin_pct` sorts last in both directions |

Days are Europe/London calendar days of the order's placed time: an order placed at 23:30 UTC on 31 May 2026 (00:30 in London on 1 June) belongs to 1 June.

## Response

A successful request returns `200`:

```json
{
  "data": [
    {
      "sku": "1001",
      "title": "Example product",
      "orders": 4,
      "units": 6,
      "net_sales": "180.00",
      "cost": "72.00",
      "absorbed_delivery_estimate": "7.00",
      "profit": "101.00",
      "margin_pct": "56.11",
      "lines_without_cost": 0
    }
  ],
  "links": { "first": "…", "last": "…", "prev": null, "next": null },
  "meta": { "current_page": 1, "from": 1, "last_page": 1, "per_page": 500, "to": 1, "total": 1, "path": "…", "links": [] },
  "totals": {
    "orders": 4,
    "units": 6,
    "net_sales": "180.00",
    "cost": "72.00",
    "absorbed_delivery_estimate": "7.00",
    "profit": "101.00",
    "margin_pct": "56.11",
    "lines_without_cost": 0
  }
}
```

`links` and `meta` are the same pagination envelope as `GET /api/products`; `meta.total` counts SKU rows.

### Row fields

| Field | Type | Meaning |
|-------|------|---------|
| `sku` | string | ShopWired line SKU |
| `title` | string | Line title of the SKU's most recently placed matching line (the higher line id on a tie) |
| `orders` | integer | Distinct orders containing the SKU |
| `units` | integer | Quantity summed over the SKU's lines |
| `net_sales` | decimal string, 2dp | Line totals, net of VAT and already after discounts |
| `cost` | decimal string, 2dp | Unit cost × quantity over the lines that have a cost |
| `absorbed_delivery_estimate` | decimal string, 2dp | The SKU's share of free-delivery orders' estimated delivery cost |
| `profit` | decimal string, 2dp | `net_sales` − `cost` − `absorbed_delivery_estimate` |
| `margin_pct` | decimal string, 2dp, or null | `profit` / `net_sales` × 100; null when `net_sales` is `0.00` |
| `lines_without_cost` | integer | Lines with no cost, which add nothing to `cost` |

### Totals

`totals` covers every line the filters match, not only the current page, and is the same on every page. `orders` counts distinct orders, so an order holding several SKUs counts once; `margin_pct` comes from the summed `profit` and `net_sales`.

### Which lines count

- Orders that are cancelled or fully refunded are left out; part-refunded orders count at full value, unflagged.
- Adhoc Shipping Charge lines (SKUs `100324` and `1005688`) are delivery income, not products, and are left out.
- An order's absorbed delivery estimate is split across its counted lines by line total, or by quantity when its lines total zero.
- Money is net of VAT.

## Errors

Every error body uses the standard envelope (`error.type`, `error.message`).

| Status | `type` | When |
|--------|--------|------|
| 401 | `unauthorized` | Missing or invalid JWT |
| 403 | `forbidden` | Caller below the staff tier, or not approved |
| 422 | `validation_error` | A missing or malformed date, `to` before `from`, `per_page` over 1000, or an unknown `payment_type`, `sort_by` or `sort_direction` |
| 429 | `error` | Rate limit reached |
| 500 | `server_error` | Unexpected error |
| 503 | `service_unavailable` | Transient database outage |

Message text is for display only and may change.
