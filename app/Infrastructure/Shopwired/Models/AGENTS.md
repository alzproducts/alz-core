# ShopWired Eloquent Models

- Child tables of `orders` carry `order_id` (uuid, FK with cascade delete) and `order_external_id` (int, indexed).
- Sync child tables by delete-all then insert-all, never upsert: line items have no stable unique ID.
- Delete by the parent's external ID, never its UUID; external IDs are stable across syncs.
- Use `MapperHelperTrait` for enum parsing with fallback logging.
