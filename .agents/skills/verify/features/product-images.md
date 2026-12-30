# Product images

ShopWired's product image calls as the verify run's vendor fake answers them.

## Sub-features

- `images-list` returns the product's images, from `GET /products/{id}/images` and in the product itself.
- `images-add` puts a new image last, whatever `sortOrder` it is sent, and gives it a new ID.
- `images-update` sets the alt text and position, and ignores a new `image`.
- `images-delete` answers 204, then 404 on a repeat, while the list still shows the image for a minute.

## How to get to it (user POV)

- No screen calls it yet. Queued jobs do: `UpdateShopwiredProductImageJob` after `POST` or `PUT /api/products/{productId}/images`, `CleanupRemovedProductImageJob` after `DELETE`.

## Driving it with verify

Preconditions: `php`, `curl`, `jq` and Docker on the host. No `up`: the script starts its own fake and Postgres.

```bash
.agents/skills/verify/features/product-images.sh
```

- Pass: exit 0, with an `ok` line for each call.

## Gotchas

- Image writes stay in the fake's container (`/tmp/shopwired-fake-images.json`), never in `shopwired.products`.
- `DELETED_IMAGE_LISTED_SECONDS` sets how long a deleted image stays listed.
- An added image's URL serves no file. A retry after a lost add call downloads that file, so it cannot be driven here; `UploadToShopWiredTest` covers it.
- What a delete does to variation image links in live ShopWired is untested, so the fake leaves them alone.
