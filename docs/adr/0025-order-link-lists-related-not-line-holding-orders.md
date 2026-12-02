# 0025: The ShopWired–Linnworks order view lists related orders, not orders that hold the sale's lines

## Decision

`catalog.shopwired_linnworks_related_orders` lists every Linnworks order reached from a ShopWired order by reference or through Linnworks order relations (split, merge, resend, exchange). A listed order may hold none of that order's lines: a merged order can hold other orders' lines, and its split pieces may hold only another order's items. Consumers attribute a line only by line matching (SKU); `link_type` and `depth` narrow the candidates and never prove ownership.

## Rejected options

- A line-proven link, tracing each line through splits and merges to its source order: rejected because no synced Linnworks data carries line lineage; `linnworks.order_items.parent_item_id` is the composite parent in the same order, and line dates start fresh on each order.

## Revisit

If Linnworks is shown to keep an order line's RowId when a merge or split moves it, or exposes line-level relation data, a line-proven link becomes possible.
