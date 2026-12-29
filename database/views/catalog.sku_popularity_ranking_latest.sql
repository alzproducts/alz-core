CREATE VIEW catalog.sku_popularity_ranking_latest AS
SELECT
    snapshot_date, algorithm_version, live_sku, parent_external_id, variation_external_id, title, is_active,
    calculated_sort_order, current_sort_order, main_qty, main_turnover, recent_qty, recent_turnover, main_qty_rank,
    main_turnover_rank, recent_qty_rank, recent_turnover_rank, main_score, recent_score, final_score, trend,
    created_at, updated_at
FROM catalog.sku_popularity_snapshots
WHERE snapshot_date = (SELECT MAX(snapshot_date) FROM catalog.sku_popularity_snapshots)
ORDER BY final_score DESC;

REVOKE ALL ON catalog.sku_popularity_ranking_latest FROM PUBLIC, anon, authenticated, service_role;
GRANT ALL ON catalog.sku_popularity_ranking_latest TO service_role;
GRANT SELECT, INSERT, UPDATE, DELETE ON catalog.sku_popularity_ranking_latest TO authenticated;
