# Products

An approved staff user lists catalog products page by page and opens one product's detail, all read from alz-core's own database.

## Sub-features

- `products-list` returns a paginated product list.
- `products-show` returns one product's detail by id.

## How to get to it (user POV)

- The dashboard's products screen calls `GET /api/products` (with paging and sort query parameters).
- Opening a product calls `GET /api/products/{productId}`.

## Driving it with verify

Preconditions:

- `up` printed `base_url=` and `doctor` exits 0.
- The seed's products slice is present: `.agents/skills/verify/verify db --evidence <dir> 'select count(*) from shopwired.products'` returns more than 0.

- **List.** Run `.agents/skills/verify/verify http --evidence <dir> GET /api/products`. Exit 0, `status=200`, and a non-empty `data` array of products.
- **Show.** Take the first `data[].id` from the list capture, then run `.agents/skills/verify/verify http --evidence <dir> GET /api/products/<id>`. Exit 0, `status=200`, and `data.id` equals that id.
- **Unknown id.** Run `.agents/skills/verify/verify http --evidence <dir> GET /api/products/999999999 --expect 404`. Exit 0 with `status=404`.
- **Proof.** The `http/` captures of each call, plus the `db` count.

## Gotchas

- ShopWired calls go to the run's vendor fake (`shopwired-fake`), which answers from the seeded rows and keeps no writes, except to product images ([product images](./product-images.md)). Drivable: `PUT /api/products/{id}`, `PUT /api/products/{id}/custom-fields`, `PUT /api/products/{id}/prices`, `POST /api/products/free-delivery` (queued: the fake's line appears once Horizon runs the job). A write's proof is its `http` status plus the fake's line in `logs/shopwired-fake/requests.log`.
- Linnworks calls go to its vendor fake (`linnworks-fake`) the same way, proved by its line in `logs/linnworks-fake/requests.log`. Drivable: `POST /api/products/{id}/refresh`, `POST /api/products/{id}/generate-variant-skus`, `PUT /api/products/cost-prices`, `PUT /api/products/inventory`, and `POST /api/products/refresh` (queued: both full syncs' lines appear once Horizon runs them).
- `POST /api/products/{id}/refresh` needs a product whose own or a variation's SKU is a Linnworks stock item (`linnworks.stock_items.item_number`); any other product returns 422.
- `generate-variant-skus` needs a variation without a SKU and a template SKU whose stock item has a default supplier.
- `GET /api/products/{id}/custom-fields` on stale custom-field data enqueues a ShopWired sync on the `low` queue and still returns an error; Horizon runs that job against the vendor fake.
- The run's data is synthetic: never compare ids, names or prices against production.
