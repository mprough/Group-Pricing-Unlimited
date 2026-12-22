-- Run once in the store database after installation, with pricing Off.
-- Add the store prefix to all four table names if needed.
-- Review zero values separately. Blanks could have been stored as zeros.
SELECT * FROM group_pricing_to_product WHERE products_price <= 0;

INSERT INTO gpu_prices (products_id, group_id, products_price)
SELECT old.products_id, old.group_id, ROUND(old.products_price, 4)
FROM group_pricing_to_product old
JOIN (
    SELECT products_id, group_id, MAX(group_pricing_to_product_id) AS newest
    FROM group_pricing_to_product
    GROUP BY products_id, group_id
) latest ON latest.newest = old.group_pricing_to_product_id
JOIN products p ON p.products_id = old.products_id
JOIN group_pricing g ON g.group_id = old.group_id
LEFT JOIN gpu_prices existing ON existing.products_id = old.products_id AND existing.group_id = old.group_id
WHERE existing.products_id IS NULL AND old.group_id > 0
  AND ROUND(old.products_price, 4) BETWEEN 0.0001 AND 99999999999.9999;
