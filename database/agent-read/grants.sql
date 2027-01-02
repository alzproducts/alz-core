-- Policy enforced by tests/Feature/Infrastructure/Database/AgentRead/AgentReadGrantsPolicyTest.php and, for routines,
-- tests/Feature/Infrastructure/Database/AgentRead/CatalogBetweenFunctionsAccessTest.php.

DO $$
DECLARE
    statement text;
BEGIN
    FOR statement IN
        WITH target AS (SELECT oid, rolname FROM pg_roles WHERE rolname = 'agent_readonly')
        SELECT format('REVOKE %I FROM %I', m.roleid::regrole::text, t.rolname)
        FROM pg_auth_members m, target t WHERE m.member = t.oid
        UNION
        SELECT format('REVOKE ALL ON DATABASE %I FROM %I', d.datname, t.rolname)
        FROM pg_database d, aclexplode(d.datacl) a, target t WHERE a.grantee = t.oid
        UNION
        SELECT format('REVOKE ALL ON SCHEMA %I FROM %I', n.nspname, t.rolname)
        FROM pg_namespace n, aclexplode(n.nspacl) a, target t WHERE a.grantee = t.oid
        UNION
        SELECT format('REVOKE ALL ON %s %s FROM %I', CASE c.relkind WHEN 'S' THEN 'SEQUENCE' ELSE 'TABLE' END, c.oid::regclass, t.rolname)
        FROM pg_class c, aclexplode(c.relacl) a, target t WHERE a.grantee = t.oid
        UNION
        SELECT format('REVOKE ALL (%I) ON TABLE %s FROM %I', at.attname, at.attrelid::regclass, t.rolname)
        FROM pg_attribute at, aclexplode(at.attacl) a, target t WHERE a.grantee = t.oid
        UNION
        SELECT format('REVOKE ALL ON ROUTINE %s FROM %I', p.oid::regprocedure, t.rolname)
        FROM pg_proc p, aclexplode(p.proacl) a, target t WHERE a.grantee = t.oid
        UNION
        SELECT format('REVOKE ALL ON TYPE %s FROM %I', ty.oid::regtype, t.rolname)
        FROM pg_type ty, aclexplode(ty.typacl) a, target t WHERE a.grantee = t.oid
    LOOP
        EXECUTE statement;
    END LOOP;
END
$$;

GRANT USAGE ON SCHEMA catalog, checkout, customer_service, linnworks, marketing, operations, quickbooks, reviews_io, shopwired TO agent_readonly;

-- Columns: beyond what the policy test name-matches, no refund label, discount name or customer-written free text
-- (reasons, property values, admin comments). Supplier business names and system-written error text stay readable.

GRANT SELECT (
    domain, buyer_class, order_count, total_inc_vat, average_order_inc_vat, first_order_on, last_order_on,
    order_count_last_12_months, total_inc_vat_last_12_months, median_days_between_orders, buyer_count, line_count,
    unit_count, distinct_product_count, top_product_sku, top_product_title
) ON TABLE catalog.business_domains_view TO agent_readonly;
GRANT SELECT (
    id, sku, supplier_id, supplier_name, old_cost_price, new_cost_price, changed_at
) ON TABLE catalog.cost_price_changes TO agent_readonly;
GRANT SELECT (
    algorithm_version, parent_external_id, sku, title, is_active, calculated_sort_order, current_sort_order,
    main_qty, main_turnover, recent_qty, recent_turnover, main_qty_rank, main_turnover_rank, recent_qty_rank,
    recent_turnover_rank, main_score, recent_score, final_score, trend, credit_tier
) ON TABLE catalog.credit_product_popularity_ranking TO agent_readonly;
GRANT SELECT (
    algorithm_version, main_period_interval, recent_period_interval, w_main, w_recent, w_qty, w_turnover, max_rank,
    tier_1_size, tier_2_size, is_active, created_at
) ON TABLE catalog.credit_product_popularity_ranking_config TO agent_readonly;
GRANT SELECT (
    snapshot_date, algorithm_version, parent_external_id, sku, title, is_active, calculated_sort_order,
    current_sort_order, main_qty, main_turnover, recent_qty, recent_turnover, main_qty_rank, main_turnover_rank,
    recent_qty_rank, recent_turnover_rank, main_score, recent_score, final_score, trend, credit_tier, created_at,
    updated_at
) ON TABLE catalog.credit_product_popularity_ranking_latest TO agent_readonly;
GRANT SELECT (
    snapshot_date, algorithm_version, parent_external_id, sku, title, is_active, calculated_sort_order,
    current_sort_order, main_qty, main_turnover, recent_qty, recent_turnover, main_qty_rank, main_turnover_rank,
    recent_qty_rank, recent_turnover_rank, main_score, recent_score, final_score, trend, credit_tier, created_at,
    updated_at
) ON TABLE catalog.credit_product_popularity_snapshots TO agent_readonly;
GRANT SELECT (
    id, custom_field_definition_id, tooltip, select_type, suggest_common_data, admin_only, field_validation_rule,
    created_at, updated_at
) ON TABLE catalog.custom_field_general_settings TO agent_readonly;
GRANT SELECT (
    id, custom_field_definition_id, stock_item_update_mode, created_at, updated_at
) ON TABLE catalog.custom_field_product_settings TO agent_readonly;
GRANT SELECT (
    id, external_id, is_trade, is_active, created_at, buyer_class
) ON TABLE catalog.customers_view TO agent_readonly;
GRANT SELECT (
    delivery_type, cost
) ON TABLE catalog.free_delivery_shipping_costs TO agent_readonly;
GRANT SELECT (
    product_external_id, inactive_since
) ON TABLE catalog.inactive_products TO agent_readonly;
GRANT SELECT (
    id, low_max_pct, standard_max_pct, updated_at
) ON TABLE catalog.margin_tier_thresholds TO agent_readonly;
GRANT SELECT (
    shopwired_order_line_id, unit_cost, cost_source
) ON TABLE catalog.order_line_costs TO agent_readonly;
GRANT SELECT (
    shopwired_order_line_id, order_external_id, placed_at, sku, title, quantity, net_sales, unit_cost, cost_source,
    absorbed_delivery_estimate, payment_type
) ON TABLE catalog.product_profit_lines TO agent_readonly;
GRANT SELECT (
    shopwired_order_line_id, order_external_id, placed_at, sku, title, quantity, net_sales, absorbed_delivery_estimate,
    payment_type
) ON TABLE catalog.product_profit_sale_lines TO agent_readonly;
GRANT SELECT (
    id, external_id, placed_at, total, status_id, status_name, status_type, status_sort_order, lifecycle_status,
    customer_id, payment_type, absorbed_delivery_estimate, buyer_class
) ON TABLE catalog.orders_view TO agent_readonly;
GRANT SELECT (
    id, sku, rrp, created_at, updated_at
) ON TABLE catalog.product_extra_data TO agent_readonly;
GRANT SELECT (
    id, product_image_id, version, storage_key, width, height, file_size, format, source, alt_text, quality_tier, created_at
) ON TABLE catalog.product_image_masters TO agent_readonly;
GRANT SELECT (
    id, product_image_id, shopwired_image_ids, variation_image_ids, created_at, updated_at
) ON TABLE catalog.product_image_removals TO agent_readonly;
GRANT SELECT (
    id, product_image_id, master_version, settings_version, width, height, known_shopwired_image_ids, attempted_at,
    shopwired_image_id, replaced_shopwired_image_id, image_layout, created_at, updated_at
) ON TABLE catalog.product_image_uploads TO agent_readonly;
GRANT SELECT (
    id, product_external_id, shopwired_image_id, shopwired_url, position, alt_text, shop_copy_key, shop_copy_width,
    shop_copy_height, shop_copy_file_size, shop_copy_settings_version, shop_copy_master_version, shop_copy_made_at,
    live_master_version, live_settings_version, upload_failure_reason, import_failed_at, last_associated_at, removed_at,
    removal_failure_reason, awaits_sync, pending_cleanup_at, checked_shopwired_image_id, checked_file_size, created_at,
    updated_at
) ON TABLE catalog.product_images TO agent_readonly;
GRANT SELECT (
    id, product_external_id, shopwired_image_id, shopwired_url, position, alt_text, upload_failure_reason,
    removal_failure_reason, created_at, quality_tier, width, height, source, is_waiting, is_on_product,
    has_uploaded_master, has_small_side, needs_work
) ON TABLE catalog.product_images_view TO agent_readonly;
GRANT SELECT (
    product_id, shape, fingerprint, body, built_at
) ON TABLE catalog.product_list_fragments TO agent_readonly;
GRANT SELECT (
    algorithm_version, parent_external_id, sku, title, is_active, calculated_sort_order, current_sort_order,
    main_qty, main_turnover, recent_qty, recent_turnover, main_qty_rank, main_turnover_rank, recent_qty_rank,
    recent_turnover_rank, main_score, recent_score, final_score, trend
) ON TABLE catalog.product_popularity_ranking TO agent_readonly;
GRANT SELECT (
    algorithm_version, main_period_interval, recent_period_interval, w_main, w_recent, w_qty, w_turnover, max_rank,
    is_active, created_at
) ON TABLE catalog.product_popularity_ranking_config TO agent_readonly;
GRANT SELECT (
    snapshot_date, algorithm_version, parent_external_id, sku, title, is_active, calculated_sort_order,
    current_sort_order, main_qty, main_turnover, recent_qty, recent_turnover, main_qty_rank, main_turnover_rank,
    recent_qty_rank, recent_turnover_rank, main_score, recent_score, final_score, trend, created_at, updated_at
) ON TABLE catalog.product_popularity_ranking_latest TO agent_readonly;
GRANT SELECT (
    snapshot_date, algorithm_version, parent_external_id, sku, title, is_active, calculated_sort_order,
    current_sort_order, main_qty, main_turnover, recent_qty, recent_turnover, main_qty_rank, main_turnover_rank,
    recent_qty_rank, recent_turnover_rank, main_score, recent_score, final_score, trend, created_at, updated_at
) ON TABLE catalog.product_popularity_snapshots TO agent_readonly;
GRANT SELECT (
    id, product_id, product_external_id, external_id, sku, stock, available_stock, physical_stock, weight, gtin,
    mpn, image_index, created_at, updated_at, raw_price, raw_sale_price, price, sale_price, is_on_sale,
    effective_price, cost_price, profit_margin, popularity_rank, popularity_max, default_supplier_name, stock_value,
    net_margin_single_unit, variation_title, parent_is_active, parent_has_free_delivery
) ON TABLE catalog.product_variations_view TO agent_readonly;
GRANT SELECT (
    id, external_id, sku, gtin, title, description, slug, url, price, sale_price, compare_price, stock,
    available_stock, physical_stock, is_active, vat_exclusive, vat_relief, weight, meta_title, meta_description,
    sort_order, shopwired_created_at, shopwired_updated_at, created_at, updated_at, is_on_sale, has_any_sale,
    effective_price, cost_price, profit_margin, has_free_delivery, popularity_rank, popularity_max,
    profit_margin_min, profit_margin_max, net_margin_single_unit_min, net_margin_single_unit_max,
    price_last_updated_at, cost_price_last_updated_at, displayed_price, displayed_effective_price,
    displayed_available_stock, displayed_profit_margin
) ON TABLE catalog.products_view TO agent_readonly;
GRANT SELECT (
    product_id
) ON TABLE catalog.products_with_changed_availability_filters TO agent_readonly;
GRANT SELECT (
    product_id
) ON TABLE catalog.products_with_changed_offers_filters TO agent_readonly;
GRANT SELECT (
    product_id, desired_filter_values
) ON TABLE catalog.products_with_changed_rating_filters TO agent_readonly;
GRANT SELECT (
    product_id, new_average, new_count
) ON TABLE catalog.products_with_changed_ratings TO agent_readonly;
GRANT SELECT (
    product_id
) ON TABLE catalog.products_with_changed_shipping_offers_filters TO agent_readonly;
GRANT SELECT (
    product_id
) ON TABLE catalog.products_with_changed_shipping_options_filters TO agent_readonly;
GRANT SELECT (
    product_id, desired_filter_values
) ON TABLE catalog.products_with_changed_vat_relief_filters TO agent_readonly;
GRANT SELECT (
    id, algorithm_version, category_weight, title_weight, popularity_weight, max_results, min_content_score,
    default_popularity, exclude_compare_list, is_active, created_at
) ON TABLE catalog.related_products_algorithm_params TO agent_readonly;
GRANT SELECT (
    shopwired_order_external_id, linnworks_order_id, link_type, depth, parent_linnworks_order_id
) ON TABLE catalog.shopwired_linnworks_related_orders TO agent_readonly;
GRANT SELECT (
    shopwired_order_line_id, despatch_unit_cost, stock_item_id
) ON TABLE catalog.shopwired_linnworks_order_lines TO agent_readonly;
GRANT SELECT (
    live_sku, map_sku
) ON TABLE catalog.sku_aliases TO agent_readonly;
GRANT SELECT (
    sku, stock_item_id
) ON TABLE catalog.sku_stock_items TO agent_readonly;
GRANT SELECT (
    algorithm_version, live_sku, parent_external_id, variation_external_id, title, is_active, calculated_sort_order,
    current_sort_order, main_qty, main_turnover, recent_qty, recent_turnover, main_qty_rank, main_turnover_rank,
    recent_qty_rank, recent_turnover_rank, main_score, recent_score, final_score, trend
) ON TABLE catalog.sku_popularity_ranking TO agent_readonly;
GRANT SELECT (
    algorithm_version, main_period_interval, recent_period_interval, w_main, w_recent, w_qty, w_turnover, max_rank,
    is_active, created_at
) ON TABLE catalog.sku_popularity_ranking_config TO agent_readonly;
GRANT SELECT (
    snapshot_date, algorithm_version, live_sku, parent_external_id, variation_external_id, title, is_active,
    calculated_sort_order, current_sort_order, main_qty, main_turnover, recent_qty, recent_turnover, main_qty_rank,
    main_turnover_rank, recent_qty_rank, recent_turnover_rank, main_score, recent_score, final_score, trend,
    created_at, updated_at
) ON TABLE catalog.sku_popularity_ranking_latest TO agent_readonly;
GRANT SELECT (
    snapshot_date, algorithm_version, live_sku, parent_external_id, variation_external_id, title, is_active,
    calculated_sort_order, current_sort_order, main_qty, main_turnover, recent_qty, recent_turnover, main_qty_rank,
    main_turnover_rank, recent_qty_rank, recent_turnover_rank, main_score, recent_score, final_score, trend,
    created_at, updated_at
) ON TABLE catalog.sku_popularity_snapshots TO agent_readonly;
GRANT SELECT (
    id, basket_total, shipping_method_id, delivery_date, created_at
) ON TABLE checkout.basket_snapshots TO agent_readonly;
GRANT SELECT (
    id, call_tracking_visit_id, ad_platform, status, external_id, error_message, attempts, created_at, updated_at,
    processing_started_at, completed_at, call_tracking_call_id, next_attempt_at
) ON TABLE customer_service.call_tracking_actions TO agent_readonly;
GRANT SELECT (
    id, tracking_number_dialled, call_status, created_at, updated_at
) ON TABLE customer_service.call_tracking_calls TO agent_readonly;
GRANT SELECT (
    id, active, sort_order, created_at, updated_at
) ON TABLE customer_service.call_tracking_numbers TO agent_readonly;
GRANT SELECT (
    id, counter, updated_at
) ON TABLE customer_service.call_tracking_rotation_counter TO agent_readonly;
GRANT SELECT (
    id, utm_source, utm_medium, utm_campaign, marketing_consent_granted, tracking_number_shown, created_at,
    last_seen_at
) ON TABLE customer_service.call_tracking_visits TO agent_readonly;
GRANT SELECT (
    id, contact_submission_id, action_type, status, error_message, attempts, created_at, updated_at,
    processing_started_at, completed_at, ad_platform, next_attempt_at, quote_value_net, quote_converted_at
) ON TABLE customer_service.contact_submission_actions TO agent_readonly;
GRANT SELECT (
    id, stock_item_id, source, sub_source, channel_sku, created_at, updated_at
) ON TABLE linnworks.channel_sku_links TO agent_readonly;
GRANT SELECT (
    id, pack_stock_item_id, component_stock_item_id, quantity, created_at, updated_at
) ON TABLE linnworks.composite_definitions TO agent_readonly;
GRANT SELECT (
    id, linnworks_order_id, row_id, name, type, create_date, last_update, created_at, updated_at
) ON TABLE linnworks.order_extended_properties TO agent_readonly;
GRANT SELECT (
    id, linnworks_order_id, row_id, parent_item_id, stock_item_id, stock_item_int_id, item_number, sku, item_source,
    title, category_id, category_name, quantity, price_per_unit, unit_cost, despatch_stock_unit_cost, discount,
    tax_rate, cost, cost_inc_tax, sales_tax, tax_cost_inclusive, discount_value, weight, barcode_number,
    channel_sku, channel_title, batch_number_scan_required, serial_number_scan_required, is_service, is_unlinked,
    added_date, created_at, updated_at
) ON TABLE linnworks.order_items TO agent_readonly;
GRANT SELECT (
    linnworks_order_id, row_id, stock_item_id, sku, channel_sku, item_number, quantity, despatch_unit_cost
) ON TABLE linnworks.order_item_costs TO agent_readonly;
GRANT SELECT (
    id, pk_refund_header_id, fk_order_id, created_date, last_actioned_date, num_order_id, order_source, order_sub_source,
    status, sub_status, actioned, amount, currency, channel_initiated, created_at, updated_at
) ON TABLE linnworks.order_refund_headers TO agent_readonly;
GRANT SELECT (
    id, pk_refund_row_id, fk_order_id, amount, fk_bank_id, fk_order_item_id, actioned, accounting_exported, create_date,
    refund_reference, cancellation_quantity, fk_order_item_return_id, action_date, refund_status, channel_reason_sec,
    retry_count, is_shipping_refund, is_additional_refund, is_channel_initiated, sub_status_tag, fk_refund_header_id,
    refunded_unit, internal, ignored_validation, reason_category, insufficient_refund_tag, insufficient_refund_note,
    header_actioned, created_at, updated_at
) ON TABLE linnworks.order_refunds TO agent_readonly;
GRANT SELECT (
    id, linnworks_relation_id, parent_linnworks_order_id, child_linnworks_order_id, link_type, created_at, updated_at
) ON TABLE linnworks.order_relations TO agent_readonly;
GRANT SELECT (
    id, pk_return_id, row_type, return_reference, fk_order_id, fk_order_item_row_id, channel_reason_sec, category,
    return_qty, fk_return_location_id, scrapped, scrap_qty, last_date, fk_new_order_id, fk_new_order_item_row_id,
    fk_new_stock_item_id, new_qty, pending_refund_amount, additional_cost, fk_refund_row_id, return_date, b_logical_delete,
    fk_order_item_batch_id, rma_header_id, status_header, status_tag, actioned, actioned_date, despatch_location_id,
    batch_inventory_id, last_state, binrack_override, created_at, updated_at
) ON TABLE linnworks.order_returns TO agent_readonly;
GRANT SELECT (
    id, linnworks_order_id, num_order_id, processed, last_updated, processed_on, paid_on, received_date, status,
    is_cancelled, hold_or_cancel, marker, is_parked, source, sub_source, despatch_by_date, fulfilment_location_id,
    location, total_charge, subtotal, tax, payment_method, payment_method_id, currency, postal_service_name, vendor,
    postage_cost, postage_cost_ex_tax, ship_country, bill_country, created_at, updated_at, customer_key
) ON TABLE linnworks.orders TO agent_readonly;
GRANT SELECT (
    id, linnworks_purchase_id, linnworks_additional_cost_item_id, additional_cost_type_id, sub_total_line_cost,
    tax_rate, tax, currency, conversion_rate, total_line_cost, allocation_locked,
    additional_cost_type_name, additional_cost_type_is_shipping_type, additional_cost_type_is_partial_allocation,
    print, allocation_method, created_at, updated_at
) ON TABLE linnworks.purchase_order_additional_costs TO agent_readonly;
GRANT SELECT (
    id, linnworks_purchase_id, linnworks_delivery_record_id, fk_purchase_item_id, fk_stock_location_id, unit_cost,
    delivered_quantity, created_date_time, created_at, updated_at
) ON TABLE linnworks.purchase_order_delivered_records TO agent_readonly;
GRANT SELECT (
    id, linnworks_purchase_id, row_id, property_name, property_value, added_date_time, created_at, updated_at
) ON TABLE linnworks.purchase_order_extended_properties TO agent_readonly;
GRANT SELECT (
    id, linnworks_purchase_id, linnworks_purchase_item_id, fk_stock_item_id, quantity, delivered, pack_quantity,
    pack_size, cost, tax, tax_rate, sort_order, created_at, updated_at
) ON TABLE linnworks.purchase_order_items TO agent_readonly;
GRANT SELECT (
    id, linnworks_purchase_id, linnworks_purchase_order_note_id, date_time, created_at, updated_at
) ON TABLE linnworks.purchase_order_notes TO agent_readonly;
GRANT SELECT (
    id, linnworks_purchase_id, fk_supplier_id, fk_location_id, external_invoice_number, status, locked, line_count,
    delivered_lines_count, currency, supplier_reference_number, unit_amount_tax_included_type, postage_paid,
    total_cost, tax_paid, shipping_tax_rate, conversion_rate, converted_shipping_cost, converted_shipping_tax,
    converted_other_cost, converted_other_tax, converted_grand_total, date_of_purchase, date_of_delivery,
    quoted_delivery_date, note_count, synced_at, created_at, updated_at
) ON TABLE linnworks.purchase_orders TO agent_readonly;
GRANT SELECT (
    id, stock_item_id, pk_row_id, property_name, property_value, property_type, created_at, updated_at
) ON TABLE linnworks.stock_item_extended_properties TO agent_readonly;
GRANT SELECT (
    id, stock_item_id, supplier_id, supplier_name, code, supplier_barcode, purchase_price, is_default, lead_time,
    supplier_currency, min_price, max_price, average_price, created_at, updated_at, average_lead_time,
    supplier_min_order_qty, supplier_pack_size
) ON TABLE linnworks.stock_item_suppliers TO agent_readonly;
GRANT SELECT (
    id, stock_item_id, item_number, item_title, barcode, quantity, available, in_order, due, minimum_level,
    purchase_price, retail_price, tax_rate, weight, weight_unit, height, width, depth, is_composite,
    linnworks_created_at, created_at, updated_at, category_id, category_name, jit, is_archived, is_logically_deleted
) ON TABLE linnworks.stock_items TO agent_readonly;
GRANT SELECT (
    id, pk_supplier_id, supplier_name, country, web_page, currency, created_at, updated_at
) ON TABLE linnworks.suppliers TO agent_readonly;
GRANT SELECT (
    id, platform, date, campaign_id, product_item_id, cost, clicks, impressions, created_at, updated_at
) ON TABLE marketing.ad_product_daily_spend TO agent_readonly;
GRANT SELECT (
    id, source_id, is_potential_quote, quoted_at, dismissed_at, created_at, updated_at
) ON TABLE marketing.potential_conversion_annotations TO agent_readonly;
GRANT SELECT (
    id, source, reason, customer_type, quantity, shopwired_customer_id, created_at, is_potential_quote, quoted_at,
    lead_status, quote_status, dismissed_at, has_ad_id, was_sent, stage
) ON TABLE marketing.potential_conversions_view TO agent_readonly;
GRANT SELECT (
    id, sku, base_price_gross, sale_price_gross, effective_price_gross, price_has_tax, effective_from, effective_to,
    created_at
) ON TABLE operations.price_periods TO agent_readonly;
GRANT SELECT (
    id, old_sku, new_sku, reason, status, error_message, created_at, completed_at
) ON TABLE operations.sku_changes TO agent_readonly;
GRANT SELECT (
    id, key, qbo_entity, qbo_ref_id, qbo_ref_name, realm_id, resolved_at, created_at, updated_at
) ON TABLE quickbooks.mappings TO agent_readonly;
GRANT SELECT (
    id, order_sync_id, trigger, run_id, reason_code, qbo_fault_code, qbo_fault_element, created_at
) ON TABLE quickbooks.order_sync_errors TO agent_readonly;
GRANT SELECT (
    id, trigger, force_retry, range_from, range_to, status, candidate_count, synced, already_synced, skipped,
    failed, not_attempted, open_jobs, job_failed, requested_at, started_at, finished_at
) ON TABLE quickbooks.order_sync_runs TO agent_readonly;
GRANT SELECT (
    external_id, order_placed_at, lifecycle_status, payment_method_raw, billing_country, delivery_country,
    shipping_method, shipping_total_net, shipping_vat_rate
) ON TABLE quickbooks.order_sync_source TO agent_readonly;
GRANT SELECT (
    id, realm_id, order_external_id, doc_type, status, qbo_txn_id, attempts, last_attempted_at, last_error_code,
    lease_expires_at, payload_hash, synced_at, created_at, updated_at
) ON TABLE quickbooks.order_syncs TO agent_readonly;
GRANT SELECT (
    id, sku, average_rating, num_ratings, created_at, updated_at
) ON TABLE reviews_io.product_ratings TO agent_readonly;
GRANT SELECT (
    id, external_id, shopwired_created_at, title, description, slug, url, active, featured, sort_order, meta_title,
    meta_description, meta_keywords, image_url, created_at, updated_at
) ON TABLE shopwired.brands TO agent_readonly;
GRANT SELECT (
    id, external_id, shopwired_created_at, title, description, description2, slug, url, active, featured,
    trade_only, sort_order, meta_title, meta_description, meta_keywords, meta_no_index, image_url, created_at,
    updated_at
) ON TABLE shopwired.categories TO agent_readonly;
GRANT SELECT (
    id, external_id, name, type, label, item_type, sort_order, created_at, updated_at
) ON TABLE shopwired.custom_field_definitions TO agent_readonly;
GRANT SELECT (
    id, external_id, is_trade, is_active, is_credit_enabled, accepts_marketing, shopwired_created_at, created_at,
    updated_at
) ON TABLE shopwired.customers TO agent_readonly;
GRANT SELECT (external_id, deleted_at) ON TABLE shopwired.deleted_orders TO agent_readonly;
GRANT SELECT (
    id, external_id, title, option_no, sort_order, created_at, updated_at
) ON TABLE shopwired.filter_groups TO agent_readonly;
GRANT SELECT (
    id, order_id, order_external_id, external_id, status_id, created_at_shopwired, created_at, updated_at
) ON TABLE shopwired.order_admin_comments TO agent_readonly;
GRANT SELECT (
    id, order_id, order_external_id, value, type, offer_id, created_at, updated_at
) ON TABLE shopwired.order_discounts TO agent_readonly;
GRANT SELECT (
    id, order_external_id, external_id, variation_hash, sku_override, created_at, updated_at
) ON TABLE shopwired.order_product_extra_data TO agent_readonly;
GRANT SELECT (
    id, order_id, order_external_id, external_id, title, sku, price, price_vat, total, total_vat, original_price,
    cost_price, quantity, vat_rate, created_at, updated_at, is_preorder, preorder_date, variation_hash
) ON TABLE shopwired.order_products TO agent_readonly;
GRANT SELECT (
    id, order_id, order_external_id, external_id, title, sku, price, price_vat, total, total_vat, original_price,
    cost_price, quantity, vat_rate, is_preorder, preorder_date, variation_hash, created_at, updated_at
) ON TABLE shopwired.order_products_resolved TO agent_readonly;
GRANT SELECT (
    id, order_id, order_external_id, external_id, value, created_at_shopwired, created_at, updated_at
) ON TABLE shopwired.order_refunds TO agent_readonly;
GRANT SELECT (
    id, external_id, total, sub_total_net, shipping_total_net, status_id, status_name, status_type,
    lifecycle_status, customer_id, customer_type, billing_country, delivery_country, shipping_method,
    shipping_charge_net, shipping_vat_rate, payment_method, marketing, has_vat_relief, order_placed_at, created_at,
    updated_at, status_sort_order, is_archived, is_anonymized, shipping_id, original_shipping_total_net,
    delivery_date, package_weight, tax_value, line_item_vat_calculation, billing_country_id, delivery_country_id,
    pre_order_status, payment_method_raw, customer_key
) ON TABLE shopwired.orders TO agent_readonly;
GRANT SELECT (
    id, external_id, total, sub_total_net, shipping_total_net, status_id, status_name, status_type,
    lifecycle_status, customer_id, customer_type, billing_country, delivery_country, shipping_method,
    shipping_charge_net, shipping_vat_rate, payment_method, marketing, has_vat_relief, order_placed_at, created_at,
    updated_at, status_sort_order, is_archived, is_anonymized, shipping_id, original_shipping_total_net,
    delivery_date, package_weight, tax_value, line_item_vat_calculation, billing_country_id, delivery_country_id,
    pre_order_status, payment_method_raw
) ON TABLE shopwired.orders_deduplicated TO agent_readonly;
GRANT SELECT (
    id, product_external_id, sale_reason, sale_start_date, sale_end_date, sale_ends_stock, created_at, updated_at
) ON TABLE shopwired.product_sale_settings TO agent_readonly;
GRANT SELECT (
    id, product_id, product_external_id, external_id, sku, price, cost_price, sale_price, stock, weight, gtin, mpn,
    image_index, created_at, updated_at
) ON TABLE shopwired.product_variations TO agent_readonly;
GRANT SELECT (
    id, external_id, sku, title, description, slug, url, price, cost_price, sale_price, compare_price, stock,
    is_active, vat_exclusive, vat_relief, weight, meta_title, meta_description, gtin, shopwired_created_at,
    shopwired_updated_at, created_at, updated_at, sort_order
) ON TABLE shopwired.products TO agent_readonly;
GRANT SELECT (sku, unconfirmed_since, attempts, refusals) ON TABLE shopwired.unconfirmed_stock_pushes TO agent_readonly;
GRANT SELECT (
    id, subject_id, topic, webhook_id, event_time, created_at, updated_at
) ON TABLE shopwired.webhook_events TO agent_readonly;

GRANT EXECUTE ON FUNCTION catalog.shopwired_linnworks_related_orders_between(timestamptz, timestamptz) TO agent_readonly;
GRANT EXECUTE ON FUNCTION catalog.shopwired_linnworks_order_lines_between(timestamptz, timestamptz) TO agent_readonly;
GRANT EXECUTE ON FUNCTION catalog.shopwired_linnworks_order_line_items_between(timestamptz, timestamptz) TO agent_readonly;
GRANT EXECUTE ON FUNCTION catalog.shopwired_linnworks_despatch_costs_between(timestamptz, timestamptz) TO agent_readonly;
GRANT EXECUTE ON FUNCTION catalog.order_line_costs_between(timestamptz, timestamptz) TO agent_readonly;
GRANT EXECUTE ON FUNCTION catalog.product_profit_line_adjustments_between(timestamptz, timestamptz) TO agent_readonly;
GRANT EXECUTE ON FUNCTION catalog.product_profit_exceptions_between(timestamptz, timestamptz) TO agent_readonly;
GRANT EXECUTE ON FUNCTION catalog.product_profit_lines_between(timestamptz, timestamptz) TO agent_readonly;
GRANT EXECUTE ON FUNCTION catalog.product_ad_spend_between(date, date, text[], bigint[]) TO agent_readonly;
GRANT EXECUTE ON FUNCTION catalog.product_profit_entries_between(timestamptz, timestamptz, date, date, text, boolean, text[], text[], bigint[]) TO agent_readonly;
GRANT EXECUTE ON FUNCTION catalog.product_profit_report(timestamptz, timestamptz, date, date, text, boolean, text[], text[], bigint[], text, text, bigint, bigint) TO agent_readonly;
GRANT EXECUTE ON FUNCTION catalog.product_profit_report_by_product(timestamptz, timestamptz, date, date, text, boolean, text[], text[], bigint[], text, text, bigint, bigint) TO agent_readonly;
GRANT EXECUTE ON FUNCTION catalog.buyer_class_for_email(text) TO agent_readonly;
GRANT EXECUTE ON FUNCTION catalog.ads_exclude_decisions(date, date, date, bigint, numeric, bigint, text[]) TO agent_readonly;

GRANT SELECT (options, parent_main_category_ids) ON TABLE catalog.product_variations_view TO agent_readonly;
GRANT SELECT (category_ids, images, custom_fields, filters, main_category_ids) ON TABLE catalog.products_view TO agent_readonly;
GRANT SELECT (desired_filter_values) ON TABLE catalog.products_with_changed_availability_filters TO agent_readonly;
GRANT SELECT (desired_filter_values) ON TABLE catalog.products_with_changed_offers_filters TO agent_readonly;
GRANT SELECT (desired_filter_values) ON TABLE catalog.products_with_changed_shipping_offers_filters TO agent_readonly;
GRANT SELECT (desired_filter_values) ON TABLE catalog.products_with_changed_shipping_options_filters TO agent_readonly;
GRANT SELECT (custom_fields) ON TABLE shopwired.brands TO agent_readonly;
GRANT SELECT (parent_ids, custom_fields) ON TABLE shopwired.categories TO agent_readonly;
GRANT SELECT (allowed_values) ON TABLE shopwired.custom_field_definitions TO agent_readonly;
GRANT SELECT (options) ON TABLE shopwired.product_variations TO agent_readonly;
GRANT SELECT (category_ids, images, custom_fields, filters) ON TABLE shopwired.products TO agent_readonly;
