# Product images

ShopWired's product image calls, as the verify run's vendor fake answers them, so the image pipeline can add, replace and remove shop images without reaching live ShopWired.

## Sub-features

- `images-list` returns the product's images, from `GET /products/{id}/images` and in the product itself.
- `images-add` puts a new image last, whatever `sortOrder` it is sent, and gives it a new ID.
- `images-update` sets the alt text and position, and ignores a new `image`.
- `images-delete` answers 204, then 404 on a repeat, while the list still shows the image for a minute.

## How to get to it (user POV)

- No screen calls it yet. The queued job `UpdateShopwiredProductImageJob` does, once an image has a shop copy.

## Driving it with verify

Preconditions: `php`, `curl`, `jq` and Docker on the host. No `up`: the script starts the fake by itself, beside a throwaway Postgres, and removes both.

```bash
.agents/skills/verify/features/product-images.sh
```

- Pass: exit 0, with an `ok` line for each call.

## Gotchas

- The fake keeps image writes in `/tmp/shopwired-fake-images.json` in its container, never in `shopwired.products`, and they last as long as the container.
- `DELETED_IMAGE_LISTED_SECONDS` sets how long a deleted image stays listed. Live ShopWired sometimes drops it at once and sometimes takes minutes.
- An added image's URL serves no file. A retry after a lost add call downloads that file, so it cannot be driven here; `UploadToShopWiredTest` covers it.
- What a delete does to variation image links in live ShopWired is untested, so the fake leaves them alone.
