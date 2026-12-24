-- Manual-only MySQL PoC for composite Owner-scoped foreign keys.
-- Provision an EMPTY disposable schema whose name starts with
-- senvara_integrity_poc_ before running this file. Never use --force.
-- This file creates persistent poc_* tables and does not drop anything.

SET @poc_schema_is_safe = DATABASE() LIKE 'senvara_integrity_poc\_%'
    AND DATABASE() <> 'senvara_db'
    AND DATABASE() IS NOT NULL
    AND NOT EXISTS (
        SELECT 1
        FROM information_schema.tables
        WHERE table_schema = DATABASE()
          AND table_name LIKE 'poc\_%'
    );
SET @poc_guard_sql = IF(
    @poc_schema_is_safe,
    'SELECT 1',
    'THIS_DATABASE_IS_NOT_AN_APPROVED_DISPOSABLE_POC_SCHEMA'
);
PREPARE poc_database_guard FROM @poc_guard_sql;
EXECUTE poc_database_guard;
DEALLOCATE PREPARE poc_database_guard;

CREATE TABLE poc_categories (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    UNIQUE KEY poc_categories_owner_id_unique (user_id, id)
) ENGINE=InnoDB;

CREATE TABLE poc_products (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    category_id BIGINT UNSIGNED NULL,
    UNIQUE KEY poc_products_owner_id_unique (user_id, id),
    KEY poc_products_owner_category_index (user_id, category_id),
    CONSTRAINT poc_products_category_owner_fk
        FOREIGN KEY (user_id, category_id)
        REFERENCES poc_categories (user_id, id)
        ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE poc_sales (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    UNIQUE KEY poc_sales_owner_id_unique (user_id, id)
) ENGINE=InnoDB;

CREATE TABLE poc_sale_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    sale_id BIGINT UNSIGNED NOT NULL,
    product_id BIGINT UNSIGNED NULL,
    KEY poc_sale_items_owner_sale_index (user_id, sale_id),
    KEY poc_sale_items_owner_product_index (user_id, product_id),
    CONSTRAINT poc_sale_items_sale_owner_fk
        FOREIGN KEY (user_id, sale_id)
        REFERENCES poc_sales (user_id, id)
        ON DELETE CASCADE,
    CONSTRAINT poc_sale_items_product_owner_fk
        FOREIGN KEY (user_id, product_id)
        REFERENCES poc_products (user_id, id)
        ON DELETE RESTRICT
) ENGINE=InnoDB;

INSERT INTO poc_categories (user_id) VALUES (1), (2);
INSERT INTO poc_products (user_id, category_id) VALUES (1, 1), (2, 2);
INSERT INTO poc_sales (user_id) VALUES (1), (2);

DELIMITER //
CREATE PROCEDURE poc_expect_fk_error(IN p_sql TEXT)
BEGIN
    DECLARE v_fk_error BOOLEAN DEFAULT FALSE;

    SET @poc_statement_sql = p_sql;
    PREPARE poc_statement FROM @poc_statement_sql;

    BEGIN
        DECLARE CONTINUE HANDLER FOR 1451, 1452
            SET v_fk_error = TRUE;
        DECLARE EXIT HANDLER FOR SQLEXCEPTION
        BEGIN
            DEALLOCATE PREPARE poc_statement;
            RESIGNAL;
        END;

        EXECUTE poc_statement;
    END;

    DEALLOCATE PREPARE poc_statement;

    IF NOT v_fk_error THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Expected a foreign-key integrity violation.';
    END IF;
END//
DELIMITER ;

CALL poc_expect_fk_error(
    'INSERT INTO poc_products (user_id, category_id) VALUES (1, 2)'
);
CALL poc_expect_fk_error(
    'INSERT INTO poc_sale_items (user_id, sale_id, product_id) VALUES (1, 2, 1)'
);
CALL poc_expect_fk_error(
    'INSERT INTO poc_sale_items (user_id, sale_id, product_id) VALUES (1, 1, 2)'
);

-- A nullable product_id preserves the sale-item row and its snapshot columns
-- in the application schema. This minimal PoC verifies nullable composite FK.
INSERT INTO poc_sale_items (user_id, sale_id, product_id) VALUES (1, 1, NULL);

-- Product deletion is RESTRICTed until the application explicitly detaches
-- sale items; detaching then deleting the product must succeed.
INSERT INTO poc_sale_items (user_id, sale_id, product_id) VALUES (1, 1, 1);
CALL poc_expect_fk_error('DELETE FROM poc_products WHERE id = 1');
UPDATE poc_sale_items SET product_id = NULL WHERE user_id = 1 AND product_id = 1;
DELETE FROM poc_products WHERE id = 1;

-- Deleting a sale cascades its items. Confirm the item count becomes zero.
DELETE FROM poc_sales WHERE id = 1;
SELECT COUNT(*) AS remaining_owner_1_sale_items
FROM poc_sale_items
WHERE user_id = 1;

-- Manual cleanup is intentionally omitted. Recreate/drop the disposable
-- schema only through the operator's approved database provisioning process.
