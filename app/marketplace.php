<?php
declare(strict_types=1);

/*
 * Marketplace administration workspace.
 * Tables are created additively so existing website content/categories remain untouched.
 */
$isMarketplaceAdmin = (($admin['role'] ?? '') === 'system_admin');

$pdo->exec("CREATE TABLE IF NOT EXISTS marketplace_categories (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 parent_id BIGINT UNSIGNED NULL,
 icon VARCHAR(120) NOT NULL DEFAULT 'tabler:category',
 name VARCHAR(140) NOT NULL UNIQUE,
 description TEXT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_marketplace_category_parent(parent_id),
 CONSTRAINT fk_marketplace_category_parent FOREIGN KEY (parent_id) REFERENCES marketplace_categories(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$marketplaceCategoryColumns = $pdo->query("SHOW COLUMNS FROM marketplace_categories");
$marketplaceCategoryColumnNames = array_column($marketplaceCategoryColumns->fetchAll(PDO::FETCH_ASSOC), 'Field');
if (!in_array('parent_id', $marketplaceCategoryColumnNames, true)) {
    $pdo->exec("ALTER TABLE marketplace_categories ADD COLUMN parent_id BIGINT UNSIGNED NULL AFTER id");
    $pdo->exec("ALTER TABLE marketplace_categories ADD INDEX idx_marketplace_category_parent(parent_id)");
    $pdo->exec("ALTER TABLE marketplace_categories ADD CONSTRAINT fk_marketplace_category_parent FOREIGN KEY (parent_id) REFERENCES marketplace_categories(id) ON DELETE RESTRICT");
}
if (!in_array('icon', $marketplaceCategoryColumnNames, true)) {
    $pdo->exec("ALTER TABLE marketplace_categories ADD COLUMN icon VARCHAR(120) NOT NULL DEFAULT 'tabler:category' AFTER parent_id");
}
$pdo->exec("CREATE TABLE IF NOT EXISTS marketplace_products (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 category_id BIGINT UNSIGNED NULL,
 subcategory_id BIGINT UNSIGNED NULL,
 product_name VARCHAR(220) NOT NULL,
 product_code VARCHAR(100) NULL,
 manufacturer VARCHAR(180) NULL,
 supply_chain_entity VARCHAR(180) NULL,
 country_of_origin VARCHAR(120) NULL,
 brand VARCHAR(140) NULL,
 model VARCHAR(140) NULL,
 description TEXT NULL,
 photo_path VARCHAR(500) NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_marketplace_product_category FOREIGN KEY (category_id) REFERENCES marketplace_categories(id) ON DELETE RESTRICT,
 INDEX idx_marketplace_product_category(category_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$pdo->exec("ALTER TABLE marketplace_products MODIFY category_id BIGINT UNSIGNED NULL");
$marketplaceSubcategoryColumn = $pdo->query("SHOW COLUMNS FROM marketplace_products LIKE 'subcategory_id'");
if (!$marketplaceSubcategoryColumn->fetch(PDO::FETCH_ASSOC)) $pdo->exec("ALTER TABLE marketplace_products ADD COLUMN subcategory_id BIGINT UNSIGNED NULL AFTER category_id");
// Use metadata checks instead of ALTER TABLE ... ADD COLUMN IF NOT EXISTS,
// which is not supported by several MySQL/MariaDB versions bundled with Laragon.
$marketplaceProductColumns = [
    'product_code' => "VARCHAR(100) NULL AFTER product_name",
    'barcode_value' => "VARCHAR(40) NULL AFTER product_code",
    'manufacturer' => "VARCHAR(180) NULL AFTER model",
    'supply_chain_entity' => "VARCHAR(180) NULL AFTER manufacturer",
    'country_of_origin' => "VARCHAR(120) NULL AFTER supply_chain_entity",
    'uom' => "VARCHAR(40) NULL AFTER country_of_origin",
    'retail_price' => "DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER uom",
    'vat_rate' => "DECIMAL(7,3) NOT NULL DEFAULT 0 AFTER retail_price",
    'percentage_tax_rate' => "DECIMAL(7,3) NOT NULL DEFAULT 0 AFTER vat_rate",
    'weight_unit' => "VARCHAR(24) NULL AFTER weight",
    'length' => "DECIMAL(14,3) NULL AFTER height",
    'width' => "DECIMAL(14,3) NULL AFTER length",
    'dimension_unit' => "VARCHAR(24) NULL AFTER width",
    'income_tax_rate' => "DECIMAL(7,3) NOT NULL DEFAULT 0 AFTER vat_rate",
    'withholding_tax_rate' => "DECIMAL(7,3) NOT NULL DEFAULT 0 AFTER income_tax_rate",
    'other_tax_rate' => "DECIMAL(7,3) NOT NULL DEFAULT 0 AFTER withholding_tax_rate",
    'discount_type' => "VARCHAR(12) NOT NULL DEFAULT 'none' AFTER other_tax_rate",
    'discount_value' => "DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER discount_type",
    'selling_price' => "DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER discount_value",
    'batch_number' => "VARCHAR(100) NULL AFTER selling_price",
    'weight' => "DECIMAL(14,3) NULL AFTER batch_number",
    'height' => "DECIMAL(14,3) NULL AFTER weight",
    'depth' => "DECIMAL(14,3) NULL AFTER height",
    'product_status' => "VARCHAR(20) NOT NULL DEFAULT 'Active' AFTER depth",
];
foreach ($marketplaceProductColumns as $columnName => $columnDefinition) {
    $columnCheck = $pdo->query("SHOW COLUMNS FROM marketplace_products LIKE " . $pdo->quote($columnName));
    if (!$columnCheck->fetch(PDO::FETCH_ASSOC)) {
        $pdo->exec("ALTER TABLE marketplace_products ADD COLUMN " . $columnName . " " . $columnDefinition);
    }
}
$productSellerColumn = $pdo->query("SHOW COLUMNS FROM marketplace_products LIKE 'seller_account_id'");
if (!$productSellerColumn->fetch(PDO::FETCH_ASSOC)) {
    $pdo->exec("ALTER TABLE marketplace_products ADD COLUMN seller_account_id BIGINT UNSIGNED NULL AFTER subcategory_id");
    $pdo->exec("ALTER TABLE marketplace_products ADD INDEX idx_marketplace_product_seller(seller_account_id)");
}
$pdo->exec("CREATE TABLE IF NOT EXISTS marketplace_product_photos (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, product_id BIGINT UNSIGNED NOT NULL,
 photo_path VARCHAR(500) NOT NULL, sort_order TINYINT UNSIGNED NOT NULL DEFAULT 0,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_marketplace_product_photo_product FOREIGN KEY (product_id) REFERENCES marketplace_products(id) ON DELETE CASCADE,
 INDEX idx_marketplace_product_photos_product(product_id,sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE IF NOT EXISTS marketplace_product_tags (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, product_id BIGINT UNSIGNED NOT NULL,
 tag_type VARCHAR(20) NOT NULL, tag_value VARCHAR(140) NOT NULL, photo_path VARCHAR(500) NULL,
 sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_marketplace_product_tag_product FOREIGN KEY (product_id) REFERENCES marketplace_products(id) ON DELETE CASCADE,
 UNIQUE KEY uq_marketplace_product_tag(product_id,tag_type,tag_value),
 INDEX idx_marketplace_product_tags_product(product_id,tag_type,sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$productCodeIndex = $pdo->query("SHOW INDEX FROM marketplace_products WHERE Key_name = 'uq_marketplace_product_code'")->fetch(PDO::FETCH_ASSOC);
if (!$productCodeIndex) $pdo->exec("ALTER TABLE marketplace_products ADD UNIQUE KEY uq_marketplace_product_code (product_code)");
$productBarcodeIndex = $pdo->query("SHOW INDEX FROM marketplace_products WHERE Key_name = 'uq_marketplace_product_barcode'")->fetch(PDO::FETCH_ASSOC);
if (!$productBarcodeIndex) $pdo->exec("ALTER TABLE marketplace_products ADD UNIQUE KEY uq_marketplace_product_barcode (barcode_value)");
$pdo->exec("CREATE TABLE IF NOT EXISTS marketplace_inventory (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 product_id BIGINT UNSIGNED NOT NULL,
 sku VARCHAR(100) NOT NULL UNIQUE,
 stock_on_hand DECIMAL(14,2) NOT NULL DEFAULT 0,
 sold INT UNSIGNED NOT NULL DEFAULT 0,
 tax_rate DECIMAL(7,3) NOT NULL DEFAULT 0,
 unit_price DECIMAL(14,2) NOT NULL DEFAULT 0,
 retail_price DECIMAL(14,2) NOT NULL DEFAULT 0,
 latest_loaded DATETIME NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_marketplace_inventory_product FOREIGN KEY (product_id) REFERENCES marketplace_products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$stockQuantityColumn = $pdo->query("SHOW COLUMNS FROM marketplace_inventory LIKE 'stock_on_hand'")->fetch(PDO::FETCH_ASSOC);
if ($stockQuantityColumn && stripos((string)$stockQuantityColumn['Type'], 'decimal') !== 0) {
    $pdo->exec("ALTER TABLE marketplace_inventory MODIFY stock_on_hand DECIMAL(14,2) NOT NULL DEFAULT 0");
}
$marketplaceInventoryColumns = [
    'batch_number' => "VARCHAR(100) NULL AFTER sku",
    'added_quantity' => "DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER batch_number",
    'supply_chain_type' => "VARCHAR(40) NULL AFTER batch_number",
    'selling_price' => "DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER retail_price",
    'stock_value' => "DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER selling_price",
    'vat_rate' => "DECIMAL(7,3) NOT NULL DEFAULT 0 AFTER tax_rate",
    'percentage_tax_rate' => "DECIMAL(7,3) NOT NULL DEFAULT 0 AFTER vat_rate",
    'income_tax_rate' => "DECIMAL(7,3) NOT NULL DEFAULT 0 AFTER percentage_tax_rate",
    'withholding_tax_rate' => "DECIMAL(7,3) NOT NULL DEFAULT 0 AFTER income_tax_rate",
    'other_tax_rate' => "DECIMAL(7,3) NOT NULL DEFAULT 0 AFTER withholding_tax_rate",
    'status' => "VARCHAR(30) NOT NULL DEFAULT 'Low Stock' AFTER selling_price",
    'storage_location' => "VARCHAR(180) NULL AFTER status",
    'reorder_point' => "DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER storage_location",
    'reorder_quantity' => "DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER reorder_point",
    'average_daily_usage' => "DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER reorder_quantity",
    'max_daily_usage' => "DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER average_daily_usage",
    'average_lead_time' => "DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER max_daily_usage",
    'max_lead_time' => "DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER average_lead_time",
    'safety_stock_level' => "DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER max_lead_time",
    'target_stock_level' => "DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER safety_stock_level",
    'on_order_stock' => "DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER target_stock_level",
    'backorders' => "DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER on_order_stock",
    'expiration_date' => "DATE NULL AFTER backorders",
    'stock_status' => "VARCHAR(30) NOT NULL DEFAULT 'Available' AFTER expiration_date",
    'last_updated_details' => "TEXT NULL AFTER stock_status",
];
foreach ($marketplaceInventoryColumns as $columnName => $columnDefinition) {
    $columnCheck = $pdo->query("SHOW COLUMNS FROM marketplace_inventory LIKE " . $pdo->quote($columnName));
    if (!$columnCheck->fetch(PDO::FETCH_ASSOC)) {
        $pdo->exec("ALTER TABLE marketplace_inventory ADD COLUMN " . $columnName . " " . $columnDefinition);
    }
}
$pdo->exec("UPDATE marketplace_inventory SET batch_number=sku WHERE batch_number IS NULL OR batch_number=''");
/* Exact sellable combinations are stored independently from the product record. */
$pdo->exec("CREATE TABLE IF NOT EXISTS marketplace_product_variations (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 product_id BIGINT UNSIGNED NOT NULL,
 variation_label VARCHAR(700) NOT NULL,
 attributes_json JSON NOT NULL,
 photo_path VARCHAR(500) NULL,
 sort_order INT UNSIGNED NOT NULL DEFAULT 0,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 INDEX idx_marketplace_variation_product (product_id),
 CONSTRAINT fk_marketplace_variation_product FOREIGN KEY (product_id) REFERENCES marketplace_products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
/* Upgrade databases where the variation table existed before photo support was added. */
if (!$pdo->query("SHOW COLUMNS FROM marketplace_product_variations LIKE 'photo_path'")->fetch(PDO::FETCH_ASSOC)) {
    $pdo->exec("ALTER TABLE marketplace_product_variations ADD COLUMN photo_path VARCHAR(500) NULL AFTER attributes_json");
}
if (!$pdo->query("SHOW COLUMNS FROM marketplace_inventory LIKE 'variation_id'")->fetch(PDO::FETCH_ASSOC)) $pdo->exec("ALTER TABLE marketplace_inventory ADD COLUMN variation_id BIGINT UNSIGNED NULL AFTER product_id");
if (!$pdo->query("SHOW INDEX FROM marketplace_inventory WHERE Key_name='idx_marketplace_inventory_product_support'")->fetch(PDO::FETCH_ASSOC)) $pdo->exec("ALTER TABLE marketplace_inventory ADD INDEX idx_marketplace_inventory_product_support(product_id)");
if (!$pdo->query("SHOW INDEX FROM marketplace_inventory WHERE Key_name='idx_marketplace_inventory_variation'")->fetch(PDO::FETCH_ASSOC)) $pdo->exec("ALTER TABLE marketplace_inventory ADD INDEX idx_marketplace_inventory_variation(variation_id)");
/* Preserve existing product-level stock by assigning it to the first defined variation. */
$pdo->exec("UPDATE marketplace_inventory i INNER JOIN (SELECT product_id,MIN(id) AS variation_id FROM marketplace_product_variations GROUP BY product_id) v ON v.product_id=i.product_id SET i.variation_id=v.variation_id WHERE i.variation_id IS NULL");

$productUniqueIndex = $pdo->query("SHOW INDEX FROM marketplace_inventory WHERE Key_name='product_id' AND Non_unique=0")->fetch(PDO::FETCH_ASSOC);
if ($productUniqueIndex) $pdo->exec("ALTER TABLE marketplace_inventory DROP INDEX product_id");

// Convert all pre-existing percentage-point tax values to decimal fractions exactly once.
$pdo->exec("CREATE TABLE IF NOT EXISTS marketplace_schema_migrations (migration_key VARCHAR(120) NOT NULL PRIMARY KEY, applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
// Remove untouched placeholder inventory rows created by the previous auto-create behavior.
// This cleanup is intentionally idempotent and does not depend on a migration marker:
// the batch_number normalization above may already have copied the generated SKU into batch_number.
$pdo->exec("DELETE FROM marketplace_inventory
    WHERE sku=CONCAT('INV-PROD-',product_id)
      AND (batch_number IS NULL OR batch_number='' OR batch_number=sku)
      AND (supply_chain_type IS NULL OR supply_chain_type='')
      AND stock_on_hand=0 AND sold=0 AND tax_rate=0
      AND vat_rate=0 AND percentage_tax_rate=0 AND income_tax_rate=0
      AND withholding_tax_rate=0 AND other_tax_rate=0
      AND unit_price=0 AND retail_price=0 AND selling_price=0
      AND status='Low Stock'");
$pdo->exec("DELETE FROM marketplace_schema_migrations WHERE migration_key='inventory_records_for_existing_products_v1'");
$taxFormatMigration = $pdo->prepare("SELECT migration_key FROM marketplace_schema_migrations WHERE migration_key=? LIMIT 1");
$taxFormatMigration->execute(['inventory_tax_rates_to_decimal_fractions_v1']);
if (!$taxFormatMigration->fetchColumn()) {
    $pdo->exec("UPDATE marketplace_inventory SET tax_rate=tax_rate/100,vat_rate=vat_rate/100,percentage_tax_rate=percentage_tax_rate/100,income_tax_rate=income_tax_rate/100,withholding_tax_rate=withholding_tax_rate/100,other_tax_rate=other_tax_rate/100");
    $markTaxFormatMigration = $pdo->prepare("INSERT INTO marketplace_schema_migrations(migration_key) VALUES(?)");
    $markTaxFormatMigration->execute(['inventory_tax_rates_to_decimal_fractions_v1']);
}
$pdo->exec("UPDATE marketplace_inventory SET selling_price=unit_price WHERE selling_price=0 AND unit_price<>0");
$pdo->exec("UPDATE marketplace_inventory i INNER JOIN marketplace_products p ON p.id=i.product_id SET i.supply_chain_type=p.supply_chain_entity WHERE i.supply_chain_type IS NULL OR i.supply_chain_type=''");
$pdo->exec("CREATE TABLE IF NOT EXISTS marketplace_purchases (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 purchase_order_no VARCHAR(80) NOT NULL,
 buyer_name VARCHAR(220) NULL,
 purchased_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 net_income DECIMAL(14,2) NOT NULL DEFAULT 0,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_marketplace_po(purchase_order_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE IF NOT EXISTS marketplace_purchase_items (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 purchase_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NULL,
 product_name_snapshot VARCHAR(220) NOT NULL,
 category_snapshot VARCHAR(140) NULL,
 brand_snapshot VARCHAR(140) NULL,
 model_snapshot VARCHAR(140) NULL,
 description_snapshot TEXT NULL,
 quantity INT UNSIGNED NOT NULL DEFAULT 1,
 unit_price DECIMAL(14,2) NOT NULL DEFAULT 0,
 tax_rate DECIMAL(7,3) NOT NULL DEFAULT 0,
 total_price DECIMAL(14,2) NOT NULL DEFAULT 0,
 CONSTRAINT fk_marketplace_purchase_item_purchase FOREIGN KEY (purchase_id) REFERENCES marketplace_purchases(id) ON DELETE CASCADE,
 CONSTRAINT fk_marketplace_purchase_item_product FOREIGN KEY (product_id) REFERENCES marketplace_products(id) ON DELETE SET NULL,
 INDEX idx_marketplace_purchase_item_product(product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE IF NOT EXISTS marketplace_invoices (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 invoice_no VARCHAR(80) NOT NULL UNIQUE,
 purchase_id BIGINT UNSIGNED NOT NULL,
 buyer_name VARCHAR(220) NOT NULL,
 issued_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_marketplace_invoice_purchase FOREIGN KEY (purchase_id) REFERENCES marketplace_purchases(id) ON DELETE CASCADE,
 INDEX idx_marketplace_invoice_purchase(purchase_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$marketplaceTab = (string)($_GET['marketplace_tab'] ?? 'overview');
$marketplaceTabs = ['overview','products','inventory','category','purchases','invoices'];
if (!in_array($marketplaceTab, $marketplaceTabs, true)) $marketplaceTab = 'overview';

/* Seller applications are managed from the Marketplace Overview. */
$pdo->exec("CREATE TABLE IF NOT EXISTS marketplace_seller_accounts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 registered_last_name VARCHAR(120) NOT NULL,
 registered_first_name VARCHAR(120) NOT NULL,
 registered_middle_name VARCHAR(120) NULL,
 registered_suffix VARCHAR(40) NULL,
 business_type VARCHAR(100) NOT NULL,
 business_name VARCHAR(220) NOT NULL,
 business_address TEXT NOT NULL,
 zip_code VARCHAR(12) NOT NULL,
 registration_authority VARCHAR(180) NOT NULL,
 registration_files LONGTEXT NULL,
 permits_json LONGTEXT NULL,
 permit_other TEXT NULL,
 permit_files LONGTEXT NULL,
 government_ids_json LONGTEXT NULL,
 government_id_other VARCHAR(180) NULL,
 id_files LONGTEXT NULL,
 business_email VARCHAR(190) NOT NULL,
 business_contact VARCHAR(40) NOT NULL,
 vat_status VARCHAR(40) NOT NULL,
 sworn_declaration VARCHAR(5) NOT NULL DEFAULT 'No',
 sworn_file_path VARCHAR(500) NULL,
 terms_accepted TINYINT(1) NOT NULL DEFAULT 0,
 application_status VARCHAR(30) NOT NULL DEFAULT 'Draft',
 submitted_at DATETIME NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_marketplace_seller_user (user_id),
 INDEX idx_marketplace_seller_status (application_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$marketplaceSellerApplications = $pdo->query("SELECT sa.*,u.email AS account_email,u.nickname AS account_nickname,u.firstname AS account_firstname,u.middlename AS account_middlename,u.lastname AS account_lastname,u.suffix AS account_suffix FROM marketplace_seller_accounts sa LEFT JOIN users u ON u.id=sa.user_id WHERE sa.application_status IN ('Pending Approval','Approved','Declined','Active','Inactive') ORDER BY CASE WHEN sa.application_status='Pending Approval' THEN 0 WHEN sa.application_status IN ('Approved','Active') THEN 1 ELSE 2 END, COALESCE(sa.submitted_at,sa.updated_at,sa.created_at) DESC,sa.id DESC")->fetchAll(PDO::FETCH_ASSOC);
$marketplaceActiveSellers = array_values(array_filter($marketplaceSellerApplications, static fn(array $seller): bool => (string)($seller['application_status'] ?? '') === 'Active'));
$marketplaceNotice = '';
$marketplaceError = '';
$marketplaceSellerDecisionSuccess = null;
$marketplaceCreatedCategoryName = null;
$marketplaceCreatedProducts = null;
$marketplaceDuplicateProduct = null;
$marketplaceProductEditSuccess = null;
$marketplaceInventoryUpdateSuccess = null;
$marketplaceInventoryCreateSuccess = null;
$marketplaceProductInputRows = [];
$marketplaceDuplicateCategoryName = null;
$marketplaceCategoryUpdateResult = null;
$marketplaceSubcategoryUpdateResult = null;
$marketplaceCategoryInputName = '';
$marketplaceCategoryInputDescription = '';
$marketplaceCategoryInputIcon = 'tabler:category';
$marketplaceCreatedSubcategoryName = null;
$marketplaceCreatedSubcategoryParent = null;
$marketplaceDuplicateSubcategoryName = null;
$marketplaceSubcategoryInputParentId = 0;
$marketplaceSubcategoryInputName = '';
$marketplaceSubcategoryInputDescription = '';
$marketplaceDeletedCategoryCount = 0;
$marketplaceDeletedProductCount = 0;
$marketplaceDeletedInventoryCount = 0;
$marketplaceDeletedInventoryDetails = [];
$marketplaceProductDeleteMessage = '';
$marketplaceDeletedProductDetails = [];
$marketplaceProductDeleteHadInventory = false;
$marketplaceDeletedCategoryNames = [];
$marketplaceDeletedCategoryGroups = [];
$marketplaceDeletedSubcategoryCount = 0;
$marketplaceEditProductId = max(0, (int)($_GET['edit_product'] ?? 0));
$marketplaceViewProductId = max(0, (int)($_GET['view_product'] ?? 0));
$marketplaceProductReadOnly = $marketplaceViewProductId > 0 && $marketplaceEditProductId === 0;
$marketplaceEditInventoryId = max(0, (int)($_GET['edit_inventory'] ?? 0));
$marketplaceViewInventoryId = max(0, (int)($_GET['view_inventory'] ?? 0));
$marketplaceInventoryReadOnly = $marketplaceViewInventoryId > 0 && $marketplaceEditInventoryId === 0;
$marketplaceAddInventoryProductId = max(0, (int)($_GET['add_inventory_product'] ?? 0));
$marketplaceAddInventoryVariationId = max(0, (int)($_GET['add_inventory_variation'] ?? 0));
$marketplaceAddInventorySourceId = max(0, (int)($_GET['add_inventory_source_id'] ?? 0));
$marketplaceSupplyEntities = ['Manufacturer', 'Importer', 'Distributor', 'Retailer', 'Vendor'];
$marketplaceInventoryStatuses = ['Available', 'Reserved', 'On Order', 'Low Stock', 'On Hold', 'Quarantined', 'Damaged/Rejected', 'Out of Stock', 'Dead Stock'];

/* Derive stock/reorder states from the current quantities. Exceptional stock
   conditions remain manually controlled; ordinary stock states are automatic. */
$deriveMarketplaceInventoryStatuses = static function (array $record): array {
    $stock = max(0.0, (float)($record['stock_on_hand'] ?? 0));
    $sold = max(0.0, (float)($record['sold'] ?? 0));
    $onOrder = max(0.0, (float)($record['on_order_stock'] ?? 0));
    $reorderPoint = max(0.0, (float)($record['reorder_point'] ?? 0));
    $reorderStatus = 'Sufficient';
    if ($reorderPoint > 0 && $stock > ($reorderPoint * 1.20)) $reorderStatus = 'Overstocked';
    elseif ($onOrder > 0) $reorderStatus = 'On Order';
    elseif ($reorderPoint > 0 && $stock < ($reorderPoint * 0.20)) $reorderStatus = 'Critical';
    elseif ($reorderPoint > 0 && $stock < $reorderPoint) $reorderStatus = 'Low Stock';

    $currentStockStatus = trim((string)($record['stock_status'] ?? ''));
    $manualStockStatuses = ['Reserved', 'Expired', 'Damaged', 'Quarantined'];
    if (in_array($currentStockStatus, $manualStockStatuses, true)) {
        $stockStatus = $currentStockStatus;
    } elseif ($stock <= 0 && $onOrder > 0) {
        $stockStatus = 'In Transit';
    } elseif ($stock <= 0) {
        $stockStatus = 'Out of Stock';
    } elseif (($stock - $sold) > 0) {
        $stockStatus = 'Available';
    } else {
        $stockStatus = 'On Hand';
    }
    return ['reorder_status' => $reorderStatus, 'stock_status' => $stockStatus];
};
$marketplaceUoms = ['Piece (pc)','Pieces (pcs)','Unit','Set','Pair','Dozen','Pack','Packet','Box','Carton','Case','Bottle','Can','Jar','Bag','Sack','Roll','Ream','Sheet','Meter (m)','Centimeter (cm)','Millimeter (mm)','Kilometer (km)','Square meter (m²)','Cubic meter (m³)','Gram (g)','Kilogram (kg)','Milligram (mg)','Metric ton (t)','Ounce (oz)','Pound (lb)','Liter (L)','Milliliter (mL)','Gallon (gal)','Hour (hr)','Day','Month','Service','Other'];
$marketplaceWeightUnits = ['Milligram (mg)','Gram (g)','Kilogram (kg)','Metric ton (t)','Ounce (oz)','Pound (lb)'];
$marketplaceDimensionUnits = ['Millimeter (mm)','Centimeter (cm)','Meter (m)','Inch (in)','Foot (ft)'];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && str_starts_with((string)($_POST['action'] ?? ''), 'marketplace_')) {
    try {
        $action = (string)$_POST['action'];
        if ($action === 'marketplace_update_seller_decision') {
            $sellerId = max(0, (int)($_POST['seller_account_id'] ?? 0));
            $decision = (string)($_POST['seller_decision'] ?? '');
            if ($sellerId < 1 || !in_array($decision, ['Approved','Declined'], true)) throw new RuntimeException('Choose a valid seller account decision.');
            $sellerLookup = $pdo->prepare('SELECT registered_last_name,registered_first_name,registered_middle_name,registered_suffix,business_name FROM marketplace_seller_accounts WHERE id = ? LIMIT 1');
            $sellerLookup->execute([$sellerId]);
            $sellerDetails = $sellerLookup->fetch(PDO::FETCH_ASSOC);
            if (!$sellerDetails) throw new RuntimeException('The selected seller account could not be found.');
            $sellerAccountName = trim(implode(' ', array_filter([
                (string)($sellerDetails['registered_first_name'] ?? ''),
                (string)($sellerDetails['registered_middle_name'] ?? ''),
                (string)($sellerDetails['registered_last_name'] ?? ''),
                (string)($sellerDetails['registered_suffix'] ?? '')
            ], static fn(string $part): bool => trim($part) !== '')));
            if ($sellerAccountName === '') $sellerAccountName = (string)($sellerDetails['business_name'] ?? 'Seller Account');
            $newStatus = $decision === 'Approved' ? 'Active' : 'Inactive';
            $sellerUpdate = $pdo->prepare("UPDATE marketplace_seller_accounts SET application_status = ? WHERE id = ? AND application_status IN ('Pending Approval','Approved','Declined','Active','Inactive')");
            $sellerUpdate->execute([$newStatus, $sellerId]);
            if (!$sellerUpdate->rowCount()) {
                $sellerCheck = $pdo->prepare('SELECT id FROM marketplace_seller_accounts WHERE id = ?');
                $sellerCheck->execute([$sellerId]);
                if (!$sellerCheck->fetchColumn()) throw new RuntimeException('The selected seller account could not be found.');
            }
            $marketplaceSellerDecisionSuccess = ['name' => $sellerAccountName, 'decision' => $decision];
            $marketplaceNotice = '';
            $marketplaceTab = 'overview';
        } elseif ($action === 'marketplace_delete_seller_accounts') {
            $selectedSellerIds = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['selected_seller_accounts'] ?? [])), static fn(int $id): bool => $id > 0)));
            if (!$selectedSellerIds) throw new RuntimeException('Select at least one seller account to delete.');
            $sellerPlaceholders = implode(',', array_fill(0, count($selectedSellerIds), '?'));
            $sellerDelete = $pdo->prepare("DELETE FROM marketplace_seller_accounts WHERE id IN ($sellerPlaceholders) AND application_status IN ('Pending Approval','Approved','Declined','Active','Inactive')");
            $sellerDelete->execute($selectedSellerIds);
            $marketplaceNotice = number_format($sellerDelete->rowCount()) . ' seller account record(s) deleted successfully.';
            $marketplaceTab = 'overview';
        } elseif ($action === 'marketplace_delete_categories') {
            $selectedIds = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['selected_categories'] ?? [])), static fn($id) => $id > 0)));
            if (!$selectedIds) throw new RuntimeException('Select at least one category to delete.');
            $placeholders = implode(',', array_fill(0, count($selectedIds), '?'));
            $selectedQuery = $pdo->prepare("SELECT id,parent_id,name FROM marketplace_categories WHERE id IN ($placeholders)");
            $selectedQuery->execute($selectedIds);
            $selectedRows = $selectedQuery->fetchAll(PDO::FETCH_ASSOC);
            if (!$selectedRows) throw new RuntimeException('The selected categories could not be found.');
            $selectedRootIds = [];
            $selectedSubcategoryIds = [];
            foreach ($selectedRows as $selectedRow) {
                if (!empty($selectedRow['parent_id'])) $selectedSubcategoryIds[] = (int)$selectedRow['id'];
                else $selectedRootIds[] = (int)$selectedRow['id'];
            }
            $selectedRootIds = array_values(array_unique($selectedRootIds));
            $groups = [];
            foreach ($selectedRows as $selectedRow) {
                if (empty($selectedRow['parent_id'])) $groups[(int)$selectedRow['id']] = ['name'=>(string)$selectedRow['name'],'subcategories'=>[]];
            }
            if ($selectedRootIds) {
                $rootPlaceholders = implode(',', array_fill(0, count($selectedRootIds), '?'));
                $childrenQuery = $pdo->prepare("SELECT id,parent_id,name FROM marketplace_categories WHERE parent_id IN ($rootPlaceholders) ORDER BY created_at DESC,id DESC");
                $childrenQuery->execute($selectedRootIds);
                foreach ($childrenQuery->fetchAll(PDO::FETCH_ASSOC) as $child) {
                    $parentId = (int)$child['parent_id'];
                    $groups[$parentId]['subcategories'][] = ['id'=>(int)$child['id'],'name'=>(string)$child['name']];
                    $selectedSubcategoryIds[] = (int)$child['id'];
                }
            }
            foreach ($selectedRows as $selectedRow) {
                if (!empty($selectedRow['parent_id']) && !isset($groups[(int)$selectedRow['parent_id']])) {
                    $groups[(int)$selectedRow['id']] = ['name'=>(string)$selectedRow['name'],'subcategories'=>[]];
                }
            }
            $selectedSubcategoryIds = array_values(array_unique($selectedSubcategoryIds));
            $allDeleteIds = array_values(array_unique(array_merge($selectedRootIds, $selectedSubcategoryIds)));
            if (!$allDeleteIds) throw new RuntimeException('Select at least one category to delete.');
            $deletePlaceholders = implode(',', array_fill(0, count($allDeleteIds), '?'));
            $usedQuery = $pdo->prepare("SELECT COUNT(*) FROM marketplace_products WHERE category_id IN ($deletePlaceholders) OR subcategory_id IN ($deletePlaceholders)");
            $usedQuery->execute(array_merge($allDeleteIds, $allDeleteIds));
            if ((int)$usedQuery->fetchColumn() > 0) {
                throw new RuntimeException('The selected category or one of its subcategories is assigned to a product and cannot be deleted. Reassign or remove those products first.');
            }
            $deletedRows = 0;
            $pdo->beginTransaction();
            try {
                if ($selectedSubcategoryIds) {
                    $childPlaceholders = implode(',', array_fill(0, count($selectedSubcategoryIds), '?'));
                    $deleteChildren = $pdo->prepare("DELETE FROM marketplace_categories WHERE id IN ($childPlaceholders)");
                    $deleteChildren->execute($selectedSubcategoryIds);
                    $deletedRows += $deleteChildren->rowCount();
                }
                if ($selectedRootIds) {
                    $deleteRoots = $pdo->prepare("DELETE FROM marketplace_categories WHERE id IN ($rootPlaceholders)");
                    $deleteRoots->execute($selectedRootIds);
                    $deletedRows += $deleteRoots->rowCount();
                }
                if ($deletedRows !== count($allDeleteIds)) throw new RuntimeException('Not all selected categories and subcategories could be deleted.');
                $pdo->commit();
            } catch (Throwable $deleteError) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $deleteError;
            }
            $marketplaceDeletedCategoryCount = count($groups);
            $marketplaceDeletedSubcategoryCount = array_sum(array_map(static fn($group) => count($group['subcategories']), $groups));
            $marketplaceDeletedCategoryGroups = array_values($groups);
            $marketplaceDeletedCategoryNames = array_column($marketplaceDeletedCategoryGroups, 'name');
            $marketplaceNotice = '';
            $marketplaceTab = 'category';
        } elseif ($action === 'marketplace_save_category') {
            $name = trim((string)($_POST['category_name'] ?? ''));
            $description = trim((string)($_POST['category_description'] ?? ''));
            $marketplaceCategoryInputName = $name;
            $marketplaceCategoryInputDescription = $description;
            $marketplaceCategoryInputIcon = trim((string)($_POST['category_icon'] ?? 'tabler:category'));
            if (!preg_match('/^tabler:[a-z0-9-]{1,80}$/', $marketplaceCategoryInputIcon)) $marketplaceCategoryInputIcon = 'tabler:category';
            $icon = $marketplaceCategoryInputIcon;
            if ($name === '') throw new RuntimeException('Please enter a category name.');
            $existingCategory = $pdo->prepare('SELECT name FROM marketplace_categories WHERE name = ? LIMIT 1');
            $existingCategory->execute([$name]);
            $existingName = $existingCategory->fetchColumn();
            if ($existingName !== false) {
                $marketplaceDuplicateCategoryName = (string)$existingName;
            } else {
                $stmt = $pdo->prepare('INSERT INTO marketplace_categories(name,description,icon) VALUES(?,?,?)');
                $stmt->execute([$name, $description !== '' ? $description : null, $icon]);
                $marketplaceCreatedCategoryName = $name;
            }
            $marketplaceNotice = '';
            $marketplaceTab = 'category';
        } elseif ($action === 'marketplace_save_subcategory') {
            $parentId = max(0, (int)($_POST['parent_category_id'] ?? 0));
            $name = trim((string)($_POST['subcategory_name'] ?? ''));
            $description = trim((string)($_POST['subcategory_description'] ?? ''));
            $marketplaceSubcategoryInputParentId = $parentId;
            $marketplaceSubcategoryInputName = $name;
            $marketplaceSubcategoryInputDescription = $description;
            if ($parentId < 1 || $name === '') throw new RuntimeException('Please enter a subcategory name.');
            $parentQuery = $pdo->prepare('SELECT id, name FROM marketplace_categories WHERE id = ? AND parent_id IS NULL LIMIT 1');
            $parentQuery->execute([$parentId]);
            $parentCategory = $parentQuery->fetch(PDO::FETCH_ASSOC);
            if (!$parentCategory) throw new RuntimeException('The selected parent category could not be found.');
            $duplicateQuery = $pdo->prepare('SELECT id FROM marketplace_categories WHERE name = ? LIMIT 1');
            $duplicateQuery->execute([$name]);
            if ($duplicateQuery->fetchColumn()) {
                $marketplaceDuplicateSubcategoryName = $name;
            } else {
                $insertSubcategory = $pdo->prepare('INSERT INTO marketplace_categories(parent_id,name,description) VALUES(?,?,?)');
                $insertSubcategory->execute([$parentId,$name,$description !== '' ? $description : null]);
                $marketplaceCreatedSubcategoryName = $name;
                $marketplaceCreatedSubcategoryParent = (string)$parentCategory['name'];
                $marketplaceSubcategoryInputParentId = 0;
                $marketplaceSubcategoryInputName = '';
                $marketplaceSubcategoryInputDescription = '';
            }
            $marketplaceTab = 'category';
        } elseif ($action === 'marketplace_update_category') {
            $categoryId = max(0, (int)($_POST['category_id'] ?? 0));
            $name = trim((string)($_POST['category_name'] ?? ''));
            $description = trim((string)($_POST['category_description'] ?? ''));
            if ($categoryId < 1 || $name === '') throw new RuntimeException('Please enter a category name.');
            $currentQuery = $pdo->prepare('SELECT id, parent_id, name, description, icon FROM marketplace_categories WHERE id = ? LIMIT 1');
            $currentQuery->execute([$categoryId]);
            $currentCategory = $currentQuery->fetch(PDO::FETCH_ASSOC);
            if (!$currentCategory) throw new RuntimeException('The selected category could not be found.');
            $oldName = (string)$currentCategory['name'];
            $oldDescription = (string)($currentCategory['description'] ?? '');
            $oldIcon = (string)($currentCategory['icon'] ?? 'tabler:category');
            $icon = trim((string)($_POST['category_icon'] ?? $oldIcon));
            if (!preg_match('/^tabler:[a-z0-9-]{1,80}$/', $icon)) $icon = 'tabler:category';
            $iconChanged = $icon !== $oldIcon;
            $duplicateQuery = $pdo->prepare('SELECT id FROM marketplace_categories WHERE name = ? AND id <> ? LIMIT 1');
            $duplicateQuery->execute([$name, $categoryId]);
            if ($duplicateQuery->fetchColumn()) throw new RuntimeException('Another category already uses that name. Please choose a different category name.');
            $nameChanged = $name !== $oldName;
            $descriptionChanged = $description !== $oldDescription;
            $parentChanged = false;
            $newParentId = null;
            if ($currentCategory['parent_id'] !== null) {
                $newParentId = max(0, (int)($_POST['parent_category_id'] ?? 0));
                if ($newParentId < 1) throw new RuntimeException('Please select a parent category.');
                $parentQuery = $pdo->prepare('SELECT id FROM marketplace_categories WHERE id = ? AND parent_id IS NULL LIMIT 1');
                $parentQuery->execute([$newParentId]);
                if (!$parentQuery->fetchColumn()) throw new RuntimeException('The selected parent category could not be found.');
                $parentChanged = $newParentId !== (int)$currentCategory['parent_id'];
            }
            if (!$nameChanged && !$descriptionChanged && !$iconChanged && !$parentChanged) {
                throw new RuntimeException('No changes were made to this category.');
            }
            if ($currentCategory['parent_id'] !== null) {
                $update = $pdo->prepare('UPDATE marketplace_categories SET parent_id = ?, name = ?, description = ? WHERE id = ?');
                $update->execute([$newParentId, $name, $description !== '' ? $description : null, $categoryId]);
            } else {
                $update = $pdo->prepare('UPDATE marketplace_categories SET name = ?, description = ?, icon = ? WHERE id = ?');
                $update->execute([$name, $description !== '' ? $description : null, $icon, $categoryId]);
            }
            if ($currentCategory['parent_id'] !== null) {
                $changedCount = (int)$nameChanged + (int)$descriptionChanged + (int)$parentChanged;
                if ($changedCount >= 2) {
                    $marketplaceSubcategoryUpdateResult = ['type' => 'multiple'];
                } elseif ($parentChanged) {
                    $parentNameQuery = $pdo->prepare('SELECT name FROM marketplace_categories WHERE id = ? LIMIT 1');
                    $parentNameQuery->execute([$newParentId]);
                    $marketplaceSubcategoryUpdateResult = ['type' => 'parent', 'name' => $name, 'parent_name' => (string)$parentNameQuery->fetchColumn()];
                } elseif ($nameChanged) {
                    $marketplaceSubcategoryUpdateResult = ['type' => 'name', 'old_name' => $oldName, 'name' => $name];
                } else {
                    $marketplaceSubcategoryUpdateResult = ['type' => 'description', 'name' => $name];
                }
            } else {
                $marketplaceCategoryUpdateResult = [
                    'type' => ($nameChanged && !$descriptionChanged && !$iconChanged) ? 'name' : ((!$nameChanged && $descriptionChanged && !$iconChanged) ? 'description' : ((!$nameChanged && !$descriptionChanged && $iconChanged) ? 'icon' : 'both')),
                    'old_name' => $oldName,
                    'name' => $name
                ];
            }
            $marketplaceTab = 'category';
        } elseif ($action === 'marketplace_delete_inventory') {
            $selectedInventoryIds = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['selected_inventory'] ?? [])), static fn(int $id): bool => $id > 0)));
            if (!$selectedInventoryIds) throw new RuntimeException('Select at least one inventory record to delete.');
            $placeholders = implode(',', array_fill(0, count($selectedInventoryIds), '?'));
            $lookup = $pdo->prepare("SELECT i.id, i.product_id, p.product_name, p.product_code FROM marketplace_inventory i INNER JOIN marketplace_products p ON p.id=i.product_id WHERE i.id IN ($placeholders) AND p.seller_account_id IS NULL ORDER BY p.product_name, i.id");
            $lookup->execute($selectedInventoryIds);
            $marketplaceDeletedInventoryDetails = $lookup->fetchAll(PDO::FETCH_ASSOC);
            if (!$marketplaceDeletedInventoryDetails) throw new RuntimeException('Only inventory records created by the administrator can be deleted. Creator and seller inventory records are view-only.');
            $actualIds = array_map(static fn(array $item): int => (int)$item['id'], $marketplaceDeletedInventoryDetails);
            $actualPlaceholders = implode(',', array_fill(0, count($actualIds), '?'));
            $deleteInventory = $pdo->prepare("DELETE FROM marketplace_inventory WHERE id IN ($actualPlaceholders)");
            $deleteInventory->execute($actualIds);
            $marketplaceDeletedInventoryCount = count($actualIds);
            $marketplaceTab = 'inventory';
        } elseif ($action === 'marketplace_delete_products') {
            $selectedProductIds = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['selected_products'] ?? [])), static fn(int $id): bool => $id > 0)));
            if (!$selectedProductIds) throw new RuntimeException('Select at least one product to delete.');
            $placeholders = implode(',', array_fill(0, count($selectedProductIds), '?'));
            $productLookup = $pdo->prepare("SELECT id,product_name,product_code,photo_path FROM marketplace_products WHERE id IN ($placeholders) ORDER BY product_name,id");
            $productLookup->execute($selectedProductIds);
            $productsToDelete = $productLookup->fetchAll(PDO::FETCH_ASSOC);
            if (!$productsToDelete) throw new RuntimeException('The selected products could not be found.');
            $actualIds = array_map(static fn(array $p): int => (int)$p['id'], $productsToDelete);
            $actualPlaceholders = implode(',', array_fill(0, count($actualIds), '?'));
            $inventoryLookup = $pdo->prepare("SELECT product_id FROM marketplace_inventory WHERE product_id IN ($actualPlaceholders)");
            $inventoryLookup->execute($actualIds);
            $productsWithInventory = array_fill_keys(array_map('intval',$inventoryLookup->fetchAll(PDO::FETCH_COLUMN)),true);
            $photoPathsToDelete = array_values(array_filter(array_map(static fn(array $p): string => (string)($p['photo_path']??''),$productsToDelete)));
            $pdo->beginTransaction();
            try {
                $purchaseIdsQuery=$pdo->prepare("SELECT DISTINCT purchase_id FROM marketplace_purchase_items WHERE product_id IN ($actualPlaceholders)");
                $purchaseIdsQuery->execute($actualIds);
                $relatedPurchaseIds=array_map('intval',$purchaseIdsQuery->fetchAll(PDO::FETCH_COLUMN));
                $deleteItems=$pdo->prepare("DELETE FROM marketplace_purchase_items WHERE product_id IN ($actualPlaceholders)");
                $deleteItems->execute($actualIds);
                if($relatedPurchaseIds){
                    $purchasePlaceholders=implode(',',array_fill(0,count($relatedPurchaseIds),'?'));
                    $recalculatePurchases=$pdo->prepare("UPDATE marketplace_purchases pu SET net_income=(SELECT COALESCE(SUM(pi.total_price),0) FROM marketplace_purchase_items pi WHERE pi.purchase_id=pu.id) WHERE pu.id IN ($purchasePlaceholders)");
                    $recalculatePurchases->execute($relatedPurchaseIds);
                    $purchasePlaceholders=implode(',',array_fill(0,count($relatedPurchaseIds),'?'));
                    $emptyQuery=$pdo->prepare("SELECT pu.id FROM marketplace_purchases pu LEFT JOIN marketplace_purchase_items pi ON pi.purchase_id=pu.id WHERE pu.id IN ($purchasePlaceholders) GROUP BY pu.id HAVING COUNT(pi.id)=0");
                    $emptyQuery->execute($relatedPurchaseIds);
                    $emptyIds=array_map('intval',$emptyQuery->fetchAll(PDO::FETCH_COLUMN));
                    if($emptyIds){
                        $emptyPlaceholders=implode(',',array_fill(0,count($emptyIds),'?'));
                        $deleteInvoices=$pdo->prepare("DELETE FROM marketplace_invoices WHERE purchase_id IN ($emptyPlaceholders)");
                        $deleteInvoices->execute($emptyIds);
                        $deletePurchases=$pdo->prepare("DELETE FROM marketplace_purchases WHERE id IN ($emptyPlaceholders)");
                        $deletePurchases->execute($emptyIds);
                    }
                }
                $deleteProducts=$pdo->prepare("DELETE FROM marketplace_products WHERE id IN ($actualPlaceholders)");
                $deleteProducts->execute($actualIds);
                $pdo->commit();
            } catch(Throwable $deleteError) {
                if($pdo->inTransaction()) $pdo->rollBack();
                throw $deleteError;
            }
            $uploadDirectory=realpath(dirname(__DIR__).'/public/uploads/products');
            if($uploadDirectory!==false){
                $productFoldersToDelete=[];
                foreach($photoPathsToDelete as $photoPath){
                    $relativePath=ltrim(str_replace('\\','/', $photoPath), '/');
                    $file=$uploadDirectory.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,preg_replace('~^uploads/products/~','',$relativePath));
                    $realFile=realpath($file);
                    if($realFile!==false&&str_starts_with($realFile,$uploadDirectory.DIRECTORY_SEPARATOR)&&is_file($realFile)){
                        $candidateFolder=in_array(basename(dirname($realFile)),['Main Photos','Variation Photos'],true)?dirname(dirname($realFile)):dirname($realFile);
                        if($candidateFolder!==$uploadDirectory)$productFoldersToDelete[$candidateFolder]=true;
                        else @unlink($realFile);
                    }
                }
                foreach(array_keys($productFoldersToDelete) as $folder){
                    if(!str_starts_with($folder,$uploadDirectory.DIRECTORY_SEPARATOR)||!is_dir($folder))continue;
                    $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
                    foreach($iterator as $item)$item->isDir()?@rmdir($item->getPathname()):@unlink($item->getPathname());
                    @rmdir($folder);
                }
            }
            $marketplaceDeletedProductDetails=$productsToDelete;
            $marketplaceDeletedProductCount=count($productsToDelete);
            $marketplaceProductDeleteHadInventory=count(array_intersect($actualIds,array_keys($productsWithInventory)))>0;
            $marketplaceTab='products';
        } elseif ($action === 'marketplace_save_product') {
            $isProductEdit = max(0, (int)($_POST['product_id'] ?? 0)) > 0;
            $productNames = (array)($_POST['product_name'] ?? []);
            $categoryInputs = (array)($_POST['category_id'] ?? []);
            $subcategoryInputs = (array)($_POST['subcategory_id'] ?? []);
            $sellerAccountInputs = (array)($_POST['seller_account_id'] ?? []);
            $brands = (array)($_POST['brand'] ?? []);
            $models = (array)($_POST['model'] ?? []);
            $manufacturers = (array)($_POST['manufacturer'] ?? []);
            $supplyEntities = (array)($_POST['supply_chain_entity'] ?? []);
            $countries = (array)($_POST['country_of_origin'] ?? []);
            $descriptions = (array)($_POST['description'] ?? []);
            $uoms=(array)($_POST['uom']??[]); $retailPrices=(array)($_POST['retail_price']??[]);
            $vatRates=(array)($_POST['vat_rate']??[]); $percentageTaxRates=(array)($_POST['percentage_tax_rate']??[]); $incomeTaxRates=(array)($_POST['income_tax_rate']??[]);
            $withholdingTaxRates=(array)($_POST['withholding_tax_rate']??[]); $otherTaxRates=(array)($_POST['other_tax_rate']??[]);
            $discountTypes=(array)($_POST['discount_type']??[]); $discountValues=(array)($_POST['discount_value']??[]);
            $batchNumbers=(array)($_POST['batch_number']??[]); $weights=(array)($_POST['weight']??[]);
            $heights=(array)($_POST['height']??[]); $depths=(array)($_POST['depth']??[]);
            $productStatuses=(array)($_POST['product_status']??[]);
            $rows = [];
            foreach ($productNames as $index => $rawName) {
                $name = trim((string)$rawName);
                $categoryId = max(0, (int)($categoryInputs[$index] ?? ($_POST['category_id'] ?? 0)));
                $subcategoryId = max(0, (int)($subcategoryInputs[$index] ?? 0));
                $sellerAccountId = max(0, (int)($sellerAccountInputs[$index] ?? 0));
                $brand = trim((string)($brands[$index] ?? ''));
                $model = trim((string)($models[$index] ?? ''));
                $manufacturer = trim((string)($manufacturers[$index] ?? ''));
                $supplyEntity = trim((string)($supplyEntities[$index] ?? ''));
                $country = trim((string)($countries[$index] ?? ''));
                $description = trim((string)($descriptions[$index] ?? ''));
                $uom=trim((string)($uoms[$index]??'')); $retail=max(0,(float)str_replace(',','',(string)($retailPrices[$index]??'')));
                // Tax inputs are percentage points (20 means 20%); store decimal fractions.
                $vat=max(0,(float)str_replace(',','',str_replace('%','',(string)($vatRates[$index]??''))))/100; $percentageTax=max(0,(float)str_replace(',','',str_replace('%','',(string)($percentageTaxRates[$index]??''))))/100; $income=max(0,(float)str_replace(',','',str_replace('%','',(string)($incomeTaxRates[$index]??''))))/100;
                $withholding=max(0,(float)str_replace(',','',str_replace('%','',(string)($withholdingTaxRates[$index]??''))))/100; $other=max(0,(float)str_replace(',','',str_replace('%','',(string)($otherTaxRates[$index]??''))))/100;
                $discountType=(string)($discountTypes[$index]??'none'); $discountRaw=str_replace(',','',str_replace('%','',(string)($discountValues[$index]??''))); $discountValue=max(0,(float)$discountRaw); if($discountType==='percent')$discountValue/=100;
                $batch=trim((string)($batchNumbers[$index]??'')); $weight=trim((string)($weights[$index]??''));
                $weightUnit=trim((string)(($_POST['weight_unit'][$index]??''))); $length=trim((string)($_POST['length'][$index]??'')); $width=trim((string)($_POST['width'][$index]??'')); $dimensionUnit=trim((string)($_POST['dimension_unit'][$index]??''));
                $height=trim((string)($heights[$index]??'')); $depth=trim((string)($depths[$index]??''));
                $productStatus=(string)($productStatuses[$index]??'Active');
                if(!in_array($discountType,['none','percent','fixed'],true)) throw new RuntimeException('Choose a valid discount type.');
                if(!in_array($productStatus,['Active','Discontinued','Draft'],true)) throw new RuntimeException('Choose a valid product status.');
                $taxed=$retail*(1+$vat+$percentageTax+$income+$withholding+$other); $discount=$discountType==='percent'?$taxed*$discountValue:($discountType==='fixed'?$discountValue:0); $selling=max(0,round($taxed-$discount,2));
                if ($isProductEdit) {
                    $submittedVariations=$_POST['product_variations'][$index]??[];if(!is_array($submittedVariations))throw new RuntimeException('The product variations could not be read.');
                    $productTags=[];$variationSeen=[];
                    foreach($submittedVariations as $variationIndex=>$variationInput){if(!is_array($variationInput))continue;$attributes=[];
                        foreach(['color'=>'Color','size'=>'Size','storage'=>'Storage','type'=>'Type','others'=>'Others'] as $key=>$label){$value=trim((string)($variationInput[$key]??''));if($value!==''){if(mb_strlen($value)>140)throw new RuntimeException($label.' must be 140 characters or fewer.');$attributes[$label]=$value;}}
                        $dimensionParts=[];foreach(['length'=>'Length (L)','width'=>'Width (W)','height'=>'Height (H)','diameter'=>'Diameter (Ø)'] as $key=>$label){$value=trim((string)($variationInput[$key]??''));if($value!==''){if(!is_numeric($value)||(float)$value<=0)throw new RuntimeException($label.' must be a positive number.');$unit=trim((string)($variationInput[$key.'_unit']??'cm'));if(!in_array($unit,['mm','cm','m','inch','foot','yard'],true))throw new RuntimeException('Invalid dimension unit for '.$label.'.');$dimensionParts[]=$label.': '.$value.' '.$unit;}}
                        if($dimensionParts)$attributes['Dimensions']=implode(' × ',$dimensionParts);if(!$attributes)continue;ksort($attributes,SORT_NATURAL|SORT_FLAG_CASE);$label=implode(' / ',array_map(static fn($k,$v)=>$k.': '.$v,array_keys($attributes),array_values($attributes)));if(isset($variationSeen[$label]))throw new RuntimeException('Duplicate product variation: '.$label.'.');$variationSeen[$label]=true;$productTags[]=['attributes'=>$attributes,'label'=>$label,'row'=>(int)$variationIndex,'id'=>(int)($variationInput['id']??0)];
                    }
                } else {
                    $submittedVariations = $_POST['product_variations'][$index] ?? [];
                    if (!is_array($submittedVariations)) throw new RuntimeException('The product variations could not be read.');
                    $productTags = []; $variationSeen = [];
                    foreach ($submittedVariations as $variationIndex=>$variationInput) {
                        if (!is_array($variationInput)) continue;
                        $attributes=[];
                        foreach (['color'=>'Color','size'=>'Size','storage'=>'Storage','type'=>'Type','others'=>'Others'] as $key=>$label) {
                            $value=trim((string)($variationInput[$key]??''));
                            if($value!==''){if(mb_strlen($value)>140)throw new RuntimeException($label.' must be 140 characters or fewer.');$attributes[$label]=$value;}
                        }
                        $dimensionParts=[];
                        foreach (['length'=>'Length (L)','width'=>'Width (W)','height'=>'Height (H)','diameter'=>'Diameter (Ø)'] as $key=>$label) {
                            $value=trim((string)($variationInput[$key]??''));
                            if($value!==''){
                                if(!is_numeric($value)||(float)$value<=0)throw new RuntimeException($label.' must be a positive number.');
                                $unit=trim((string)($variationInput[$key.'_unit']??'cm'));
                                if(!in_array($unit,['mm','cm','m','inch','foot','yard'],true))throw new RuntimeException('Invalid dimension unit for '.$label.'.');
                                $dimensionParts[]=$label.': '.$value.' '.$unit;
                            }
                        }
                        if($dimensionParts)$attributes['Dimensions']=implode(' × ',$dimensionParts);
                        if(!$attributes)continue;
                        ksort($attributes,SORT_NATURAL|SORT_FLAG_CASE);
                        $label=implode(' / ',array_map(static fn($k,$v)=>$k.': '.$v,array_keys($attributes),array_values($attributes)));
                        if(isset($variationSeen[$label]))throw new RuntimeException('Duplicate product variation: '.$label.'.');
                        $variationSeen[$label]=true;
                        $productTags[]=['attributes'=>$attributes,'label'=>$label,'row'=>(int)$variationIndex];
                    }
                }
                if ($name === '' && $categoryId === 0 && $brand === '' && $model === '' && $manufacturer === '' && $supplyEntity === '' && $country === '' && $description === '' && !$productTags) continue;
                if ($name === '') throw new RuntimeException('Product Name is required for every product row.');
                if (!$isProductEdit && $categoryId < 1) throw new RuntimeException('Category is required for every product row.');
                if ($brand === '') throw new RuntimeException('Brand is required for every product row.');
                if (!$isMarketplaceAdmin) {
                    if ($sellerAccountId < 1) throw new RuntimeException('Select an approved Seller Account for every product row.');
                    $sellerCheck = $pdo->prepare("SELECT 1 FROM marketplace_seller_accounts WHERE id = ? AND application_status = 'Active' LIMIT 1");
                    $sellerCheck->execute([$sellerAccountId]);
                    if (!$sellerCheck->fetchColumn()) throw new RuntimeException('Choose a valid active Seller Account. Only approved and active sellers may own marketplace products.');
                } else {
                    $sellerAccountId = 0;
                }
                if ($categoryId > 0) {
                    $categoryCheck = $pdo->prepare('SELECT 1 FROM marketplace_categories WHERE id = ? AND parent_id IS NULL LIMIT 1');
                    $categoryCheck->execute([$categoryId]);
                    if (!$categoryCheck->fetchColumn()) throw new RuntimeException('Choose a valid product category.');
                }
                if ($subcategoryId > 0) {
                    if ($categoryId < 1) throw new RuntimeException('Select a category before choosing a subcategory.');
                    $subcategoryCheck = $pdo->prepare('SELECT 1 FROM marketplace_categories WHERE id = ? AND parent_id = ? LIMIT 1');
                    $subcategoryCheck->execute([$subcategoryId, $categoryId]);
                    if (!$subcategoryCheck->fetchColumn()) throw new RuntimeException('Choose a subcategory that belongs to the selected category.');
                }
                if ($supplyEntity !== '' && !in_array($supplyEntity, $marketplaceSupplyEntities, true)) throw new RuntimeException('Choose a valid Supply Chain Entity.');
                $rows[] = [$name,'',$brand,$model,$manufacturer,$supplyEntity,$country,$description,$categoryId,$subcategoryId,(int)$index,$productTags,$uom,$retail,$vat,$income,$withholding,$other,$discountType,$discountValue,$selling,$batch,$weight,$height,$depth,$productStatus,$percentageTax,$weightUnit,$length,$width,$dimensionUnit,null,$isMarketplaceAdmin ? null : $sellerAccountId];
            }
            if (!$rows) throw new RuntimeException('Add at least one product with a Product Name.');
            $productId = max(0, (int)($_POST['product_id'] ?? 0));
            if ($productId > 0) {
                $existingProductQuery = $pdo->prepare('SELECT p.*,c.name AS category_name,sc.name AS subcategory_name FROM marketplace_products p LEFT JOIN marketplace_categories c ON c.id=p.category_id LEFT JOIN marketplace_categories sc ON sc.id=p.subcategory_id WHERE p.id=? LIMIT 1');
                $existingProductQuery->execute([$productId]);
                $existingProduct = $existingProductQuery->fetch(PDO::FETCH_ASSOC);
                if (!$existingProduct) throw new RuntimeException('The product to update could not be found.');
                $productCodeFolder = trim((string)($existingProduct['product_code'] ?? ''));
                if ($productCodeFolder === '' || !preg_match('/^[A-Za-z0-9_-]+$/', $productCodeFolder)) throw new RuntimeException('The product has an invalid Product Code. Please correct the Product Code before uploading photos.');
                $row = $rows[0];
                if ($isMarketplaceAdmin) $row[32] = $existingProduct['seller_account_id'] !== null ? (int)$existingProduct['seller_account_id'] : null;
                $newCategoryId = $row[8] > 0 ? $row[8] : null;
                $newSubcategoryId = $row[9] > 0 ? $row[9] : null;
                $newCategoryName = null;
                $newSubcategoryName = null;
                if ($newCategoryId !== null) {
                    $categoryNameQuery = $pdo->prepare('SELECT name FROM marketplace_categories WHERE id=? AND parent_id IS NULL LIMIT 1');
                    $categoryNameQuery->execute([$newCategoryId]);
                    $newCategoryName = $categoryNameQuery->fetchColumn() ?: null;
                    if ($newCategoryName === null) throw new RuntimeException('Choose a valid product category.');
                }
                if ($newSubcategoryId !== null) {
                    $subcategoryNameQuery = $pdo->prepare('SELECT name FROM marketplace_categories WHERE id=? AND parent_id=? LIMIT 1');
                    $subcategoryNameQuery->execute([$newSubcategoryId,$newCategoryId]);
                    $newSubcategoryName = $subcategoryNameQuery->fetchColumn() ?: null;
                    if ($newSubcategoryName === null) throw new RuntimeException('Choose a subcategory that belongs to the selected category.');
                }
                // Load every current main photo and support the legacy single-photo field.
                $currentPhotoQuery = $pdo->prepare('SELECT id,photo_path,sort_order FROM marketplace_product_photos WHERE product_id=? ORDER BY sort_order ASC,id ASC');
                $currentPhotoQuery->execute([$productId]);
                $currentMainPhotos = $currentPhotoQuery->fetchAll(PDO::FETCH_ASSOC);
                if (!$currentMainPhotos && !empty($existingProduct['photo_path'])) $currentMainPhotos[] = ['id'=>0,'photo_path'=>(string)$existingProduct['photo_path'],'sort_order'=>0];
                $currentPhotoIds = array_map(static fn($photo)=>(int)$photo['id'],$currentMainPhotos);
                $submittedRemovePhotoIds = array_map('strval',(array)($_POST['remove_main_photo_ids']??[]));
                $removePhotoIds = array_values(array_unique(array_filter(array_map('intval',$submittedRemovePhotoIds),static fn($id)=>$id>0)));
                $removeLegacyPhoto = in_array('legacy',$submittedRemovePhotoIds,true);
                foreach ($removePhotoIds as $removeId) if (!in_array($removeId,$currentPhotoIds,true)) throw new RuntimeException('One of the selected current photos is invalid. Please reopen Edit Product and try again.');
                if ($removeLegacyPhoto && !in_array(0,$currentPhotoIds,true)) throw new RuntimeException('The selected legacy photo is invalid. Please reopen Edit Product and try again.');
                $removedMainPhotos = array_values(array_filter($currentMainPhotos,static fn($photo)=>((int)$photo['id']>0 && in_array((int)$photo['id'],$removePhotoIds,true)) || ((int)$photo['id']===0 && $removeLegacyPhoto)));
                $newMainPhotoUploads = $_FILES['new_main_photos'] ?? [];
                $newMainPhotoFiles = [];
                $uploadErrors = $newMainPhotoUploads['error'] ?? [];
                if (!is_array($uploadErrors)) $uploadErrors = [$uploadErrors];
                foreach ($uploadErrors as $uploadIndex=>$uploadError) if ((int)$uploadError !== UPLOAD_ERR_NO_FILE) $newMainPhotoFiles[] = ['name'=>$newMainPhotoUploads['name'][$uploadIndex]??'','type'=>$newMainPhotoUploads['type'][$uploadIndex]??'','tmp_name'=>$newMainPhotoUploads['tmp_name'][$uploadIndex]??'','error'=>(int)$uploadError,'size'=>$newMainPhotoUploads['size'][$uploadIndex]??0];
                $remainingPhotoCount=count($currentMainPhotos)-count($removedMainPhotos);
                $availableMainPhotoSlots=max(0,5-$remainingPhotoCount);
                if (count($newMainPhotoFiles)>$availableMainPhotoSlots) throw new RuntimeException('You may upload up to '.$availableMainPhotoSlots.' New Photo(s), based on the available spaces among the 5 Main Photos.');
                $newMainPhotoPaths=[];$uploadedEditMainFiles=[];
                if ($newMainPhotoFiles) {
                    $mainPhotoDirectory=dirname(__DIR__).'/public/uploads/products/'.$productCodeFolder.'/Main Photos';
                    if(!is_dir($mainPhotoDirectory)&&!mkdir($mainPhotoDirectory,0755,true)&&!is_dir($mainPhotoDirectory))throw new RuntimeException('The product Main Photos folder could not be created.');
                    foreach($newMainPhotoFiles as $photoUpload){
                        if((int)$photoUpload['error']!==UPLOAD_ERR_OK)throw new RuntimeException('A New Photo could not be uploaded.');
                        $temporaryPath=(string)$photoUpload['tmp_name'];$fileSize=(int)$photoUpload['size'];
                        if($fileSize<1||$fileSize>5*1024*1024||!is_uploaded_file($temporaryPath))throw new RuntimeException('Each New Photo must be a valid image no larger than 5 MB.');
                        $imageInfo=@getimagesize($temporaryPath);$mime=strtolower((string)($imageInfo['mime']??''));$extension=strtolower(pathinfo((string)$photoUpload['name'],PATHINFO_EXTENSION));
                        $allowedImageTypes=['image/jpeg'=>['jpg','jpeg'],'image/png'=>['png'],'image/webp'=>['webp'],'image/avif'=>['avif']];
                        if(!isset($allowedImageTypes[$mime])||!in_array($extension,$allowedImageTypes[$mime],true))throw new RuntimeException('New Photos must be JPG, JPEG, WEBP, PNG, or AVIF images smaller than 5 MB.');
                        $photoFilename='main_'.bin2hex(random_bytes(8)).'.'.$extension;$destinationPath=$mainPhotoDirectory.DIRECTORY_SEPARATOR.$photoFilename;
                        if(!move_uploaded_file($temporaryPath,$destinationPath))throw new RuntimeException('A New Photo could not be saved.');
                        $uploadedEditMainFiles[]=$destinationPath;$newMainPhotoPaths[]='uploads/products/'.$productCodeFolder.'/Main Photos/'.$photoFilename;
                    }
                }
                $removedPhotoPaths=array_map(static fn($photo)=>(string)$photo['photo_path'],$removedMainPhotos);
                $migratedOldPhotoFiles=[];
                $survivingPhotos=array_values(array_filter($currentMainPhotos,static fn($photo)=>!in_array((int)$photo['id'],$removePhotoIds,true)&&!((int)$photo['id']===0&&$removeLegacyPhoto)));
                // Normalize retained legacy photos into the required product-ID Main Photos folder.
                if($survivingPhotos){
                    $mainPhotoDirectory=dirname(__DIR__).'/public/uploads/products/'.$productCodeFolder.'/Main Photos';
                    if(!is_dir($mainPhotoDirectory)&&!mkdir($mainPhotoDirectory,0755,true)&&!is_dir($mainPhotoDirectory))throw new RuntimeException('The product Main Photos folder could not be created.');
                    $publicRoot=realpath(dirname(__DIR__).'/public');$mainPhotoReal=realpath($mainPhotoDirectory);
                    foreach($survivingPhotos as &$survivingPhoto){
                        $oldRelative=(string)$survivingPhoto['photo_path'];$oldAbsolute=dirname(__DIR__).'/public/'.ltrim(str_replace('\\','/',$oldRelative),'/');$resolvedOld=realpath($oldAbsolute);
                        if($publicRoot&&$resolvedOld&&str_starts_with($resolvedOld,$publicRoot.DIRECTORY_SEPARATOR)&&is_file($resolvedOld)&&dirname($resolvedOld)!==$mainPhotoReal){
                            $extension=strtolower(pathinfo($resolvedOld,PATHINFO_EXTENSION));$migratedName='main_'.bin2hex(random_bytes(8)).($extension!==''?'.'.$extension:'');$migratedAbsolute=$mainPhotoDirectory.DIRECTORY_SEPARATOR.$migratedName;
                            if(!copy($resolvedOld,$migratedAbsolute))throw new RuntimeException('A retained Main Photo could not be copied into the product photo folder.');
                            $migratedOldPhotoFiles[]=$resolvedOld;
                            $survivingPhoto['photo_path']='uploads/products/'.$productCodeFolder.'/Main Photos/'.$migratedName;
                        }
                    }
                    unset($survivingPhoto);
                }
                $finalMainPhotoPaths=array_merge(array_map(static fn($photo)=>(string)$photo['photo_path'],$survivingPhotos),$newMainPhotoPaths);
                $newPhotoPath=$finalMainPhotoPaths[0]??null;$newPhotoFile=$uploadedEditMainFiles[0]??null;
                try {
                    $update=$pdo->prepare('UPDATE marketplace_products SET category_id=?,subcategory_id=?,seller_account_id=?,product_name=?,brand=?,model=?,description=?,photo_path=?,manufacturer=?,supply_chain_entity=?,country_of_origin=?,uom=?,retail_price=?,vat_rate=?,percentage_tax_rate=?,income_tax_rate=?,withholding_tax_rate=?,other_tax_rate=?,discount_type=?,discount_value=?,selling_price=?,batch_number=?,weight=?,weight_unit=?,length=?,width=?,dimension_unit=?,product_status=? WHERE id=?');
                    $update->execute([$newCategoryId,$newSubcategoryId,$row[32],$row[0],$row[2]?:null,$row[3]?:null,$row[7]?:null,$newPhotoPath,$row[4]?:null,$row[5]?:null,$row[6]?:null,$row[12]?:null,$row[13],$row[14],$row[26],$row[15],$row[16],$row[17],$row[18],$row[19],$row[20],$row[21]?:null,$row[22]!==''?$row[22]:null,$row[27]?:null,$row[28]!==''?$row[28]:null,$row[29]!==''?$row[29]:null,$row[30]?:null,$row[25],$productId]);
                    if($removedMainPhotos){$deletePhoto=$pdo->prepare('DELETE FROM marketplace_product_photos WHERE id=? AND product_id=?');foreach($removedMainPhotos as $removedPhoto)if((int)$removedPhoto['id']>0)$deletePhoto->execute([(int)$removedPhoto['id'],$productId]);}
                    $updatePhotoPath=$pdo->prepare('UPDATE marketplace_product_photos SET photo_path=?,sort_order=? WHERE id=? AND product_id=?');
                    foreach($survivingPhotos as $photoOrder=>$survivingPhoto)if((int)$survivingPhoto['id']>0)$updatePhotoPath->execute([(string)$survivingPhoto['photo_path'],$photoOrder,(int)$survivingPhoto['id'],$productId]);
                    $insertPhoto=$pdo->prepare('INSERT INTO marketplace_product_photos(product_id,photo_path,sort_order) VALUES(?,?,?)');$photoOrder=count($survivingPhotos);
                    foreach($newMainPhotoPaths as $newPath)$insertPhoto->execute([$productId,$newPath,$photoOrder++]);
                    $pdo->prepare('UPDATE marketplace_products SET photo_path=? WHERE id=?')->execute([$newPhotoPath,$productId]);
                } catch(Throwable $updateError){foreach($uploadedEditMainFiles as $uploadedFile)if(is_file($uploadedFile))@unlink($uploadedFile);throw $updateError;}
                // Synchronize exact product variations and their individual photos.
                $existingVariationQuery=$pdo->prepare('SELECT id,variation_label,attributes_json,photo_path,sort_order FROM marketplace_product_variations WHERE product_id=? ORDER BY sort_order,id');
                $existingVariationQuery->execute([$productId]);
                $existingVariationRows=$existingVariationQuery->fetchAll(PDO::FETCH_ASSOC);
                $existingVariationMap=[];foreach($existingVariationRows as $existingVariation)$existingVariationMap[(int)$existingVariation['id']]=$existingVariation;
                $submittedVariationRows=(array)($_POST['product_variations'][0]??[]);
                $variationPhotoUploads=$_FILES['product_variation_photos']??[];
                $readEditVariationUpload=static function(array $files,array $keys):array{$entry=[];foreach(['name','type','tmp_name','error','size'] as $field){$value=$files[$field]??null;foreach($keys as $key){if(!is_array($value)||!array_key_exists($key,$value)){$value=null;break;}$value=$value[$key];}$entry[$field]=$value;}return $entry;};
                $variationDirectory=dirname(__DIR__).'/public/uploads/products/'.$productCodeFolder.'/Variation Photos';
                $keptVariationIds=[];$seenVariationLabels=[];
                foreach($submittedVariationRows as $variationIndex=>$variationInput){
                    if(!is_array($variationInput))continue;
                    $attributes=[];
                    foreach(['color'=>'Color','size'=>'Size','storage'=>'Storage','type'=>'Type','others'=>'Others'] as $key=>$label){$value=trim((string)($variationInput[$key]??''));if($value!==''){if(mb_strlen($value)>140)throw new RuntimeException($label.' must be 140 characters or fewer.');$attributes[$label]=$value;}}
                    $dimensionParts=[];
                    foreach(['length'=>'Length (L)','width'=>'Width (W)','height'=>'Height (H)','diameter'=>'Diameter (Ø)'] as $key=>$label){$value=trim((string)($variationInput[$key]??''));if($value!==''){if(!is_numeric($value)||(float)$value<=0)throw new RuntimeException($label.' must be a positive number.');$unit=trim((string)($variationInput[$key.'_unit']??'cm'));if(!in_array($unit,['mm','cm','m','inch','foot','yard'],true))throw new RuntimeException('Invalid dimension unit for '.$label.'.');$dimensionParts[]=$label.': '.$value.' '.$unit;}}
                    if($dimensionParts)$attributes['Dimensions']=implode(' × ',$dimensionParts);
                    if(!$attributes)continue;
                    ksort($attributes,SORT_NATURAL|SORT_FLAG_CASE);
                    $label=implode(' / ',array_map(static fn($k,$v)=>$k.': '.$v,array_keys($attributes),array_values($attributes)));
                    if(isset($seenVariationLabels[$label]))throw new RuntimeException('Duplicate product variation: '.$label.'.');$seenVariationLabels[$label]=true;
                    $existingId=max(0,(int)($variationInput['id']??0));$existing=$existingVariationMap[$existingId]??null;
                    if($existingId>0&&!$existing)throw new RuntimeException('A variation record does not belong to this product.');
                    $file=$readEditVariationUpload($variationPhotoUploads,[0,(int)$variationIndex]);$hasUpload=(int)($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE;
                    $photoPath=(string)($existing['photo_path']??'');
                    $removeCurrentPhoto=(string)($variationInput['remove_photo']??'0')==='1';
                    if($existing&&$removeCurrentPhoto&&!$hasUpload)throw new RuntimeException('Upload a replacement photo after marking the current variation photo with X.');
                    if(!$existing&&!$hasUpload)throw new RuntimeException('Upload one photo for every new variation: '.$label.'.');
                    if($hasUpload){
                        if((int)$file['error']!==UPLOAD_ERR_OK)throw new RuntimeException('A variation photo could not be uploaded.');
                        $tmp=(string)$file['tmp_name'];$size=(int)$file['size'];if($size<1||$size>5*1024*1024||!is_uploaded_file($tmp))throw new RuntimeException('Each variation photo must be a valid image no larger than 5 MB.');
                        $info=@getimagesize($tmp);$mime=strtolower((string)($info['mime']??''));$ext=strtolower(pathinfo((string)$file['name'],PATHINFO_EXTENSION));$allowed=['image/jpeg'=>['jpg','jpeg'],'image/png'=>['png'],'image/webp'=>['webp'],'image/avif'=>['avif']];
                        if(!isset($allowed[$mime])||!in_array($ext,$allowed[$mime],true))throw new RuntimeException('Variation photos must be JPG, JPEG, WEBP, PNG, or AVIF images no larger than 5 MB.');
                        if(!is_dir($variationDirectory)&&!mkdir($variationDirectory,0755,true)&&!is_dir($variationDirectory))throw new RuntimeException('The product Variation Photos folder could not be created.');
                        $filename='variation_'.bin2hex(random_bytes(8)).'.'.$ext;$destination=$variationDirectory.DIRECTORY_SEPARATOR.$filename;if(!move_uploaded_file($tmp,$destination))throw new RuntimeException('A variation photo could not be saved.');
                        $photoPath='uploads/products/'.$productCodeFolder.'/Variation Photos/'.$filename;$uploadedEditMainFiles[]=$destination;
                    }
                    if(!$existing&&$photoPath==='')throw new RuntimeException('A photo is required for each variation.');
                    if($existing){$updateVariation=$pdo->prepare('UPDATE marketplace_product_variations SET variation_label=?,attributes_json=?,photo_path=?,sort_order=? WHERE id=? AND product_id=?');$updateVariation->execute([$label,json_encode($attributes,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$photoPath,(int)$variationIndex,$existingId,$productId]);}
                    else{$insertVariation=$pdo->prepare('INSERT INTO marketplace_product_variations(product_id,variation_label,attributes_json,photo_path,sort_order) VALUES(?,?,?,?,?)');$insertVariation->execute([$productId,$label,json_encode($attributes,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$photoPath,(int)$variationIndex]);$existingId=(int)$pdo->lastInsertId();}
                    $keptVariationIds[]=$existingId;
                    if($hasUpload&&!empty($existing['photo_path'])){$old=realpath(dirname(__DIR__).'/public/'.ltrim((string)$existing['photo_path'],'/'));$root=realpath(dirname(__DIR__).'/public');if($root&&$old&&str_starts_with($old,$root.DIRECTORY_SEPARATOR)&&is_file($old))@unlink($old);}
                }
                foreach($existingVariationMap as $oldId=>$oldVariation){if(!in_array($oldId,$keptVariationIds,true)){$deleteVariation=$pdo->prepare('DELETE FROM marketplace_product_variations WHERE id=? AND product_id=?');$deleteVariation->execute([$oldId,$productId]);$old=realpath(dirname(__DIR__).'/public/'.ltrim((string)$oldVariation['photo_path'],'/'));$root=realpath(dirname(__DIR__).'/public');if($root&&$old&&str_starts_with($old,$root.DIRECTORY_SEPARATOR)&&is_file($old))@unlink($old);}}
                // Remove marked files only after their database rows have been removed.
                $publicPhotoRoot=realpath(dirname(__DIR__).'/public');
                foreach($removedPhotoPaths as $removedRelativePath){$candidatePhotoFile=dirname(__DIR__).'/public/'.ltrim(str_replace('\\','/',$removedRelativePath),'/');$resolvedPhotoFile=realpath($candidatePhotoFile);if($publicPhotoRoot&&$resolvedPhotoFile&&str_starts_with($resolvedPhotoFile,$publicPhotoRoot.DIRECTORY_SEPARATOR)&&is_file($resolvedPhotoFile))@unlink($resolvedPhotoFile);}
                foreach($migratedOldPhotoFiles as $oldMigratedFile)if(is_file($oldMigratedFile))@unlink($oldMigratedFile);
                $categoryChanged = (int)($existingProduct['category_id'] ?? 0) !== (int)($newCategoryId ?? 0);
                $subcategoryChanged = (int)($existingProduct['subcategory_id'] ?? 0) !== (int)($newSubcategoryId ?? 0);
                $nameChanged = (string)$existingProduct['product_name'] !== $row[0];
                $modelChanged = (string)($existingProduct['model'] ?? '') !== $row[3];
                $descriptionChanged = (string)($existingProduct['description'] ?? '') !== $row[7];
                $photoChanged = !empty($removedMainPhotos) || !empty($newMainPhotoPaths);
                $brandChanged = (string)($existingProduct['brand'] ?? '') !== $row[2];
                $changedCount = (int)$categoryChanged + (int)$subcategoryChanged + (int)$nameChanged + (int)$modelChanged + (int)$descriptionChanged + (int)$photoChanged + (int)$brandChanged;
                if (($categoryChanged || $subcategoryChanged) && $changedCount === (int)$categoryChanged + (int)$subcategoryChanged) {
                    $marketplaceProductEditSuccess = ['type'=>'category','old_category'=>(string)($existingProduct['category_name'] ?? 'Uncategorized'),'new_category'=>(string)($newCategoryName ?? 'Uncategorized'),'subcategory'=>(string)($newSubcategoryName ?? 'None')];
                } elseif ($nameChanged && $changedCount === 1) {
                    $marketplaceProductEditSuccess = ['type'=>'name','old_name'=>(string)$existingProduct['product_name'],'new_name'=>$row[0]];
                } elseif ($modelChanged && $changedCount === 1) {
                    $marketplaceProductEditSuccess = ['type'=>'model','old_model'=>(string)($existingProduct['model'] ?? ''),'new_model'=>$row[3],'product_name'=>$row[0]];
                } elseif ($descriptionChanged && $changedCount === 1) {
                    $marketplaceProductEditSuccess = ['type'=>'description','product_name'=>$row[0]];
                } elseif ($photoChanged && $changedCount === 1) {
                    $marketplaceProductEditSuccess = ['type'=>'photo','product_name'=>$row[0]];
                } else {
                    $marketplaceProductEditSuccess = ['type'=>'details','product_name'=>$row[0]];
                }
                $marketplaceNotice = '';
                $marketplaceTab = 'products';
                $marketplaceEditProductId = 0;
            } else {
                foreach ($rows as $candidateRow) {
                    $duplicateProductQuery = $pdo->prepare("SELECT id FROM marketplace_products
                        WHERE category_id <=> ? AND subcategory_id <=> ?
                          AND LOWER(TRIM(product_name)) = LOWER(?)
                          AND LOWER(TRIM(COALESCE(brand, ''))) = LOWER(?)
                          AND LOWER(TRIM(COALESCE(model, ''))) = LOWER(?)
                          AND TRIM(COALESCE(description, '')) = ?
                        LIMIT 1");
                    $duplicateProductQuery->execute([$candidateRow[8] ?: null,$candidateRow[9] ?: null,$candidateRow[0],$candidateRow[2],$candidateRow[3],$candidateRow[7]]);
                    if ($duplicateProductQuery->fetchColumn()) {
                        $marketplaceDuplicateProduct = true;
                        $marketplaceProductInputRows = array_map(static fn($row) => [
                            'category_id'=>$row[8], 'subcategory_id'=>$row[9], 'product_name'=>$row[0],
                            'brand'=>$row[2], 'model'=>$row[3], 'description'=>$row[7]
                        ], $rows);
                        throw new RuntimeException('DUPLICATE_PRODUCT_MATCH');
                    }
                }
                $reservedCodes = [];
                foreach ($rows as &$row) {
                    do {
                        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
                        $suffix = '';
                        for ($i = 0; $i < 8; $i++) $suffix .= $alphabet[random_int(0, 61)];
                        $generatedCode = 'PROD_' . date('Y') . $suffix;
                        $exists = $pdo->prepare('SELECT 1 FROM marketplace_products WHERE product_code = ? LIMIT 1');
                        $exists->execute([$generatedCode]);
                    } while ($exists->fetchColumn() || in_array($generatedCode, $reservedCodes, true));
                    $row[1] = $generatedCode;
                    $reservedCodes[] = $generatedCode;
                    do {
                        $generatedBarcode = 'BC' . date('ymd') . str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                        $barcodeExists = $pdo->prepare('SELECT 1 FROM marketplace_products WHERE barcode_value = ? LIMIT 1');
                        $barcodeExists->execute([$generatedBarcode]);
                    } while ($barcodeExists->fetchColumn());
                    $row[31] = $generatedBarcode;
                }
                unset($row);
                $uploadedProductFiles = [];
                $createdProductFolders = [];
                $productPhotoUploads = $_FILES['product_photos'] ?? [];
                $productVariationPhotoUploads = $_FILES['product_variation_photos'] ?? [];
                $uploadDirectory = dirname(__DIR__) . '/public/uploads/products';
                if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) throw new RuntimeException('The product photo upload folder could not be created.');
                $readNestedUpload = static function(array $files, array $keys): array {
                    $entry = [];
                    foreach (['name','type','tmp_name','error','size'] as $field) {
                        $value = $files[$field] ?? null;
                        foreach ($keys as $key) { if (!is_array($value) || !array_key_exists($key,$value)) { $value=null; break; } $value=$value[$key]; }
                        $entry[$field]=$value;
                    }
                    return $entry;
                };
                $saveProductImage = static function(array $file,string $directory,string $filenameBase): ?string {
                    $error=(int)($file['error']??UPLOAD_ERR_NO_FILE);
                    if($error===UPLOAD_ERR_NO_FILE)return null;
                    if($error!==UPLOAD_ERR_OK)throw new RuntimeException('A product image could not be uploaded.');
                    $tmp=(string)($file['tmp_name']??'');$size=(int)($file['size']??0);
                    if($size<1||$size>5*1024*1024||!is_uploaded_file($tmp))throw new RuntimeException('Each product image must be a valid image no larger than 5 MB.');
                    $info=@getimagesize($tmp);$mime=strtolower((string)($info['mime']??''));$ext=strtolower(pathinfo((string)($file['name']??''),PATHINFO_EXTENSION));
                    $allowed=['image/jpeg'=>['jpg','jpeg'],'image/png'=>['png'],'image/webp'=>['webp'],'image/avif'=>['avif']];
                    if(!isset($allowed[$mime])||!in_array($ext,$allowed[$mime],true))throw new RuntimeException('Product photos must be JPG, JPEG, WEBP, PNG, or AVIF images smaller than 5 MB.');
                    $destination=$directory.'/'.$filenameBase.'.'.$ext;if(!move_uploaded_file($tmp,$destination))throw new RuntimeException('A product image could not be saved.');return $destination;
                };
                $pdo->beginTransaction();
                try {
                    $insert=$pdo->prepare('INSERT INTO marketplace_products(category_id,subcategory_id,seller_account_id,product_name,product_code,barcode_value,brand,model,manufacturer,supply_chain_entity,country_of_origin,description,uom,retail_price,vat_rate,percentage_tax_rate,income_tax_rate,withholding_tax_rate,other_tax_rate,discount_type,discount_value,selling_price,batch_number,weight,weight_unit,height,length,width,dimension_unit,depth,product_status,photo_path) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NULL)');
                    $photoUpdate=$pdo->prepare('UPDATE marketplace_products SET photo_path=? WHERE id=?');
                    $photoInsert=$pdo->prepare('INSERT INTO marketplace_product_photos(product_id,photo_path,sort_order) VALUES(?,?,?)');
                    $tagInsert=$pdo->prepare('INSERT INTO marketplace_product_tags(product_id,tag_type,tag_value,photo_path,sort_order) VALUES(?,?,?,?,?)');
                    foreach($rows as $index=>$row){
                        $insert->execute([$row[8]?:null,$row[9]?:null,$row[32],$row[0],$row[1],$row[31],$row[2]?:null,$row[3]?:null,$row[4]?:null,$row[5]?:null,$row[6]?:null,$row[7]?:null,$row[12]?:null,$row[13],$row[14],$row[26],$row[15],$row[16],$row[17],$row[18],$row[19],$row[20],$row[21]?:null,$row[22]!==''?$row[22]:null,$row[27]?:null,$row[23]!==''?$row[23]:null,$row[28]!==''?$row[28]:null,$row[29]!==''?$row[29]:null,$row[30]?:null,$row[24]!==''?$row[24]:null,$row[25]]);
                        $newProductId=(int)$pdo->lastInsertId();$uploadIndex=(int)($row[10]??$index);
                        $safeName=trim((string)preg_replace('/[^A-Za-z0-9]+/','_',$row[0]),'_');if($safeName==='')$safeName='product';
                        $folderName=trim((string)$row[1]);if($folderName===''||!preg_match('/^[A-Za-z0-9_-]+$/',$folderName))throw new RuntimeException('The generated Product Code is invalid for its photo folder.');$folder=$uploadDirectory.'/'.$folderName;
                        if(!is_dir($folder)&&!mkdir($folder,0755,true)&&!is_dir($folder))throw new RuntimeException('The product-specific photo folder could not be created.');
                        $createdProductFolders[]=$folder;$submittedMainPhotoNames=$productPhotoUploads['name'][$uploadIndex]??[];if(is_array($submittedMainPhotoNames)&&count(array_filter($submittedMainPhotoNames,static fn($name):bool=>trim((string)$name)!==''))>5)throw new RuntimeException('You can upload a maximum of 5 main photos per product.');$count=0;$firstPath=null;
                        for($photoIndex=0;$photoIndex<5;$photoIndex++){
                            $file=$readNestedUpload($productPhotoUploads,[$uploadIndex,$photoIndex]);if((int)($file['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE)continue;
                            $safeBrand=trim((string)preg_replace('/[^A-Za-z0-9]+/','_',$row[2]),'_');if($safeBrand==='')$safeBrand='brand';$mainFolder=$folder.'/Main Photos';if(!is_dir($mainFolder)&&!mkdir($mainFolder,0755,true)&&!is_dir($mainFolder))throw new RuntimeException('The main-photos folder could not be created.');$base=$safeName.'_'.$safeBrand.'_'.str_pad((string)($count+1),2,'0',STR_PAD_LEFT);$saved=$saveProductImage($file,$mainFolder,$base);if($saved===null)continue;
                            $relative='uploads/products/'.$folderName.'/Main Photos/'.basename($saved);$photoInsert->execute([$newProductId,$relative,$count]);
                            if($firstPath===null)$firstPath=$relative;$uploadedProductFiles[]=$saved;$count++;
                        }
                        if($count<1)throw new RuntimeException('At least one main photo is required for "'.$row[0].'".');
                        $photoUpdate->execute([$firstPath,$newProductId]);
                        $variationInsert=$pdo->prepare('INSERT INTO marketplace_product_variations(product_id,variation_label,attributes_json,photo_path,sort_order) VALUES(?,?,?,?,?)');
                        foreach(($row[11]??[]) as $variationOrder=>$variationData){
                            $variationFile=$readNestedUpload($productVariationPhotoUploads,[$uploadIndex,(int)$variationData['row']]);
                            if((int)($variationFile['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK)throw new RuntimeException('Upload one photo for every variation row: '.$variationData['label'].'.');
                            $variationFolder=$folder.'/Variation Photos';
                            if(!is_dir($variationFolder)&&!mkdir($variationFolder,0755,true)&&!is_dir($variationFolder))throw new RuntimeException('The variation-photos folder could not be created.');
                            $slug=trim((string)preg_replace('/[^A-Za-z0-9]+/','_',$variationData['label']),'_');if($slug==='')$slug='variation';
                            $saved=$saveProductImage($variationFile,$variationFolder,$safeName.'_'.$safeBrand.'_variation_'.strtolower($slug));
                            if($saved===null)throw new RuntimeException('A variation photo could not be saved.');
                            $path='uploads/products/'.$folderName.'/Variation Photos/'.basename($saved);$uploadedProductFiles[]=$saved;
                            $variationInsert->execute([$newProductId,$variationData['label'],json_encode($variationData['attributes'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$path,(int)$variationOrder]);
                        }
                    }
                    $pdo->commit();
                } catch(Throwable $insertError) {
                    if($pdo->inTransaction())$pdo->rollBack();
                    foreach($uploadedProductFiles as $file)if(is_file($file))@unlink($file);
                    foreach($createdProductFolders as $folder)if(is_dir($folder)){
                        $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
                        foreach($iterator as $item)$item->isDir()?@rmdir($item->getPathname()):@unlink($item->getPathname());@rmdir($folder);
                    }
                    throw $insertError;
                }
                $marketplaceCreatedProducts = array_map(static fn($row) => ['name'=>$row[0], 'code'=>$row[1], 'barcode'=>$row[31] ?? '', 'brand'=>$row[2] ?? '', 'model'=>$row[3] ?? ''], $rows);
                $marketplaceNotice = '';
                $marketplaceTab = 'products';
                $marketplaceEditProductId = 0;
            }
        } elseif ($action === 'marketplace_save_inventory') {
            $inventoryId = max(0, (int)($_POST['inventory_id'] ?? 0));
            $productId = max(0, (int)($_POST['inventory_product_id'] ?? 0));
            $variationId = max(0, (int)($_POST['inventory_variation_id'] ?? 0));
            $ownershipCheck = $pdo->prepare('SELECT seller_account_id FROM marketplace_products WHERE id=? LIMIT 1');
            $ownershipCheck->execute([$productId]);
            $inventoryOwner = $ownershipCheck->fetchColumn();
            if ($inventoryOwner === false) throw new RuntimeException('The selected product could not be verified.');
            if ($inventoryOwner !== null && $inventoryOwner !== false) throw new RuntimeException('Creator and seller inventory records are view-only for administrators.');
            $batchNumber = trim((string)($_POST['batch_number'] ?? ''));
            $submittedBatchNumbers = [$batchNumber];
            // SKU is an internal unique row key; the user-facing Batch/Lot No. identifies each inventory batch.
            $sku = '';

            $stock = max(0, (float)str_replace(',', '', (string)($_POST['stock_on_hand'] ?? 0)));
            $sold = max(0, (int)($_POST['sold'] ?? 0));
            $storageLocation = trim((string)($_POST['storage_location'] ?? ''));
            $number = static fn($key) => max(0, (float)str_replace(',', '', (string)($_POST[$key] ?? 0)));
            if ($inventoryId === 0) {
                $quantityToAdd = $number('quantity_to_add');
                $sourceInventoryId = max(0, (int)($_POST['source_inventory_id'] ?? 0));
                $currentStockOnHand = 0.0;
                if ($sourceInventoryId > 0) {
                    $sourceStockQuery = $pdo->prepare('SELECT stock_on_hand,storage_location FROM marketplace_inventory WHERE id=? AND product_id=? AND (variation_id <=> ?) LIMIT 1');
                    $sourceStockQuery->execute([$sourceInventoryId,$productId,$variationId ?: null]);
                    $sourceStockValue = $sourceStockQuery->fetchColumn();
                    if ($sourceStockValue !== false) $currentStockOnHand = max(0.0,(float)$sourceStockValue);
                }
                $stock = $currentStockOnHand + $quantityToAdd;
            } else {
                $additionalQuantity = $number('add_quantity');
                $existingInventoryStock = $pdo->prepare('SELECT stock_on_hand FROM marketplace_inventory WHERE id=? AND product_id=? AND (variation_id <=> ?) LIMIT 1');
                $existingInventoryStock->execute([$inventoryId,$productId,$variationId ?: null]);
                $existingStockRow = $existingInventoryStock->fetch(PDO::FETCH_ASSOC);
                if (!$existingStockRow) throw new RuntimeException('The selected inventory record could not be verified.');
                $stock = max(0.0,(float)$existingStockRow['stock_on_hand']) + $additionalQuantity;
                $storageLocation = (string)($existingStockRow['storage_location'] ?? '');
            }
            $averageDailyUsage = $number('average_daily_usage');
            $maxDailyUsage = $number('max_daily_usage');
            $averageLeadTime = $number('average_lead_time');
            $maxLeadTime = $number('max_lead_time');
            $safetyStockLevel = max(0, ($maxDailyUsage * $maxLeadTime) - ($averageDailyUsage * $averageLeadTime));
            $targetStockLevel = $number('target_stock_level');
            $onOrderStock = $number('on_order_stock');
            $backorders = $number('backorders');
            $reorderPoint = ($averageDailyUsage * $averageLeadTime) + $safetyStockLevel;
            $reorderQuantity = max(0, $targetStockLevel - ($stock + $onOrderStock - $backorders));
            $stockValue = 0.0;
            $status = trim((string)($_POST['inventory_status'] ?? 'Sufficient'));
            $stockStatus = trim((string)($_POST['stock_status'] ?? 'Available'));
            $expirationDateInput = trim((string)($_POST['expiration_date'] ?? ''));
            $expirationDate = '';
            if ($expirationDateInput !== '') {
                $parsedExpirationDate = DateTime::createFromFormat('!F j, Y', $expirationDateInput);
                $dateErrors = DateTime::getLastErrors();
                if (!$parsedExpirationDate || ($dateErrors && ($dateErrors['warning_count'] || $dateErrors['error_count']))) throw new RuntimeException('Enter the expiration date in the format July 10, 2026.');
                $expirationDate = $parsedExpirationDate->format('Y-m-d');
            }
            if ($batchNumber === '') throw new RuntimeException('Please enter a Batch / Lot Number.');
            $batchDuplicate = $pdo->prepare('SELECT id FROM marketplace_inventory WHERE product_id=? AND (variation_id <=> ?) AND batch_number=? AND id<>? LIMIT 1');
            $batchDuplicate->execute([$productId,$variationId ?: null,$batchNumber,$inventoryId]);
            if ($batchDuplicate->fetchColumn()) throw new RuntimeException('Batch / Lot Number "' . $batchNumber . '" already has an inventory record for the selected item/variation. Enter a different number.');
            $reorderStatuses = ['Sufficient','Low Stock','Critical','On Order','Overstocked'];
            $stockStatuses = ['Available','On Hand','Reserved','In Transit','Expired','Damaged','Quarantined','Out of Stock'];
            if ($inventoryId === 0) {
                $derivedStatuses = $deriveMarketplaceInventoryStatuses([
                    'stock_on_hand' => $stock, 'sold' => $sold, 'on_order_stock' => $onOrderStock,
                    'reorder_point' => $reorderPoint, 'stock_status' => $stockStatus
                ]);
                $status = $derivedStatuses['reorder_status'];
                $stockStatus = $derivedStatuses['stock_status'];
            }
            if ($inventoryId === 0 && !in_array($stockStatus, $stockStatuses, true)) throw new RuntimeException('Choose a valid Stock Status.');
            if ($sold > $stock) throw new RuntimeException('Sold quantity cannot exceed Stock on Hand.');
            $productCheck = $pdo->prepare('SELECT id,product_name,product_code,manufacturer,supply_chain_entity,retail_price,selling_price FROM marketplace_products WHERE id=? LIMIT 1');
            $productCheck->execute([$productId]);
            if ($inventoryId===0 && $variationId>0) { $variationCheck=$pdo->prepare('SELECT id FROM marketplace_product_variations WHERE id=? AND product_id=? LIMIT 1');$variationCheck->execute([$variationId,$productId]);if(!$variationCheck->fetchColumn())throw new RuntimeException('The selected product variation is invalid.'); }
            $selectedInventoryProduct = $productCheck->fetch(PDO::FETCH_ASSOC);
            if (!$selectedInventoryProduct) throw new RuntimeException('Select a valid product before saving inventory.');

            if ($inventoryId === 0) {
                $supplyEntity = trim((string)($selectedInventoryProduct['supply_chain_entity'] ?? ''));
                if (!in_array($supplyEntity, $marketplaceSupplyEntities, true)) $supplyEntity = 'Manufacturer';
                $retailPrice = max(0, (float)($selectedInventoryProduct['selling_price'] ?? $selectedInventoryProduct['retail_price'] ?? 0));
                $sellingPrice = $retailPrice;
                $unitPrice = $sellingPrice;
                $stockValue = round($quantityToAdd * $sellingPrice, 2);
                $stmt = $pdo->prepare('INSERT INTO marketplace_inventory(product_id,variation_id,sku,batch_number,added_quantity,supply_chain_type,stock_on_hand,sold,tax_rate,vat_rate,percentage_tax_rate,income_tax_rate,withholding_tax_rate,other_tax_rate,unit_price,retail_price,selling_price,stock_value,status,storage_location,reorder_point,reorder_quantity,average_daily_usage,max_daily_usage,average_lead_time,max_lead_time,safety_stock_level,target_stock_level,on_order_stock,backorders,expiration_date,stock_status,last_updated_details,latest_loaded) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW())');
                $sku = 'INV-' . strtoupper(bin2hex(random_bytes(8)));
                $stmt->execute([$productId,$variationId ?: null,$sku,$batchNumber,$stock,$supplyEntity,$stock,$sold,0,0,0,0,0,0,$unitPrice,$retailPrice,$sellingPrice,$stockValue,$status,$storageLocation ?: null,$reorderPoint,$reorderQuantity,$averageDailyUsage,$maxDailyUsage,$averageLeadTime,$maxLeadTime,$safetyStockLevel,$targetStockLevel,$onOrderStock,$backorders,$expirationDate ?: null,$stockStatus,'Initial inventory record created']);
                $marketplaceInventoryCreateSuccess = ['product_name'=>(string)$selectedInventoryProduct['product_name'],'product_id'=>(string)($selectedInventoryProduct['product_code'] ?? '')];
            } else {
                // Preserve the established Edit Inventory workflow and its existing tax / metadata fields.
                $vatRate = max(0, (float)str_replace(',', '', str_replace('%', '', (string)($_POST['vat_rate'] ?? 0)))) / 100;
                $percentageTaxRate = max(0, (float)str_replace(',', '', str_replace('%', '', (string)($_POST['percentage_tax_rate'] ?? 0)))) / 100;
                $incomeTaxRate = max(0, (float)str_replace(',', '', str_replace('%', '', (string)($_POST['income_tax_rate'] ?? 0)))) / 100;
                $withholdingTaxRate = max(0, (float)str_replace(',', '', str_replace('%', '', (string)($_POST['withholding_tax_rate'] ?? 0)))) / 100;
                $otherTaxRate = max(0, (float)str_replace(',', '', str_replace('%', '', (string)($_POST['other_tax_rate'] ?? 0)))) / 100;
                $tax = $vatRate + $percentageTaxRate + $incomeTaxRate + $withholdingTaxRate + $otherTaxRate;
                $retailPrice = max(0, (float)str_replace(',', '', (string)($_POST['retail_price'] ?? 0)));
                $sellingPrice = round($retailPrice * (1 + $tax), 2);
                $unitPrice = $sellingPrice;
                $status = trim((string)($_POST['inventory_status'] ?? 'Sufficient'));
                $reorderPoint = max(0, (float)str_replace(',', '', (string)($_POST['reorder_point'] ?? 0)));
                $reorderQuantity = max(0, $targetStockLevel - ($stock + $onOrderStock - $backorders));
                $derivedStatuses = $deriveMarketplaceInventoryStatuses([
                    'stock_on_hand' => $stock, 'sold' => $sold, 'on_order_stock' => $onOrderStock,
                    'reorder_point' => $reorderPoint, 'stock_status' => $stockStatus
                ]);
                $status = $derivedStatuses['reorder_status'];
                $stockStatus = $derivedStatuses['stock_status'];
                $manufacturer = trim((string)($_POST['manufacturer'] ?? ''));
                $supplyEntity = trim((string)($_POST['supply_chain_type'] ?? ''));
                $country = trim((string)($_POST['country_of_origin'] ?? ''));
                if (!in_array($supplyEntity, $marketplaceSupplyEntities, true)) throw new RuntimeException('Choose a valid Supply Chain Type.');
                $productMetaUpdate = $pdo->prepare('UPDATE marketplace_products SET manufacturer=?,supply_chain_entity=?,country_of_origin=? WHERE id=?');
                $productMetaUpdate->execute([$manufacturer ?: null,$supplyEntity ?: null,$country ?: null,$productId]);
                $beforeStmt = $pdo->prepare('SELECT i.batch_number,i.supply_chain_type,i.stock_on_hand,i.sold,i.storage_location,i.reorder_point,i.reorder_quantity,i.status,i.vat_rate,i.percentage_tax_rate,i.income_tax_rate,i.withholding_tax_rate,i.other_tax_rate,i.retail_price,p.manufacturer,p.country_of_origin FROM marketplace_inventory i INNER JOIN marketplace_products p ON p.id=i.product_id WHERE i.id=? LIMIT 1');
                $beforeStmt->execute([$inventoryId]);
                $beforeInventory = $beforeStmt->fetch(PDO::FETCH_ASSOC) ?: [];
                $changedInventoryFields = [];
                $inventoryComparisons = [
                    'Batch Number' => [(string)($beforeInventory['batch_number'] ?? ''),$batchNumber],
                    'Supply Chain Type' => [(string)($beforeInventory['supply_chain_type'] ?? ''),$supplyEntity],
                    'Quantity on Hand' => [(float)($beforeInventory['stock_on_hand'] ?? 0),$stock],
                    'Sold Quantity' => [(float)($beforeInventory['sold'] ?? 0),$sold],
                    'Storage Location' => [(string)($beforeInventory['storage_location'] ?? ''),$storageLocation],
                    'Reorder Point' => [(float)($beforeInventory['reorder_point'] ?? 0),$reorderPoint],
                    'Reorder Quantity' => [(float)($beforeInventory['reorder_quantity'] ?? 0),$reorderQuantity],
                    'Reorder Status' => [(string)($beforeInventory['status'] ?? ''),$status],
                    'Manufacturer' => [(string)($beforeInventory['manufacturer'] ?? ''),$manufacturer],
                    'Country of Origin' => [(string)($beforeInventory['country_of_origin'] ?? ''),$country],
                    'Retail Price' => [(float)($beforeInventory['retail_price'] ?? 0),$retailPrice],
                    'VAT' => [(float)($beforeInventory['vat_rate'] ?? 0),$vatRate],
                    'Percentage Tax' => [(float)($beforeInventory['percentage_tax_rate'] ?? 0),$percentageTaxRate],
                    'Income Tax' => [(float)($beforeInventory['income_tax_rate'] ?? 0),$incomeTaxRate],
                    'Withholding Tax' => [(float)($beforeInventory['withholding_tax_rate'] ?? 0),$withholdingTaxRate],
                    'Other Taxes' => [(float)($beforeInventory['other_tax_rate'] ?? 0),$otherTaxRate],
                ];
                foreach ($inventoryComparisons as $fieldLabel => [$oldValue,$newValue]) if ($oldValue !== $newValue) $changedInventoryFields[] = $fieldLabel;
                $lastUpdatedDetails = $changedInventoryFields ? 'Updated: ' . implode(', ', $changedInventoryFields) : 'Inventory record details reviewed; no tracked fields changed.';
                $stockValue = round($stock * $retailPrice, 2);
                if (!in_array($stockStatus, $stockStatuses, true)) throw new RuntimeException('Choose a valid Stock Status.');
                $stmt = $pdo->prepare('UPDATE marketplace_inventory SET product_id=?,batch_number=?,supply_chain_type=?,stock_on_hand=?,sold=?,tax_rate=?,vat_rate=?,percentage_tax_rate=?,income_tax_rate=?,withholding_tax_rate=?,other_tax_rate=?,unit_price=?,retail_price=?,selling_price=?,stock_value=?,status=?,storage_location=?,reorder_point=?,reorder_quantity=?,average_daily_usage=?,max_daily_usage=?,average_lead_time=?,max_lead_time=?,safety_stock_level=?,target_stock_level=?,on_order_stock=?,backorders=?,expiration_date=?,stock_status=?,last_updated_details=? WHERE id=?');
                $stmt->execute([$productId,$batchNumber,$supplyEntity,$stock,$sold,$tax,$vatRate,$percentageTaxRate,$incomeTaxRate,$withholdingTaxRate,$otherTaxRate,$unitPrice,$retailPrice,$sellingPrice,$stockValue,$status,$storageLocation ?: null,$reorderPoint,$reorderQuantity,$averageDailyUsage,$maxDailyUsage,$averageLeadTime,$maxLeadTime,$safetyStockLevel,$targetStockLevel,$onOrderStock,$backorders,$expirationDate ?: null,$stockStatus,$lastUpdatedDetails,$inventoryId]);
                $marketplaceInventoryUpdateSuccess = ['product_name'=>(string)($selectedInventoryProduct['product_name'] ?? ''),'product_id'=>(string)($selectedInventoryProduct['product_code'] ?? ''),'inventory_id'=>$inventoryId];
            }
            $marketplaceNotice = '';
            $marketplaceTab = 'inventory';
            $marketplaceEditInventoryId = $inventoryId > 0 ? $inventoryId : 0;
        } elseif ($action === 'marketplace_add_stock') {
            $inventoryId = max(0, (int)($_POST['inventory_id'] ?? 0));
            $quantityInput = str_replace(',', '', trim((string)($_POST['load_quantity'] ?? '')));
            $quantity = is_numeric($quantityInput) ? (float)$quantityInput : 0.0;
            if ($inventoryId <= 0) throw new RuntimeException('The inventory record could not be found.');
            if (!is_finite($quantity) || $quantity <= 0) throw new RuntimeException('Enter a loaded quantity greater than zero.');

            // Added Quantity is the latest amount received; Stock on Hand is cumulative.
            $inventoryExists = $pdo->prepare('SELECT id,stock_on_hand,sold,on_order_stock,backorders,target_stock_level,reorder_point,stock_status,selling_price FROM marketplace_inventory WHERE id=? LIMIT 1');
            $inventoryExists->execute([$inventoryId]);
            $currentInventory = $inventoryExists->fetch(PDO::FETCH_ASSOC);
            if (!$currentInventory) throw new RuntimeException('The inventory record could not be found.');

            $newStockOnHand = max(0.0, (float)$currentInventory['stock_on_hand']) + $quantity;
            $onOrderStock = max(0.0, (float)$currentInventory['on_order_stock']);
            $backorders = max(0.0, (float)$currentInventory['backorders']);
            $targetStockLevel = max(0.0, (float)$currentInventory['target_stock_level']);
            $reorderPoint = max(0.0, (float)$currentInventory['reorder_point']);
            $reorderQuantity = max(0.0, $targetStockLevel - ($newStockOnHand + $onOrderStock - $backorders));
            $derivedStatuses = $deriveMarketplaceInventoryStatuses([
                'stock_on_hand' => $newStockOnHand, 'sold' => $currentInventory['sold'],
                'on_order_stock' => $onOrderStock, 'reorder_point' => $reorderPoint,
                'stock_status' => $currentInventory['stock_status']
            ]);
            $latestAddedQuantity = number_format($quantity, 2, '.', '');
            $stockUpdate = $pdo->prepare("
                UPDATE marketplace_inventory
                SET stock_on_hand=?,
                    added_quantity=?,
                    reorder_quantity=?,
                    status=?,
                    stock_status=?,
                    stock_value=?,
                    latest_loaded=NOW(),
                    last_updated_details=?
                WHERE id=?
            ");
            $stockUpdate->execute([
                number_format($newStockOnHand, 2, '.', ''),
                $latestAddedQuantity,
                number_format($reorderQuantity, 2, '.', ''),
                $derivedStatuses['reorder_status'],
                $derivedStatuses['stock_status'],
                number_format($newStockOnHand * max(0.0, (float)$currentInventory['selling_price']), 2, '.', ''),
                'Quantity to Add: ' . number_format($quantity, 2, '.', ',') . '; Stock on Hand increased to ' . number_format($newStockOnHand, 2, '.', ',') . '; statuses recalculated automatically',
                $inventoryId
            ]);
            $marketplaceNotice = 'Stock successfully loaded. Added Quantity now shows the latest quantity received.';
            $marketplaceTab = 'inventory';
        }
    } catch (Throwable $exception) {
        if(isset($uploadedEditMainFiles)&&is_array($uploadedEditMainFiles))foreach($uploadedEditMainFiles as $uploadedEditFile)if(is_file($uploadedEditFile))@unlink($uploadedEditFile);
        if (($action ?? '') === 'marketplace_save_product' && $exception instanceof RuntimeException && $exception->getMessage() === 'DUPLICATE_PRODUCT_MATCH') {
            $marketplaceDuplicateProduct = true;
            if (!$marketplaceProductInputRows) $marketplaceProductInputRows = [[
                'category_id'=>(int)($_POST['category_id'][0]??0), 'subcategory_id'=>(int)($_POST['subcategory_id'][0]??0),
                'product_name'=>trim((string)($_POST['product_name'][0]??'')), 'brand'=>trim((string)($_POST['brand'][0]??'')),
                'model'=>trim((string)($_POST['model'][0]??'')), 'description'=>trim((string)($_POST['description'][0]??''))
            ]];
            $marketplaceError = '';
        } elseif (($action ?? '') === 'marketplace_save_category' && $exception instanceof PDOException && (string)$exception->getCode() === '23000') {
            $marketplaceDuplicateCategoryName = trim((string)($_POST['category_name'] ?? ''));
            $marketplaceCategoryInputName = $marketplaceDuplicateCategoryName;
            $marketplaceCategoryInputDescription = trim((string)($_POST['category_description'] ?? ''));
            $marketplaceCategoryInputIcon = trim((string)($_POST['category_icon'] ?? 'tabler:category'));
            if (!preg_match('/^tabler:[a-z0-9-]{1,80}$/', $marketplaceCategoryInputIcon)) $marketplaceCategoryInputIcon = 'tabler:category';
        } elseif (($action ?? '') === 'marketplace_save_subcategory' && $exception instanceof PDOException && (string)$exception->getCode() === '23000') {
            $marketplaceDuplicateSubcategoryName = trim((string)($_POST['subcategory_name'] ?? ''));
            $marketplaceSubcategoryInputParentId = max(0, (int)($_POST['parent_category_id'] ?? 0));
            $marketplaceSubcategoryInputName = $marketplaceDuplicateSubcategoryName;
            $marketplaceSubcategoryInputDescription = trim((string)($_POST['subcategory_description'] ?? ''));
        } else {
            $marketplaceError = $exception instanceof PDOException && (string)$exception->getCode() === '23000'
                ? 'That category name or SKU already exists. Please use a unique value.'
                : $exception->getMessage();
        }
        $marketplaceTab = match ((string)($_POST['action'] ?? '')) {
            'marketplace_save_category','marketplace_save_subcategory','marketplace_delete_categories' => 'category',
            'marketplace_save_inventory','marketplace_add_stock' => 'inventory',
            default => 'products'
        };
    }
}

$marketplaceCategories = $pdo->query('SELECT id,parent_id,name,description,icon,created_at FROM marketplace_categories ORDER BY COALESCE(parent_id,id) DESC, (parent_id IS NULL) DESC, created_at DESC, id DESC')->fetchAll(PDO::FETCH_ASSOC);
$marketplaceProducts = $pdo->query("SELECT p.*,c.name AS category_name,sc.name AS subcategory_name,EXISTS(SELECT 1 FROM marketplace_inventory i WHERE i.product_id=p.id) AS inventory_id FROM marketplace_products p LEFT JOIN marketplace_categories c ON c.id=p.category_id LEFT JOIN marketplace_categories sc ON sc.id=p.subcategory_id ORDER BY p.id DESC")->fetchAll(PDO::FETCH_ASSOC);
$marketplaceProductPhotosByProduct = [];
$marketplacePhotoRows = $pdo->query('SELECT id,product_id,photo_path,sort_order FROM marketplace_product_photos ORDER BY product_id ASC,sort_order ASC,id ASC')->fetchAll(PDO::FETCH_ASSOC);
foreach ($marketplacePhotoRows as $photoRow) { $photoProductId=(int)$photoRow['product_id']; if(!isset($marketplaceProductPhotosByProduct[$photoProductId]))$marketplaceProductPhotosByProduct[$photoProductId]=[]; $marketplaceProductPhotosByProduct[$photoProductId][]=['id'=>(int)$photoRow['id'],'path'=>(string)$photoRow['photo_path']]; }
foreach($marketplaceProducts as $productRow){$photoProductId=(int)$productRow['id'];if(empty($marketplaceProductPhotosByProduct[$photoProductId])&&!empty($productRow['photo_path']))$marketplaceProductPhotosByProduct[$photoProductId]=[['id'=>0,'path'=>(string)$productRow['photo_path']]];}
$marketplaceProductExactVariationsByProduct=[];
$marketplaceExactVariationRows=$pdo->query('SELECT id,product_id,variation_label,attributes_json,photo_path,sort_order FROM marketplace_product_variations ORDER BY product_id ASC,sort_order ASC,id ASC')->fetchAll(PDO::FETCH_ASSOC);
foreach($marketplaceExactVariationRows as $variationRow){$variationProductId=(int)$variationRow['product_id'];if(!isset($marketplaceProductExactVariationsByProduct[$variationProductId]))$marketplaceProductExactVariationsByProduct[$variationProductId]=[];$attributes=json_decode((string)$variationRow['attributes_json'],true);$marketplaceProductExactVariationsByProduct[$variationProductId][]=['id'=>(int)$variationRow['id'],'attributes'=>is_array($attributes)?$attributes:[],'photo'=>(string)($variationRow['photo_path']??''),'label'=>(string)$variationRow['variation_label']];}
$marketplaceProductTagsByProduct = [];
$marketplaceProductVariationPhotosByProduct = [];
$marketplaceTagRows = $pdo->query('SELECT product_id,tag_type,tag_value,photo_path FROM marketplace_product_tags ORDER BY sort_order ASC,id ASC')->fetchAll(PDO::FETCH_ASSOC);
foreach ($marketplaceTagRows as $tagRow) {
    $tagProductId = (int)$tagRow['product_id'];
    $tagType = (string)$tagRow['tag_type'];
    if (!isset($marketplaceProductTagsByProduct[$tagProductId])) $marketplaceProductTagsByProduct[$tagProductId] = ['colors'=>[],'sizes'=>[],'storage'=>[],'type'=>[],'others'=>[]];
    if (isset($marketplaceProductTagsByProduct[$tagProductId][$tagType])) $marketplaceProductTagsByProduct[$tagProductId][$tagType][] = (string)$tagRow['tag_value'];
    if (!empty($tagRow['photo_path'])) { if (!isset($marketplaceProductVariationPhotosByProduct[$tagProductId])) $marketplaceProductVariationPhotosByProduct[$tagProductId] = []; $marketplaceProductVariationPhotosByProduct[$tagProductId][] = ['type'=>$tagType,'value'=>(string)$tagRow['tag_value'],'path'=>(string)$tagRow['photo_path']]; }
}
$marketplaceAddInventoryProduct = null;
$marketplaceAddInventoryCurrentStock = 0.0;
if ($marketplaceAddInventoryProductId > 0) {
    $candidateQuery=$pdo->prepare('SELECT p.*,v.variation_label,v.photo_path AS variation_photo_path FROM marketplace_products p LEFT JOIN marketplace_product_variations v ON v.id=? AND v.product_id=p.id WHERE p.id=? LIMIT 1');
    $candidateQuery->execute([$marketplaceAddInventoryVariationId ?: null,$marketplaceAddInventoryProductId]);
    $marketplaceAddInventoryProduct=$candidateQuery->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($marketplaceAddInventoryVariationId > 0 && empty($marketplaceAddInventoryProduct['variation_label'])) $marketplaceAddInventoryProduct=null;
    if ($marketplaceAddInventoryProduct && $marketplaceAddInventorySourceId > 0) {
        $sourceStockQuery = $pdo->prepare('SELECT stock_on_hand FROM marketplace_inventory WHERE id=? AND product_id=? AND (variation_id <=> ?) LIMIT 1');
        $sourceStockQuery->execute([$marketplaceAddInventorySourceId,$marketplaceAddInventoryProductId,$marketplaceAddInventoryVariationId ?: null]);
        $sourceStock = $sourceStockQuery->fetchColumn();
        if ($sourceStock !== false) $marketplaceAddInventoryCurrentStock = max(0.0,(float)$sourceStock);
    }
}
$marketplaceInventory = $pdo->query("SELECT p.id AS linked_product_id,p.seller_account_id AS linked_seller_account_id,p.product_name,p.product_code,p.brand,p.model,p.description,p.photo_path,p.manufacturer,p.supply_chain_entity,p.country_of_origin,c.name AS category_name,sc.name AS subcategory_name,v.id AS linked_variation_id,v.variation_label,v.photo_path AS variation_photo_path,i.id,i.product_id,i.variation_id,i.sku,i.batch_number,i.supply_chain_type,i.stock_on_hand,i.added_quantity,i.safety_stock_level,i.on_order_stock,i.stock_status,i.sold,i.tax_rate,i.vat_rate,i.percentage_tax_rate,i.income_tax_rate,i.withholding_tax_rate,i.other_tax_rate,i.unit_price,i.retail_price,i.selling_price,i.status,i.storage_location,i.reorder_point,i.reorder_quantity,i.last_updated_details,i.latest_loaded,i.created_at,i.updated_at,p.barcode_value,p.retail_price AS product_retail_price,p.selling_price AS product_selling_price FROM marketplace_products p LEFT JOIN marketplace_product_variations v ON v.product_id=p.id LEFT JOIN marketplace_inventory i ON i.product_id=p.id AND ((v.id IS NOT NULL AND i.variation_id=v.id) OR (v.id IS NULL AND i.variation_id IS NULL)) LEFT JOIN marketplace_categories c ON c.id=p.category_id LEFT JOIN marketplace_categories sc ON sc.id=p.subcategory_id ORDER BY COALESCE(i.created_at,p.created_at) DESC,COALESCE(v.sort_order,0),COALESCE(i.id,p.id) DESC")->fetchAll(PDO::FETCH_ASSOC);
$marketplaceInventoryGroups = [];
foreach ($marketplaceInventory as $inventoryItem) {
    $groupKey = (int)$inventoryItem['linked_product_id'] . ':' . (int)($inventoryItem['linked_variation_id'] ?? 0);
    if (!isset($marketplaceInventoryGroups[$groupKey])) {
        $marketplaceInventoryGroups[$groupKey] = $inventoryItem;
        $marketplaceInventoryGroups[$groupKey]['batches'] = [];
    }
    if (!empty($inventoryItem['id'])) $marketplaceInventoryGroups[$groupKey]['batches'][] = $inventoryItem;
}
$marketplaceInventory = array_values($marketplaceInventoryGroups);
$marketplaceTotalIncome = (float)$pdo->query('SELECT COALESCE(SUM(net_income),0) FROM marketplace_purchases')->fetchColumn();
$marketplaceProductCount = (int)$pdo->query('SELECT COUNT(*) FROM marketplace_products')->fetchColumn();
$marketplaceInventoryCount = (int)$pdo->query('SELECT COUNT(*) FROM marketplace_inventory')->fetchColumn();
$marketplacePurchaseCount = (int)$pdo->query('SELECT COUNT(*) FROM marketplace_purchases')->fetchColumn();
$marketplaceInvoiceCount = (int)$pdo->query('SELECT COUNT(*) FROM marketplace_invoices')->fetchColumn();
$marketplacePurchaseRows = $pdo->query("SELECT pu.id,pu.purchase_order_no,pu.net_income,pu.purchased_at,pi.product_name_snapshot,pi.category_snapshot,pi.brand_snapshot,pi.model_snapshot,pi.description_snapshot,pi.quantity,pi.total_price,p.photo_path FROM marketplace_purchases pu INNER JOIN marketplace_purchase_items pi ON pi.purchase_id=pu.id LEFT JOIN marketplace_products p ON p.id=pi.product_id ORDER BY pu.purchased_at DESC,pu.id DESC")->fetchAll(PDO::FETCH_ASSOC);
$marketplaceInvoiceRows = $pdo->query("SELECT inv.invoice_no,inv.buyer_name,inv.issued_at,pi.product_name_snapshot,pi.category_snapshot,pi.brand_snapshot,pi.model_snapshot,pi.description_snapshot,pi.quantity,pi.unit_price,pi.tax_rate,pi.total_price,pu.purchase_order_no,p.photo_path FROM marketplace_invoices inv INNER JOIN marketplace_purchases pu ON pu.id=inv.purchase_id INNER JOIN marketplace_purchase_items pi ON pi.purchase_id=pu.id LEFT JOIN marketplace_products p ON p.id=pi.product_id ORDER BY inv.issued_at DESC,inv.id DESC")->fetchAll(PDO::FETCH_ASSOC);
$marketplaceProductForm = null;
if ($marketplaceEditProductId > 0 || $marketplaceViewProductId > 0) {
    $targetId = $marketplaceEditProductId > 0 ? $marketplaceEditProductId : $marketplaceViewProductId;
    $stmt=$pdo->prepare('SELECT * FROM marketplace_products WHERE id=? LIMIT 1');$stmt->execute([$targetId]);$marketplaceProductForm=$stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}
$marketplaceInventoryForm = null;
$marketplaceInventoryBatches = [];
if ($marketplaceEditInventoryId > 0 || $marketplaceViewInventoryId > 0) {
    $targetId=$marketplaceEditInventoryId > 0 ? $marketplaceEditInventoryId : $marketplaceViewInventoryId;
    $stmt=$pdo->prepare('SELECT i.*,p.product_name,p.product_code,p.brand,p.model,p.manufacturer,p.supply_chain_entity,p.country_of_origin FROM marketplace_inventory i INNER JOIN marketplace_products p ON p.id=i.product_id WHERE i.id=? LIMIT 1');$stmt->execute([$targetId]);$marketplaceInventoryForm=$stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($marketplaceInventoryForm) {
        $batchListStmt = $pdo->prepare('SELECT id,batch_number FROM marketplace_inventory WHERE product_id=? AND (variation_id <=> ?) ORDER BY created_at ASC,id ASC');
        $batchListStmt->execute([(int)$marketplaceInventoryForm['product_id'],$marketplaceInventoryForm['variation_id'] !== null ? (int)$marketplaceInventoryForm['variation_id'] : null]);
        $marketplaceInventoryBatches = $batchListStmt->fetchAll(PDO::FETCH_ASSOC);
        $inventoryProductMeta = $pdo->prepare('SELECT product_name,product_code,brand,model,manufacturer,supply_chain_entity,country_of_origin FROM marketplace_products WHERE id=? LIMIT 1');
        $inventoryProductMeta->execute([(int)$marketplaceInventoryForm['product_id']]);
        $marketplaceInventoryForm = array_merge($marketplaceInventoryForm, $inventoryProductMeta->fetch(PDO::FETCH_ASSOC) ?: []);
    }
}
$money = static fn($value): string => '₱' . number_format((float)$value, 2);
$quantityFormat = static fn($value): string => number_format((float)$value, 2, '.', ',');
$taxFormat = static fn($value): string => number_format((float)$value * 100, 2, '.', '') . '%';
$date = static function($value): string { $time=strtotime((string)$value); return $time ? date('M d, Y · h:i A',$time) : '—'; };
$numberToWords = static function(int $number): string {
    if ($number <= 0) return 'Zero';
    $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
    $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
    $convertUnderThousand = static function(int $value) use ($ones, $tens): string {
        $words = [];
        if ($value >= 100) { $words[] = $ones[intdiv($value, 100)] . ' Hundred'; $value %= 100; }
        if ($value >= 20) { $words[] = $tens[intdiv($value, 10)] . (($value % 10) ? '-' . $ones[$value % 10] : ''); }
        elseif ($value > 0) { $words[] = $ones[$value]; }
        return implode(' ', $words);
    };
    $parts = [];
    foreach ([1000000000 => 'Billion', 1000000 => 'Million', 1000 => 'Thousand', 1 => ''] as $scale => $label) {
        if ($number >= $scale) {
            $chunk = intdiv($number, $scale);
            $number %= $scale;
            $parts[] = $convertUnderThousand($chunk) . ($label !== '' ? ' ' . $label : '');
        }
    }
    return implode(' ', $parts);
};
?>
<div class="admin-topline">
 <div><div class="eyebrow">Community commerce</div><h1 class="admin-heading">Marketplace</h1><p class="muted">Manage products, stock, categories, purchases and invoices.</p></div>
</div>
<style>
.marketplace-inventory-table{min-width:1180px}.marketplace-inventory-batch-cell{min-width:190px}.marketplace-inventory-batch-entry,.marketplace-inventory-batch-metrics{display:grid;gap:5px;padding:8px 0;border-bottom:1px solid rgba(255,255,255,.10)}.marketplace-inventory-batch-entry:last-child,.marketplace-inventory-batch-metrics:last-child{border-bottom:0}.marketplace-inventory-record{box-sizing:border-box;min-height:142px;align-content:start;display:grid;gap:6px;padding:8px 0;border-bottom:1px solid rgba(255,255,255,.10)}.marketplace-inventory-record:last-child{border-bottom:0}.marketplace-inventory-record .marketplace-edit-batch-lot{justify-self:start}.marketplace-inventory-batch-entry strong{overflow-wrap:anywhere}.marketplace-add-batch-lot,.marketplace-edit-batch-lot{display:inline-flex!important;width:max-content!important;max-width:100%;font-size:10px!important;padding:6px 8px!important;white-space:nowrap}.marketplace-inventory-no-batches{display:block;margin-top:8px;color:var(--muted)}.marketplace-inventory-actions .marketplace-add-batch-lot{display:inline-flex!important;flex:0 0 112px!important;width:112px!important;min-width:112px!important;max-width:112px!important;height:28px!important;min-height:28px!important;max-height:28px!important;box-sizing:border-box!important;align-items:center!important;justify-content:center!important;padding:0 5px!important;font-size:9px!important;line-height:1!important;white-space:nowrap!important;overflow:visible!important;text-overflow:clip!important}.marketplace-inventory-actions .btn,.marketplace-inventory-action-button{display:inline-flex!important;flex:0 0 54px!important;width:54px!important;min-width:54px!important;max-width:54px!important;height:28px!important;min-height:28px!important;max-height:28px!important;box-sizing:border-box!important;align-items:center!important;justify-content:center!important;margin:0!important;padding:0!important;font:700 10px Ubuntu,sans-serif!important;line-height:1!important;white-space:nowrap!important;text-decoration:none!important}.marketplace-inventory-product-select-cell{width:48px;min-width:48px;max-width:48px;text-align:center}.marketplace-inventory-product-select-cell input{display:block;width:16px!important;height:16px!important;min-width:16px!important;min-height:16px!important;max-width:16px!important;max-height:16px!important;margin:0 auto;box-sizing:border-box}.marketplace-inventory-select-all-cell{width:48px;min-width:48px;max-width:48px;text-align:center;vertical-align:middle!important}.marketplace-inventory-select-all-cell input{display:block;width:16px!important;height:16px!important;min-width:16px!important;min-height:16px!important;max-width:16px!important;max-height:16px!important;margin:0 auto;box-sizing:border-box;accent-color:#bd344b;cursor:pointer}.marketplace-inventory-checkbox-record{display:flex!important;align-items:flex-start!important;justify-content:center;min-height:142px;box-sizing:border-box;padding:8px 0;border-bottom:1px solid rgba(255,255,255,.10)}.marketplace-inventory-checkbox-record:last-child{border-bottom:0}.marketplace-inventory-table th,.marketplace-inventory-table td{vertical-align:top}.marketplace-inventory-product{min-width:245px;max-width:320px}.marketplace-inventory-product strong{display:block;color:var(--text);margin-bottom:5px}.marketplace-inventory-product small{display:block;white-space:normal;line-height:1.45;margin-top:2px}.marketplace-inventory-taxes{min-width:175px}.marketplace-inventory-taxes small{display:block;white-space:nowrap;line-height:1.55;margin:0 0 2px}.marketplace-inventory-status{display:inline-block;padding:5px 9px;border-radius:5px;font-size:11px;font-weight:800;white-space:nowrap;color:#171316;background:#d1d5db}.marketplace-inventory-status-available{background:#22c55e;color:#082b15}.marketplace-inventory-status-reserved{background:#fef08a;color:#574500}.marketplace-inventory-status-on-order{background:#bfdbfe;color:#12345b}.marketplace-inventory-status-low-stock{background:#f97316;color:#321600}.marketplace-inventory-status-on-hold{background:#9ca3af;color:#202124}.marketplace-inventory-status-quarantined{background:#a855f7;color:#fff}.marketplace-inventory-status-damaged-rejected{background:#111827;color:#fff}.marketplace-inventory-status-out-of-stock{background:#dc2626;color:#fff}.marketplace-inventory-status-dead-stock{background:#783f04;color:#fff}.marketplace-inventory-actions{display:flex;flex-direction:row;align-items:center;justify-content:flex-start;gap:7px;min-width:150px;white-space:nowrap}.marketplace-add-stock-form{display:flex;gap:5px;align-items:center;margin:0}.marketplace-add-stock-form input{width:58px;min-width:0;padding:7px 5px}.marketplace-inventory-actions .btn{justify-content:center}.marketplace-product-delete-confirm-card,.marketplace-product-delete-success-card{width:min(680px,calc(100vw - 36px));max-height:min(82vh,760px);overflow:auto}
.marketplace-product-delete-confirm-card #marketplace-products-delete-confirm-title{font-size:24px;line-height:1.25;margin:0 0 14px}.marketplace-product-delete-confirm-card p,.marketplace-product-delete-success-card p{color:#e8dfe2;line-height:1.65}.marketplace-product-delete-list{margin:14px 0 18px;color:#f3e9ec}.marketplace-product-delete-list.is-single-product{display:grid;gap:9px;padding:0;text-align:center}.marketplace-product-delete-list.is-single-product .marketplace-product-delete-detail{justify-content:center;text-align:center;width:100%}.marketplace-product-delete-detail{display:flex;align-items:baseline;gap:7px;flex-wrap:wrap;line-height:1.6}.marketplace-product-delete-list.is-multiple-products{padding:0;margin:14px 0 18px}.marketplace-product-delete-table-wrap{display:flex;justify-content:center;align-items:flex-start;width:100%;max-width:100%;text-align:left}.marketplace-product-delete-table{width:min(450px,100%);max-width:100%;margin:0;border:0;border-collapse:collapse;border-spacing:0;table-layout:fixed;color:#f3e9ec;text-align:left}.marketplace-product-delete-table tr,.marketplace-product-delete-table th,.marketplace-product-delete-table td{border:0!important;background:transparent!important}.marketplace-product-delete-table th{padding:5px 6px;text-align:left;vertical-align:middle;font-size:12px;font-weight:800;color:#f3e9ec;line-height:1.4}.marketplace-product-delete-table td{padding:5px 6px;text-align:left;vertical-align:middle;line-height:1.6;overflow-wrap:anywhere}.marketplace-product-delete-table th:first-child,.marketplace-product-delete-table .marketplace-delete-row-number{width:28px;text-align:right;white-space:nowrap;color:#f3e9ec;font-size:10px}.marketplace-product-delete-table th:nth-child(2),.marketplace-product-delete-table .marketplace-delete-product-id-cell{width:42%;text-align:left;font-size:12px}.marketplace-product-delete-table th:nth-child(3),.marketplace-product-delete-table .marketplace-delete-product-name-cell{width:58%;text-align:left;font-size:12px}.marketplace-product-delete-table .marketplace-delete-name{font-size:12px;font-weight:900}.marketplace-product-delete-table .marketplace-delete-code{font-size:12px;font-weight:900}.marketplace-product-delete-list li>span,.marketplace-product-delete-detail>span{color:#f3e9ec}.marketplace-delete-name{color:#ed526b!important;font-weight:900}.marketplace-delete-code,.marketplace-delete-count{color:#f1c94b!important;font-weight:900}.marketplace-product-delete-success-card{text-align:center}.marketplace-product-delete-success-card p{margin:12px 0 20px}.marketplace-seller-table{min-width:850px}.marketplace-seller-table tbody td{vertical-align:middle!important}.marketplace-seller-actions{display:flex;min-height:36px;align-items:center;align-content:center;gap:10px;flex-wrap:wrap}.marketplace-seller-status{white-space:nowrap}.marketplace-seller-status.pending-for-approval{background:rgba(241,190,65,.16);color:#f4ce63}.marketplace-seller-status.active{background:rgba(46,190,112,.16);color:#65dfa0}.marketplace-seller-status.inactive{background:rgba(225,66,78,.16);color:#ff858e}.marketplace-seller-status-form{display:inline-flex;align-items:center}.marketplace-seller-status-form .user-toggle{min-width:112px;height:36px}.marketplace-seller-status-form .user-toggle span:last-child{white-space:nowrap}.marketplace-seller-table .marketplace-product-select-cell{width:38px;text-align:center}.marketplace-seller-table .marketplace-seller-view-open{min-width:58px;padding:7px 13px;font:600 11px Ubuntu,sans-serif}.marketplace-seller-detail-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.marketplace-seller-detail{display:grid;gap:5px;padding:11px 12px;border:1px solid rgba(255,255,255,.12);border-radius:9px;background:rgba(255,255,255,.035);min-width:0}.marketplace-seller-detail>span{font:11px Ubuntu,sans-serif;color:#bcaeb4}.marketplace-seller-detail>strong{font:12px Ubuntu,sans-serif;color:#f5edf0;overflow-wrap:anywhere}.marketplace-seller-detail a{color:#f1bdca;text-decoration:underline}.marketplace-seller-decision-overlay{position:fixed;inset:0;z-index:2147483647;display:flex;align-items:center;justify-content:center;padding:20px;background:rgba(5,3,7,.82);backdrop-filter:blur(10px)}.marketplace-seller-decision-card{width:min(100%,460px);padding:28px 24px;text-align:center;border:1px solid rgba(255,255,255,.18);border-radius:16px;background:linear-gradient(145deg,#30212b,#151218);box-shadow:0 25px 80px rgba(0,0,0,.6)}.marketplace-seller-decision-card h2{margin:12px 0;color:#fff;font:800 19px Ubuntu,sans-serif}.marketplace-seller-decision-card p{margin:12px 0 22px;color:#f3e9ec;font:13px/1.7 Ubuntu,sans-serif}.marketplace-seller-decision-card p strong{color:#f1c94b;font-weight:900}.marketplace-seller-decision-card .marketplace-category-delete-success-ok{display:inline-flex;min-width:100px;justify-content:center;align-items:center}
.marketplace-seller-view-overlay,.marketplace-seller-delete-overlay{position:fixed;inset:0;z-index:2147483000;display:flex;align-items:center;justify-content:center;padding:20px;background:rgba(5,3,7,.78);backdrop-filter:blur(10px)}.marketplace-seller-view-overlay[hidden],.marketplace-seller-delete-overlay[hidden]{display:none!important}.marketplace-seller-view-card,.marketplace-seller-delete-card{width:min(100%,900px);max-height:88vh;overflow:auto;padding:22px;border:1px solid rgba(255,255,255,.18);border-radius:16px;background:linear-gradient(145deg,#30212b,#151218);box-shadow:0 25px 80px rgba(0,0,0,.6)}.marketplace-seller-delete-card{width:min(100%,460px)}.marketplace-seller-view-card .admin-panel-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:16px}.marketplace-seller-delete-actions{display:flex;justify-content:flex-end;gap:9px;margin-top:20px}@media(max-width:700px){.marketplace-seller-detail-grid{grid-template-columns:1fr}.marketplace-seller-view-card{padding:15px}}
.marketplace-tabs{display:flex;gap:7px;flex-wrap:wrap;margin:0 0 20px;padding:7px;border:1px solid var(--line);border-radius:14px;background:rgba(255,255,255,.025)}
.marketplace-tabs a{padding:10px 14px;border-radius:9px;color:#c9bdc1;font-size:12px;font-weight:700}
.marketplace-tabs a.active{background:linear-gradient(110deg,rgba(142,30,52,.55),rgba(142,30,52,.18));color:#fff;box-shadow:inset 0 0 0 1px rgba(210,92,111,.25)}
.marketplace-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(175px,1fr));gap:13px;margin-bottom:18px}
.marketplace-kpi{padding:18px;border-radius:15px;border:1px solid var(--line);background:linear-gradient(145deg,rgba(255,255,255,.06),rgba(255,255,255,.015))}
.marketplace-kpi span{display:block;color:var(--muted);font-size:11px}.marketplace-kpi strong{display:block;margin-top:9px;color:#fff;font:27px Georgia,serif}
.marketplace-toolbar{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin:0 0 16px}
.marketplace-form{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;padding:16px;margin:0 0 18px;border:1px solid var(--line);border-radius:13px;background:rgba(255,255,255,.025)}
.marketplace-form label{display:grid;gap:6px;color:#d7cbd0;font-size:12px}.marketplace-form input,.marketplace-form select,.marketplace-form textarea{width:100%;padding:10px 11px;border:1px solid var(--line);border-radius:8px;background:#171317;color:#fff;font:12px Ubuntu,sans-serif}.marketplace-form textarea{min-height:76px;resize:vertical}.marketplace-form .wide{grid-column:1/-1}
.marketplace-form .marketplace-inventory-formula-fieldset{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin:2px 0;padding:14px;border:1px solid rgba(190,65,91,.48);border-radius:10px;background:rgba(90,24,42,.12);min-width:0}
.marketplace-form .marketplace-inventory-formula-fieldset legend{padding:0 8px;color:#f0c5d0;font-size:13px;font-weight:700;letter-spacing:.02em}
.marketplace-form .marketplace-inventory-formula-note{grid-column:1/-1;margin:0;color:#bbaeb4;font-size:11px;line-height:1.5}
.marketplace-form .marketplace-inventory-formula-equation{grid-column:1/-1;margin:-6px 0 2px;padding:9px 11px;border-left:3px solid #a83b55;border-radius:4px;background:rgba(168,59,85,.10);color:#f1dce2;font-size:11px;font-weight:600;line-height:1.6;overflow-wrap:anywhere}
@media(max-width:640px){.marketplace-form .marketplace-inventory-formula-fieldset{grid-template-columns:1fr}}
.marketplace-table{width:100%;min-width:850px;border-collapse:collapse}.marketplace-table th,.marketplace-table td{padding:11px 10px;border-bottom:1px solid var(--line);text-align:left;vertical-align:top;font-size:11px}.marketplace-table th{color:#cbbdc2;font-size:10px;text-transform:uppercase;letter-spacing:.06em}.marketplace-table td strong{font-size:12px;color:#f4e9ed}.marketplace-table small{display:block;color:var(--muted);line-height:1.55;margin-top:3px}.marketplace-photo{width:58px;height:58px;object-fit:cover;border-radius:9px;background:#211a20;border:1px solid var(--line)}.marketplace-actions{display:flex;gap:6px;flex-wrap:wrap}.marketplace-actions a,.marketplace-actions button{font-size:10px;padding:6px 8px}
/* Inventory row actions: exact requested dimensions and colors. */
.marketplace-inventory-actions{display:flex;align-items:center;gap:5px;flex-wrap:nowrap}
.marketplace-inventory-actions>a,.marketplace-inventory-actions>form{flex:0 0 35px;width:35px;min-width:35px;max-width:35px}
.marketplace-inventory-actions>a,.marketplace-inventory-actions>form>button{display:inline-flex!important;align-items:center;justify-content:center;width:35px!important;min-width:35px!important;max-width:35px!important;height:20px!important;min-height:20px!important;max-height:20px!important;box-sizing:border-box;padding:0!important;margin:0;font-size:10px;line-height:1;font-weight:700;text-decoration:none;white-space:nowrap}
.marketplace-inventory-actions>form{display:flex;align-items:center;gap:0}
.marketplace-inventory-actions>form>input{display:none}
.marketplace-inventory-actions>form>button,.marketplace-inventory-actions>a[href*="add_inventory_product"]{background:#23864f!important;border:1px solid #23864f!important;color:#fff!important}
.marketplace-inventory-actions>a.marketplace-inventory-view-open{background:#fff!important;border:1px solid #d8d8d8!important;color:#242124!important}
.marketplace-inventory-actions>a[href*="edit_inventory"]{background:#c93645!important;border:1px solid #c93645!important;color:#fff!important}
@media(max-width:700px){.marketplace-inventory-actions{flex-wrap:wrap}.marketplace-inventory-actions>a,.marketplace-inventory-actions>form{flex-basis:35px}}.marketplace-inventory-actions>a,.marketplace-inventory-actions>form{flex-basis:66px}}.marketplace-empty{padding:25px;text-align:center;color:var(--muted);border:1px dashed var(--line);border-radius:12px}.marketplace-alert{padding:12px 14px;border-radius:10px;margin:0 0 15px;font-size:12px}.marketplace-alert.success{background:rgba(45,150,99,.13);border:1px solid rgba(45,190,125,.25);color:#b5f0d0}.marketplace-alert.error{background:rgba(190,55,65,.14);border:1px solid rgba(220,75,85,.3);color:#ffc2c7}
@media(max-width:700px){.marketplace-form{grid-template-columns:1fr}.marketplace-form .wide{grid-column:auto}}
.marketplace-product-add-card{width:min(1600px,96vw)!important;max-width:1600px!important;max-height:88vh;overflow-x:hidden;overflow-y:auto}
#marketplace-inventory-add-modal .marketplace-product-add-card{width:min(800px,94vw)!important;max-width:800px!important;box-sizing:border-box}
#marketplace-inventory-add-modal .marketplace-product-add-card{width:min(1050px,96vw)!important;max-width:1050px!important;box-sizing:border-box}
#marketplace-inventory-add-modal .marketplace-inventory-product-summary{margin:0 0 16px;padding:10px 12px;border:1px solid rgba(225,185,55,.28);border-radius:9px;background:rgba(225,185,55,.07);color:var(--text);font-size:12px;line-height:1.6}
#marketplace-inventory-add-modal .marketplace-inventory-product-summary strong{color:#f0c94a;font-weight:700}
#marketplace-inventory-add-modal .marketplace-form{grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}
#marketplace-inventory-add-modal .marketplace-form>label{display:flex!important;flex-direction:column!important;align-items:stretch!important;justify-content:flex-start!important;gap:6px!important;text-align:left!important;min-width:0}
#marketplace-inventory-add-modal .marketplace-form>label>input,#marketplace-inventory-add-modal .marketplace-form>label>select{display:block;width:100%;box-sizing:border-box;margin:0}
#marketplace-inventory-add-modal .marketplace-form input[readonly]{background:#29252a!important;color:#d8d1d7!important;cursor:not-allowed}
#marketplace-inventory-add-modal #marketplace-reorder-status-display:disabled{filter:saturate(.82);opacity:.78!important;color:#f4f0f2!important;-webkit-text-fill-color:#f4f0f2!important}
#marketplace-inventory-add-modal .marketplace-form>.wide{grid-column:1/-1}
#marketplace-inventory-add-modal .marketplace-inventory-date-wrap{display:flex;align-items:center;gap:6px;position:relative}
#marketplace-inventory-add-modal .marketplace-inventory-date-wrap>input[type="text"]{flex:1;min-width:0}
#marketplace-inventory-add-modal .marketplace-inventory-date-trigger{width:38px;min-width:38px;height:38px;border:1px solid rgba(255,255,255,.18);border-radius:8px;background:rgba(255,255,255,.07);color:inherit;cursor:pointer}
#marketplace-inventory-add-modal #marketplace-expiration-date-picker{position:absolute;width:1px;height:1px;opacity:0;pointer-events:none;right:0;bottom:0}

@media(max-width:850px){#marketplace-inventory-add-modal .marketplace-form{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:520px){#marketplace-inventory-add-modal .marketplace-form{grid-template-columns:1fr}}
/* Keep Edit Inventory visually consistent with the Add Inventory modal. */
#marketplace-inventory-edit-modal .marketplace-product-add-card{width:min(1050px,96vw)!important;max-width:1050px!important;box-sizing:border-box}
#marketplace-inventory-edit-modal .marketplace-form{grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}
#marketplace-inventory-edit-modal .marketplace-form input[readonly]{background:#29252a!important;color:#999!important;cursor:not-allowed}
#marketplace-inventory-edit-modal .marketplace-form>label{display:flex!important;flex-direction:column!important;align-items:stretch!important;justify-content:flex-start!important;gap:6px!important;text-align:left!important;min-width:0}
#marketplace-inventory-edit-modal .marketplace-form>label>input,#marketplace-inventory-edit-modal .marketplace-form>label>select,#marketplace-inventory-edit-modal .marketplace-form>label>textarea{display:block;width:100%;box-sizing:border-box;margin:0}
#marketplace-inventory-edit-modal .marketplace-form input[readonly]{background:#29252a!important;color:#999!important;cursor:not-allowed}
#marketplace-inventory-edit-modal .marketplace-form>.wide{grid-column:1/-1}
@media(max-width:700px){#marketplace-inventory-edit-modal .marketplace-form{grid-template-columns:1fr}#marketplace-inventory-edit-modal .marketplace-form>label{grid-column:1/-1!important}}
@media(max-width:700px){#marketplace-inventory-add-modal .marketplace-form{grid-template-columns:1fr}#marketplace-inventory-add-modal .marketplace-form>label{grid-column:1/-1!important}}.marketplace-product-entry-row{display:grid;grid-template-columns:minmax(155px,1.45fr) minmax(135px,1.25fr) minmax(100px,.9fr) minmax(90px,.8fr) minmax(150px,1.35fr) minmax(190px,1.7fr) auto;align-items:end;gap:8px;min-width:0;width:100%;max-width:100%;box-sizing:border-box;padding:12px;margin:12px 0;border:1px solid var(--line);border-radius:12px;background:rgba(255,255,255,.025)}.marketplace-product-entry-row label{display:grid;gap:6px;min-width:0;max-width:100%;overflow:hidden;color:#d7cbd0;font:12px Ubuntu,sans-serif}.marketplace-product-entry-row label.wide{grid-column:auto;min-width:0}.marketplace-product-entry-row input,.marketplace-product-entry-row select,.marketplace-product-entry-row textarea{box-sizing:border-box;width:100%;min-width:0;max-width:100%;height:36px;min-height:36px;padding:0 8px;border:1px solid var(--line);border-radius:8px;background:#171317;color:#fff;font:12px Ubuntu,sans-serif}.marketplace-product-entry-row input[type=file]{padding:7px 5px;font-size:10px}.marketplace-product-entry-row textarea{padding:9px 10px;resize:vertical}.marketplace-product-category-group{min-width:0;display:grid;gap:6px}.marketplace-product-category-selects{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:6px;min-width:0;width:100%}.marketplace-product-category-selects select{min-width:0;width:100%}.marketplace-product-edit-photo-preview-wrap{display:flex;align-items:center;justify-content:center;min-height:132px;padding:10px;border:1px dashed rgba(208,139,158,.45);border-radius:10px;background:rgba(255,255,255,.025);color:#bfaeb5;font:12px Ubuntu,sans-serif}.marketplace-product-edit-photo-preview{display:block;max-width:100%;max-height:190px;object-fit:contain;border-radius:7px}.marketplace-product-edit-photo-preview[hidden]{display:none!important}.marketplace-product-edit-card{width:min(800px,94vw)!important;max-width:800px!important;max-height:88vh;overflow-x:hidden;overflow-y:auto;padding:20px!important;box-sizing:border-box}.marketplace-product-edit-card h2{margin:0 0 14px}.marketplace-product-edit-form{display:grid;grid-template-columns:minmax(0,1fr);gap:10px;padding:0;margin:0;border:0;background:transparent}.marketplace-product-edit-form>.marketplace-product-category-group{display:grid;grid-template-columns:118px minmax(0,1fr);align-items:center;gap:10px;min-width:0;width:100%;box-sizing:border-box}.marketplace-product-edit-form .marketplace-product-category-label,.marketplace-product-edit-form .marketplace-edit-row-label{display:block;margin:0;color:#d7cbd0;font:12px Ubuntu,sans-serif;line-height:1.4}.marketplace-product-edit-form .marketplace-product-category-selects{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;min-width:0;width:100%}.marketplace-product-edit-form .marketplace-product-category-selects select{width:100%;min-width:0;box-sizing:border-box}.marketplace-product-edit-form .marketplace-edit-row{display:grid;grid-template-columns:118px minmax(0,1fr);align-items:center;gap:10px;min-width:0;margin:0;color:#d7cbd0;font:12px Ubuntu,sans-serif}.marketplace-product-edit-form .marketplace-edit-row>span{display:block}.marketplace-product-edit-form .marketplace-edit-row input,.marketplace-product-edit-form .marketplace-edit-row textarea{width:100%;min-width:0;box-sizing:border-box}.marketplace-product-edit-form .marketplace-edit-row input[readonly]{background:#29252a!important;color:#999!important;cursor:not-allowed}.marketplace-product-edit-form .marketplace-edit-description-row{align-items:start}.marketplace-product-edit-form .marketplace-edit-description-row textarea{min-height:66px}.marketplace-product-edit-form>.marketplace-product-edit-photo-layout{display:block;min-width:0}.marketplace-product-edit-form .marketplace-product-edit-photo-field{display:grid;gap:8px;min-width:0}.marketplace-product-edit-form .marketplace-edit-upload-row{display:grid;grid-template-columns:118px minmax(0,1fr);align-items:start;gap:10px;min-width:0}.marketplace-product-edit-form .marketplace-edit-upload-control{display:grid;gap:6px;min-width:0}.marketplace-product-edit-form .marketplace-edit-upload-control input[type=file]{width:100%;max-width:100%;min-width:0;box-sizing:border-box}.marketplace-product-edit-form .marketplace-edit-upload-control small{color:#c7b7be;font:11px Ubuntu,sans-serif}.marketplace-product-edit-form .marketplace-product-edit-photo-previews{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;min-width:0}.marketplace-product-edit-form .marketplace-product-edit-photo-current{display:grid;gap:7px;min-width:0}.marketplace-product-edit-form>.marketplace-category-modal-actions{display:flex;justify-content:flex-end;gap:8px;margin-top:4px}@media(max-width:480px){.marketplace-product-edit-card{width:94vw!important;padding:16px!important}.marketplace-product-edit-form>.marketplace-product-category-group,.marketplace-product-edit-form .marketplace-edit-row,.marketplace-product-edit-form .marketplace-edit-upload-row{grid-template-columns:1fr;gap:6px}.marketplace-product-edit-form .marketplace-product-edit-photo-previews{grid-template-columns:1fr}}.marketplace-product-edit-photo-field input[type=file]{grid-column:1;width:100%;max-width:100%;min-width:0;box-sizing:border-box}.marketplace-product-edit-form .marketplace-product-edit-photo-field small{grid-column:1;min-width:0}.marketplace-product-edit-form .marketplace-product-edit-photo-previews{grid-column:1/-1;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;min-width:0}.marketplace-product-edit-form .marketplace-product-edit-photo-current{display:grid;gap:8px;min-width:0}.marketplace-product-edit-form>.marketplace-category-modal-actions{grid-column:1/-1}@media(max-width:700px){.marketplace-product-edit-form{grid-template-columns:1fr}.marketplace-product-edit-form>.marketplace-product-category-group,.marketplace-product-edit-form>.marketplace-product-edit-photo-layout,.marketplace-product-edit-form>.marketplace-category-modal-actions{grid-column:1}.marketplace-product-edit-form .marketplace-product-category-selects,.marketplace-product-edit-form .marketplace-product-edit-photo-previews{grid-template-columns:1fr}}.marketplace-product-edit-photo-field input[type=file]{box-sizing:border-box;width:100%;max-width:100%;padding:8px;border:1px solid var(--line);border-radius:8px;background:#171317;color:#fff;font:11px Ubuntu,sans-serif}.marketplace-product-edit-photo-field small{color:#c7b7be;font:11px Ubuntu,sans-serif}
.marketplace-product-edit-main-photos{display:grid;grid-template-columns:1fr;gap:18px}.marketplace-edit-current-photos,.marketplace-edit-new-photos{display:grid;gap:9px;padding:12px;border:1px solid rgba(218,174,185,.18);border-radius:10px}.marketplace-edit-current-photos>strong{color:#f2dce3;font:600 13px Ubuntu,sans-serif}.marketplace-edit-current-photos>small,.marketplace-edit-new-photos>small{color:#c7b7be;font:11px Ubuntu,sans-serif}.marketplace-product-edit-existing-photos{display:flex;flex-wrap:wrap;gap:12px}.marketplace-edit-photo-card{position:relative;width:112px;height:112px;border:2px solid rgba(218,174,185,.22);border-radius:10px;padding:4px;box-sizing:border-box}.marketplace-edit-photo-card img{width:100%;height:100%;object-fit:cover;border-radius:6px}.marketplace-edit-photo-card.is-marked{opacity:.48;border-color:#e34b62}.marketplace-edit-new-photo-previews{display:flex;flex-wrap:wrap;gap:12px}.marketplace-edit-new-photo-card{display:grid;gap:5px;width:112px;min-width:0;color:#c7b7be;font:10px Ubuntu,sans-serif}.marketplace-edit-new-photo-card img{width:112px;height:112px;object-fit:cover;border:1px solid rgba(218,174,185,.22);border-radius:9px;box-sizing:border-box}.marketplace-edit-new-photo-card small{overflow-wrap:anywhere}.marketplace-edit-photo-remove{position:absolute;top:-9px;right:-9px;width:26px;height:26px;border:0;border-radius:50%;background:#b51f3d;color:#fff;font:700 12px Ubuntu,sans-serif;cursor:pointer;box-shadow:0 2px 7px #0008}.marketplace-edit-photo-card.is-marked .marketplace-edit-photo-remove{width:auto;min-width:42px;border-radius:14px;padding:0 7px;background:#315b56}.marketplace-edit-new-photos label{display:grid;gap:7px;color:#d7cbd0;font:12px Ubuntu,sans-serif}.marketplace-edit-new-photos input[type=file]{width:100%;box-sizing:border-box;padding:8px;border:1px solid var(--line);border-radius:8px;background:#171317;color:#fff}.marketplace-edit-new-photos input[type=file]:disabled{opacity:.45;cursor:not-allowed}.marketplace-product-row-actions{display:flex;align-items:end;justify-content:flex-end}.marketplace-product-row-actions .btn{white-space:nowrap;padding-left:10px;padding-right:10px}@media(max-width:1100px){.marketplace-product-entry-row{grid-template-columns:repeat(3,minmax(0,1fr))}.marketplace-product-category-group{grid-column:span 2}.marketplace-product-entry-row label:nth-of-type(4){grid-column:span 1}.marketplace-product-row-actions{justify-content:flex-start}}@media(max-width:650px){.marketplace-product-edit-photo-field,.marketplace-product-edit-photo-previews{grid-template-columns:1fr}.marketplace-product-category-label{max-width:100%}.marketplace-product-entry-row{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.marketplace-product-category-group{grid-column:1/-1}.marketplace-product-category-selects{grid-template-columns:repeat(2,minmax(0,1fr))}.marketplace-product-entry-row label:nth-of-type(5),.marketplace-product-entry-row label:nth-of-type(6){grid-column:1/-1}.marketplace-product-row-actions{grid-column:1/-1}}.marketplace-product-modal-footer{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-top:14px}.marketplace-product-name-highlight{color:#e34b62;font-weight:900}.marketplace-product-id-highlight{color:#f2d35e;font-weight:900}.marketplace-product-brand-model-highlight{color:#87cefa;font-weight:900}.marketplace-product-created-details{width:100%;margin:18px 0 8px;text-align:left}.marketplace-product-created-details p{margin:7px 0;line-height:1.7}.marketplace-product-created-list{width:100%;box-sizing:border-box;margin:22px 0;padding-left:24px;text-align:left;color:#e9dce1;font:14px/1.9 Ubuntu,sans-serif}.marketplace-product-created-card{max-height:85vh;overflow:auto}.marketplace-category-modal[hidden]{display:none!important}@media(max-width:560px){.marketplace-product-modal-footer{align-items:flex-start;flex-direction:column}.marketplace-product-modal-footer>div{display:flex;gap:8px;align-self:flex-end}}.marketplace-category-panel>.admin-panel-head{margin-bottom:20px}
 .marketplace-category-page-actions,.marketplace-product-page-actions{display:flex;align-items:center;gap:8px;flex-wrap:wrap}.marketplace-category-page-actions .btn,.marketplace-product-page-actions .btn{white-space:nowrap}

/* Match the Products Edit action to the My Account Edit control. */
/* Mirror the exact My Account Edit control values; !important prevents generic table/action rules from overriding them. */
.marketplace-inventory-table .marketplace-inventory-variation-highlight{display:flex!important;align-items:flex-start!important;gap:5px!important;width:fit-content!important;max-width:100%!important;margin:3px 0!important;padding:4px 7px!important;border:1px solid rgba(104,196,235,.65)!important;border-radius:6px!important;background:rgba(75,180,225,.16)!important;color:#c7efff!important;font-weight:700!important;white-space:normal!important;overflow-wrap:anywhere!important} .marketplace-inventory-table .marketplace-inventory-batch-cell{min-width:130px}
.marketplace-inventory-table .marketplace-add-batch-lot{display:inline-flex!important;align-items:center;justify-content:center;margin-top:7px;padding:5px 10px!important;border:1px solid rgba(36,150,91,.55)!important;border-radius:999px!important;background:rgba(22,131,75,.16)!important;color:#c8f0d7!important;font:600 10px Ubuntu,sans-serif!important;text-decoration:none!important;white-space:nowrap}
.marketplace-inventory-table .marketplace-add-batch-lot:hover{background:rgba(22,131,75,.3)!important}
.marketplace-inventory-table .marketplace-inventory-variation-highlight strong{color:#d9f5ff!important;font-weight:800!important}.marketplace-inventory-table .marketplace-inventory-variation-highlight span{color:#bfeaff!important;font-weight:700!important}
.marketplace-inventory-table .marketplace-inventory-actions > a,
.marketplace-inventory-table .marketplace-inventory-actions > form > button{
 display:inline-flex!important;align-items:center!important;justify-content:center!important;
 min-width:0!important;min-height:28px!important;height:28px!important;box-sizing:border-box!important;
 padding:5px 13px!important;border:1px solid rgba(208,139,158,.38)!important;border-radius:999px!important;
 background:rgba(125,45,67,.16)!important;color:#f0c4cf!important;
 font:600 10px Ubuntu,sans-serif!important;letter-spacing:.02em!important;line-height:1!important;
 text-decoration:none!important;white-space:nowrap!important;cursor:pointer!important;
 transition:background .18s ease,border-color .18s ease,transform .18s ease!important;
}
.marketplace-inventory-table .marketplace-inventory-actions > a:hover,
.marketplace-inventory-table .marketplace-inventory-actions > form > button:hover{
 background:rgba(154,55,81,.28)!important;border-color:rgba(226,157,175,.7)!important;transform:translateY(-1px)!important;
}
/* Inventory Add controls mirror the Master Catalog Edit control's geometry,
   typography, opacity levels, hover response, and focus treatment, with green accents. */
.marketplace-inventory-table .marketplace-inventory-actions > a[href*="add_inventory_product"],
.marketplace-inventory-table .marketplace-inventory-actions > form.marketplace-add-stock-form > button{
 display:inline-flex!important;align-items:center!important;justify-content:center!important;
 width:112px!important;min-width:112px!important;max-width:112px!important;min-height:28px!important;height:28px!important;box-sizing:border-box!important;flex:0 0 112px!important;
 padding:5px 8px!important;border:1px solid rgba(36,150,91,.38)!important;border-radius:999px!important;
 background:rgba(22,131,75,.16)!important;color:#c8f0d7!important;
 font:600 10px Ubuntu,sans-serif!important;letter-spacing:.02em!important;line-height:1!important;
 text-decoration:none!important;white-space:nowrap!important;cursor:pointer!important;
 transition:background .18s ease,border-color .18s ease,transform .18s ease!important;
}
.marketplace-inventory-table .marketplace-inventory-actions > a[href*="add_inventory_product"]:hover,
.marketplace-inventory-table .marketplace-inventory-actions > form.marketplace-add-stock-form > button:hover{
 border-color:rgba(57,184,117,.7)!important;background:rgba(27,155,89,.28)!important;color:#e2f8e9!important;transform:translateY(-1px)!important;
}

/* Edit Batch/Lot uses the same fixed footprint and interaction feedback as Add Batch/Lot,
   with a yellow accent so the two batch actions are visually distinct. */
.marketplace-inventory-table .marketplace-inventory-batch-cell .marketplace-edit-batch-lot{
 display:inline-flex!important;align-items:center!important;justify-content:center!important;
 flex:0 0 112px!important;width:112px!important;min-width:112px!important;max-width:112px!important;
 min-height:28px!important;height:28px!important;max-height:28px!important;box-sizing:border-box!important;
 margin-top:7px!important;padding:5px 8px!important;border:1px solid rgba(234,190,77,.55)!important;border-radius:999px!important;
 background:rgba(234,190,77,.16)!important;color:#ffe29a!important;
 font:600 10px Ubuntu,sans-serif!important;letter-spacing:.02em!important;line-height:1!important;
 text-decoration:none!important;white-space:nowrap!important;cursor:pointer!important;
 transition:background .18s ease,border-color .18s ease,transform .18s ease!important;
}
.marketplace-inventory-table .marketplace-inventory-batch-cell .marketplace-edit-batch-lot:hover{
 border-color:rgba(255,213,91,.85)!important;background:rgba(234,190,77,.30)!important;color:#fff0bd!important;transform:translateY(-1px)!important;
}
.marketplace-inventory-table .marketplace-inventory-actions > a.marketplace-inventory-view-open{
 display:inline-flex!important;align-items:center!important;justify-content:center!important;
 width:54px!important;min-width:54px!important;max-width:54px!important;min-height:28px!important;height:28px!important;box-sizing:border-box!important;
 padding:5px 8px!important;border:1px solid rgba(208,139,158,.38)!important;border-radius:999px!important;
 background:rgba(125,45,67,.16)!important;color:#f0c4cf!important;
 font:600 10px Ubuntu,sans-serif!important;letter-spacing:.02em!important;line-height:1!important;
 text-decoration:none!important;white-space:nowrap!important;cursor:pointer!important;
 transition:background .18s ease,border-color .18s ease,transform .18s ease!important;
}
.marketplace-inventory-table .marketplace-inventory-actions > a.marketplace-inventory-view-open:hover{
 background:rgba(154,55,81,.28)!important;border-color:rgba(226,157,175,.7)!important;transform:translateY(-1px)!important;
}
.marketplace-inventory-table .marketplace-inventory-actions > a:focus-visible,
.marketplace-inventory-table .marketplace-inventory-actions > form > button:focus-visible{outline:2px solid #e17a8d!important;outline-offset:2px!important}
table.marketplace-table .marketplace-actions > a.marketplace-product-edit-open{
 display:inline-flex!important;align-items:center!important;justify-content:center!important;
 min-height:28px!important;height:28px!important;box-sizing:border-box!important;
 padding:5px 13px!important;border:1px solid rgba(208,139,158,.38)!important;border-radius:999px!important;
 background:rgba(125,45,67,.16)!important;color:#f0c4cf!important;
 font:600 10px Ubuntu,sans-serif!important;letter-spacing:.02em!important;line-height:1!important;
 text-decoration:none!important;white-space:nowrap!important;cursor:pointer!important;
 transition:background .18s ease,border-color .18s ease,transform .18s ease!important;
}
table.marketplace-table .marketplace-actions > a.marketplace-product-edit-open:hover{
 background:rgba(154,55,81,.28)!important;border-color:rgba(226,157,175,.7)!important;transform:translateY(-1px)!important;
}
table.marketplace-table .marketplace-actions > a.marketplace-product-edit-open:focus-visible{outline:2px solid #e17a8d!important;outline-offset:2px!important}
table.marketplace-table .marketplace-actions{display:flex!important;align-items:center!important;gap:7px!important}
.marketplace-category-table .marketplace-category-actions{white-space:nowrap}.marketplace-category-table .marketplace-category-actions .content-manager-action{margin-right:6px}.marketplace-category-table .marketplace-category-add-subcategory-open{display:inline-flex;align-items:center;justify-content:center;min-height:28px;padding:5px 13px;border:1px solid #fff;border-radius:999px;background:#fff;color:#571d2d;font:600 10px Ubuntu,sans-serif;line-height:1;cursor:pointer}.marketplace-category-table .marketplace-category-add-subcategory-open:hover{background:#f0f0f0;border-color:#f0f0f0;color:#421522} .marketplace-subcategory-name-highlight{color:#c62828;font-weight:800;}.marketplace-subcategory-new-name{color:#22a565;font-weight:800;}
#marketplace-subcategory-update-success-modal .marketplace-category-delete-success-card p strong.marketplace-category-old-name{color:#e34b62!important;-webkit-text-fill-color:#e34b62!important;font-weight:800!important;}
#marketplace-subcategory-update-success-modal .marketplace-category-delete-success-card p strong.marketplace-subcategory-new-name{color:#22a565!important;-webkit-text-fill-color:#22a565!important;font-weight:800!important;}
 .marketplace-subcategory-indent{display:inline-block;margin-right:7px;color:#d98a9d;font-size:16px;font-weight:700}
.marketplace-category-table td.marketplace-category-name-cell{position:relative;overflow:visible;vertical-align:middle}.marketplace-category-row-icon{display:inline-flex;align-items:center;justify-content:center;flex:0 0 36px;width:36px;height:36px;margin-right:9px;vertical-align:middle;box-sizing:border-box;border:1px solid hsla(var(--icon-hue,42),92%,78%,.46);border-radius:11px;background:linear-gradient(145deg,hsla(var(--icon-hue,42),76%,62%,.3),rgba(255,255,255,.075));color:hsl(var(--icon-hue,42) 92% 78%);box-shadow:inset 0 1px 0 rgba(255,255,255,.24),0 6px 18px rgba(0,0,0,.28),0 0 15px hsla(var(--icon-hue,42),82%,65%,.18);backdrop-filter:blur(15px);-webkit-backdrop-filter:blur(15px)}.marketplace-category-row-icon img{display:block;width:21px;height:21px;object-fit:contain;filter:drop-shadow(0 1px 4px currentColor)}
.marketplace-category-table td.marketplace-category-name-cell.is-subcategory{padding-left:88px!important;vertical-align:middle}
.marketplace-category-table td.marketplace-category-name-cell.is-subcategory strong{position:absolute;left:88px;top:50%;display:block;transform:translateY(-50%);line-height:1.2;white-space:nowrap}
.marketplace-category-tree-arrow{position:absolute;left:38px;top:0;width:40px;height:50%;border-left:2px solid #d98a9d;border-bottom:2px solid #d98a9d;border-bottom-left-radius:15px;box-sizing:border-box}
.marketplace-category-tree-arrow:after{content:"";position:absolute;right:-1px;bottom:-6px;width:10px;height:10px;border-top:2px solid #d98a9d;border-right:2px solid #d98a9d;transform:rotate(45deg);box-sizing:border-box}
.marketplace-category-table{width:100%;min-width:0;table-layout:auto}.marketplace-category-table th,.marketplace-category-table td{white-space:normal;overflow-wrap:anywhere;word-break:normal}.marketplace-category-table th:nth-child(2),.marketplace-category-table td.marketplace-category-name-cell{width:1%;min-width:180px}.marketplace-category-table th:nth-child(3),.marketplace-category-table td:nth-child(3){width:auto;min-width:240px}.marketplace-category-table td.marketplace-category-name-cell>strong{display:inline-block;max-width:100%;white-space:normal;overflow-wrap:anywhere}.marketplace-category-table td.marketplace-category-name-cell.is-subcategory strong{width:calc(100% - 100px);max-width:calc(100% - 100px);white-space:normal;overflow-wrap:anywhere}.marketplace-category-table td.marketplace-category-actions{white-space:nowrap}.marketplace-category-table .marketplace-category-edit-open{display:inline-flex;align-items:center;justify-content:center;min-height:28px;padding:5px 13px;border:1px solid rgba(208,139,158,.38);border-radius:999px;background:rgba(125,45,67,.16);color:#f0c4cf;font:600 10px Ubuntu,sans-serif;letter-spacing:.02em;line-height:1;text-decoration:none;cursor:pointer;transition:background .18s ease,border-color .18s ease,transform .18s ease;box-sizing:border-box}
.marketplace-category-table .marketplace-category-edit-open:hover{background:rgba(154,55,81,.28);border-color:rgba(226,157,175,.7);color:#f0c4cf;text-decoration:none;transform:translateY(-1px)}
.marketplace-category-table .marketplace-category-edit-open:focus-visible{outline:2px solid #e17a8d;outline-offset:2px}
.marketplace-category-toolbar{display:grid;grid-template-columns:minmax(190px,350px) auto;justify-content:space-between;align-items:center;gap:16px;margin:0 0 12px}.marketplace-category-toolbar label{display:flex;align-items:center;gap:8px;color:#d9cbd0;font-size:11px}.marketplace-category-toolbar select,.marketplace-category-filter input{padding:8px 10px;border:1px solid var(--line);border-radius:8px;background:#171317;color:#fff;font:12px Ubuntu,sans-serif}.marketplace-category-toolbar select{width:76px}.marketplace-category-filter{min-width:0}.marketplace-category-filter input{width:100%;min-width:0}.marketplace-category-toolbar .marketplace-category-page-size{justify-self:end}.marketplace-category-toolbar .btn{font-size:11px;padding:8px 12px}.marketplace-category-bulk-toolbar{display:flex;justify-content:flex-end;margin:0 0 10px}.marketplace-category-bulk-toolbar .btn{font-size:11px;padding:8px 12px}.marketplace-category-pagination{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin:12px 0 16px}.marketplace-category-pagination .gallery-page-controls{display:flex;align-items:center;gap:6px;flex-wrap:wrap}.marketplace-category-pagination .gallery-page-controls .btn{padding:7px 11px;font-size:11px}.marketplace-category-pagination .gallery-page-controls .btn:disabled{opacity:.4;cursor:not-allowed}.marketplace-category-pagination .gallery-page-number{min-width:30px;padding:7px 9px!important;text-align:center}.marketplace-category-pagination .gallery-page-number.is-active{background:linear-gradient(135deg,#8f243b,#bd344b);border-color:#d45a70;color:#fff}
.marketplace-category-modal .marketplace-form{grid-template-columns:1fr;margin:16px 0 0;padding:0;border:0;background:none}
.marketplace-category-modal .marketplace-form label{grid-template-columns:130px minmax(0,1fr);align-items:center;gap:12px}.marketplace-category-modal .marketplace-form label textarea{min-height:76px}.marketplace-category-modal .marketplace-category-icon-field{display:grid;grid-template-columns:130px minmax(0,1fr);align-items:center;gap:12px;min-width:0}.marketplace-category-icon-label{color:#d7cbd0;font:12px Ubuntu,sans-serif}.marketplace-category-modal .panel-icon-picker{position:relative;min-width:0}.marketplace-category-modal .panel-icon-trigger{display:flex;align-items:center;gap:11px;width:100%;min-height:42px;padding:8px 11px;border:1px solid rgba(255,255,255,.24);border-radius:9px;background:linear-gradient(135deg,rgba(255,255,255,.13),rgba(255,255,255,.035));color:#f4e9ed;font:13px Ubuntu,sans-serif;text-align:left;cursor:pointer;box-shadow:inset 0 1px 0 rgba(255,255,255,.16),0 8px 24px rgba(0,0,0,.2);backdrop-filter:blur(16px);-webkit-backdrop-filter:blur(16px)}.marketplace-category-modal .panel-icon-current{display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;border-radius:7px;background:rgba(184,50,63,.18);font-size:20px}.marketplace-category-modal .panel-icon-trigger-label{flex:1;color:#e6d9de;text-transform:capitalize}.marketplace-category-modal .panel-icon-chevron{color:#c99aa7}.marketplace-category-modal .panel-icon-popup{position:absolute;z-index:10080;left:0;top:calc(100% + 8px);width:min(520px,calc(100vw - 48px));height:min(440px,65vh);max-height:min(440px,65vh);min-height:0;overflow:hidden;display:flex;flex-direction:column;gap:9px;padding:13px;box-sizing:border-box;border:1px solid rgba(255,255,255,.22);border-radius:12px;background:linear-gradient(145deg,rgba(44,28,39,.96),rgba(15,13,20,.98));box-shadow:0 22px 60px rgba(0,0,0,.58),inset 0 1px 0 rgba(255,255,255,.12);backdrop-filter:blur(24px);-webkit-backdrop-filter:blur(24px)}.marketplace-category-modal .panel-icon-popup[hidden]{display:none!important}.marketplace-category-modal .panel-icon-search{width:100%;box-sizing:border-box;padding:10px 12px;border:1px solid rgba(255,255,255,.2);border-radius:9px;background:rgba(255,255,255,.09);color:#fff;font:13px Ubuntu,sans-serif;outline:none}.marketplace-category-modal .panel-icon-count{font:11px Ubuntu,sans-serif;color:rgba(255,255,255,.68)}.marketplace-category-modal .panel-icon-grid{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:8px;flex:1 1 auto;min-height:0;min-width:0;overflow-x:hidden;overflow-y:auto;overscroll-behavior:contain;touch-action:pan-y;scrollbar-gutter:stable;padding:2px 8px 6px 2px}.marketplace-category-modal .panel-icon-option{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:4px;min-width:0;min-height:68px;padding:6px 3px;border:1px solid rgba(255,255,255,.17);border-radius:11px;background:linear-gradient(145deg,rgba(255,255,255,.17),rgba(255,255,255,.045));color:#f4e9ed;cursor:pointer;backdrop-filter:blur(12px);-webkit-backdrop-filter:blur(12px)}.marketplace-category-modal .panel-icon-option{transition:transform .16s ease,border-color .16s ease,background .16s ease;box-shadow:inset 0 1px 0 rgba(255,255,255,.15),0 5px 14px rgba(0,0,0,.18)}.marketplace-category-modal .panel-icon-option:hover,.marketplace-category-modal .panel-icon-option[aria-pressed=true]{transform:translateY(-2px);border-color:rgba(255,143,170,.85);background:linear-gradient(145deg,rgba(184,50,63,.36),rgba(255,255,255,.1));box-shadow:0 8px 22px rgba(184,50,63,.2),inset 0 1px 0 rgba(255,255,255,.2)}.marketplace-category-modal .panel-icon-option-glyph{font-size:25px;filter:drop-shadow(0 2px 5px rgba(0,0,0,.35))}.marketplace-category-modal .panel-icon-option-name{font-size:9px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:100%;color:rgba(255,255,255,.78)}.marketplace-category-modal .panel-icon-option[hidden]{display:none!important}@media(max-width:700px){.marketplace-category-modal .marketplace-category-icon-field{grid-template-columns:1fr;gap:7px}}@media(max-width:480px){.marketplace-category-modal .panel-icon-grid{grid-template-columns:repeat(4,minmax(0,1fr))}}

/* Match the Add Panel Menu icon library while rendering the picker above modal clipping layers. */
.marketplace-category-icon-popup{position:fixed!important;z-index:2147483000!important;box-sizing:border-box!important;display:flex!important;flex-direction:column!important;gap:9px!important;min-height:0!important;max-height:65vh;overflow:hidden!important;padding:13px!important;border:1px solid rgba(255,255,255,.22)!important;border-radius:12px!important;background:linear-gradient(145deg,rgba(44,28,39,.96),rgba(15,13,20,.98))!important;box-shadow:0 22px 60px rgba(0,0,0,.58),inset 0 1px 0 rgba(255,255,255,.12)!important;backdrop-filter:blur(24px)!important;-webkit-backdrop-filter:blur(24px)!important}
.marketplace-category-icon-popup[hidden]{display:none!important}
.marketplace-category-icon-popup .panel-icon-search{flex:0 0 auto;width:100%;box-sizing:border-box;padding:10px 12px;border:1px solid rgba(255,255,255,.2);border-radius:9px;background:rgba(255,255,255,.09);color:#fff;font:13px Ubuntu,sans-serif;outline:none}
.marketplace-category-icon-popup .panel-icon-search::placeholder{color:rgba(255,255,255,.56)}
.marketplace-category-icon-popup .panel-icon-search:focus{border-color:rgba(230,115,146,.8);box-shadow:0 0 0 3px rgba(184,50,63,.18)}
.marketplace-category-icon-popup .panel-icon-count{flex:0 0 auto;font:11px Ubuntu,sans-serif;color:rgba(255,255,255,.68)}
.marketplace-category-icon-popup .panel-icon-grid{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));flex:1 1 auto;min-height:0;min-width:0;gap:8px;overflow-x:hidden;overflow-y:auto;overscroll-behavior:contain;touch-action:pan-y;scrollbar-gutter:stable;padding:2px 8px 6px 2px}
.marketplace-category-icon-popup .panel-icon-option{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:4px;min-width:0;min-height:68px;padding:6px 3px;border:1px solid rgba(255,255,255,.17);border-radius:11px;background:linear-gradient(145deg,rgba(255,255,255,.17),rgba(255,255,255,.045));color:#f4e9ed;cursor:pointer;box-shadow:inset 0 1px 0 rgba(255,255,255,.15),0 5px 14px rgba(0,0,0,.18);backdrop-filter:blur(12px);-webkit-backdrop-filter:blur(12px);transition:transform .16s ease,border-color .16s ease,background .16s ease}
.marketplace-category-icon-popup .panel-icon-option:hover,.marketplace-category-icon-popup .panel-icon-option[aria-pressed=true]{transform:translateY(-2px);border-color:rgba(255,143,170,.85);background:linear-gradient(145deg,rgba(184,50,63,.36),rgba(255,255,255,.1));box-shadow:0 8px 22px rgba(184,50,63,.2),inset 0 1px 0 rgba(255,255,255,.2)}
.marketplace-category-icon-popup .panel-icon-option-glyph{font-size:25px;line-height:1.2;filter:drop-shadow(0 2px 5px rgba(0,0,0,.35))}
.marketplace-category-icon-popup .panel-icon-option-name{font-size:9px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:100%;color:rgba(255,255,255,.78)}
.marketplace-category-icon-popup .panel-icon-option[hidden]{display:none!important}
@media(max-width:480px){.marketplace-category-icon-popup .panel-icon-grid{grid-template-columns:repeat(4,minmax(0,1fr))}}
.marketplace-category-delete-success-overlay{position:fixed;inset:0;z-index:10060;display:flex;align-items:center;justify-content:center;padding:20px;background:rgba(7,3,6,.78);backdrop-filter:blur(5px)}.marketplace-category-delete-success-card{box-sizing:border-box;width:min(100%,575px);min-height:358px;padding:35px 38px 32px;border:1px solid rgba(191,89,112,.42);border-radius:20px;background:#170f14;color:#f5e9ed;box-shadow:0 24px 80px rgba(0,0,0,.6);display:flex;flex-direction:column;align-items:center;text-align:center}.marketplace-category-delete-success-mark{width:66px;height:66px;box-sizing:border-box;border:2px solid #63d49b;border-radius:50%;display:flex;align-items:center;justify-content:center;color:#79e3ad;font:400 48px/1 Ubuntu,sans-serif;margin:0 auto 17px}.marketplace-category-duplicate-mark{border-color:#d94a5e;color:#f06a7b;font-size:50px;line-height:1}.marketplace-category-duplicate-overlay{z-index:10070}.marketplace-category-duplicate-overlay[hidden]{display:none!important}.marketplace-category-duplicate-overlay .marketplace-category-delete-success-card p strong{color:#e34b62;font-weight:800}.marketplace-category-duplicate-overlay .marketplace-category-delete-success-ok{margin-top:30px}
.marketplace-category-delete-success-card h2{margin:0 0 15px;color:#f7e9ed;font:700 20px/1.35 Ubuntu,sans-serif}.marketplace-category-delete-success-card p{margin:0;color:#e9dce1;font:400 15px/1.55 Ubuntu,sans-serif}.marketplace-category-delete-success-list{margin:24px 0 20px;padding-left:20px;color:#e9dce1;text-align:left;font:400 14px/1.8 Ubuntu,sans-serif}.marketplace-category-delete-success-list li{padding-left:2px} .marketplace-category-delete-name{color:#e34b62!important;font-weight:800!important}.marketplace-subcategory-delete-name{color:#f0c84b!important;font-weight:800!important}.marketplace-delete-count{color:#e34b62!important;font-weight:800!important}.marketplace-category-delete-list{list-style:none;padding-left:0}.marketplace-category-delete-list>li{margin:5px 0;list-style:none}.marketplace-category-delete-list ol{list-style:none;margin:4px 0 4px 18px;padding-left:0}.marketplace-category-delete-success-list{list-style:none;padding-left:0}.marketplace-category-delete-success-list>li,.marketplace-category-delete-success-list ol,.marketplace-category-delete-success-list ol>li{list-style:none}.marketplace-category-delete-success-list ol{margin:4px 0 4px 18px;padding-left:0}.marketplace-category-delete-success-ok{display:inline-flex;align-items:center;justify-content:center;box-sizing:border-box;margin-top:auto;min-width:75px;height:59px;padding:0 22px;border:0;border-radius:999px;background:#c52f43;color:#120b0e;font:700 14px/1 Ubuntu,sans-serif;text-align:center;text-decoration:none;vertical-align:middle;cursor:pointer}.marketplace-category-delete-success-ok:hover{background:#dc4055}.marketplace-category-delete-success-ok:focus-visible{outline:2px solid #f4a2ae;outline-offset:3px}@media(max-width:560px){.marketplace-category-delete-success-card{min-height:320px;padding:28px 22px}.marketplace-category-delete-success-card h2{font-size:18px}}.marketplace-category-success-message{margin:12px 0 18px;color:#e9dce1;font-size:13px;line-height:1.6;text-align:center}.marketplace-category-success-message strong{color:#e34b62;font-weight:800}.marketplace-category-modal-actions{display:flex;justify-content:flex-end;gap:8px;grid-column:1/-1}.marketplace-category-modal .account-status-modal-card{max-width:520px;width:min(92vw,520px)}.marketplace-category-modal[hidden]{display:none!important}.marketplace-category-delete-modal{position:fixed;inset:0;z-index:10050;display:flex;align-items:center;justify-content:center;padding:20px;background:rgba(5,2,5,.82);backdrop-filter:blur(4px)}.marketplace-category-delete-modal[hidden]{display:none!important}.marketplace-category-delete-card{box-sizing:border-box;width:min(100%,516px);max-height:calc(100vh - 40px);overflow-y:auto;padding:24px 24px 25px;border:1px solid #713044;border-radius:17px;background:#170f14;color:#eadde2;box-shadow:0 20px 55px rgba(0,0,0,.58);font-family:Ubuntu,sans-serif}.marketplace-category-delete-card h3{margin:0 0 20px;color:#f3e9ed;font:700 16px/1.3 Ubuntu,sans-serif}.marketplace-category-delete-intro{margin:0 0 16px;color:#e5d8de;font:400 14px/1.5 Ubuntu,sans-serif}.marketplace-category-delete-warning{margin:0 0 15px;padding:13px 14px;border:1px solid #713044;border-radius:12px;background:#241117;color:#e8cbd3;font:400 14px/1.5 Ubuntu,sans-serif}.marketplace-category-delete-warning strong{font-weight:800}.marketplace-category-delete-selected-label{display:block;margin:0 0 10px;color:#f0e5e9;font:700 14px/1.4 Ubuntu,sans-serif}.marketplace-category-delete-modal .marketplace-category-delete-list{margin:0;padding:0 0 0 22px;color:#d9cbd1;text-align:left;font:400 14px/1.55 Ubuntu,sans-serif;list-style:disc}.marketplace-category-delete-list>li{margin:3px 0;padding-left:1px;list-style:disc}.marketplace-category-delete-list>li>strong{color:#e9dce1;font-weight:800}.marketplace-category-delete-list ol{margin:2px 0 2px 24px;padding:0;list-style:circle}.marketplace-category-delete-list ol>li{padding-left:0;list-style:circle}.marketplace-category-delete-actions{display:flex;justify-content:flex-end;gap:10px;margin-top:25px}.marketplace-category-delete-actions button{display:inline-flex;align-items:center;justify-content:center;min-width:93px;height:52px;padding:0 19px;border:1px solid #393039;border-radius:999px;background:#211a20;color:#f1e9ed;font:700 13px Ubuntu,sans-serif;cursor:pointer;transition:background .18s ease,border-color .18s ease,transform .18s ease}.marketplace-category-delete-actions button:hover{transform:translateY(-1px);background:#30232b;border-color:#66505b}.marketplace-category-delete-actions #marketplace-category-delete-confirm{min-width:130px;border-color:#8d2e48;background:#28131b;color:#efb5c2}.marketplace-category-delete-actions #marketplace-category-delete-confirm:hover{background:#431927;border-color:#b34260}.marketplace-category-delete-actions button:focus-visible{outline:2px solid #e17a8d;outline-offset:3px}@media(max-width:560px){.marketplace-category-delete-card{padding:22px 19px}.marketplace-category-delete-actions button{height:46px}}.marketplace-category-delete-list{margin:7px 0 16px;padding-left:20px;color:#e34b62;font-size:12px;font-weight:800;line-height:1.8}.marketplace-category-pagination button:focus-visible,.marketplace-category-toolbar input:focus-visible{outline:2px solid #e17a8d;outline-offset:2px}@media(max-width:900px){.marketplace-category-toolbar{grid-template-columns:minmax(160px,350px) auto}}@media(max-width:560px){.marketplace-category-toolbar{grid-template-columns:1fr}.marketplace-category-toolbar .marketplace-category-page-size{justify-self:start}.marketplace-category-modal .marketplace-form label{grid-template-columns:1fr;gap:6px}}
@media(max-width:680px){.marketplace-category-toolbar{grid-template-columns:1fr}.marketplace-category-filter{grid-column:1}.marketplace-category-pagination{align-items:flex-start}}


/* Products bulk selection reuses the Registered User Accounts button and modal theme. */
.marketplace-products-bulk-toolbar{display:flex;align-items:center;width:100%}
.marketplace-product-select-cell{width:38px;text-align:center!important}.marketplace-product-select-cell input{width:15px;height:15px;accent-color:#bd344b;cursor:pointer}
.marketplace-products-table tr.is-selected{background:#8b1f3024!important;background-image:none!important;border:0!important;box-shadow:none!important;outline:0!important}
.marketplace-products-delete-confirm-modal button:focus-visible,.marketplace-products-delete-success-modal button:focus-visible,.marketplace-product-select-cell input:focus-visible{outline:2px solid #e17a8d;outline-offset:2px}
/* Products filter and pagination mirror Registered User Accounts controls. */
.marketplace-products-controls{display:flex;justify-content:space-between;align-items:end;gap:12px;margin:0 0 12px}
.marketplace-products-controls .marketplace-products-filter,.marketplace-products-controls .marketplace-products-page-size{display:flex;align-items:center;gap:8px;color:#d9cbd0;font-size:11px}
.marketplace-products-controls .marketplace-products-filter{flex:1;max-width:360px}
.marketplace-products-controls .marketplace-products-filter input{box-sizing:border-box;width:100%;min-width:180px;min-height:36px;padding:7px 10px;border:1px solid var(--line);border-radius:8px;background:#171115;color:#f5e9ed;font:12px Ubuntu,sans-serif}
.marketplace-products-controls .marketplace-products-page-size select{width:76px;padding:7px;border:1px solid var(--line);border-radius:8px;background:#171115;color:#f5e9ed;font:12px Ubuntu,sans-serif}
.marketplace-products-pagination{display:flex;justify-content:space-between;align-items:center;gap:12px;padding-top:12px;color:#bdaeb4;font-size:12px}
.marketplace-products-pagination-top{flex-wrap:wrap;margin:10px 0 18px;padding-top:0}
.marketplace-products-pagination-bottom{display:grid!important;grid-template-columns:minmax(0,1fr) auto!important;align-items:center!important;justify-content:stretch!important;gap:12px;width:100%!important;box-sizing:border-box!important;margin:10px 0 0;text-align:left!important}.marketplace-products-pagination-bottom > #marketplace-products-page-info-bottom{grid-column:1;grid-row:1;justify-self:start!important;align-self:center!important;text-align:left!important;margin:0!important}.marketplace-products-pagination-bottom > .gallery-page-controls{grid-column:2;grid-row:1;justify-self:end!important;margin-left:auto!important;width:max-content!important;max-width:100%!important}
.marketplace-products-pagination .gallery-page-controls{display:flex;align-items:center;justify-content:flex-end;gap:6px;flex-wrap:wrap}
.marketplace-products-pagination .gallery-page-controls .btn{padding:7px 11px;font-size:11px}
.marketplace-products-pagination .gallery-page-controls .btn:disabled{opacity:.4;cursor:not-allowed}
.marketplace-products-pagination .gallery-page-numbers{display:flex;align-items:center;gap:5px}
.marketplace-products-pagination .gallery-page-number{min-width:30px;padding:7px 9px!important;text-align:center}
.marketplace-products-pagination .gallery-page-number.is-active{background:linear-gradient(135deg,#8f243b,#bd344b);border-color:#d45a70;color:#fff;box-shadow:0 0 0 1px rgba(212,90,112,.18)}
.marketplace-products-pagination .gallery-page-number:focus-visible,.marketplace-products-pagination .gallery-page-controls .btn:focus-visible,.marketplace-products-controls input:focus-visible,.marketplace-products-controls select:focus-visible{outline:2px solid #e17a8d;outline-offset:2px}
/* Keep the Products table within the full panel width instead of forcing horizontal overflow. */
.marketplace-products-table{width:100%!important;min-width:0!important;max-width:100%!important;table-layout:fixed!important;box-sizing:border-box!important}
.marketplace-products-table th,.marketplace-products-table td{box-sizing:border-box;min-width:0;white-space:normal;overflow-wrap:anywhere;word-break:normal}
.marketplace-products-table th:nth-child(1),.marketplace-products-table td:nth-child(1){width:4%;padding-left:7px;padding-right:7px}
.marketplace-products-table th:nth-child(2),.marketplace-products-table td:nth-child(2){width:9%}
.marketplace-products-table th:nth-child(3),.marketplace-products-table td:nth-child(3){width:10%}
.marketplace-products-table th:nth-child(4),.marketplace-products-table td:nth-child(4){width:17%}
.marketplace-products-table th:nth-child(5),.marketplace-products-table td:nth-child(5){width:11%}
.marketplace-products-table th:nth-child(6),.marketplace-products-table td:nth-child(6){width:10%}
.marketplace-products-table th:nth-child(7),.marketplace-products-table td:nth-child(7){width:23%}
.marketplace-products-table th:nth-child(8),.marketplace-products-table td:nth-child(8){width:16%}
.marketplace-products-table .marketplace-photo{width:48px;height:48px;max-width:100%}
.marketplace-products-table .marketplace-actions{min-width:0;gap:5px!important}
.marketplace-products-table .marketplace-actions a,.marketplace-products-table .marketplace-actions button{max-width:100%;white-space:normal;overflow-wrap:anywhere}
@media(max-width:900px){.marketplace-products-table th,.marketplace-products-table td{padding:8px 6px;font-size:10px}.marketplace-products-table td strong{font-size:11px}.marketplace-products-table .marketplace-photo{width:40px;height:40px}}
@media(max-width:560px){.marketplace-products-table th,.marketplace-products-table td{padding:7px 4px;font-size:9px}.marketplace-products-table th:nth-child(7),.marketplace-products-table td:nth-child(7){width:20%}.marketplace-products-table th:nth-child(8),.marketplace-products-table td:nth-child(8){width:19%}.marketplace-products-table .marketplace-actions{flex-direction:column;align-items:stretch!important}.marketplace-products-table .marketplace-actions a,.marketplace-products-table .marketplace-actions button{justify-content:center;text-align:center}}
.marketplace-products-table tbody tr[hidden]{display:none!important}
@media(max-width:680px){.marketplace-products-controls{align-items:stretch;flex-direction:column}.marketplace-products-controls .marketplace-products-filter{max-width:none}.marketplace-products-controls .marketplace-products-page-size{align-self:flex-start}.marketplace-products-pagination{align-items:flex-start;flex-direction:column}.marketplace-products-pagination-bottom{display:grid!important;grid-template-columns:minmax(0,1fr) minmax(0,auto)!important;align-items:center!important;justify-content:stretch!important;width:100%!important}.marketplace-products-pagination-bottom > #marketplace-products-page-info-bottom{grid-column:1;grid-row:1;justify-self:start!important;text-align:left!important}.marketplace-products-pagination-bottom > .gallery-page-controls{grid-column:2;grid-row:1;justify-self:end!important;justify-content:flex-end!important;width:max-content!important;max-width:100%!important;flex-wrap:wrap!important}.marketplace-products-pagination .gallery-page-controls{gap:5px}.marketplace-products-pagination .gallery-page-number{min-width:28px}}

/* Inventory table: fit every column inside the panel without a horizontal scrollbar. */
.marketplace-inventory-table-wrap{width:100%;max-width:100%;overflow-x:hidden!important;overflow-y:visible;box-sizing:border-box}
.marketplace-inventory-table{width:100%!important;min-width:0!important;max-width:100%;table-layout:fixed;border-collapse:collapse}
.marketplace-inventory-table th,.marketplace-inventory-table td{padding:7px 4px!important;font-size:9px!important;line-height:1.4;overflow-wrap:anywhere;word-break:normal}
.marketplace-inventory-table th{font-size:10px!important;letter-spacing:0!important;white-space:normal}
.marketplace-inventory-table .marketplace-product-select-cell{width:3%;padding-left:3px!important;padding-right:3px!important}
.marketplace-inventory-table th:nth-child(2),.marketplace-inventory-table td:nth-child(2){width:24%}
.marketplace-inventory-table th:nth-child(3),.marketplace-inventory-table td:nth-child(3){width:9%}
.marketplace-inventory-table th:nth-child(4),.marketplace-inventory-table td:nth-child(4){width:10%}
.marketplace-inventory-table th:nth-child(5),.marketplace-inventory-table td:nth-child(5){width:11%}
.marketplace-inventory-table th:nth-child(6),.marketplace-inventory-table td:nth-child(6){width:17%}
.marketplace-inventory-table th:nth-child(7),.marketplace-inventory-table td:nth-child(7){width:19%}
.marketplace-inventory-table th:nth-child(8),.marketplace-inventory-table td:nth-child(8){width:10%}
.marketplace-inventory-table .marketplace-photo{width:100%;max-width:44px;height:auto;aspect-ratio:1;object-fit:cover}
.marketplace-inventory-product{min-width:0!important;max-width:none!important}
.marketplace-inventory-product strong,.marketplace-inventory-product small,.marketplace-inventory-taxes small{white-space:normal!important;overflow-wrap:anywhere;word-break:break-word}
.marketplace-inventory-taxes{min-width:0!important}
.marketplace-inventory-taxes small{font-size:8px;line-height:1.35;margin-bottom:3px}
.marketplace-inventory-status{max-width:100%;white-space:normal;overflow-wrap:anywhere;padding:4px 5px;font-size:8px}
.marketplace-inventory-actions{min-width:0!important;display:flex;flex-direction:column;align-items:stretch;gap:4px;white-space:normal}
.marketplace-inventory-actions .btn,.marketplace-add-stock-form .btn{width:100%;min-width:0;box-sizing:border-box;padding:5px 3px!important;font-size:8px!important}
.marketplace-add-stock-form{min-width:0;display:flex;flex-direction:column;align-items:stretch;gap:3px}
.marketplace-add-stock-form input{width:100%;box-sizing:border-box;padding:5px 3px;font-size:8px}

/* Keep the Add Product dialog compact and show only the selected tab panel. */
#marketplace-product-add-modal .marketplace-product-add-card{width:min(800px,94vw)!important;max-width:800px!important;max-height:88vh;overflow-x:hidden;overflow-y:auto;box-sizing:border-box}
#marketplace-product-add-modal .marketplace-exact-variation-rows{display:flex;flex-direction:column;gap:10px}
#marketplace-product-add-modal .marketplace-exact-variation-row{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:9px;align-items:end;padding:10px;border:1px solid rgba(255,255,255,.12);border-radius:10px;background:rgba(255,255,255,.025);min-width:0;box-sizing:border-box}
#marketplace-product-add-modal .marketplace-exact-variation-row>label{display:flex;flex-direction:column;gap:5px;min-width:0;font-size:10px}
#marketplace-product-add-modal .marketplace-exact-variation-row input,#marketplace-product-add-modal .marketplace-exact-variation-row select{width:100%;min-width:0;max-width:100%;height:34px;box-sizing:border-box;padding:5px 6px;font-size:10px}
#marketplace-product-add-modal .marketplace-variation-dimensions{grid-column:1/-1;display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px;min-width:0;padding:8px;border:1px solid rgba(255,255,255,.1);border-radius:8px}
#marketplace-product-add-modal .marketplace-variation-dimensions>strong{grid-column:1/-1;font-size:11px}
#marketplace-product-add-modal .marketplace-variation-dimensions>label{display:flex;flex-direction:column;gap:4px;min-width:0;font-size:10px}
#marketplace-product-add-modal .marketplace-dimension-control{display:flex;gap:4px;min-width:0}
#marketplace-product-add-modal .marketplace-dimension-control input{flex:1 1 auto;width:50%;min-width:0}
#marketplace-product-add-modal .marketplace-dimension-control select{flex:0 0 64px;width:64px}
#marketplace-product-add-modal .marketplace-exact-variation-row .variation-photo-field{grid-column:span 2}
#marketplace-product-add-modal .marketplace-exact-variation-actions{display:flex;justify-content:flex-end;width:100%;margin-top:10px}
#marketplace-product-add-modal .marketplace-exact-variation-actions .marketplace-add-exact-variation{width:auto;min-width:150px;max-width:180px;height:34px;min-height:34px;padding:5px 12px!important;font-size:10px!important;line-height:1.1;white-space:normal;box-sizing:border-box}
#marketplace-product-add-modal .marketplace-exact-variation-row .marketplace-remove-exact-variation{grid-column:4;justify-self:stretch;width:100%;min-width:0;height:34px;padding:5px 7px!important;font-size:10px!important}
@media(max-width:700px){#marketplace-product-add-modal .marketplace-exact-variation-row{grid-template-columns:repeat(2,minmax(0,1fr))}#marketplace-product-add-modal .marketplace-variation-dimensions{grid-template-columns:repeat(2,minmax(0,1fr))}#marketplace-product-add-modal .marketplace-exact-variation-row .variation-photo-field{grid-column:1/-1}#marketplace-product-add-modal .marketplace-exact-variation-row .marketplace-remove-exact-variation{grid-column:1/-1}}.marketplace-product-panel[hidden]{display:none!important}
#marketplace-product-add-modal .marketplace-product-panel:not([hidden]){display:block!important;grid-column:1/-1!important}

/* Tab panels are plain sections (not bordered fieldsets); strictly hide inactive content. */
#marketplace-product-add-modal .marketplace-product-panel{box-sizing:border-box;width:100%;min-width:0;margin:0;padding:0;border:0;border-radius:0;background:transparent}
#marketplace-product-add-modal .marketplace-product-panel[hidden]{display:none!important}
#marketplace-product-add-modal .marketplace-product-panel:not([hidden]){grid-column:1/-1!important}
#marketplace-product-add-modal .marketplace-product-panel[data-panel-index="0"]:not([hidden]){display:grid!important;grid-template-columns:repeat(3,minmax(0,1fr));align-content:start;gap:12px}
#marketplace-product-add-modal .marketplace-product-panel[data-panel-index="0"]>.marketplace-product-category-group,
#marketplace-product-add-modal .marketplace-product-panel[data-panel-index="0"]>label:nth-of-type(1),
#marketplace-product-add-modal .marketplace-product-panel[data-panel-index="0"]>label.wide{grid-column:1/-1}
#marketplace-product-add-modal .marketplace-product-panel[data-panel-index="0"]>label:nth-of-type(2),
#marketplace-product-add-modal .marketplace-product-panel[data-panel-index="0"]>label:nth-of-type(3),
#marketplace-product-add-modal .marketplace-product-panel[data-panel-index="0"]>label:nth-of-type(4){grid-column:auto}
@media(max-width:900px){#marketplace-product-add-modal .marketplace-product-panel[data-panel-index="0"]:not([hidden]){grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:700px){#marketplace-product-add-modal .marketplace-product-panel[data-panel-index="0"]:not([hidden]){grid-template-columns:minmax(0,1fr)}}

/* Keep Edit Product's exact-variation panel dimensionally identical to Add Product. */
#marketplace-product-edit-modal .marketplace-product-add-card{width:min(800px,94vw)!important;max-width:800px!important;max-height:88vh;overflow-x:hidden;overflow-y:auto;box-sizing:border-box}
#marketplace-product-edit-modal .marketplace-exact-variation-rows{display:flex;flex-direction:column;gap:10px}
#marketplace-product-edit-modal .marketplace-exact-variation-row{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:9px;align-items:end;padding:10px;border:1px solid rgba(255,255,255,.12);border-radius:10px;background:rgba(255,255,255,.025);min-width:0;box-sizing:border-box}
#marketplace-product-edit-modal .marketplace-exact-variation-row>label{display:flex;flex-direction:column;gap:5px;min-width:0;font-size:10px}
#marketplace-product-edit-modal .marketplace-exact-variation-row input,#marketplace-product-edit-modal .marketplace-exact-variation-row select{width:100%;min-width:0;max-width:100%;height:34px;box-sizing:border-box;padding:5px 6px;font-size:10px}
#marketplace-product-edit-modal .marketplace-variation-dimensions{grid-column:1/-1;display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px;min-width:0;padding:8px;border:1px solid rgba(255,255,255,.1);border-radius:8px}
#marketplace-product-edit-modal .marketplace-variation-dimensions>strong{grid-column:1/-1;font-size:11px}
#marketplace-product-edit-modal .marketplace-variation-dimensions>label{display:flex;flex-direction:column;gap:4px;min-width:0;font-size:10px}
#marketplace-product-edit-modal .marketplace-dimension-control{display:flex;gap:4px;min-width:0}
#marketplace-product-edit-modal .marketplace-dimension-control input{flex:1 1 auto;width:50%;min-width:0}
#marketplace-product-edit-modal .marketplace-dimension-control select{flex:0 0 64px;width:64px}
#marketplace-product-edit-modal .marketplace-exact-variation-row .variation-photo-field{grid-column:span 2}
#marketplace-product-edit-modal .marketplace-exact-variation-row .marketplace-add-exact-variation{align-self:end;justify-self:stretch;width:100%;min-width:0;max-width:100%;height:34px;min-height:34px;padding:5px 7px!important;font-size:10px!important;line-height:1.1;white-space:normal;box-sizing:border-box}
#marketplace-product-edit-modal .marketplace-exact-variation-row .marketplace-remove-exact-variation{grid-column:4;justify-self:stretch;width:100%;min-width:0;height:34px;padding:5px 7px!important;font-size:10px!important}
#marketplace-product-edit-modal .marketplace-edit-add-variation{display:block;width:100%;max-width:180px;margin:10px 0 0 auto;height:34px;padding:5px 12px!important;font-size:11px!important}
#marketplace-product-edit-modal .marketplace-product-panel[hidden]{display:none!important}
#marketplace-product-edit-modal .marketplace-product-panel:not([hidden]){grid-column:1/-1!important}
#marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="0"]:not([hidden]){display:grid!important;grid-template-columns:repeat(3,minmax(0,1fr));align-content:start;gap:12px}
#marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="0"]>.marketplace-product-category-group,
#marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="0"]>label:nth-of-type(1),
#marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="0"]>label.wide{grid-column:1/-1}
#marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="0"]>label:nth-of-type(2),
#marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="0"]>label:nth-of-type(3),
#marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="0"]>label:nth-of-type(4){grid-column:auto}
@media(max-width:900px){#marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="0"]:not([hidden]){grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:700px){
 #marketplace-product-edit-modal .marketplace-exact-variation-row{grid-template-columns:repeat(2,minmax(0,1fr))}
 #marketplace-product-edit-modal .marketplace-variation-dimensions{grid-template-columns:repeat(2,minmax(0,1fr))}
 #marketplace-product-edit-modal .marketplace-exact-variation-row .variation-photo-field{grid-column:1/-1}
 #marketplace-product-edit-modal .marketplace-exact-variation-row .marketplace-remove-exact-variation{grid-column:1/-1}
 #marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="0"]:not([hidden]){grid-template-columns:minmax(0,1fr)}
}

/* Stock Levels & Locations: keep all 12 requested columns within the available page width. */
.marketplace-inventory-table-wrap{width:100%!important;max-width:100%!important;overflow-x:hidden!important;overflow-y:visible!important}
.marketplace-inventory-table{width:100%!important;min-width:0!important;max-width:100%!important;table-layout:fixed!important;border-collapse:collapse!important}
.marketplace-inventory-table th,.marketplace-inventory-table td{box-sizing:border-box!important;padding:7px 4px!important;font-size:9px!important;line-height:1.35!important;overflow-wrap:anywhere!important;word-break:normal!important}
.marketplace-inventory-table th{font-size:8px!important;letter-spacing:0!important;white-space:normal!important}
.marketplace-inventory-table th:nth-child(1),.marketplace-inventory-table td:nth-child(1){width:3%;text-align:center!important}
.marketplace-inventory-table th:nth-child(2),.marketplace-inventory-table td:nth-child(2){width:20%}
.marketplace-inventory-table th:nth-child(3),.marketplace-inventory-table td:nth-child(3){width:8%}
.marketplace-inventory-table th:nth-child(4),.marketplace-inventory-table td:nth-child(4){width:6%}
.marketplace-inventory-table th:nth-child(5),.marketplace-inventory-table td:nth-child(5){width:7%}
.marketplace-inventory-table th:nth-child(6),.marketplace-inventory-table td:nth-child(6){width:6%}
.marketplace-inventory-table th:nth-child(7),.marketplace-inventory-table td:nth-child(7){width:6%}
.marketplace-inventory-table th:nth-child(8),.marketplace-inventory-table td:nth-child(8){width:6%}
.marketplace-inventory-table th:nth-child(9),.marketplace-inventory-table td:nth-child(9){width:6%}
.marketplace-inventory-table th:nth-child(10),.marketplace-inventory-table td:nth-child(10){width:8%}
.marketplace-inventory-table th:nth-child(11),.marketplace-inventory-table td:nth-child(11){width:6%}
.marketplace-inventory-table th:nth-child(12),.marketplace-inventory-table td:nth-child(12){width:18%}
.marketplace-inventory-table .marketplace-inventory-product{min-width:0!important;max-width:none!important}
.marketplace-inventory-table .marketplace-inventory-product small{white-space:normal!important;overflow-wrap:anywhere!important;font-size:8px!important}
.marketplace-inventory-table .marketplace-inventory-status{white-space:normal!important;display:inline-block!important;padding:3px 4px!important;font-size:8px!important;line-height:1.25!important;max-width:100%!important}
.marketplace-inventory-table .marketplace-inventory-actions{display:flex!important;flex-flow:row wrap!important;align-items:center!important;justify-content:flex-start!important;gap:5px!important;width:100%!important;min-width:0!important;max-width:100%!important;overflow:visible!important}
.marketplace-inventory-table .marketplace-inventory-actions>form.marketplace-add-stock-form{flex:0 0 54px!important;width:54px!important;min-width:54px!important;max-width:54px!important}
.marketplace-inventory-table .marketplace-inventory-actions>a,.marketplace-inventory-table .marketplace-inventory-actions>form.marketplace-add-stock-form>button,.marketplace-inventory-table .marketplace-inventory-actions>form.marketplace-add-stock-form>input[name="load_quantity"]{flex:0 0 54px!important;width:54px!important;min-width:54px!important;max-width:54px!important}
@media(max-width:1100px){
 .marketplace-inventory-table th,.marketplace-inventory-table td{padding:6px 3px!important;font-size:8px!important}
 .marketplace-inventory-table th{font-size:7px!important}
 .marketplace-inventory-table th:nth-child(2),.marketplace-inventory-table td:nth-child(2){width:18%}
 .marketplace-inventory-table th:nth-child(12),.marketplace-inventory-table td:nth-child(12){width:20%}
 .marketplace-inventory-table th:nth-child(3),.marketplace-inventory-table td:nth-child(3){width:7%}
 .marketplace-inventory-table th:nth-child(10),.marketplace-inventory-table td:nth-child(10){width:9%}
}

/* Inventory action layout: Qty and Add share the first row; View and Edit sit beneath. */
.marketplace-inventory-table .marketplace-inventory-actions{display:flex!important;flex-flow:row wrap!important;align-items:flex-start!important;justify-content:flex-start!important;gap:6px!important;width:114px!important;min-width:0!important;max-width:100%!important}
.marketplace-inventory-table .marketplace-inventory-actions>form.marketplace-add-stock-form{display:flex!important;flex:0 0 114px!important;flex-flow:row nowrap!important;align-items:center!important;gap:6px!important;width:114px!important;min-width:114px!important;max-width:114px!important;margin:0!important}
.marketplace-inventory-table .marketplace-inventory-actions>form.marketplace-add-stock-form>input[name="load_quantity"],.marketplace-inventory-table .marketplace-inventory-actions>form.marketplace-add-stock-form>button{flex:0 0 54px!important;width:54px!important;min-width:54px!important;max-width:54px!important}
.marketplace-inventory-table .marketplace-inventory-actions>a{flex:0 0 54px!important;width:54px!important;min-width:54px!important;max-width:54px!important}
/* Stock and reorder status colors for the grouped inventory table. */
.marketplace-inventory-table .marketplace-stock-status-available{background:#22c55e!important;color:#082b15!important}
.marketplace-inventory-table .marketplace-stock-status-on-hand{background:#3b82f6!important;color:#fff!important}
.marketplace-inventory-table .marketplace-stock-status-reserved{background:#f97316!important;color:#321600!important}
.marketplace-inventory-table .marketplace-stock-status-in-transit{background:#fff!important;color:#242124!important}
.marketplace-inventory-table .marketplace-stock-status-expired{background:#111!important;color:#fff!important}
.marketplace-inventory-table .marketplace-stock-status-damaged{background:#9ca3af!important;color:#202124!important}
.marketplace-inventory-table .marketplace-stock-status-quarantined{background:#facc15!important;color:#443500!important}
.marketplace-inventory-table .marketplace-stock-status-out-of-stock{background:#dc2626!important;color:#fff!important}
.marketplace-inventory-table .marketplace-reorder-status-low-stock{background:#f97316!important;color:#321600!important}
.marketplace-inventory-table .marketplace-reorder-status-critical{background:#dc2626!important;color:#fff!important}
.marketplace-inventory-table .marketplace-reorder-status-sufficient{background:#22c55e!important;color:#082b15!important}
.marketplace-inventory-table .marketplace-reorder-status-on-order{background:#3b82f6!important;color:#fff!important}.marketplace-inventory-table .marketplace-reorder-status-overstocked{background:#facc15!important;color:#443500!important}
/* Six-column grouped Stock Levels & Locations layout. */
.marketplace-inventory-table-wrap{width:100%!important;max-width:100%!important;overflow-x:hidden!important;overflow-y:visible!important}
.marketplace-inventory-table{width:100%!important;min-width:0!important;max-width:100%!important;table-layout:fixed!important}
.marketplace-inventory-table th,.marketplace-inventory-table td{box-sizing:border-box!important;padding:8px 7px!important;vertical-align:top!important;overflow-wrap:anywhere!important;word-break:normal!important}
.marketplace-inventory-table th{font-size:9px!important;white-space:normal!important;letter-spacing:0!important}
.marketplace-inventory-table th:nth-child(1),.marketplace-inventory-table td:nth-child(1){width:4%;text-align:center!important}
.marketplace-inventory-table th:nth-child(2),.marketplace-inventory-table td:nth-child(2){width:28%}
.marketplace-inventory-table th:nth-child(3),.marketplace-inventory-table td:nth-child(3){width:12%}
.marketplace-inventory-table th:nth-child(4),.marketplace-inventory-table td:nth-child(4){width:23%}
.marketplace-inventory-table th:nth-child(5),.marketplace-inventory-table td:nth-child(5){width:19%}
.marketplace-inventory-table th:nth-child(6),.marketplace-inventory-table td:nth-child(6){width:14%}
.marketplace-inventory-table .marketplace-inventory-product{min-width:0!important;max-width:none!important}
.marketplace-inventory-table .marketplace-inventory-product small,.marketplace-inventory-table .marketplace-inventory-stock-info small,.marketplace-inventory-table .marketplace-inventory-reorder-info small{display:block!important;white-space:normal!important;overflow-wrap:anywhere!important;line-height:1.5!important;font-size:9px!important;margin:3px 0!important}
.marketplace-inventory-table .marketplace-inventory-stock-info small strong,.marketplace-inventory-table .marketplace-inventory-reorder-info small strong{font-size:9px!important;color:#e8dce1!important}
.marketplace-inventory-table .marketplace-inventory-status{white-space:normal!important;display:inline-block!important;max-width:100%!important;padding:3px 5px!important;font-size:8px!important;line-height:1.25!important}
.marketplace-inventory-table .marketplace-inventory-actions{display:flex!important;flex-flow:row wrap!important;gap:5px!important;min-width:0!important;width:100%!important;max-width:100%!important}
.marketplace-inventory-table .marketplace-inventory-actions>a,.marketplace-inventory-table .marketplace-inventory-actions>form{max-width:100%!important}
@media(max-width:1100px){.marketplace-inventory-table th,.marketplace-inventory-table td{padding:6px 4px!important}.marketplace-inventory-table th{font-size:8px!important}.marketplace-inventory-table .marketplace-inventory-product small,.marketplace-inventory-table .marketplace-inventory-stock-info small,.marketplace-inventory-table .marketplace-inventory-reorder-info small{font-size:8px!important}}
/* Match My Inventory record typography and cell formatting exactly:
   11px Ubuntu, compact cell padding, top alignment and natural wrapping. */
.marketplace-inventory-table tbody td{
 box-sizing:border-box!important;
 padding:7px 4px!important;
 text-align:left!important;
 vertical-align:top!important;
 font:11px Ubuntu,sans-serif!important;
 overflow-wrap:anywhere!important;
 word-break:normal!important;
 white-space:normal!important;
}
.marketplace-inventory-table tbody td :not(input):not(svg):not(path):not(button){
 font-family:Ubuntu,sans-serif!important;
 font-size:11px!important;
}
.marketplace-inventory-table tbody td small{
 display:block!important;
 margin-top:4px!important;
 color:#c8b4bc!important;
 font:11px Ubuntu,sans-serif!important;
 line-height:normal!important;
 white-space:normal!important;
 overflow-wrap:anywhere!important;
}
.marketplace-inventory-table tbody td strong{
 font:700 11px Ubuntu,sans-serif!important;
}
.marketplace-inventory-table tbody td .marketplace-inventory-status{
 font:700 11px Ubuntu,sans-serif!important;
 white-space:normal!important;
 overflow-wrap:anywhere!important;
}

/* Match Marketplace Stock Levels & Locations records to My Inventory dimensions and typography. */
.marketplace-inventory-table-wrap{width:100%!important;max-width:100%!important;overflow-x:hidden!important}
.marketplace-inventory-table{width:100%!important;min-width:0!important;max-width:100%!important;table-layout:fixed!important;border-collapse:collapse!important;color:#f2e8ec!important;font:11px Ubuntu,sans-serif!important}
.marketplace-inventory-table th,.marketplace-inventory-table td{box-sizing:border-box!important;padding:7px 4px!important;border-bottom:1px solid #49313a!important;text-align:left!important;vertical-align:top!important;overflow-wrap:anywhere!important;word-break:normal!important;font:11px Ubuntu,sans-serif!important;line-height:normal!important}
.marketplace-inventory-table th,.marketplace-inventory-table td,.marketplace-inventory-table td small,.marketplace-inventory-table td strong,.marketplace-inventory-table td span,.marketplace-inventory-table td a,.marketplace-inventory-table td button{font-family:Ubuntu,sans-serif!important;font-size:11px!important}
.marketplace-inventory-table th{background:#241820!important;color:#f1dce3!important;line-height:normal!important}
.marketplace-inventory-table th:first-child,.marketplace-inventory-table td:first-child{width:40px!important;text-align:center!important}
.marketplace-inventory-table th:nth-child(2){width:24%!important}
.marketplace-inventory-table th:nth-child(3){width:13%!important}
.marketplace-inventory-table th:nth-child(4){width:23%!important}
.marketplace-inventory-table th:nth-child(5){width:17%!important}
.marketplace-inventory-table th:nth-child(6){width:160px!important}
.marketplace-inventory-product{min-width:0!important;max-width:none!important;overflow-wrap:anywhere!important;word-break:normal!important}
.marketplace-inventory-product strong{display:block!important;margin:0 0 5px!important;color:var(--text)!important;font-size:11px!important}
.marketplace-inventory-product small,.marketplace-inventory-table td small{display:block!important;white-space:normal!important;line-height:normal!important;margin-top:4px!important;font-size:11px!important;overflow-wrap:anywhere!important;word-break:normal!important}
.marketplace-inventory-batch-cell{min-width:0!important;overflow-wrap:anywhere!important;word-break:normal!important}
.marketplace-inventory-batch-entry,.marketplace-inventory-batch-metrics{gap:5px!important;padding:0 0 7px!important;margin:0!important}
.marketplace-inventory-record,.marketplace-inventory-checkbox-record{min-height:0!important;gap:5px!important;padding:0 0 7px!important;margin:0!important;align-content:start!important}
.marketplace-inventory-status{display:inline-block!important;padding:4px 6px!important;border-radius:5px!important;font:700 11px/1.3 Ubuntu,sans-serif!important;white-space:normal!important;overflow-wrap:anywhere!important}
.marketplace-inventory-table .marketplace-edit-batch-lot{display:inline-flex!important;width:max-content!important;max-width:100%!important;margin-top:7px!important;padding:5px 8px!important;border-radius:6px!important;font:700 11px Ubuntu,sans-serif!important;line-height:normal!important;white-space:normal!important;overflow-wrap:anywhere!important}
.marketplace-inventory-table .marketplace-inventory-variation-highlight strong{font-size:11px!important}
.marketplace-inventory-table .marketplace-inventory-variation-highlight span{font-size:11px!important}
</style>
<nav class="marketplace-tabs" aria-label="Marketplace sections">
<?php foreach (['overview'=>'Overview','products'=>'Products','inventory'=>'Inventory','purchases'=>'Purchases','invoices'=>'Invoices'] as $key=>$label): ?>
<a class="<?=($marketplaceTab===$key || ($marketplaceTab==='category' && $key==='products'))?'active':''?>" href="admin.php?section=marketplace&amp;marketplace_tab=<?=$key?>"><?=$label?></a>
<?php endforeach; ?>
</nav>
<?php if($marketplaceNotice!==''): ?><div class="marketplace-alert success"><?=e($marketplaceNotice)?></div><?php endif; ?>
<?php if($marketplaceDeletedCategoryCount > 0): ?><div class="marketplace-category-delete-success-overlay" id="marketplace-category-delete-success-modal"><section class="marketplace-category-delete-success-card" role="dialog" aria-modal="true" aria-labelledby="marketplace-category-delete-success-title"><div class="marketplace-category-delete-success-mark" aria-hidden="true">✓</div><h2 id="marketplace-category-delete-success-title">Delete Category Successful</h2><p><?php if($marketplaceDeletedCategoryCount === 1 && $marketplaceDeletedSubcategoryCount === 0): ?>The category <strong class="marketplace-category-delete-name"><?=e($marketplaceDeletedCategoryGroups[0]['name'])?></strong> has been successfully deleted.<?php elseif($marketplaceDeletedCategoryCount === 1 && $marketplaceDeletedSubcategoryCount === 1): ?>The category <strong class="marketplace-category-delete-name"><?=e($marketplaceDeletedCategoryGroups[0]['name'])?></strong> has been successfully deleted. Its subcategory <strong class="marketplace-subcategory-delete-name"><?=e($marketplaceDeletedCategoryGroups[0]['subcategories'][0]['name'])?></strong> has been also deleted.<?php elseif($marketplaceDeletedCategoryCount === 1): ?>The category <strong class="marketplace-category-delete-name"><?=e($marketplaceDeletedCategoryGroups[0]['name'])?></strong> has been successfully deleted. <strong class="marketplace-delete-count"><?=e($numberToWords($marketplaceDeletedSubcategoryCount))?> (<?=$marketplaceDeletedSubcategoryCount?>)</strong> subcategories have been also deleted.<?php elseif($marketplaceDeletedSubcategoryCount > 0): ?><strong class="marketplace-delete-count"><?=e($numberToWords($marketplaceDeletedCategoryCount))?> (<?=$marketplaceDeletedCategoryCount?>)</strong> categories have been successfully deleted. All subcategories have been also deleted.<?php else: ?><strong class="marketplace-delete-count"><?=e($numberToWords($marketplaceDeletedCategoryCount))?> (<?=$marketplaceDeletedCategoryCount?>)</strong> categories have been deleted successfully.<?php endif; ?></p><?php if($marketplaceDeletedCategoryCount > 1 && $marketplaceDeletedSubcategoryCount > 0): ?><ul class="marketplace-category-delete-success-list"><?php foreach($marketplaceDeletedCategoryGroups as $deletedGroup): ?><li><strong class="marketplace-category-delete-name"><?=e($deletedGroup['name'])?></strong><?php if($deletedGroup['subcategories']): ?><ol><?php foreach($deletedGroup['subcategories'] as $deletedSubcategory): ?><li><strong class="marketplace-subcategory-delete-name"><?=e($deletedSubcategory['name'])?></strong></li><?php endforeach; ?></ol><?php endif; ?></li><?php endforeach; ?></ul><?php endif; ?><button class="marketplace-category-delete-success-ok" type="button" id="marketplace-category-delete-success-close">OK</button></section></div><?php endif; ?>
<?php if($marketplaceError!==''): ?><div class="marketplace-alert error"><?=e($marketplaceError)?></div><?php endif; ?>

<?php if($marketplaceTab==='overview'): ?>
<div class="marketplace-grid">
 <article class="marketplace-kpi"><span>Total Income / Revenue</span><strong><?=$money($marketplaceTotalIncome)?></strong></article>
 <article class="marketplace-kpi"><span>Total Products</span><strong><?=number_format($marketplaceProductCount)?></strong></article>
 <article class="marketplace-kpi"><span>Inventory Records</span><strong><?=number_format($marketplaceInventoryCount)?></strong></article>
 <article class="marketplace-kpi"><span>Total Purchases</span><strong><?=number_format($marketplacePurchaseCount)?></strong></article>
 <article class="marketplace-kpi"><span>Total Invoices</span><strong><?=number_format($marketplaceInvoiceCount)?></strong></article>
</div>
<section class="panel admin-panel"><div class="admin-panel-head"><h2>Marketplace Summary</h2><span class="status">Live records</span></div><p class="muted">Revenue is calculated from recorded purchase net income. Products, inventory, purchases and invoices are counted from their respective Marketplace records.</p></section>
<section class="panel admin-panel marketplace-seller-overview">
 <div class="admin-panel-head"><h2>Seller Accounts</h2><span class="status"><?=number_format(count($marketplaceSellerApplications))?> records</span></div>
 <p class="muted">Registered seller/provider accounts and their current approval status.</p>
 <?php if(!$marketplaceSellerApplications): ?><div class="marketplace-empty">No seller accounts have been submitted for approval yet.</div><?php else: ?>
 <form id="marketplace-seller-bulk-form" method="post" action="admin.php?section=marketplace&amp;marketplace_tab=overview">
  <input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="marketplace_delete_seller_accounts">
  <div class="marketplace-products-controls"><label class="marketplace-products-filter">Filter seller accounts<input type="search" id="marketplace-sellers-filter" placeholder="Search seller or business details..." aria-label="Search seller accounts"></label><label class="marketplace-products-page-size">Show<select id="marketplace-sellers-page-size" aria-label="Seller accounts per page"><option value="10">10</option><option value="25">25</option><option value="50">50</option><option value="100">100</option></select> entries</label></div>
  <div class="marketplace-products-pagination marketplace-products-pagination-top"><span class="muted" id="marketplace-sellers-page-info-top" aria-live="polite"></span><div class="gallery-page-controls"><button type="button" class="btn light" id="marketplace-sellers-first-top">First</button><button type="button" class="btn light" id="marketplace-sellers-prev-top">Previous</button><span id="marketplace-sellers-page-numbers-top" class="gallery-page-numbers" aria-label="Seller account page numbers"></span><button type="button" class="btn light" id="marketplace-sellers-next-top">Next</button><button type="button" class="btn light" id="marketplace-sellers-last-top">Last</button></div></div>
  <div class="admin-panel-head marketplace-products-bulk-toolbar" style="margin:0 0 14px;justify-content:flex-end"><button class="btn bulk-delete" type="button" id="marketplace-sellers-delete-selected" disabled aria-disabled="true">Delete Selected</button></div>
  <div class="table-wrap"><table class="marketplace-table marketplace-seller-table"><thead><tr><th class="marketplace-product-select-cell"><input type="checkbox" id="marketplace-sellers-select-all" aria-label="Select all seller accounts"></th><th>Seller Information</th><th>Business Name</th><th>Business Type</th><th>Date Submitted</th><th>Status</th><th>Actions</th></tr></thead><tbody id="marketplace-sellers-tbody">
  <?php foreach($marketplaceSellerApplications as $sellerRow): $sellerCompleteName=trim(implode(' ',array_filter([(string)$sellerRow['registered_first_name'],(string)$sellerRow['registered_middle_name'],(string)$sellerRow['registered_last_name'],(string)$sellerRow['registered_suffix']],static fn($part)=>trim($part)!==''))); $sellerStatus=(string)$sellerRow['application_status']; $sellerDecision=$sellerStatus==='Active'?'Approved':($sellerStatus==='Inactive'?'Declined':$sellerStatus); $sellerStatusLabel=$sellerStatus==='Pending Approval'?'Pending for Approval':(in_array($sellerStatus,['Approved','Active'],true)?'Active':(in_array($sellerStatus,['Declined','Inactive'],true)?'Inactive':$sellerStatus)); $sellerDecisionKey=$sellerDecision==='Approved'?'approved':($sellerDecision==='Declined'?'declined':'pending'); ?>
    <tr data-seller-id="<?=(int)$sellerRow['id']?>" data-seller-search="<?=e(mb_strtolower($sellerCompleteName.' '.$sellerRow['business_name'].' '.$sellerRow['business_type'].' '.$sellerRow['business_email'].' '.$sellerRow['business_contact'].' '.$sellerStatusLabel))?>">
     <td class="marketplace-product-select-cell"><input type="checkbox" class="marketplace-seller-select" name="selected_seller_accounts[]" value="<?=(int)$sellerRow['id']?>" aria-label="Select seller account <?=e($sellerCompleteName)?>"></td>
     <td><strong><?=e($sellerCompleteName!==''?$sellerCompleteName:((string)($sellerRow['account_nickname']??'Seller')))?></strong></td>
     <td><?=e((string)$sellerRow['business_name'])?></td><td><?=e((string)$sellerRow['business_type'])?></td>
     <td><?=!empty($sellerRow['submitted_at'])?$date($sellerRow['submitted_at']):'—'?></td><td><span class="status marketplace-seller-status <?=e(strtolower(str_replace(' ','-',$sellerStatusLabel)))?>"><?=e($sellerStatusLabel)?></span></td>
     <td><div class="marketplace-seller-actions"><button type="button" class="btn light marketplace-seller-view-open" data-seller-view-id="<?=(int)$sellerRow['id']?>">View</button><button class="user-toggle<?=$sellerDecision==='Approved'?'':' inactive'?> marketplace-seller-decision-toggle" type="button" data-seller-account-id="<?=(int)$sellerRow['id']?>" data-next-decision="<?=$sellerDecision==='Approved'?'Declined':'Approved'?>" role="switch" aria-checked="<?=$sellerDecision==='Approved'?'true':'false'?>" aria-label="Seller decision: <?=$sellerDecision?>"><span class="toggle-knob" aria-hidden="true"></span><span><?=$sellerDecision?></span></button></div></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <div class="marketplace-products-pagination marketplace-products-pagination-bottom"><span class="muted" id="marketplace-sellers-page-info-bottom" aria-live="polite"></span><div class="gallery-page-controls"><button type="button" class="btn light" id="marketplace-sellers-first-bottom">First</button><button type="button" class="btn light" id="marketplace-sellers-prev-bottom">Previous</button><span id="marketplace-sellers-page-numbers-bottom" class="gallery-page-numbers" aria-label="Seller account page numbers"></span><button type="button" class="btn light" id="marketplace-sellers-next-bottom">Next</button><button type="button" class="btn light" id="marketplace-sellers-last-bottom">Last</button></div></div>
 </form>
 <?php endif; ?>
</section>
 <?php if($marketplaceSellerDecisionSuccess !== null): ?><div class="marketplace-seller-decision-overlay" id="marketplace-seller-decision-success-modal"><section class="marketplace-seller-decision-card" role="dialog" aria-modal="true" aria-labelledby="marketplace-seller-decision-title"><div class="marketplace-category-delete-success-mark" aria-hidden="true">✓</div><h2 id="marketplace-seller-decision-title">Seller Account <?=e($marketplaceSellerDecisionSuccess['decision'])?></h2><p>The Seller Account <strong><?=e($marketplaceSellerDecisionSuccess['name'])?></strong> has been <?=strtolower(e($marketplaceSellerDecisionSuccess['decision']))?>.</p><a class="marketplace-category-delete-success-ok" href="admin.php?section=marketplace&amp;marketplace_tab=overview">OK</a></section></div><?php endif; ?>
<form method="post" id="marketplace-seller-decision-form" hidden><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="marketplace_update_seller_decision"><input type="hidden" name="seller_account_id" id="marketplace-seller-decision-account-id" value=""><input type="hidden" name="seller_decision" id="marketplace-seller-decision-value" value=""></form>
<div class="marketplace-seller-view-overlay" id="marketplace-seller-view-modal" hidden><section class="marketplace-seller-view-card" role="dialog" aria-modal="true" aria-labelledby="marketplace-seller-view-title"><div class="admin-panel-head"><h2 id="marketplace-seller-view-title">Seller Information</h2><button type="button" class="btn light" id="marketplace-seller-view-close">Close</button></div><div id="marketplace-seller-view-content"></div></section></div>
<div class="marketplace-seller-delete-overlay" id="marketplace-seller-delete-modal" hidden><section class="marketplace-seller-delete-card" role="dialog" aria-modal="true" aria-labelledby="marketplace-seller-delete-title"><h2 id="marketplace-seller-delete-title">Delete Seller Accounts</h2><p id="marketplace-seller-delete-copy">Are you sure you want to delete the selected seller account records?</p><div class="marketplace-seller-delete-actions"><button type="button" class="btn light" id="marketplace-seller-delete-cancel">Cancel</button><button type="button" class="btn bulk-delete" id="marketplace-seller-delete-confirm">Delete</button></div></section></div>
<script>
(()=>{const form=document.getElementById('marketplace-seller-bulk-form');if(!form)return;
 const tbody=document.getElementById('marketplace-sellers-tbody'),rows=Array.from(tbody.querySelectorAll('tr')),filter=document.getElementById('marketplace-sellers-filter'),size=document.getElementById('marketplace-sellers-page-size'),selectAll=document.getElementById('marketplace-sellers-select-all'),deleteButton=document.getElementById('marketplace-sellers-delete-selected');let page=1;
 const matching=()=>{const q=(filter.value||'').trim().toLocaleLowerCase();return rows.filter(r=>r.dataset.sellerSearch.includes(q));};
 const checkboxes=()=>Array.from(tbody.querySelectorAll('.marketplace-seller-select'));
 const sync=()=>{const visible=matching(),checked=visible.map(r=>r.querySelector('.marketplace-seller-select')).filter(c=>c?.checked).length;if(selectAll){selectAll.checked=visible.length>0&&checked===visible.length;selectAll.indeterminate=checked>0&&checked<visible.length;selectAll.disabled=!visible.length;}if(deleteButton){deleteButton.disabled=checkboxes().every(c=>!c.checked);deleteButton.setAttribute('aria-disabled',String(deleteButton.disabled));}checkboxes().forEach(c=>c.closest('tr')?.classList.toggle('is-selected',c.checked));};
 const render=()=>{const found=matching(),per=Math.max(1,Number(size.value)||10),pages=Math.max(1,Math.ceil(found.length/per));page=Math.min(page,pages);const a=found.length?(page-1)*per:0,b=Math.min(a+per,found.length),visible=new Set(found.slice(a,b));rows.forEach(r=>r.hidden=!visible.has(r));const label=found.length?'Showing '+(a+1)+'–'+b+' of '+found.length+' entries':'Showing 0–0 of 0 entries';['top','bottom'].forEach(pos=>{const info=document.getElementById('marketplace-sellers-page-info-'+pos);if(info)info.textContent=label;const nums=document.getElementById('marketplace-sellers-page-numbers-'+pos);if(nums){nums.replaceChildren();const first=Math.max(1,page-3),last=Math.min(pages,first+6);for(let n=first;n<=last;n++){const btn=document.createElement('button');btn.type='button';btn.className='btn light gallery-page-number'+(n===page?' is-active':'');btn.textContent=String(n);btn.addEventListener('click',()=>{page=n;render();});nums.append(btn);}}['first','prev','next','last'].forEach((kind)=>{const btn=document.getElementById('marketplace-sellers-'+kind+'-'+pos);if(btn){btn.disabled=kind==='first'||kind==='prev'?page===1:page===pages;btn.onclick=()=>{page=kind==='first'?1:kind==='prev'?Math.max(1,page-1):kind==='next'?Math.min(pages,page+1):pages;render();};}});});sync();};
 filter.addEventListener('input',()=>{page=1;render();});size.addEventListener('change',()=>{page=1;render();});selectAll.addEventListener('change',()=>{matching().forEach(r=>r.querySelector('.marketplace-seller-select').checked=selectAll.checked);sync();});tbody.addEventListener('change',e=>{if(e.target.matches('.marketplace-seller-select'))sync();});render();
 const deleteModal=document.getElementById('marketplace-seller-delete-modal');deleteButton.addEventListener('click',()=>{if(!deleteButton.disabled)deleteModal.hidden=false;});document.getElementById('marketplace-seller-delete-cancel').addEventListener('click',()=>deleteModal.hidden=true);document.getElementById('marketplace-seller-delete-confirm').addEventListener('click',()=>form.requestSubmit());
  tbody.addEventListener('click',e=>{const toggle=e.target.closest('.marketplace-seller-decision-toggle');if(!toggle)return;const decisionForm=document.getElementById('marketplace-seller-decision-form');document.getElementById('marketplace-seller-decision-account-id').value=toggle.dataset.sellerAccountId||'';document.getElementById('marketplace-seller-decision-value').value=toggle.dataset.nextDecision||'';HTMLFormElement.prototype.submit.call(decisionForm);});
 const viewModal=document.getElementById('marketplace-seller-view-modal'),viewContent=document.getElementById('marketplace-seller-view-content'),viewClose=document.getElementById('marketplace-seller-view-close');
 const data=<?=json_encode(array_map(static function($r){return ['id'=>(int)$r['id'],'name'=>trim(implode(' ',array_filter([(string)$r['registered_first_name'],(string)$r['registered_middle_name'],(string)$r['registered_last_name'],(string)$r['registered_suffix']],static fn($v)=>trim($v)!==''))),'business_type'=>$r['business_type'],'business_name'=>$r['business_name'],'business_address'=>$r['business_address'],'zip_code'=>$r['zip_code'],'registration_authority'=>$r['registration_authority'],'registration_files'=>$r['registration_files'],'permits_json'=>$r['permits_json'],'permit_other'=>$r['permit_other'],'permit_files'=>$r['permit_files'],'government_ids_json'=>$r['government_ids_json'],'government_id_other'=>$r['government_id_other'],'id_files'=>$r['id_files'],'business_email'=>$r['business_email'],'business_contact'=>$r['business_contact'],'vat_status'=>$r['vat_status'],'sworn_declaration'=>$r['sworn_declaration'],'sworn_file_path'=>$r['sworn_file_path'],'status'=>$r['application_status'],'submitted_at'=>$r['submitted_at']];},$marketplaceSellerApplications),JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)?>;
 const esc=v=>String(v??'—').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
 const fileLinks=value=>{let files=[];try{const parsed=JSON.parse(value||'[]');files=Array.isArray(parsed)?parsed:[];}catch(e){}return files.map(file=>{const path=typeof file==='string'?file:(file.path||file.file_path||file.name||'');if(!path)return '';const href=path.startsWith('http')?path:(path.replace(/^\//,''));return '<a target="_blank" rel="noopener" href="'+esc(href)+'">'+esc(path.split('/').pop())+'</a>';}).filter(Boolean).join('<br>')||'—';};
 const field=(label,value)=>'<div class="marketplace-seller-detail"><span>'+esc(label)+'</span><strong>'+esc(value||'—')+'</strong></div>';
 tbody.addEventListener('click',e=>{const btn=e.target.closest('[data-seller-view-id]');if(!btn)return;const r=data.find(x=>x.id===Number(btn.dataset.sellerViewId));if(!r)return;let permits='—',ids='—';try{permits=JSON.parse(r.permits_json||'[]').join(', ')||'—';}catch(e){}try{ids=JSON.parse(r.government_ids_json||'[]').join(', ')||'—';}catch(e){}viewContent.innerHTML='<div class="marketplace-seller-detail-grid">'+field('Registered Complete Name',r.name)+field('Business Type',r.business_type)+field('Business / Trade Name',r.business_name)+field('Business Address',r.business_address)+field('Zip Code',r.zip_code)+field('Registration Issuing Agency',r.registration_authority)+'<div class="marketplace-seller-detail"><span>Business Registration Certificate</span><strong>'+fileLinks(r.registration_files)+'</strong></div>'+field('Permits and Licenses',permits)+field('Other Permits',r.permit_other)+'<div class="marketplace-seller-detail"><span>Permit Files</span><strong>'+fileLinks(r.permit_files)+'</strong></div>'+field('Government Issued IDs',ids)+field('Other Government ID',r.government_id_other)+'<div class="marketplace-seller-detail"><span>Government ID Files</span><strong>'+fileLinks(r.id_files)+'</strong></div>'+field('Business Email',r.business_email)+field('Business Contact Number',r.business_contact)+field('Tax Registration',r.vat_status)+field('Sworn Declaration',r.sworn_declaration)+'<div class="marketplace-seller-detail"><span>Sworn Declaration File</span><strong>'+fileLinks(r.sworn_file_path)+'</strong></div>'+field('Application Status',r.status==='Pending Approval'?'Pending for Approval':r.status)+field('Date Submitted',r.submitted_at)+'</div>';viewModal.hidden=false;});
 viewClose.addEventListener('click',()=>viewModal.hidden=true);viewModal.addEventListener('click',e=>{if(e.target===viewModal)viewModal.hidden=true;});
 form.addEventListener('submit',e=>{if(!form.dataset.confirmed){e.preventDefault();deleteModal.hidden=false;}});
 document.getElementById('marketplace-seller-delete-confirm').addEventListener('click',()=>{form.dataset.confirmed='1';deleteModal.hidden=true;HTMLFormElement.prototype.submit.call(form);});
})();
</script>

<?php elseif($marketplaceTab==='category'): ?>
<section class="panel admin-panel marketplace-category-panel">
 <div class="admin-panel-head"><h2>Category List</h2><div class="marketplace-category-page-actions"><button class="btn" type="button" id="marketplace-category-add-open">+ Add Category</button><button class="btn light" type="button" id="marketplace-category-add-subcategory-page-open">+ Add Subcategory</button><a class="btn light" href="admin.php?section=marketplace&amp;marketplace_tab=products">Back to Products</a></div></div>
 <form id="marketplace-category-bulk-form" method="post" action="admin.php?section=marketplace&amp;marketplace_tab=category">
  <input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="marketplace_delete_categories">
   <div class="marketplace-category-toolbar">
    <label class="marketplace-category-filter"><span>Filter Categories</span><input id="marketplace-category-filter" type="search" placeholder="Search category name or description..." aria-label="Filter Marketplace categories"></label>
    <label class="marketplace-category-page-size">Show <select id="marketplace-category-page-size" aria-label="Categories per page"><option value="10">10</option><option value="25">25</option><option value="50">50</option><option value="100">100</option></select> entries</label>
   </div>
  <div class="marketplace-category-pagination marketplace-category-pagination-top"><span class="muted" id="marketplace-category-page-info-top" aria-live="polite"></span><div class="gallery-page-controls"><button type="button" class="btn light" id="marketplace-category-first-top">First</button><button type="button" class="btn light" id="marketplace-category-prev-top">Previous</button><span id="marketplace-category-page-numbers-top" class="gallery-page-numbers"></span><button type="button" class="btn light" id="marketplace-category-next-top">Next</button><button type="button" class="btn light" id="marketplace-category-last-top">Last</button></div></div>
  <div class="marketplace-category-bulk-toolbar"><button class="btn bulk-delete" type="button" id="marketplace-category-delete-selected" disabled aria-disabled="true">Delete Selected</button></div>
  <div class="table-wrap marketplace-category-table-wrap"><table class="marketplace-table marketplace-category-table"><thead><tr><th class="marketplace-category-select-cell"><input type="checkbox" id="marketplace-category-select-all" aria-label="Select all categories"></th><th>Category Name</th><th>Description</th><th>Date Created</th><th>Actions</th></tr></thead><tbody id="marketplace-category-table-body">
  <?php foreach($marketplaceCategories as $category): $categorySearch=mb_strtolower((string)$category['name'].' '.(string)$category['description']); $categoryIconName=(string)($category['icon']??'tabler:category'); $categoryIconHash=0; foreach(str_split(preg_replace('/^tabler:/','',$categoryIconName)) as $categoryIconChar){$categoryIconHash=(($categoryIconHash*31)+ord($categoryIconChar)) & 0xFFFFFFFF;} $categoryIconHue=$categoryIconHash%360; ?><tr data-marketplace-category-row data-category-search="<?=e($categorySearch)?>"><td class="marketplace-category-select-cell"><input type="checkbox" class="marketplace-category-select" name="selected_categories[]" value="<?=(int)$category['id']?>" aria-label="Select <?=e($category['name'])?>"></td><td class="marketplace-category-name-cell<?=!empty($category['parent_id'])?' is-subcategory':''?>"><?php if(!empty($category['parent_id'])): ?><span class="marketplace-category-tree-arrow" aria-hidden="true"></span><?php else: $categoryIconSafe=preg_match('/^tabler:([a-z0-9-]{1,80})$/',$categoryIconName,$categoryIconMatch)?$categoryIconMatch[1]:'category'; ?><span class="marketplace-category-row-icon" style="--icon-hue:<?=$categoryIconHue?>" title="<?=e($categoryIconName)?>" aria-hidden="true"><img src="https://api.iconify.design/tabler/<?=e($categoryIconSafe)?>.svg?color=%23ffffff" alt="" width="21" height="21" loading="eager" decoding="async"></span><?php endif; ?><strong><?=e($category['name'])?></strong></td><td><?=e((string)$category['description'])?></td><td><?=$date($category['created_at'])?></td><td class="marketplace-category-actions"><a href="#" class="content-manager-action marketplace-category-edit-open" data-category-id="<?=(int)$category['id']?>" data-category-name="<?=e($category['name'])?>" data-category-description="<?=e((string)$category['description'])?>" data-category-icon="<?=e((string)($category['icon']??'tabler:category'))?>" data-parent-category-id="<?=e((string)($category['parent_id'] ?? ''))?>">Edit</a></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <div class="marketplace-category-pagination marketplace-category-pagination-bottom"><span class="muted" id="marketplace-category-page-info-bottom" aria-live="polite"></span><div class="gallery-page-controls"><button type="button" class="btn light" id="marketplace-category-first-bottom">First</button><button type="button" class="btn light" id="marketplace-category-prev-bottom">Previous</button><span id="marketplace-category-page-numbers-bottom" class="gallery-page-numbers"></span><button type="button" class="btn light" id="marketplace-category-next-bottom">Next</button><button type="button" class="btn light" id="marketplace-category-last-bottom">Last</button></div></div>
  <?php if(!$marketplaceCategories): ?><div class="marketplace-empty" id="marketplace-category-empty">No Marketplace categories have been created. Add at least one category before creating products.</div><?php else: ?><div class="marketplace-empty" id="marketplace-category-empty" hidden>No categories match your search.</div><?php endif; ?>
 </form>
</section>
<div class="account-status-modal marketplace-category-modal" id="marketplace-category-add-modal" hidden><div class="account-status-modal-card" role="dialog" aria-modal="true" aria-labelledby="marketplace-category-add-title"><h2 id="marketplace-category-add-title">Add Category</h2><form class="marketplace-form" method="post" action="admin.php?section=marketplace&amp;marketplace_tab=category"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="marketplace_save_category"><label>Category Name *<input name="category_name" maxlength="140" required placeholder="e.g. Electronics" value="<?=e($marketplaceCategoryInputName)?>"></label><div class="marketplace-category-icon-field"><span class="marketplace-category-icon-label">Select Icon</span><div class="panel-icon-picker" data-icon-picker><input type="hidden" name="category_icon" value="<?=e($marketplaceCategoryInputIcon)?>"><button type="button" class="panel-icon-trigger" data-icon-picker-trigger aria-haspopup="dialog" aria-expanded="false"><span class="panel-icon-current"><iconify-icon icon="<?=e($marketplaceCategoryInputIcon)?>" aria-hidden="true"></iconify-icon></span><span class="panel-icon-trigger-label"><?=e(str_replace('-',' ',substr($marketplaceCategoryInputIcon,6)))?></span><span class="panel-icon-chevron">▾</span></button><div class="panel-icon-popup" data-icon-picker-popup hidden role="dialog" aria-label="Choose a category icon"></div></div></div><label>Description<textarea name="category_description" placeholder="Brief category description"><?=e($marketplaceCategoryInputDescription)?></textarea></label><div class="wide marketplace-category-modal-actions"><button class="btn light" type="button" id="marketplace-category-add-cancel">Cancel</button><button class="btn" type="submit">Save Category</button></div></form></div></div>
<div class="account-status-modal marketplace-category-modal" id="marketplace-subcategory-add-modal" <?= $marketplaceDuplicateSubcategoryName !== null ? '' : 'hidden' ?>><div class="account-status-modal-card" role="dialog" aria-modal="true" aria-labelledby="marketplace-subcategory-add-title"><h2 id="marketplace-subcategory-add-title">Add Subcategory</h2><form class="marketplace-form" method="post" action="admin.php?section=marketplace&amp;marketplace_tab=category"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="marketplace_save_subcategory"><label>Parent Category *<select name="parent_category_id" id="marketplace-subcategory-parent-id" required><option value="">Select a category</option><?php foreach($marketplaceCategories as $parentCategoryOption): if(empty($parentCategoryOption['parent_id'])): ?><option value="<?=(int)$parentCategoryOption['id']?>" <?=((int)$marketplaceSubcategoryInputParentId===(int)$parentCategoryOption['id'])?'selected':''?>><?=e($parentCategoryOption['name'])?></option><?php endif; endforeach; ?></select></label><label>Subcategory Name *<input name="subcategory_name" maxlength="140" required placeholder="Enter subcategory name" value="<?=e($marketplaceSubcategoryInputName)?>"></label><label>Description<textarea name="subcategory_description" placeholder="Brief subcategory description"><?=e($marketplaceSubcategoryInputDescription)?></textarea></label><div class="wide marketplace-category-modal-actions"><button class="btn light" type="button" id="marketplace-subcategory-add-cancel">Cancel</button><button class="btn" type="submit">Add</button></div></form></div></div>

<div class="account-status-modal marketplace-category-modal" id="marketplace-subcategory-edit-modal" hidden><div class="account-status-modal-card" role="dialog" aria-modal="true" aria-labelledby="marketplace-subcategory-edit-title"><h2 id="marketplace-subcategory-edit-title">Edit Subcategory</h2><form class="marketplace-form" method="post" action="admin.php?section=marketplace&amp;marketplace_tab=category"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="marketplace_update_category"><input type="hidden" name="category_id" id="marketplace-subcategory-edit-id"><label>Parent Category *<select name="parent_category_id" id="marketplace-subcategory-edit-parent" required><option value="">Select a category</option><?php foreach($marketplaceCategories as $parentCategoryOption): if(empty($parentCategoryOption['parent_id'])): ?><option value="<?=(int)$parentCategoryOption['id']?>"><?=e($parentCategoryOption['name'])?></option><?php endif; endforeach; ?></select></label><label>Subcategory Name *<input name="category_name" id="marketplace-subcategory-edit-name" maxlength="140" required></label><label>Description<textarea name="category_description" id="marketplace-subcategory-edit-description" placeholder="Brief subcategory description"></textarea></label><div class="wide marketplace-category-modal-actions"><button class="btn light" type="button" id="marketplace-subcategory-edit-cancel">Cancel</button><button class="btn" type="submit">Update Subcategory</button></div></form></div></div>
<div class="account-status-modal marketplace-category-modal" id="marketplace-category-edit-modal" hidden><div class="account-status-modal-card" role="dialog" aria-modal="true" aria-labelledby="marketplace-category-edit-title"><h2 id="marketplace-category-edit-title">Edit Category</h2><form class="marketplace-form" method="post" action="admin.php?section=marketplace&amp;marketplace_tab=category"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="marketplace_update_category"><input type="hidden" name="category_id" id="marketplace-category-edit-id"><label>Category Name *<input name="category_name" id="marketplace-category-edit-name" maxlength="140" required></label><div class="marketplace-category-icon-field"><span class="marketplace-category-icon-label">Select Icon</span><div class="panel-icon-picker" id="marketplace-category-edit-icon-picker" data-icon-picker><input type="hidden" name="category_icon" value="tabler:category"><button type="button" class="panel-icon-trigger" data-icon-picker-trigger aria-haspopup="dialog" aria-expanded="false"><span class="panel-icon-current"><iconify-icon icon="tabler:category" aria-hidden="true"></iconify-icon></span><span class="panel-icon-trigger-label">Choose icon</span><span class="panel-icon-chevron">▾</span></button><div class="panel-icon-popup" data-icon-picker-popup hidden role="dialog" aria-label="Choose a category icon"></div></div></div><label>Description<textarea name="category_description" id="marketplace-category-edit-description" placeholder="Brief category description"></textarea></label><div class="wide marketplace-category-modal-actions"><button class="btn light" type="button" id="marketplace-category-edit-cancel">Cancel</button><button class="btn" type="submit">Update Category</button></div></form></div></div>
<?php if($marketplaceDuplicateSubcategoryName !== null): ?><div class="marketplace-category-delete-success-overlay marketplace-category-duplicate-overlay" id="marketplace-subcategory-duplicate-modal"><section class="marketplace-category-delete-success-card" role="dialog" aria-modal="true" aria-labelledby="marketplace-subcategory-duplicate-title"><div class="marketplace-category-delete-success-mark marketplace-category-duplicate-mark" aria-hidden="true">×</div><h2 id="marketplace-subcategory-duplicate-title">Subcategory Already Exists</h2><p>The subcategory <strong class="marketplace-subcategory-name-highlight"><?=e($marketplaceDuplicateSubcategoryName)?></strong> already exist in the database. Please create new.</p><button class="marketplace-category-delete-success-ok" type="button" id="marketplace-subcategory-duplicate-close">OK</button></section></div><?php endif; ?>
<?php if($marketplaceCreatedSubcategoryName !== null): ?><div class="marketplace-category-delete-success-overlay" id="marketplace-subcategory-success-modal"><section class="marketplace-category-delete-success-card" role="dialog" aria-modal="true" aria-labelledby="marketplace-subcategory-success-title"><div class="marketplace-category-delete-success-mark" aria-hidden="true">✓</div><h2 id="marketplace-subcategory-success-title">Subcategory Added Successfully</h2><p>The subcategory <strong class="marketplace-subcategory-name-highlight"><?=e($marketplaceCreatedSubcategoryName)?></strong> has been successfully added.</p><button class="marketplace-category-delete-success-ok" type="button" id="marketplace-subcategory-success-close">OK</button></section></div><?php endif; ?>
<?php if($marketplaceSubcategoryUpdateResult !== null): ?><div class="marketplace-category-delete-success-overlay" id="marketplace-subcategory-update-success-modal"><section class="marketplace-category-delete-success-card" role="dialog" aria-modal="true" aria-labelledby="marketplace-subcategory-update-success-title"><div class="marketplace-category-delete-success-mark" aria-hidden="true">✓</div><h2 id="marketplace-subcategory-update-success-title">Subcategory Updated Successfully</h2><p><?php if($marketplaceSubcategoryUpdateResult['type'] === 'parent'): ?>The parent category of <strong class="marketplace-category-old-name"><?=e($marketplaceSubcategoryUpdateResult['name'])?></strong> has been moved to <strong class="marketplace-subcategory-new-name"><?=e($marketplaceSubcategoryUpdateResult['parent_name'])?></strong>.<?php elseif($marketplaceSubcategoryUpdateResult['type'] === 'name'): ?>The subcategory <strong class="marketplace-category-old-name"><?=e($marketplaceSubcategoryUpdateResult['old_name'])?></strong> has been renamed to <strong class="marketplace-subcategory-new-name"><?=e($marketplaceSubcategoryUpdateResult['name'])?></strong>.<?php elseif($marketplaceSubcategoryUpdateResult['type'] === 'description'): ?>The description of <strong class="marketplace-category-old-name"><?=e($marketplaceSubcategoryUpdateResult['name'])?></strong> has been updated.<?php else: ?>The subcategory and its details have been successfully updated.<?php endif; ?></p><button class="marketplace-category-delete-success-ok" type="button" id="marketplace-subcategory-update-success-close">OK</button></section></div><?php endif; ?><?php if($marketplaceCategoryUpdateResult !== null): ?><div class="marketplace-category-delete-success-overlay" id="marketplace-category-update-success-modal"><section class="marketplace-category-delete-success-card" role="dialog" aria-modal="true" aria-labelledby="marketplace-category-update-success-title"><div class="marketplace-category-delete-success-mark" aria-hidden="true">✓</div><h2 id="marketplace-category-update-success-title">Category Updated Successfully</h2><p><?php if($marketplaceCategoryUpdateResult['type'] === 'name'): ?>The category <strong class="marketplace-category-old-name"><?=e($marketplaceCategoryUpdateResult['old_name'])?></strong> has been successfully renamed to <strong class="marketplace-category-new-name"><?=e($marketplaceCategoryUpdateResult['name'])?></strong>.<?php elseif($marketplaceCategoryUpdateResult['type'] === 'description'): ?>The description of <strong class="marketplace-category-old-name"><?=e($marketplaceCategoryUpdateResult['name'])?></strong> has been successfully updated.<?php elseif($marketplaceCategoryUpdateResult['type'] === 'icon'): ?>The icon for category <strong class="marketplace-category-old-name"><?=e($marketplaceCategoryUpdateResult['name'])?></strong> has been successfully updated.<?php else: ?>The category <strong class="marketplace-category-old-name"><?=e($marketplaceCategoryUpdateResult['name'])?></strong> and its description have been successfully updated.<?php endif; ?></p><button class="marketplace-category-delete-success-ok" type="button" id="marketplace-category-update-success-close">OK</button></section></div><?php endif; ?>
<?php if($marketplaceDuplicateCategoryName !== null): ?><div class="marketplace-category-delete-success-overlay marketplace-category-duplicate-overlay" id="marketplace-category-duplicate-modal"><section class="marketplace-category-delete-success-card" role="dialog" aria-modal="true" aria-labelledby="marketplace-category-duplicate-title"><div class="marketplace-category-delete-success-mark marketplace-category-duplicate-mark" aria-hidden="true">×</div><h2 id="marketplace-category-duplicate-title">Category Already Added</h2><p>The category <strong><?=e($marketplaceDuplicateCategoryName)?></strong> has been already added in the database. Please create a new one.</p><button class="marketplace-category-delete-success-ok" type="button" id="marketplace-category-duplicate-close">OK</button></section></div><?php endif; ?>
<?php if($marketplaceCreatedCategoryName !== null): ?><div class="account-status-modal marketplace-category-success-modal" id="marketplace-category-success-modal"><div class="account-status-modal-card" role="dialog" aria-modal="true" aria-labelledby="marketplace-category-success-title"><h2 id="marketplace-category-success-title">Category Created</h2><p class="marketplace-category-success-message">Category <strong><?=e($marketplaceCreatedCategoryName)?></strong> successfully created.</p><div class="marketplace-category-modal-actions"><button class="btn" type="button" id="marketplace-category-success-close">OK</button></div></div></div><?php endif; ?>
<div class="marketplace-category-delete-modal" id="marketplace-category-delete-modal" hidden role="presentation"><section class="marketplace-category-delete-card" role="dialog" aria-modal="true" aria-labelledby="marketplace-category-delete-title"><h3 id="marketplace-category-delete-title">Delete Selected Items?</h3><p class="marketplace-category-delete-intro">All categories and their subcategories will be permanently deleted.</p><div class="marketplace-category-delete-warning"><strong>Important:</strong> Deleting a category will also delete all subcategories and articles assigned to it. This action cannot be undone.</div><strong class="marketplace-category-delete-selected-label">Selected Items:</strong><ul id="marketplace-category-delete-list" class="marketplace-category-delete-list"></ul><div class="marketplace-category-delete-actions"><button type="button" id="marketplace-category-delete-cancel">Cancel</button><button type="button" id="marketplace-category-delete-confirm">Delete Selected</button></div></section></div>


<script>
(()=>{
 const iconCatalog=fetch('https://api.iconify.design/collection?prefix=tabler').then(response=>{if(!response.ok)throw new Error('Icon catalog request failed');return response.json();}).then(data=>{
  const names=[...(data.uncategorized||[]),...Object.values(data.categories||{}).flat()].filter(name=>typeof name==='string');
  const unique=[...new Set(names)].sort((a,b)=>a.localeCompare(b));
  if(unique.length<1500)throw new Error('The Tabler catalog returned an incomplete icon collection.');
  return unique;
 });
 const hue=name=>{let hash=0;for(const char of String(name||'category').replace(/^tabler:/,''))hash=(hash*31+char.charCodeAt(0))>>>0;return hash%360;};
 const render=(element,name)=>{if(!element)return;element.replaceChildren();const clean=String(name||'tabler:category').replace(/^tabler:/,'');const icon=document.createElement('iconify-icon');icon.setAttribute('icon','tabler:'+clean);icon.setAttribute('aria-hidden','true');element.style.color='hsl('+hue(clean)+' 92% 70%)';element.append(icon);};
 const setMarketplaceCategoryIcon=(picker,value)=>{if(!picker)return;const clean=/^tabler:[a-z0-9-]{1,80}$/.test(value)?value:'tabler:category';const input=picker.querySelector('input[name="category_icon"]');if(input)input.value=clean;render(picker.querySelector('.panel-icon-current'),clean);const label=picker.querySelector('.panel-icon-trigger-label');if(label)label.textContent=clean.slice(6).replace(/-/g,' ');const popup=picker.querySelector('[data-icon-picker-popup]')||[...document.querySelectorAll('.marketplace-category-icon-popup')].find(item=>item._marketplacePicker===picker);popup?.querySelectorAll('[data-icon-value]').forEach(item=>item.setAttribute('aria-pressed',String('tabler:'+item.dataset.iconValue===clean)));};
 window.setMarketplaceCategoryIcon=setMarketplaceCategoryIcon;
 const pickers=[...document.querySelectorAll('.marketplace-category-modal [data-icon-picker]')];
 const closePicker=popup=>{
  if(!popup)return;
  const picker=popup._marketplacePicker;
  popup.hidden=true;
  popup.classList.remove('marketplace-category-icon-popup');
  popup.style.removeProperty('position');popup.style.removeProperty('left');popup.style.removeProperty('top');
  popup.style.removeProperty('width');popup.style.removeProperty('height');popup.style.removeProperty('max-height');
  if(picker){picker.appendChild(popup);picker.querySelector('[data-icon-picker-trigger]')?.setAttribute('aria-expanded','false');}
  popup._marketplacePicker=null;
 };
 const closeAll=()=>document.querySelectorAll('.marketplace-category-icon-popup').forEach(closePicker);
 const positionPopup=(popup,picker)=>{
  const trigger=picker.querySelector('[data-icon-picker-trigger]');if(!trigger)return;
  const rect=trigger.getBoundingClientRect(),width=Math.min(520,window.innerWidth-32),height=Math.min(440,Math.floor(window.innerHeight*.65));
  const left=Math.max(16,Math.min(rect.left,window.innerWidth-width-16));
  const below=window.innerHeight-rect.bottom-16,top=below>=Math.min(height,260)?rect.bottom+8:Math.max(16,rect.top-height-8);
  popup.style.position='fixed';popup.style.left=left+'px';popup.style.top=top+'px';popup.style.width=width+'px';popup.style.height=height+'px';popup.style.maxHeight=height+'px';
 };
 const populate=async picker=>{
  const popup=picker.querySelector('[data-icon-picker-popup]');if(!popup||popup.dataset.ready)return;
  popup.dataset.ready='loading';
  const loading=document.createElement('div');loading.className='panel-icon-count';loading.textContent='Loading the complete A–Z icon library…';popup.append(loading);
  try{
   const names=await iconCatalog;loading.remove();popup.dataset.ready='1';
   const search=document.createElement('input');search.type='search';search.className='panel-icon-search';search.placeholder='Search '+names.length.toLocaleString()+' named icons…';search.setAttribute('aria-label','Search icons');
   const count=document.createElement('div');count.className='panel-icon-count';count.textContent=names.length.toLocaleString()+' icons · A–Z';
   const grid=document.createElement('div');grid.className='panel-icon-grid';popup.append(search,count,grid);
   names.forEach(name=>{
    const option=document.createElement('button');option.type='button';option.className='panel-icon-option';option.dataset.iconValue=name;option.dataset.iconSearch=name.replace(/-/g,' ').toLowerCase();option.title=name;option.setAttribute('aria-label',name);
    const glyph=document.createElement('span');glyph.className='panel-icon-option-glyph';render(glyph,name);
    const caption=document.createElement('span');caption.className='panel-icon-option-name';caption.textContent=name;
    option.append(glyph,caption);grid.append(option);
   });
   const selected=picker.querySelector('input[name="category_icon"]')?.value||'tabler:category';
   const clean=selected.replace(/^tabler:/,'');
   picker.querySelector('.panel-icon-current')&&render(picker.querySelector('.panel-icon-current'),selected);
   const label=picker.querySelector('.panel-icon-trigger-label');if(label)label.textContent=clean.replace(/-/g,' ');
   grid.querySelectorAll('[data-icon-value]').forEach(option=>option.setAttribute('aria-pressed',String(option.dataset.iconValue===clean)));
   search.addEventListener('input',()=>{
    const term=search.value.trim().toLowerCase();let visible=0;
    grid.querySelectorAll('[data-icon-value]').forEach(option=>{const match=!term||option.dataset.iconSearch.includes(term);option.hidden=!match;if(match)visible++;});
    count.textContent=visible.toLocaleString()+' of '+names.length.toLocaleString()+' icons';
   });
  }catch(error){loading.textContent='The icon catalog could not be loaded. Check your connection and reload this page.';popup.dataset.ready='error';}
 };
 pickers.forEach(populate);
 document.addEventListener('click',event=>{
  const target=event.target instanceof Element?event.target:null;if(!target)return;
  const trigger=target.closest('.marketplace-category-modal [data-icon-picker-trigger]');
  if(trigger){
   const picker=trigger.closest('[data-icon-picker]'),popup=picker?.querySelector('[data-icon-picker-popup]');if(!picker||!popup)return;
   if(!popup.hidden){closePicker(popup);return;}
   closeAll();
   popup._marketplacePicker=picker;
   document.body.appendChild(popup);
   popup.classList.add('marketplace-category-icon-popup');
   popup.hidden=false;
   positionPopup(popup,picker);
   trigger.setAttribute('aria-expanded','true');
   return;
  }
  const choice=target.closest('.marketplace-category-icon-popup [data-icon-value]');
  if(choice){
   const popup=choice.closest('.marketplace-category-icon-popup'),picker=popup?._marketplacePicker;
   if(!picker)return;
   const value='tabler:'+choice.dataset.iconValue,input=picker.querySelector('input[name="category_icon"]');
   if(input)input.value=value;
   render(picker.querySelector('.panel-icon-current'),value);
   const label=picker.querySelector('.panel-icon-trigger-label');if(label)label.textContent=choice.dataset.iconValue.replace(/-/g,' ');
   popup.querySelectorAll('[data-icon-value]').forEach(option=>option.setAttribute('aria-pressed',String(option===choice)));
   closePicker(popup);return;
  }
  if(!target.closest('.marketplace-category-icon-popup'))closeAll();
 });
 document.addEventListener('keydown',event=>{if(event.key==='Escape')closeAll();});
 window.addEventListener('resize',()=>document.querySelectorAll('.marketplace-category-icon-popup').forEach(popup=>positionPopup(popup,popup._marketplacePicker)));
 window.addEventListener('scroll',event=>{const target=event.target;if(target instanceof Element&&target.closest('.marketplace-category-icon-popup'))return;closeAll();},true);
})();
(()=>{
 const root=document.querySelector('.marketplace-category-panel');if(!root)return;
 const rows=[...root.querySelectorAll('[data-marketplace-category-row]')],filter=document.getElementById('marketplace-category-filter'),size=document.getElementById('marketplace-category-page-size'),selectAll=document.getElementById('marketplace-category-select-all'),deleteButton=document.getElementById('marketplace-category-delete-selected'),bulkForm=document.getElementById('marketplace-category-bulk-form'),deleteModal=document.getElementById('marketplace-category-delete-modal'),empty=document.getElementById('marketplace-category-empty');
 const addModal=document.getElementById('marketplace-category-add-modal');const duplicateModal=document.getElementById('marketplace-category-duplicate-modal');document.getElementById('marketplace-category-duplicate-close')?.addEventListener('click',()=>{if(duplicateModal){duplicateModal.hidden=true;duplicateModal.setAttribute('aria-hidden','true');}if(addModal){addModal.hidden=false;addModal.removeAttribute('aria-hidden');const categoryNameInput=addModal.querySelector('input[name="category_name"]');if(categoryNameInput){categoryNameInput.focus();categoryNameInput.select();}}});const deleteMessage=document.getElementById('marketplace-category-delete-message');const deleteList=document.getElementById('marketplace-category-delete-list');let page=1;
 const categoryGroups=[];rows.forEach(row=>{if(row.querySelector('.marketplace-category-name-cell.is-subcategory')){if(categoryGroups.length)categoryGroups[categoryGroups.length-1].subcategories.push(row);}else{categoryGroups.push({category:row,subcategories:[]});}});
 const visibleGroups=()=>{const query=(filter?.value||'').trim().toLocaleLowerCase();if(!query)return categoryGroups;return categoryGroups.map(group=>({category:group.category,subcategories:group.subcategories.filter(row=>row.dataset.categorySearch.includes(query)),categoryMatches:group.category.dataset.categorySearch.includes(query)})).filter(group=>group.categoryMatches||group.subcategories.length);};
 const pageButtons=(container,total,current,go)=>{if(!container)return;container.replaceChildren();const maxVisible=7;let first=Math.max(1,current-Math.floor(maxVisible/2)),last=Math.min(total,first+maxVisible-1);first=Math.max(1,last-maxVisible+1);const add=n=>{const b=document.createElement('button');b.type='button';b.className='btn light gallery-page-number'+(n===current?' is-active':'');b.textContent=String(n);b.setAttribute('aria-label','Page '+n);if(n===current)b.setAttribute('aria-current','page');b.addEventListener('click',()=>go(n));container.append(b);};if(first>1){add(1);if(first>2){const dots=document.createElement('span');dots.className='muted';dots.textContent='…';container.append(dots);}}for(let n=first;n<=last;n++)add(n);if(last<total){if(last<total-1){const dots=document.createElement('span');dots.className='muted';dots.textContent='…';container.append(dots);}add(total);}};
 const update=()=>{const matched=visibleGroups(),perPage=Math.max(1,Number(size?.value||10)),total=Math.max(1,Math.ceil(matched.length/perPage));page=Math.min(page,total);const from=(page-1)*perPage;rows.forEach(row=>row.hidden=true);matched.forEach((group,index)=>{const onPage=index>=from&&index<from+perPage;if(onPage){group.category.hidden=false;group.subcategories.forEach(row=>{row.hidden=!(group.categoryMatches!==false||row.dataset.categorySearch.includes((filter?.value||'').trim().toLocaleLowerCase()));});}});const start=matched.length?from+1:0,end=Math.min(from+perPage,matched.length),info=matched.length?'Showing '+start+'–'+end+' of '+matched.length+' categories':'Showing 0 to 0 of 0 categories';['top','bottom'].forEach(position=>{const infoElement=document.getElementById('marketplace-category-page-info-'+position);if(infoElement)infoElement.textContent=info;pageButtons(document.getElementById('marketplace-category-page-numbers-'+position),total,page,n=>{page=n;update();});});['first','prev','next','last'].forEach(action=>{['top','bottom'].forEach(position=>{const button=document.getElementById('marketplace-category-'+action+'-'+position);if(button){button.disabled=action==='first'||action==='prev'?page===1:page===total;button.onclick=()=>{page=action==='first'?1:action==='prev'?page-1:action==='next'?page+1:total;update();};}});});if(empty){empty.hidden=matched.length>0;}syncSelection();};
 const checkboxes=()=>[...root.querySelectorAll('.marketplace-category-select')];
 const syncSelection=()=>{const boxes=checkboxes(),checked=boxes.filter(box=>box.checked);boxes.forEach(box=>box.closest('tr')?.classList.toggle('is-selected',box.checked));if(deleteButton){deleteButton.disabled=checked.length===0;deleteButton.setAttribute('aria-disabled',String(checked.length===0));}if(selectAll){const selected=boxes.filter(box=>box.checked).length;selectAll.checked=boxes.length>0&&selected===boxes.length;selectAll.indeterminate=selected>0&&selected<boxes.length;}};
 filter?.addEventListener('input',()=>{page=1;update();});size?.addEventListener('change',()=>{page=1;update();});checkboxes().forEach(box=>box.addEventListener('change',()=>{const row=box.closest('tr');const isSubcategory=row?.querySelector('.marketplace-category-name-cell.is-subcategory');const group=categoryGroups.find(item=>item.category===row||item.subcategories.includes(row));if(isSubcategory&&box.checked&&group){const parentBox=group.category.querySelector('.marketplace-category-select');if(parentBox)parentBox.checked=true;group.subcategories.forEach(child=>{const childBox=child.querySelector('.marketplace-category-select');if(childBox)childBox.checked=true;});}else if(!isSubcategory){group?.subcategories.forEach(child=>{const childBox=child.querySelector('.marketplace-category-select');if(childBox)childBox.checked=box.checked;});}syncSelection();}));selectAll?.addEventListener('change',()=>{checkboxes().forEach(box=>{box.checked=selectAll.checked;});syncSelection();});
 const subcategoryModal=document.getElementById('marketplace-subcategory-add-modal');const subcategoryDuplicateModal=document.getElementById('marketplace-subcategory-duplicate-modal');document.getElementById('marketplace-subcategory-duplicate-close')?.addEventListener('click',()=>{if(subcategoryDuplicateModal)subcategoryDuplicateModal.hidden=true;if(subcategoryModal){subcategoryModal.hidden=false;subcategoryModal.querySelector('input[name="subcategory_name"]')?.focus();subcategoryModal.querySelector('input[name="subcategory_name"]')?.select();}});document.getElementById('marketplace-category-add-subcategory-page-open')?.addEventListener('click',()=>{if(subcategoryModal){subcategoryModal.hidden=false;subcategoryModal.querySelector('select[name="parent_category_id"]')?.focus();}});document.getElementById('marketplace-subcategory-add-cancel')?.addEventListener('click',()=>{if(subcategoryModal){subcategoryModal.querySelector('form')?.reset();subcategoryModal.hidden=true;}});document.getElementById('marketplace-subcategory-success-close')?.addEventListener('click',()=>{window.location.href='admin.php?section=marketplace&marketplace_tab=category';});
 const editModal=document.getElementById('marketplace-category-edit-modal');const editId=document.getElementById('marketplace-category-edit-id');const editName=document.getElementById('marketplace-category-edit-name');const editDescription=document.getElementById('marketplace-category-edit-description');const editIconPicker=document.getElementById('marketplace-category-edit-icon-picker');const subEditModal=document.getElementById('marketplace-subcategory-edit-modal');const subEditId=document.getElementById('marketplace-subcategory-edit-id');const subEditParent=document.getElementById('marketplace-subcategory-edit-parent');const subEditName=document.getElementById('marketplace-subcategory-edit-name');const subEditDescription=document.getElementById('marketplace-subcategory-edit-description');root.querySelectorAll('.marketplace-category-edit-open').forEach(button=>button.addEventListener('click',()=>{const isSubcategory=button.closest('tr')?.querySelector('.marketplace-category-name-cell')?.classList.contains('is-subcategory');if(isSubcategory){if(!subEditModal)return;subEditId.value=button.dataset.categoryId||'';subEditParent.value=button.dataset.parentCategoryId||'';subEditName.value=button.dataset.categoryName||'';subEditDescription.value=button.dataset.categoryDescription||'';subEditModal.hidden=false;subEditName.focus();return;}if(!editModal)return;editId.value=button.dataset.categoryId||'';editName.value=button.dataset.categoryName||'';editDescription.value=button.dataset.categoryDescription||'';window.setMarketplaceCategoryIcon?.(editIconPicker,button.dataset.categoryIcon||'tabler:category');editModal.hidden=false;editName.focus();}));document.getElementById('marketplace-category-edit-cancel')?.addEventListener('click',()=>{if(editModal)editModal.hidden=true;});document.getElementById('marketplace-subcategory-edit-cancel')?.addEventListener('click',()=>{if(subEditModal)subEditModal.hidden=true;});document.getElementById('marketplace-category-update-success-close')?.addEventListener('click',()=>{window.location.href='admin.php?section=marketplace&marketplace_tab=category';});document.getElementById('marketplace-subcategory-update-success-close')?.addEventListener('click',()=>{window.location.href='admin.php?section=marketplace&marketplace_tab=category';});
 document.getElementById('marketplace-category-add-open')?.addEventListener('click',()=>{addModal.hidden=false;});document.getElementById('marketplace-category-add-cancel')?.addEventListener('click',()=>{addModal.hidden=true;});const categorySuccessModal=document.getElementById('marketplace-category-success-modal');document.getElementById('marketplace-category-success-close')?.addEventListener('click',()=>{window.location.href='admin.php?section=marketplace&marketplace_tab=category';});
 deleteButton?.addEventListener('click',()=>{const selectedBoxes=checkboxes().filter(box=>box.checked);if(!selectedBoxes.length)return;const selectedRows=selectedBoxes.map(box=>box.closest('tr')).filter(Boolean);const selectedRoots=selectedRows.filter(row=>!row.querySelector('.marketplace-category-name-cell.is-subcategory'));const selectedSubs=selectedRows.filter(row=>row.querySelector('.marketplace-category-name-cell.is-subcategory'));const groups=selectedRoots.map(row=>({row,children:categoryGroups.find(group=>group.category===row)?.subcategories||[]}));const hasSubcategories=groups.some(group=>group.children.length>0);const single=selectedRoots.length===1&&selectedSubs.length===0;const nameClass='marketplace-category-delete-name';const subClass='marketplace-subcategory-delete-name';if(deleteList){deleteList.replaceChildren();const showList=true;deleteList.hidden=false;if(showList){const letters='ABCDEFGHIJKLMNOPQRSTUVWXYZ';groups.forEach((group,index)=>{const li=document.createElement('li');const label=document.createElement('strong');label.className=nameClass;const prefix=hasSubcategories||groups.length===1?letters[index]+'. ':' '+(index+1)+'. ';label.textContent=group.row.querySelector('.marketplace-category-name-cell strong')?.textContent||'Category';li.append(label);if(group.children.length){const nested=document.createElement('ol');group.children.forEach((child,childIndex)=>{const childLi=document.createElement('li');const childName=document.createElement('strong');childName.className=subClass;childName.textContent=child.querySelector('.marketplace-category-name-cell strong')?.textContent||'Subcategory';childLi.append(childName);nested.append(childLi);});li.append(nested);}deleteList.append(li);});if(selectedRoots.length===0){selectedRows.forEach((row,index)=>{const li=document.createElement('li');const name=document.createElement('strong');name.className=nameClass;name.textContent='Category: '+(row.querySelector('.marketplace-category-name-cell strong')?.textContent||'Category');li.append(name);deleteList.append(li);});}}}const title=document.getElementById('marketplace-category-delete-title');if(title)title.textContent='Delete Category Confirmation';deleteModal.hidden=false;document.getElementById('marketplace-category-delete-cancel')?.focus();});document.getElementById('marketplace-category-delete-cancel')?.addEventListener('click',()=>{deleteModal.hidden=true;});document.getElementById('marketplace-category-delete-confirm')?.addEventListener('click',()=>{if(checkboxes().some(box=>box.checked))bulkForm.requestSubmit();});const deleteSuccessModal=document.getElementById('marketplace-category-delete-success-modal');document.getElementById('marketplace-category-delete-success-close')?.addEventListener('click',()=>{window.location.href='admin.php?section=marketplace&marketplace_tab=category';});document.addEventListener('keydown',event=>{if(event.key==='Escape'&&deleteModal&&!deleteModal.hidden)deleteModal.hidden=true;if(event.key==='Escape'&&addModal&&!addModal.hidden)addModal.hidden=true;if(event.key==='Escape'&&subcategoryModal&&!subcategoryModal.hidden)subcategoryModal.hidden=true;if(event.key==='Escape'&&deleteSuccessModal&&!deleteSuccessModal.hidden)deleteSuccessModal.hidden=true;});
 update();
})();
</script>

<?php elseif($marketplaceTab==='products'): ?>
<section class="panel admin-panel">
 <div class="admin-panel-head"><h2>Master Catalog</h2></div>
 <div class="marketplace-toolbar"><span class="muted">Manage product details and photos.</span><div class="marketplace-product-page-actions"><a class="btn light" href="admin.php?section=marketplace&amp;marketplace_tab=category">View Category</a><button class="btn" type="button" id="marketplace-product-add-open">+ Add Product</button></div></div>
 <?php if(!$marketplaceProducts): ?><div class="marketplace-empty">No products have been added yet.</div><?php else: ?><form id="marketplace-bulk-products" method="post" action="admin.php?section=marketplace&amp;marketplace_tab=products"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="marketplace_delete_products">
 <div class="marketplace-products-controls"><label class="marketplace-products-filter">Filter products<input type="search" id="marketplace-products-filter" placeholder="Search product details..." aria-label="Search products"></label><label class="marketplace-products-page-size">Show<select id="marketplace-products-page-size" aria-label="Products per page"><option value="10">10</option><option value="25">25</option><option value="50">50</option><option value="100">100</option></select> entries</label></div><div class="marketplace-products-pagination marketplace-products-pagination-top"><span class="muted" id="marketplace-products-page-info-top" aria-live="polite"></span><div class="gallery-page-controls"><button type="button" class="btn light" id="marketplace-products-first-top">First</button><button type="button" class="btn light" id="marketplace-products-prev-top">Previous</button><span id="marketplace-products-page-numbers-top" class="gallery-page-numbers" aria-label="Page numbers"></span><button type="button" class="btn light" id="marketplace-products-next-top">Next</button><button type="button" class="btn light" id="marketplace-products-last-top">Last</button></div><div class="admin-panel-head marketplace-products-bulk-toolbar" style="margin:0 0 14px;justify-content:flex-end"><button class="btn bulk-delete" type="button" id="marketplace-products-delete-selected" disabled aria-disabled="true">Delete Selected</button></div><div class="table-wrap marketplace-products-table-wrap"><table class="marketplace-table marketplace-products-table"><thead><tr><th class="marketplace-product-select-cell"><input type="checkbox" id="marketplace-products-select-all" aria-label="Select all products"></th><th class="marketplace-inventory-column-header">Product Code / Barcode</th><th class="marketplace-inventory-column-header">Category</th><th class="marketplace-inventory-column-header">Product Name</th><th class="marketplace-inventory-column-header">UOM</th><th class="marketplace-inventory-column-header">Retail Price</th><th class="marketplace-inventory-column-header">All Taxes / Discounts</th><th class="marketplace-inventory-column-header">Selling Price</th><th class="marketplace-inventory-column-header">Status</th><th class="marketplace-inventory-column-header">Actions</th></tr></thead><tbody id="marketplace-products-tbody">
  <?php foreach($marketplaceProducts as $product): ?><tr data-product-id="<?=(int)$product['id']?>" data-product-seller-account-id="<?=(int)($product['seller_account_id']??0)?>" data-product-name="<?=e($product['product_name'])?>" data-product-code="<?=e((string)($product['product_code']??''))?>" data-product-has-inventory="<?=!empty($product['inventory_id'])?'1':'0'?>">
  <td class="marketplace-inventory-product-select-cell"><input type="checkbox" class="marketplace-product-select" name="selected_products[]" value="<?=(int)$product['id']?>" aria-label="Select <?=e($product['product_name'])?>"></td>
  <td class="marketplace-product-code-barcode-cell">
    <strong><?=e((string)($product['product_code']??''))?></strong>
    <?php if(!empty($product['barcode_value'])): ?>
      <small class="marketplace-product-barcode-value">Barcode: <?=e((string)$product['barcode_value'])?></small>
      <div class="marketplace-barcode-sticker" aria-label="Printable barcode sticker for <?=e((string)$product['product_name'])?>">
        <svg class="marketplace-generated-barcode marketplace-master-catalog-barcode" data-barcode-value="<?=e((string)$product['barcode_value'])?>" role="img" aria-label="Scannable Code 128 barcode for <?=e((string)$product['product_name'])?>"></svg>
      </div>
    <?php else: ?>
      <small class="marketplace-product-barcode-value">Barcode not available</small>
    <?php endif; ?>
  </td>
  <td><?=e((string)($product['category_name']??'Uncategorized'))?><?php if(!empty($product['subcategory_name'])): ?><small><?=e($product['subcategory_name'])?></small><?php endif; ?></td>
  <td><strong><?=e($product['product_name'])?></strong></td>
  <td><?=e((string)($product['uom']??'—'))?></td>
  <td><?=$money($product['retail_price']??0)?></td>
  <td class="marketplace-product-taxes-discounts-cell">
    <small>Value-Added Tax: <?=number_format((float)($product['vat_rate']??0)*100,2)?>%</small>
    <small>Percentage Tax: <?=number_format((float)($product['percentage_tax_rate']??0)*100,2)?>%</small>
    <small>Income Tax: <?=number_format((float)($product['income_tax_rate']??0)*100,2)?>%</small>
    <small>Withholding Tax: <?=number_format((float)($product['withholding_tax_rate']??0)*100,2)?>%</small>
    <small>Other Taxes: <?=number_format((float)($product['other_tax_rate']??0)*100,2)?>%</small>
    <small><strong>Discount Type:</strong> <?php $discountType=(string)($product['discount_type']??'none'); echo e($discountType==='percent'?'Percentage (%)':($discountType==='fixed'?'Fixed Peso (₱)':'No Discount')); ?></small>
    <small><strong>Discount Amount:</strong> <?php if($discountType==='percent'): ?><?=number_format((float)($product['discount_value']??0),2)?>%<?php elseif($discountType==='fixed'): ?><?=$money($product['discount_value']??0)?><?php else: ?>—<?php endif; ?></small>
  </td>
  <td><strong><?=$money($product['selling_price']??0)?></strong></td>
  <td><span class="marketplace-product-master-status status-<?=e(strtolower((string)($product['product_status']??'active')))?>"><?=e((string)($product['product_status']??'Active'))?></span></td>
  <td><div class="marketplace-actions"><details class="marketplace-product-row-view"><summary class="btn light">View</summary><div><strong><?=e($product['product_name'])?></strong><p><?=e((string)($product['description']??'—'))?></p><p>Product ID: <?=e((string)($product['product_code']??''))?></p><p>Category: <?=e((string)($product['category_name']??'Uncategorized'))?><?php if(!empty($product['subcategory_name'])): ?> / <?=e($product['subcategory_name'])?><?php endif; ?></p><p>Brand: <?=e((string)($product['brand']??'—'))?> · Model: <?=e((string)($product['model']??'—'))?></p><p>UOM: <?=e((string)($product['uom']??'—'))?> · Retail: <?=$money($product['retail_price']??0)?> · Selling: <?=$money($product['selling_price']??0)?></p></div></details><?php if (empty($product['seller_account_id'])): ?><a href="#" class="btn marketplace-product-edit-open" data-product-id="<?=(int)$product['id']?>" data-product-seller-account-id="<?=(int)($product['seller_account_id']??0)?>" data-product-name="<?=e($product['product_name'])?>" data-product-brand="<?=e((string)$product['brand'])?>" data-product-model="<?=e((string)$product['model'])?>" data-product-manufacturer="<?=e((string)($product['manufacturer']??''))?>" data-product-supply-entity="<?=e((string)($product['supply_chain_entity']??''))?>" data-product-country="<?=e((string)($product['country_of_origin']??''))?>" data-product-description="<?=e((string)$product['description'])?>" data-product-photo="<?=e((string)($product['photo_path']??''))?>" data-product-photos="<?=e(json_encode($marketplaceProductPhotosByProduct[(int)$product['id']]??[],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))?>" data-product-variation-photos="<?=e(json_encode($marketplaceProductVariationPhotosByProduct[(int)$product['id']]??[],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))?>" data-product-exact-variations="<?=e(json_encode($marketplaceProductExactVariationsByProduct[(int)$product['id']]??[],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))?>" data-product-barcode="<?=e((string)($product['barcode_value']??''))?>" data-product-category-name="<?=e((string)($product['category_name']??'Uncategorized'))?>" data-product-subcategory-name="<?=e((string)($product['subcategory_name']??''))?>" data-product-selling-price="<?=e((string)($product['selling_price']??0))?>" data-product-category-id="<?=(int)($product['category_id']??0)?>" data-product-subcategory-id="<?=(int)($product['subcategory_id']??0)?>" data-product-uom="<?=e((string)($product['uom']??''))?>" data-product-retail-price="<?=e((string)($product['retail_price']??0))?>" data-product-vat-rate="<?=e((string)($product['vat_rate']??0))?>" data-product-percentage-tax-rate="<?=e((string)($product['percentage_tax_rate']??0))?>" data-product-income-tax-rate="<?=e((string)($product['income_tax_rate']??0))?>" data-product-withholding-tax-rate="<?=e((string)($product['withholding_tax_rate']??0))?>" data-product-other-tax-rate="<?=e((string)($product['other_tax_rate']??0))?>" data-product-discount-type="<?=e((string)($product['discount_type']??'none'))?>" data-product-discount-value="<?=e((string)($product['discount_value']??0))?>" data-product-status="<?=e((string)($product['product_status']??'Active'))?>" data-product-weight="<?=e((string)($product['weight']??''))?>" data-product-weight-unit="<?=e((string)($product['weight_unit']??''))?>" data-product-length="<?=e((string)($product['length']??''))?>" data-product-width="<?=e((string)($product['width']??''))?>" data-product-dimension-unit="<?=e((string)($product['dimension_unit']??''))?>" data-product-batch-number="<?=e((string)($product['batch_number']??''))?>" data-product-tags="<?=e(json_encode($marketplaceProductTagsByProduct[(int)$product['id']]??['colors'=>[],'sizes'=>[],'storage'=>[],'type'=>[],'others'=>[]],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))?>">Edit</a><?php endif; ?></div></td></tr><?php endforeach; ?>
 </tbody></table></div><div class="marketplace-products-pagination marketplace-products-pagination-bottom"><span class="muted" id="marketplace-products-page-info-bottom" aria-live="polite"></span><div class="gallery-page-controls"><button type="button" class="btn light" id="marketplace-products-first-bottom">First</button><button type="button" class="btn light" id="marketplace-products-prev-bottom">Previous</button><span id="marketplace-products-page-numbers-bottom" class="gallery-page-numbers" aria-label="Page numbers"></span><button type="button" class="btn light" id="marketplace-products-next-bottom">Next</button><button type="button" class="btn light" id="marketplace-products-last-bottom">Last</button></div></div></form><?php endif; ?>
</section>
<div class="account-status-modal users-delete-confirm-modal marketplace-product-delete-confirm-overlay" id="marketplace-products-delete-confirm-modal" hidden><div class="account-status-modal-card marketplace-product-delete-confirm-card" role="dialog" aria-modal="true" aria-labelledby="marketplace-products-delete-confirm-title"><div class="account-status-modal-icon" aria-hidden="true">!</div><h2 id="marketplace-products-delete-confirm-title">Delete Confirmation Notice</h2><div id="marketplace-products-delete-confirm-copy"><p>Are you sure you want to delete the selected product?</p></div><div id="marketplace-products-delete-confirm-list" class="marketplace-product-delete-list"></div><div class="users-delete-modal-actions"><button type="button" class="btn light" id="marketplace-products-delete-cancel">Cancel</button><button type="button" class="btn bulk-delete" id="marketplace-products-delete-confirm">Delete</button></div></div></div><?php if($marketplaceDeletedProductCount>0): ?><div class="account-status-modal users-delete-success-modal marketplace-product-delete-success-overlay" id="marketplace-products-delete-success-modal" role="dialog" aria-modal="true" aria-labelledby="marketplace-products-delete-success-title"><div class="account-status-modal-card marketplace-product-delete-success-card"><div class="account-status-modal-icon" aria-hidden="true">✓</div><h2 id="marketplace-products-delete-success-title">Delete Product Successful</h2><p><?php if($marketplaceDeletedProductCount===1): $deletedProduct=$marketplaceDeletedProductDetails[0]; ?>The product <strong class="marketplace-delete-name"><?=e((string)$deletedProduct['product_name'])?></strong> with product ID <strong class="marketplace-delete-code"><?=e((string)($deletedProduct['product_code']??''))?></strong> has been successfully deleted<?php else: ?><strong class="marketplace-delete-count"><?=e($numberToWords($marketplaceDeletedProductCount))?> (<?=number_format($marketplaceDeletedProductCount)?>)</strong> selected products have been successfully deleted<?php endif; ?>.</p><button type="button" class="btn" id="marketplace-products-delete-success-close">OK</button></div></div><?php endif; ?><div class="account-status-modal marketplace-category-modal" id="marketplace-product-view-modal" hidden><div class="account-status-modal-card marketplace-product-view-card" role="dialog" aria-modal="true" aria-labelledby="marketplace-product-view-title"><div class="marketplace-product-view-head"><h2 id="marketplace-product-view-title">Product Information</h2></div><div id="marketplace-product-view-content" class="marketplace-product-view-content"></div><div class="marketplace-product-view-actions"><button type="button" class="btn light marketplace-product-view-close">Close</button></div></div></div>
<div class="account-status-modal marketplace-category-modal" id="marketplace-product-edit-modal" hidden>
<div class="account-status-modal-card marketplace-product-add-card" role="dialog" aria-modal="true" aria-labelledby="marketplace-product-edit-title">
<h2 id="marketplace-product-edit-title">Edit Product</h2>
<form id="marketplace-product-edit-form" method="post" enctype="multipart/form-data" action="admin.php?section=marketplace&amp;marketplace_tab=products" novalidate>
<input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="marketplace_save_product"><input type="hidden" name="product_id" id="marketplace-product-edit-id" value="">
<div id="marketplace-product-edit-entry-rows"><div class="marketplace-product-entry-row" data-row-index="0">
<div class="marketplace-product-panel" data-panel-index="0">
<div class="wide marketplace-product-category-group"><span class="marketplace-field-label">Category *</span><div class="marketplace-product-category-selects"><select name="category_id[]" class="marketplace-product-category" aria-label="Select Category" required><option value="">Select Category</option><?php foreach($marketplaceCategories as $category): if(empty($category['parent_id'])): ?><option value="<?=(int)$category['id']?>" <?=((int)($marketplaceProductInputRows[0]['category_id']??0)===(int)$category['id'])?'selected':''?>><?=e($category['name'])?></option><?php endif; endforeach; ?></select><select name="subcategory_id[]" class="marketplace-product-subcategory" aria-label="Select Subcategory" disabled><option value="">Select category first</option><?php foreach($marketplaceCategories as $subcategory): if(!empty($subcategory['parent_id'])): ?><option value="<?=(int)$subcategory['id']?>" data-parent-id="<?=(int)$subcategory['parent_id']?>"><?=e($subcategory['name'])?></option><?php endif; endforeach; ?></select></div></div>
<?php if (!$isMarketplaceAdmin): ?><label>Seller Account *<select name="seller_account_id[]" class="marketplace-product-seller-account" required><option value="">Select Approved Seller</option><?php foreach($marketplaceActiveSellers as $sellerOption): $sellerOwnerName=trim(implode(' ',array_filter([(string)($sellerOption['registered_first_name']??''),(string)($sellerOption['registered_middle_name']??''),(string)($sellerOption['registered_last_name']??''),(string)($sellerOption['registered_suffix']??'')],static fn($part)=>trim($part)!==''))); ?><option value="<?=(int)$sellerOption['id']?>"><?php echo e((string)$sellerOption['business_name'].($sellerOwnerName!=='' ? ' — ' . $sellerOwnerName : '')); ?></option><?php endforeach; ?></select></label><?php endif; ?>
<label>Product Name *<input name="product_name[]" maxlength="220" required value="<?=e((string)($marketplaceProductInputRows[0]['product_name']??''))?>"></label>
<label>Brand *<input name="brand[]" maxlength="140" required value="<?=e((string)($marketplaceProductInputRows[0]['brand']??''))?>"></label>
<label>Model<input name="model[]" maxlength="140" value="<?=e((string)($marketplaceProductInputRows[0]['model']??''))?>"></label><label>UOM<select name="uom[]"><option value="">Select UOM</option><?php foreach($marketplaceUoms as $uomOption): ?><option value="<?=e($uomOption)?>"><?=e($uomOption)?></option><?php endforeach; ?></select></label>
<label class="wide">Description<textarea name="description[]"><?=e((string)($marketplaceProductInputRows[0]['description']??''))?></textarea></label></div>
<div class="marketplace-product-panel" data-panel-index="1">
 <div class="marketplace-exact-variations"><p class="muted">Each row represents one exact variation. Choose applicable attributes only; no automatic combinations are generated. Existing photos are shown below each variation. Click X to remove a current photo, or select a new photo to replace it.</p>
  <div class="marketplace-exact-variation-rows" data-variation-rows><div class="marketplace-exact-variation-row" data-variation-row>
   <label>Color<select data-variation-attribute="color"><option value="">Select Color</option><option value="Black">Black</option><option value="White">White</option><option value="Gray">Gray</option><option value="Grey">Grey</option><option value="Silver">Silver</option><option value="Charcoal">Charcoal</option><option value="Slate">Slate</option><option value="Graphite">Graphite</option><option value="Ash">Ash</option><option value="Jet Black">Jet Black</option><option value="Midnight Black">Midnight Black</option><option value="Onyx">Onyx</option><option value="Obsidian">Obsidian</option><option value="Ivory">Ivory</option><option value="Cream">Cream</option><option value="Beige">Beige</option><option value="Tan">Tan</option><option value="Taupe">Taupe</option><option value="Brown">Brown</option><option value="Chocolate">Chocolate</option><option value="Coffee">Coffee</option><option value="Mocha">Mocha</option><option value="Caramel">Caramel</option><option value="Camel">Camel</option><option value="Khaki">Khaki</option><option value="Sand">Sand</option><option value="Champagne">Champagne</option><option value="Gold">Gold</option><option value="Rose Gold">Rose Gold</option><option value="Bronze">Bronze</option><option value="Copper">Copper</option><option value="Red">Red</option><option value="Crimson">Crimson</option><option value="Scarlet">Scarlet</option><option value="Burgundy">Burgundy</option><option value="Maroon">Maroon</option><option value="Wine">Wine</option><option value="Ruby">Ruby</option><option value="Cherry">Cherry</option><option value="Coral">Coral</option><option value="Salmon">Salmon</option><option value="Pink">Pink</option><option value="Hot Pink">Hot Pink</option><option value="Rose">Rose</option><option value="Blush">Blush</option><option value="Dusty Rose">Dusty Rose</option><option value="Magenta">Magenta</option><option value="Fuchsia">Fuchsia</option><option value="Purple">Purple</option><option value="Violet">Violet</option><option value="Lavender">Lavender</option><option value="Lilac">Lilac</option><option value="Mauve">Mauve</option><option value="Plum">Plum</option><option value="Indigo">Indigo</option><option value="Navy">Navy</option><option value="Midnight Blue">Midnight Blue</option><option value="Royal Blue">Royal Blue</option><option value="Cobalt Blue">Cobalt Blue</option><option value="Sapphire">Sapphire</option><option value="Sky Blue">Sky Blue</option><option value="Baby Blue">Baby Blue</option><option value="Powder Blue">Powder Blue</option><option value="Denim Blue">Denim Blue</option><option value="Steel Blue">Steel Blue</option><option value="Teal">Teal</option><option value="Turquoise">Turquoise</option><option value="Aqua">Aqua</option><option value="Cyan">Cyan</option><option value="Mint">Mint</option><option value="Seafoam">Seafoam</option><option value="Emerald">Emerald</option><option value="Forest Green">Forest Green</option><option value="Olive">Olive</option><option value="Lime">Lime</option><option value="Neon Green">Neon Green</option><option value="Sage">Sage</option><option value="Moss Green">Moss Green</option><option value="Jade">Jade</option><option value="Kelly Green">Kelly Green</option><option value="Pine Green">Pine Green</option><option value="Hunter Green">Hunter Green</option><option value="Yellow">Yellow</option><option value="Lemon">Lemon</option><option value="Mustard">Mustard</option><option value="Amber">Amber</option><option value="Honey">Honey</option><option value="Ochre">Ochre</option><option value="Orange">Orange</option><option value="Burnt Orange">Burnt Orange</option><option value="Tangerine">Tangerine</option><option value="Peach">Peach</option><option value="Apricot">Apricot</option><option value="Rust">Rust</option><option value="Terracotta">Terracotta</option><option value="Pumpkin">Pumpkin</option><option value="Cream Yellow">Cream Yellow</option><option value="White Gold">White Gold</option><option value="Pearl">Pearl</option><option value="Clear">Clear</option><option value="Transparent">Transparent</option><option value="Multicolor">Multicolor</option><option value="Rainbow">Rainbow</option><option value="Patterned">Patterned</option><option value="Other">Other</option></select></label>
   <label>Size<select data-variation-attribute="size"><option value="">Select Clothing Size</option><option value="XXS (EU 40–42 / US 0–2 / Asian S)">XXS (EU 40–42 / US 0–2 / Asian S)</option><option value="XS (EU 42–44 / US 2–4 / Asian M)">XS (EU 42–44 / US 2–4 / Asian M)</option><option value="S (EU 44–46 / US 4–6 / Asian L)">S (EU 44–46 / US 4–6 / Asian L)</option><option value="M (EU 46–48 / US 6–8 / Asian XL)">M (EU 46–48 / US 6–8 / Asian XL)</option><option value="L (EU 48–50 / US 8–10 / Asian 2XL)">L (EU 48–50 / US 8–10 / Asian 2XL)</option><option value="XL (EU 50–52 / US 10–12 / Asian 3XL)">XL (EU 50–52 / US 10–12 / Asian 3XL)</option><option value="2XL (EU 52–54 / US 12–14 / Asian 4XL)">2XL (EU 52–54 / US 12–14 / Asian 4XL)</option><option value="3XL (EU 54–56 / US 14–16 / Asian 5XL)">3XL (EU 54–56 / US 14–16 / Asian 5XL)</option><option value="4XL (EU 56–58 / US 16–18 / Asian 6XL)">4XL (EU 56–58 / US 16–18 / Asian 6XL)</option><option value="5XL (EU 58–60 / US 18–20 / Asian 7XL)">5XL (EU 58–60 / US 18–20 / Asian 7XL)</option><option value="6XL (EU 60–62 / US 20–22 / Asian 8XL)">6XL (EU 60–62 / US 20–22 / Asian 8XL)</option><option value="EU 34 (US 0 / Asian 1)">EU 34 (US 0 / Asian 1)</option><option value="EU 36 (US 2–3 / Asian 2)">EU 36 (US 2–3 / Asian 2)</option><option value="EU 38 (US 4–5 / Asian 3)">EU 38 (US 4–5 / Asian 3)</option><option value="EU 40 (US 6–7 / Asian 4)">EU 40 (US 6–7 / Asian 4)</option><option value="EU 42 (US 8–9 / Asian 5)">EU 42 (US 8–9 / Asian 5)</option><option value="EU 44 (US 10–11 / Asian 6)">EU 44 (US 10–11 / Asian 6)</option><option value="EU 46 (US 12–13 / Asian 7)">EU 46 (US 12–13 / Asian 7)</option><option value="EU 48 (US 14–15 / Asian 8)">EU 48 (US 14–15 / Asian 8)</option><option value="EU 50 (US 16–17 / Asian 9)">EU 50 (US 16–17 / Asian 9)</option><option value="EU 52 (US 18–19 / Asian 10)">EU 52 (US 18–19 / Asian 10)</option><option value="EU 54 (US 20–21 / Asian 11)">EU 54 (US 20–21 / Asian 11)</option><option value="EU 56 (US 22–23 / Asian 12)">EU 56 (US 22–23 / Asian 12)</option><option value="EU 58 (US 24–25 / Asian 13)">EU 58 (US 24–25 / Asian 13)</option><option value="EU 60 (US 26–27 / Asian 14)">EU 60 (US 26–27 / Asian 14)</option><option value="EU 62 (US 28–29 / Asian 15)">EU 62 (US 28–29 / Asian 15)</option><option value="EU 64 (US 30–31 / Asian 16)">EU 64 (US 30–31 / Asian 16)</option><option value="One Size (OS)">One Size (OS)</option><option value="One Size Fits Most (OSFM)">One Size Fits Most (OSFM)</option><option value="Petite XS">Petite XS</option><option value="Petite S">Petite S</option><option value="Petite M">Petite M</option><option value="Petite L">Petite L</option><option value="Petite XL">Petite XL</option><option value="Tall S">Tall S</option><option value="Tall M">Tall M</option><option value="Tall L">Tall L</option><option value="Tall XL">Tall XL</option><option value="Plus 1X">Plus 1X</option><option value="Plus 2X">Plus 2X</option><option value="Plus 3X">Plus 3X</option><option value="Plus 4X">Plus 4X</option><option value="Custom / Other">Custom / Other</option></select></label>
   <label>Storage<select data-variation-attribute="storage"><option value="">Select Storage</option><option value="1 GB">1 GB</option><option value="2 GB">2 GB</option><option value="4 GB">4 GB</option><option value="8 GB">8 GB</option><option value="16 GB">16 GB</option><option value="32 GB">32 GB</option><option value="64 GB">64 GB</option><option value="128 GB">128 GB</option><option value="256 GB">256 GB</option><option value="512 GB">512 GB</option><option value="1 TB">1 TB</option><option value="2 TB">2 TB</option><option value="4 TB">4 TB</option><option value="8 TB">8 TB</option><option value="16 TB">16 TB</option><option value="Other / Custom">Other / Custom</option></select></label>
   <label>Type<input type="text" data-variation-attribute="type" placeholder="e.g. Wireless"></label>
   <div class="marketplace-variation-dimensions" data-variation-dimensions><strong>Dimensions</strong>
    <label>Length (L)<span class="marketplace-dimension-control"><input type="number" min="0" step="any" data-variation-attribute="length" placeholder="Length"><select data-variation-attribute="length_unit" aria-label="Length unit"><option value="cm">cm</option><option value="mm">mm</option><option value="cm">cm</option><option value="m">m</option><option value="inch">inch</option><option value="foot">foot</option><option value="yard">yard</option></select></span></label>
    <label>Width (W)<span class="marketplace-dimension-control"><input type="number" min="0" step="any" data-variation-attribute="width" placeholder="Width"><select data-variation-attribute="width_unit" aria-label="Width unit"><option value="cm">cm</option><option value="mm">mm</option><option value="cm">cm</option><option value="m">m</option><option value="inch">inch</option><option value="foot">foot</option><option value="yard">yard</option></select></span></label>
    <label>Height (H)<span class="marketplace-dimension-control"><input type="number" min="0" step="any" data-variation-attribute="height" placeholder="Height"><select data-variation-attribute="height_unit" aria-label="Height unit"><option value="cm">cm</option><option value="mm">mm</option><option value="cm">cm</option><option value="m">m</option><option value="inch">inch</option><option value="foot">foot</option><option value="yard">yard</option></select></span></label>
    <label>Diameter (Ø)<span class="marketplace-dimension-control"><input type="number" min="0" step="any" data-variation-attribute="diameter" placeholder="Diameter"><select data-variation-attribute="diameter_unit" aria-label="Diameter unit"><option value="cm">cm</option><option value="mm">mm</option><option value="cm">cm</option><option value="m">m</option><option value="inch">inch</option><option value="foot">foot</option><option value="yard">yard</option></select></span></label>
   </div>
   <label>Others<input type="text" data-variation-attribute="others" placeholder="Other attribute"></label>
   <label class="variation-photo-field">New / Replacement Photo<input type="file" data-variation-photo accept=".jpg,.jpeg,.webp,.png,.avif,image/jpeg,image/png,image/webp,image/avif"></label>
   <div class="marketplace-edit-variation-current" data-current-variation-photo hidden></div><input type="hidden" data-existing-variation-id><input type="hidden" data-remove-variation-photo value="0">
  </div></div>
 </div>
<div class="marketplace-exact-variation-actions"><button type="button" class="btn light marketplace-add-exact-variation marketplace-edit-add-variation">Add Row</button></div>
</div>
<div class="marketplace-product-panel" data-panel-index="2"><div class="wide marketplace-product-commercial-grid"><label>Retail Price (₱) *<input class="marketplace-price-input" name="retail_price[]" type="text" inputmode="decimal" data-format="currency" autocomplete="off" required></label><label>Value-Added Tax (%)<input class="marketplace-rate-input" name="vat_rate[]" type="text" inputmode="decimal" data-format="rate" autocomplete="off"></label><label>Withholding Tax (%)<input class="marketplace-rate-input" name="withholding_tax_rate[]" type="text" inputmode="decimal" data-format="rate" autocomplete="off"></label><label>Percentage Tax (%)<input class="marketplace-rate-input" name="percentage_tax_rate[]" type="text" inputmode="decimal" data-format="rate" autocomplete="off"></label><label>Income Tax (%)<input class="marketplace-rate-input" name="income_tax_rate[]" type="text" inputmode="decimal" data-format="rate" autocomplete="off"></label><label>Other Tax (%)<input class="marketplace-rate-input" name="other_tax_rate[]" type="text" inputmode="decimal" data-format="rate" autocomplete="off"></label><label>Discount<select name="discount_type[]" class="marketplace-discount-type"><option value="none">No Discount</option><option value="percent">Percentage (%)</option><option value="fixed">Fixed Peso (₱)</option></select></label><label>Discount Value<input class="marketplace-discount-value" name="discount_value[]" type="text" inputmode="decimal" data-format="rate" autocomplete="off"></label><label>Selling Price (₱) *<input class="marketplace-add-selling-price" type="text" value="" readonly required aria-readonly="true" tabindex="-1" style="background:#eeeeee!important;color:#666!important;cursor:not-allowed"></label><label>Status *<select name="product_status[]" required><option>Active</option><option>Discontinued</option><option>Draft</option></select></label></div>
</div>
<div class="marketplace-product-panel" data-panel-index="3"><div class="wide marketplace-product-commercial-grid"><label>Weight<input name="weight[]" type="number" min="0" step="0.001"></label><label>Weight Measurement<select name="weight_unit[]"><option value="">Select unit</option><?php foreach($marketplaceWeightUnits as $unitOption): ?><option value="<?=e($unitOption)?>"><?=e($unitOption)?></option><?php endforeach; ?></select></label><label>Length<input name="length[]" type="number" min="0" step="0.001"></label><label>Width<input name="width[]" type="number" min="0" step="0.001"></label><label>Dimension Measurement<select name="dimension_unit[]"><option value="">Select unit</option><?php foreach($marketplaceDimensionUnits as $unitOption): ?><option value="<?=e($unitOption)?>"><?=e($unitOption)?></option><?php endforeach; ?></select></label></div>
</div><input type="hidden" name="product_tags[]" class="marketplace-product-tags-json" value="{&quot;colors&quot;:[],&quot;sizes&quot;:[],&quot;storage&quot;:[],&quot;type&quot;:[],&quot;others&quot;:[]}">
<div class="marketplace-product-panel" data-panel-index="4"><div class="wide marketplace-product-main-photos marketplace-product-edit-main-photos"><section class="marketplace-edit-current-photos"><strong>Current Photos</strong><small>Click X on each photo you want to remove. You may undo a mark before updating.</small><div id="marketplace-product-edit-existing-photos" class="marketplace-product-edit-existing-photos"></div></section><section class="marketplace-edit-new-photos"><label>New Photos<input type="file" name="new_main_photos[]" class="marketplace-product-main-photo-input" accept=".jpg,.jpeg,.webp,.png,.avif,image/jpeg,image/png,image/webp,image/avif" multiple disabled></label><small class="marketplace-product-main-photo-guidance">Mark Current Photos with X to enable New Photos. Each photo must be no larger than 5 MB.</small><small class="marketplace-product-main-photo-names">No new photos selected.</small><div class="marketplace-product-edit-new-photo-previews" aria-live="polite"></div></section></div>
</div>
</div></div>
<div class="marketplace-product-modal-footer"><div><button type="button" class="btn light" id="marketplace-product-edit-cancel">Cancel</button> <button type="submit" class="btn">Update Product</button></div></div>
</form></div></div>
<?php if($marketplaceProductEditSuccess !== null): ?><div class="marketplace-category-delete-success-overlay" id="marketplace-product-edit-success-modal"><section class="marketplace-category-delete-success-card" role="dialog" aria-modal="true" aria-labelledby="marketplace-product-edit-success-title"><div class="marketplace-category-delete-success-mark" aria-hidden="true">✓</div><h2 id="marketplace-product-edit-success-title">Edit Product Successful</h2><p>Product data have been successfully updated. Redirecting you to the Master Catalog page.</p><button class="marketplace-category-delete-success-ok" type="button" id="marketplace-product-edit-success-close">OK</button></section></div><?php endif; ?>
<style>
.marketplace-product-view-card{width:min(900px,94vw)!important;max-width:900px!important;max-height:88vh;overflow:auto!important}.marketplace-product-view-head{display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid rgba(232,190,200,.18);padding-bottom:12px;margin-bottom:16px}.marketplace-product-view-head h2{margin:0}.marketplace-product-view-close{border:0;background:transparent;color:#f0c4cf;font-size:25px;cursor:pointer}.marketplace-product-view-content{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.marketplace-product-view-section{padding:13px;border:1px solid rgba(232,190,200,.18);border-radius:10px;background:rgba(255,255,255,.025);min-width:0}.marketplace-product-view-section.wide{grid-column:1/-1}.marketplace-product-view-section h3{font-size:13px;margin:0 0 10px;color:#f0c4cf}.marketplace-product-view-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px 14px}.marketplace-product-view-field{font-size:11px;overflow-wrap:anywhere}.marketplace-product-view-field b{display:block;color:#bdaab1;font-size:10px;margin-bottom:2px}.marketplace-product-view-photos{display:flex;flex-wrap:wrap;gap:10px}.marketplace-product-view-photo{width:112px}.marketplace-product-view-photo img{width:112px;height:100px;object-fit:cover;border-radius:7px}.marketplace-product-view-photo small{display:block;font-size:10px;margin-top:4px;overflow-wrap:anywhere}.marketplace-product-view-actions{display:flex;justify-content:flex-end;margin-top:16px}@media(max-width:640px){.marketplace-product-view-content,.marketplace-product-view-grid{grid-template-columns:1fr}.marketplace-product-view-section.wide{grid-column:auto}}.marketplace-product-attribute-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.marketplace-product-commercial-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;grid-column:1/-1;padding:14px;border:1px solid rgba(232,190,200,.18);border-radius:12px;background:rgba(255,255,255,.025)}.marketplace-product-commercial-grid label{display:flex;flex-direction:column;gap:6px;color:#e8dce1;font-size:12px}.marketplace-product-commercial-grid input,.marketplace-product-commercial-grid select{width:100%;box-sizing:border-box}.marketplace-product-row-view{position:relative;display:inline-block}.marketplace-product-row-view summary{list-style:none;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;padding:5px 13px;border:1px solid rgba(208,139,158,.38);border-radius:999px;background:rgba(125,45,67,.16);color:#f0c4cf;font:600 10px Ubuntu,sans-serif}.marketplace-product-row-view summary::-webkit-details-marker{display:none}.marketplace-product-row-view>div{position:absolute;z-index:20;right:0;top:calc(100% + 6px);width:280px;padding:12px;border:1px solid rgba(208,139,158,.35);border-radius:10px;background:#21171c;box-shadow:0 12px 30px #0008;white-space:normal;color:#f2e7eb;font-size:11px}.marketplace-product-row-view p{margin:6px 0;line-height:1.45}.marketplace-product-master-status{display:inline-block;padding:5px 9px;border-radius:6px;font-size:11px;font-weight:700;white-space:nowrap}.marketplace-product-master-status.status-active{background:#166534;color:#dcfce7}.marketplace-product-master-status.status-discontinued{background:#7f1d1d;color:#fee2e2}.marketplace-product-master-status.status-draft{background:#854d0e;color:#fef3c7}.marketplace-products-table{width:100%!important;min-width:0!important;max-width:100%!important;table-layout:fixed!important}
.marketplace-products-table th:nth-child(1),.marketplace-products-table td:nth-child(1){width:3%;padding-left:3px!important;padding-right:3px!important}
.marketplace-products-table th:nth-child(2),.marketplace-products-table td:nth-child(2){width:13%}
.marketplace-products-table th:nth-child(3),.marketplace-products-table td:nth-child(3){width:12%}
.marketplace-products-table th:nth-child(4),.marketplace-products-table td:nth-child(4){width:14%}
.marketplace-products-table th:nth-child(5),.marketplace-products-table td:nth-child(5){width:6%}
.marketplace-products-table th:nth-child(6),.marketplace-products-table td:nth-child(6){width:10%}
.marketplace-products-table th:nth-child(7),.marketplace-products-table td:nth-child(7){width:18%}
.marketplace-products-table th:nth-child(8),.marketplace-products-table td:nth-child(8){width:10%}
.marketplace-products-table th:nth-child(9),.marketplace-products-table td:nth-child(9){width:7%}
.marketplace-products-table th:nth-child(10),.marketplace-products-table td:nth-child(10){width:12%}
.marketplace-products-table .marketplace-product-row-view summary{list-style:none;cursor:pointer}
.marketplace-products-table .marketplace-actions{display:flex;align-items:center;gap:6px;min-width:0}
.marketplace-products-table .marketplace-actions .btn{display:inline-flex;align-items:center;justify-content:center;padding:6px 11px;font-size:10px;text-decoration:none;white-space:nowrap}
.marketplace-products-table .marketplace-product-row-view>div{min-width:240px;max-width:min(320px,80vw);white-space:normal}.marketplace-products-table td small{display:block;white-space:normal;line-height:1.45;margin-top:3px}.marketplace-products-table td.marketplace-product-taxes-discounts-cell,.marketplace-products-table td.marketplace-product-taxes-discounts-cell *{font-size:10px!important;font-weight:400!important}@media(max-width:700px){.marketplace-product-commercial-grid{grid-template-columns:1fr}}
.marketplace-product-tag-field{display:flex;flex-direction:column;gap:7px;min-width:0}
.marketplace-product-tag-field input[type=text]{width:100%}
.marketplace-product-tag-chips{display:flex;flex-wrap:wrap;gap:7px}
.marketplace-product-tag-chip{display:flex;align-items:center;gap:8px;padding:7px 9px;border:1px solid rgba(232,190,200,.2);border-radius:9px;background:rgba(126,34,53,.18);color:#f8eaf0;font-size:12px}
.marketplace-product-tag-chip button{border:0;background:transparent;color:#f3a5b5;cursor:pointer;font-size:15px;line-height:1}
.marketplace-product-tag-photo{display:block;max-width:190px;font-size:11px;color:#cdbdc2}
.marketplace-product-main-photos{display:flex;flex-direction:column;gap:7px}
.marketplace-product-main-photos small{color:#cdbdc2}
@media(max-width:700px){.marketplace-product-attribute-grid{grid-template-columns:1fr}}
/* Add Product: arrange related fieldsets in paired columns. */
#marketplace-product-add-modal .marketplace-product-entry-row{display:grid!important;grid-template-columns:minmax(0,1fr) minmax(0,1fr)!important;align-items:start!important;gap:14px!important}
#marketplace-product-add-modal .marketplace-product-panel{display:block!important;box-sizing:border-box;width:100%!important;max-width:100%!important;min-width:0!important;margin:0!important;border:0!important;border-radius:0!important;padding:0!important;background:transparent!important}
#marketplace-product-add-modal .marketplace-product-row-actions{grid-column:1/-1}
#marketplace-product-add-modal .marketplace-product-category-group>.marketplace-field-label{font:12px Ubuntu,sans-serif;color:#d7cbd0;line-height:normal}
#marketplace-product-add-modal .marketplace-product-panel>.wide{width:100%;max-width:100%;box-sizing:border-box}
#marketplace-product-add-modal .marketplace-product-attribute-grid{width:100%;grid-template-columns:repeat(2,minmax(0,1fr))}
#marketplace-product-add-modal .marketplace-product-commercial-grid{width:100%;grid-template-columns:repeat(2,minmax(0,1fr));box-sizing:border-box}
#marketplace-product-add-modal .marketplace-add-variation{margin-top:4px}
#marketplace-product-add-modal .marketplace-product-tag-field{padding:10px;border:1px solid rgba(218,174,185,.12);border-radius:10px}

#marketplace-product-add-modal .marketplace-product-tabs{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:6px;grid-column:1/-1;width:100%;padding:0 0 12px;border-bottom:1px solid rgba(218,174,185,.2)}
#marketplace-product-add-modal .marketplace-product-tab{min-width:0;min-height:42px;border:1px solid transparent;border-radius:8px;padding:7px 5px;color:#fff;font:600 11px/1.25 Ubuntu,sans-serif;white-space:normal;text-align:center;cursor:pointer;overflow-wrap:anywhere}
#marketplace-product-add-modal .marketplace-product-tab:nth-child(1){background:#713047;border-color:#a75c72}
#marketplace-product-add-modal .marketplace-product-tab:nth-child(2){background:#315b56;border-color:#57877e}
#marketplace-product-add-modal .marketplace-product-tab:nth-child(3){background:#70552b;border-color:#a98a50}
#marketplace-product-add-modal .marketplace-product-tab:nth-child(4){background:#394d70;border-color:#607da9}
#marketplace-product-add-modal .marketplace-product-tab:nth-child(5){background:#594276;border-color:#8b6aaa}
#marketplace-product-add-modal .marketplace-product-tab[aria-selected="true"]{filter:brightness(1.25);outline:2px solid rgba(255,255,255,.8);outline-offset:1px;box-shadow:0 4px 14px #0003}
#marketplace-product-add-modal .marketplace-product-panel[hidden]{display:none!important}
#marketplace-product-add-modal .marketplace-product-panel:not([hidden]){grid-column:1/-1!important}
#marketplace-product-add-modal .marketplace-product-modal-footer{display:flex;justify-content:flex-end;width:100%;padding-top:14px}
#marketplace-product-add-modal .marketplace-product-modal-footer>div{display:flex;justify-content:flex-end;gap:8px}
@media(max-width:600px){#marketplace-product-add-modal .marketplace-product-tabs{grid-template-columns:repeat(5,minmax(0,1fr));gap:3px}#marketplace-product-add-modal .marketplace-product-tab{font-size:9px;padding:6px 2px;min-height:44px}}
@media(max-width:700px){#marketplace-product-add-modal .marketplace-product-entry-row{grid-template-columns:minmax(0,1fr)!important}#marketplace-product-add-modal .marketplace-product-row-actions{grid-column:1}#marketplace-product-add-modal .marketplace-product-attribute-grid,#marketplace-product-add-modal .marketplace-product-commercial-grid{grid-template-columns:1fr}}

/* Add Product fieldset field placement. */
#marketplace-product-add-modal .marketplace-product-panel[data-panel-index="0"]:not([hidden]){display:grid!important;grid-template-columns:repeat(3,minmax(0,1fr));align-content:start;gap:12px}
#marketplace-product-add-modal .marketplace-product-panel[data-panel-index="0"]>.marketplace-product-category-group,
#marketplace-product-add-modal .marketplace-product-panel[data-panel-index="0"]>label:nth-of-type(1),
#marketplace-product-add-modal .marketplace-product-panel[data-panel-index="0"]>label.wide{grid-column:1/-1}
#marketplace-product-add-modal .marketplace-product-panel[data-panel-index="0"]>label:nth-of-type(2),
#marketplace-product-add-modal .marketplace-product-panel[data-panel-index="0"]>label:nth-of-type(3),
#marketplace-product-add-modal .marketplace-product-panel[data-panel-index="0"]>label:nth-of-type(4){grid-column:auto}
#marketplace-product-add-modal .marketplace-product-panel[data-panel-index="0"] textarea[name="description[]"]{min-height:140px;height:140px;resize:vertical}
#marketplace-product-add-modal .marketplace-product-attribute-grid{grid-template-columns:repeat(3,minmax(0,1fr))!important}
#marketplace-product-add-modal .marketplace-product-tag-field[data-tag-type="type"]{order:3}
#marketplace-product-add-modal .marketplace-product-tag-field[data-tag-type="storage"]{order:4}
#marketplace-product-add-modal .marketplace-product-tag-field[data-tag-type="others"]{order:5}
#marketplace-product-add-modal .marketplace-product-commercial-grid{grid-template-columns:repeat(4,minmax(0,1fr))!important}
#marketplace-product-add-modal .marketplace-product-commercial-grid>label:nth-child(1){grid-column:1;grid-row:1}
#marketplace-product-add-modal .marketplace-product-commercial-grid>label:nth-child(2){grid-column:2;grid-row:1}
#marketplace-product-add-modal .marketplace-product-commercial-grid>label:nth-child(4){grid-column:3;grid-row:1}
#marketplace-product-add-modal .marketplace-product-commercial-grid>label:nth-child(3){grid-column:4;grid-row:1}
#marketplace-product-add-modal .marketplace-product-commercial-grid>label:nth-child(5){grid-column:1;grid-row:2}
#marketplace-product-add-modal .marketplace-product-commercial-grid>label:nth-child(6){grid-column:2;grid-row:2}
#marketplace-product-add-modal .marketplace-product-commercial-grid>label:nth-child(7){grid-column:3;grid-row:2}
#marketplace-product-add-modal .marketplace-product-commercial-grid>label:nth-child(8){grid-column:4;grid-row:2}
#marketplace-product-add-modal .marketplace-product-commercial-grid>label:nth-child(9){grid-column:1/3;grid-row:3}
#marketplace-product-add-modal .marketplace-product-commercial-grid>label:nth-child(10){grid-column:3/5;grid-row:3}
@media(max-width:900px){
#marketplace-product-add-modal .marketplace-product-panel[data-panel-index="0"]:not([hidden]){grid-template-columns:repeat(2,minmax(0,1fr))}
#marketplace-product-add-modal .marketplace-product-commercial-grid{grid-template-columns:repeat(2,minmax(0,1fr))!important}
#marketplace-product-add-modal .marketplace-product-commercial-grid>label:nth-child(1){grid-column:1;grid-row:1}
#marketplace-product-add-modal .marketplace-product-commercial-grid>label:nth-child(2){grid-column:2;grid-row:1}
#marketplace-product-add-modal .marketplace-product-commercial-grid>label:nth-child(4){grid-column:1;grid-row:2}
#marketplace-product-add-modal .marketplace-product-commercial-grid>label:nth-child(3){grid-column:2;grid-row:2}
#marketplace-product-add-modal .marketplace-product-commercial-grid>label:nth-child(5){grid-column:1;grid-row:3}
#marketplace-product-add-modal .marketplace-product-commercial-grid>label:nth-child(6){grid-column:2;grid-row:3}
#marketplace-product-add-modal .marketplace-product-commercial-grid>label:nth-child(7){grid-column:1;grid-row:4}
#marketplace-product-add-modal .marketplace-product-commercial-grid>label:nth-child(8){grid-column:2;grid-row:4}
#marketplace-product-add-modal .marketplace-product-commercial-grid>label:nth-child(9){grid-column:1;grid-row:5}
#marketplace-product-add-modal .marketplace-product-commercial-grid>label:nth-child(10){grid-column:2;grid-row:5}
}
@media(max-width:700px){
#marketplace-product-add-modal .marketplace-product-panel[data-panel-index="0"]:not([hidden]){grid-template-columns:minmax(0,1fr)}
#marketplace-product-add-modal .marketplace-product-attribute-grid{grid-template-columns:1fr!important}
#marketplace-product-add-modal .marketplace-product-commercial-grid{grid-template-columns:1fr!important}
#marketplace-product-add-modal .marketplace-product-commercial-grid>label{grid-column:1!important;grid-row:auto!important}
}


/* Match Edit Product overlay width to the exact Add Product dialog width. */
#marketplace-product-edit-modal .marketplace-product-add-card{width:min(800px,94vw)!important;max-width:800px!important;max-height:88vh;overflow-x:hidden;overflow-y:auto;box-sizing:border-box}

/* Final hidden-state rule overrides every panel layout declaration. */
#marketplace-product-add-modal .marketplace-product-panel[hidden]{display:none!important}

/* Edit Product mirrors the Add Product five-tab layout. */

.marketplace-product-attribute-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.marketplace-product-commercial-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;grid-column:1/-1;padding:14px;border:1px solid rgba(232,190,200,.18);border-radius:12px;background:rgba(255,255,255,.025)}.marketplace-product-commercial-grid label{display:flex;flex-direction:column;gap:6px;color:#e8dce1;font-size:12px}.marketplace-product-commercial-grid input,.marketplace-product-commercial-grid select{width:100%;box-sizing:border-box}.marketplace-product-row-view{position:relative;display:inline-block}.marketplace-product-row-view summary{list-style:none;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;padding:5px 13px;border:1px solid rgba(208,139,158,.38);border-radius:999px;background:rgba(125,45,67,.16);color:#f0c4cf;font:600 10px Ubuntu,sans-serif}.marketplace-product-row-view summary::-webkit-details-marker{display:none}.marketplace-product-row-view>div{position:absolute;z-index:20;right:0;top:calc(100% + 6px);width:280px;padding:12px;border:1px solid rgba(208,139,158,.35);border-radius:10px;background:#21171c;box-shadow:0 12px 30px #0008;white-space:normal;color:#f2e7eb;font-size:11px}.marketplace-product-row-view p{margin:6px 0;line-height:1.45}.marketplace-product-master-status{display:inline-block;padding:5px 9px;border-radius:6px;font-size:11px;font-weight:700;white-space:nowrap}.marketplace-product-master-status.status-active{background:#166534;color:#dcfce7}.marketplace-product-master-status.status-discontinued{background:#7f1d1d;color:#fee2e2}.marketplace-product-master-status.status-draft{background:#854d0e;color:#fef3c7}.marketplace-products-table{width:100%!important;min-width:0!important;max-width:100%!important;table-layout:fixed!important}
.marketplace-products-table th:nth-child(1),.marketplace-products-table td:nth-child(1){width:3%;padding-left:3px!important;padding-right:3px!important}
.marketplace-products-table th:nth-child(2),.marketplace-products-table td:nth-child(2){width:13%}
.marketplace-products-table th:nth-child(3),.marketplace-products-table td:nth-child(3){width:12%}
.marketplace-products-table th:nth-child(4),.marketplace-products-table td:nth-child(4){width:14%}
.marketplace-products-table th:nth-child(5),.marketplace-products-table td:nth-child(5){width:6%}
.marketplace-products-table th:nth-child(6),.marketplace-products-table td:nth-child(6){width:10%}
.marketplace-products-table th:nth-child(7),.marketplace-products-table td:nth-child(7){width:18%}
.marketplace-products-table th:nth-child(8),.marketplace-products-table td:nth-child(8){width:10%}
.marketplace-products-table th:nth-child(9),.marketplace-products-table td:nth-child(9){width:7%}
.marketplace-products-table th:nth-child(10),.marketplace-products-table td:nth-child(10){width:12%}
.marketplace-products-table .marketplace-product-row-view summary{list-style:none;cursor:pointer}
.marketplace-products-table .marketplace-actions{display:flex;align-items:center;gap:6px;min-width:0}
.marketplace-products-table .marketplace-actions .btn{display:inline-flex;align-items:center;justify-content:center;padding:6px 11px;font-size:10px;text-decoration:none;white-space:nowrap}
.marketplace-products-table .marketplace-product-row-view>div{min-width:240px;max-width:min(320px,80vw);white-space:normal}.marketplace-products-table td small{display:block;white-space:normal;line-height:1.45;margin-top:3px}@media(max-width:700px){.marketplace-product-commercial-grid{grid-template-columns:1fr}}
.marketplace-product-tag-field{display:flex;flex-direction:column;gap:7px;min-width:0}
.marketplace-product-tag-field input[type=text]{width:100%}
.marketplace-product-tag-chips{display:flex;flex-wrap:wrap;gap:7px}
.marketplace-product-tag-chip{display:flex;align-items:center;gap:8px;padding:7px 9px;border:1px solid rgba(232,190,200,.2);border-radius:9px;background:rgba(126,34,53,.18);color:#f8eaf0;font-size:12px}
.marketplace-product-tag-chip button{border:0;background:transparent;color:#f3a5b5;cursor:pointer;font-size:15px;line-height:1}
.marketplace-product-tag-photo{display:block;max-width:190px;font-size:11px;color:#cdbdc2}
.marketplace-product-main-photos{display:flex;flex-direction:column;gap:7px}
.marketplace-product-main-photos small{color:#cdbdc2}
@media(max-width:700px){.marketplace-product-attribute-grid{grid-template-columns:1fr}}
/* Add Product: arrange related fieldsets in paired columns. */
#marketplace-product-edit-modal .marketplace-product-entry-row{display:grid!important;grid-template-columns:minmax(0,1fr) minmax(0,1fr)!important;align-items:start!important;gap:14px!important}
#marketplace-product-edit-modal .marketplace-product-panel{display:block!important;box-sizing:border-box;width:100%!important;max-width:100%!important;min-width:0!important;margin:0!important;border:0!important;border-radius:0!important;padding:0!important;background:transparent!important}
#marketplace-product-edit-modal .marketplace-product-row-actions{grid-column:1/-1}
#marketplace-product-edit-modal .marketplace-product-category-group>.marketplace-field-label{font:12px Ubuntu,sans-serif;color:#d7cbd0;line-height:normal}
#marketplace-product-edit-modal .marketplace-product-panel>.wide{width:100%;max-width:100%;box-sizing:border-box}
#marketplace-product-edit-modal .marketplace-product-attribute-grid{width:100%;grid-template-columns:repeat(2,minmax(0,1fr))}
#marketplace-product-edit-modal .marketplace-product-commercial-grid{width:100%;grid-template-columns:repeat(2,minmax(0,1fr));box-sizing:border-box}
#marketplace-product-edit-modal .marketplace-add-variation{margin-top:4px}
#marketplace-product-edit-modal .marketplace-product-tag-field{padding:10px;border:1px solid rgba(218,174,185,.12);border-radius:10px}

#marketplace-product-edit-modal .marketplace-product-tabs{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:6px;grid-column:1/-1;width:100%;padding:0 0 12px;border-bottom:1px solid rgba(218,174,185,.2)}
#marketplace-product-edit-modal .marketplace-product-tab{min-width:0;min-height:42px;border:1px solid transparent;border-radius:8px;padding:7px 5px;color:#fff;font:600 11px/1.25 Ubuntu,sans-serif;white-space:normal;text-align:center;cursor:pointer;overflow-wrap:anywhere}
#marketplace-product-edit-modal .marketplace-product-tab:nth-child(1){background:#713047;border-color:#a75c72}
#marketplace-product-edit-modal .marketplace-product-tab:nth-child(2){background:#315b56;border-color:#57877e}
#marketplace-product-edit-modal .marketplace-product-tab:nth-child(3){background:#70552b;border-color:#a98a50}
#marketplace-product-edit-modal .marketplace-product-tab:nth-child(4){background:#394d70;border-color:#607da9}
#marketplace-product-edit-modal .marketplace-product-tab:nth-child(5){background:#594276;border-color:#8b6aaa}
#marketplace-product-edit-modal .marketplace-product-tab[aria-selected="true"]{filter:brightness(1.25);outline:2px solid rgba(255,255,255,.8);outline-offset:1px;box-shadow:0 4px 14px #0003}
#marketplace-product-edit-modal .marketplace-product-panel[hidden]{display:none!important}
#marketplace-product-edit-modal .marketplace-product-panel:not([hidden]){grid-column:1/-1!important}
#marketplace-product-edit-modal .marketplace-product-modal-footer{display:flex;justify-content:flex-end;width:100%;padding-top:14px}
#marketplace-product-edit-modal .marketplace-product-modal-footer>div{display:flex;justify-content:flex-end;gap:8px}
@media(max-width:600px){#marketplace-product-edit-modal .marketplace-product-tabs{grid-template-columns:repeat(5,minmax(0,1fr));gap:3px}#marketplace-product-edit-modal .marketplace-product-tab{font-size:9px;padding:6px 2px;min-height:44px}}
@media(max-width:700px){#marketplace-product-edit-modal .marketplace-product-entry-row{grid-template-columns:minmax(0,1fr)!important}#marketplace-product-edit-modal .marketplace-product-row-actions{grid-column:1}#marketplace-product-edit-modal .marketplace-product-attribute-grid,#marketplace-product-edit-modal .marketplace-product-commercial-grid{grid-template-columns:1fr}}

/* Add Product fieldset field placement. */
#marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="0"]:not([hidden]){display:grid!important;grid-template-columns:repeat(3,minmax(0,1fr));align-content:start;gap:12px}
#marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="0"]>.marketplace-product-category-group,
#marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="0"]>label:nth-of-type(1),
#marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="0"]>label.wide{grid-column:1/-1}
#marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="0"]>label:nth-of-type(2),
#marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="0"]>label:nth-of-type(3),
#marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="0"]>label:nth-of-type(4){grid-column:auto}
#marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="0"] textarea[name="description[]"]{min-height:140px;height:140px;resize:vertical}
#marketplace-product-edit-modal .marketplace-product-attribute-grid{grid-template-columns:repeat(3,minmax(0,1fr))!important}
#marketplace-product-edit-modal .marketplace-product-tag-field[data-tag-type="type"]{order:3}
#marketplace-product-edit-modal .marketplace-product-tag-field[data-tag-type="storage"]{order:4}
#marketplace-product-edit-modal .marketplace-product-tag-field[data-tag-type="others"]{order:5}
#marketplace-product-edit-modal .marketplace-product-commercial-grid{grid-template-columns:repeat(4,minmax(0,1fr))!important}
#marketplace-product-edit-modal .marketplace-product-commercial-grid>label:nth-child(1){grid-column:1;grid-row:1}
#marketplace-product-edit-modal .marketplace-product-commercial-grid>label:nth-child(2){grid-column:2;grid-row:1}
#marketplace-product-edit-modal .marketplace-product-commercial-grid>label:nth-child(4){grid-column:3;grid-row:1}
#marketplace-product-edit-modal .marketplace-product-commercial-grid>label:nth-child(3){grid-column:4;grid-row:1}
#marketplace-product-edit-modal .marketplace-product-commercial-grid>label:nth-child(5){grid-column:1;grid-row:2}
#marketplace-product-edit-modal .marketplace-product-commercial-grid>label:nth-child(6){grid-column:2;grid-row:2}
#marketplace-product-edit-modal .marketplace-product-commercial-grid>label:nth-child(7){grid-column:3;grid-row:2}
#marketplace-product-edit-modal .marketplace-product-commercial-grid>label:nth-child(8){grid-column:4;grid-row:2}
#marketplace-product-edit-modal .marketplace-product-commercial-grid>label:nth-child(9){grid-column:1/3;grid-row:3}
#marketplace-product-edit-modal .marketplace-product-commercial-grid>label:nth-child(10){grid-column:3/5;grid-row:3}
@media(max-width:900px){
#marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="0"]:not([hidden]){grid-template-columns:repeat(2,minmax(0,1fr))}
#marketplace-product-edit-modal .marketplace-product-commercial-grid{grid-template-columns:repeat(2,minmax(0,1fr))!important}
#marketplace-product-edit-modal .marketplace-product-commercial-grid>label:nth-child(1){grid-column:1;grid-row:1}
#marketplace-product-edit-modal .marketplace-product-commercial-grid>label:nth-child(2){grid-column:2;grid-row:1}
#marketplace-product-edit-modal .marketplace-product-commercial-grid>label:nth-child(4){grid-column:1;grid-row:2}
#marketplace-product-edit-modal .marketplace-product-commercial-grid>label:nth-child(3){grid-column:2;grid-row:2}
#marketplace-product-edit-modal .marketplace-product-commercial-grid>label:nth-child(5){grid-column:1;grid-row:3}
#marketplace-product-edit-modal .marketplace-product-commercial-grid>label:nth-child(6){grid-column:2;grid-row:3}
#marketplace-product-edit-modal .marketplace-product-commercial-grid>label:nth-child(7){grid-column:1;grid-row:4}
#marketplace-product-edit-modal .marketplace-product-commercial-grid>label:nth-child(8){grid-column:2;grid-row:4}
#marketplace-product-edit-modal .marketplace-product-commercial-grid>label:nth-child(9){grid-column:1;grid-row:5}
#marketplace-product-edit-modal .marketplace-product-commercial-grid>label:nth-child(10){grid-column:2;grid-row:5}
}
@media(max-width:700px){
#marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="0"]:not([hidden]){grid-template-columns:minmax(0,1fr)}
#marketplace-product-edit-modal .marketplace-product-attribute-grid{grid-template-columns:1fr!important}
#marketplace-product-edit-modal .marketplace-product-commercial-grid{grid-template-columns:1fr!important}
#marketplace-product-edit-modal .marketplace-product-commercial-grid>label{grid-column:1!important;grid-row:auto!important}
}


/* Explicit layouts for every non-details Edit Product tab. */
#marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="2"]:not([hidden]),
#marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="3"]:not([hidden]),
#marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="4"]:not([hidden]){
 display:block!important;
 grid-column:1/-1!important;
 visibility:visible!important;
 opacity:1!important;
}
#marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="2"]:not([hidden])>.wide,
#marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="3"]:not([hidden])>.wide{
 display:grid!important;
 grid-template-columns:repeat(3,minmax(0,1fr))!important;
 align-items:start;
 gap:12px!important;
 width:100%!important;
 min-width:0!important;
}
#marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="2"]:not([hidden]) .marketplace-product-commercial-grid,
#marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="3"]:not([hidden]) .marketplace-product-commercial-grid{
 display:grid!important;
 grid-template-columns:repeat(3,minmax(0,1fr))!important;
 width:100%!important;
 min-width:0!important;
}
#marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="4"]:not([hidden]) .marketplace-product-edit-main-photos{
 display:grid!important;
 grid-template-columns:minmax(0,1fr)!important;
 gap:16px!important;
 width:100%!important;
 min-width:0!important;
}
#marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="4"]:not([hidden]) .marketplace-edit-current-photos,
#marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="4"]:not([hidden]) .marketplace-edit-new-photos{
 display:grid!important;
 visibility:visible!important;
}
@media(max-width:900px){
 #marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="2"]:not([hidden])>.wide,
 #marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="3"]:not([hidden])>.wide,
 #marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="2"]:not([hidden]) .marketplace-product-commercial-grid,
 #marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="3"]:not([hidden]) .marketplace-product-commercial-grid{grid-template-columns:repeat(2,minmax(0,1fr))!important}
}
@media(max-width:700px){
 #marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="2"]:not([hidden])>.wide,
 #marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="3"]:not([hidden])>.wide,
 #marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="2"]:not([hidden]) .marketplace-product-commercial-grid,
 #marketplace-product-edit-modal .marketplace-product-panel[data-panel-index="3"]:not([hidden]) .marketplace-product-commercial-grid{grid-template-columns:minmax(0,1fr)!important}
}
/* Final hidden-state rule overrides every panel layout declaration. */
#marketplace-product-edit-modal .marketplace-product-panel[hidden]{display:none!important}

</style>
<div class="account-status-modal marketplace-category-modal" id="marketplace-product-add-modal" hidden>
<div class="account-status-modal-card marketplace-product-add-card" role="dialog" aria-modal="true" aria-labelledby="marketplace-product-add-title">
<h2 id="marketplace-product-add-title">Add Product</h2>
<form id="marketplace-product-add-form" method="post" enctype="multipart/form-data" action="admin.php?section=marketplace&amp;marketplace_tab=products">
<input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="marketplace_save_product">
<div id="marketplace-product-entry-rows"><div class="marketplace-product-entry-row" data-row-index="0">
<div class="marketplace-product-panel" data-panel-index="0">
<div class="wide marketplace-product-category-group"><span class="marketplace-field-label">Category *</span><div class="marketplace-product-category-selects"><select name="category_id[]" class="marketplace-product-category" aria-label="Select Category" required><option value="">Select Category</option><?php foreach($marketplaceCategories as $category): if(empty($category['parent_id'])): ?><option value="<?=(int)$category['id']?>" <?=((int)($marketplaceProductInputRows[0]['category_id']??0)===(int)$category['id'])?'selected':''?>><?=e($category['name'])?></option><?php endif; endforeach; ?></select><select name="subcategory_id[]" class="marketplace-product-subcategory" aria-label="Select Subcategory" disabled><option value="">Select category first</option><?php foreach($marketplaceCategories as $subcategory): if(!empty($subcategory['parent_id'])): ?><option value="<?=(int)$subcategory['id']?>" data-parent-id="<?=(int)$subcategory['parent_id']?>"><?=e($subcategory['name'])?></option><?php endif; endforeach; ?></select></div></div>
<?php if (!$isMarketplaceAdmin): ?><label>Seller Account *<select name="seller_account_id[]" class="marketplace-product-seller-account" required><option value="">Select Approved Seller</option><?php foreach($marketplaceActiveSellers as $sellerOption): $sellerOwnerName=trim(implode(' ',array_filter([(string)($sellerOption['registered_first_name']??''),(string)($sellerOption['registered_middle_name']??''),(string)($sellerOption['registered_last_name']??''),(string)($sellerOption['registered_suffix']??'')],static fn($part)=>trim($part)!==''))); ?><option value="<?=(int)$sellerOption['id']?>"><?php echo e((string)$sellerOption['business_name'].($sellerOwnerName!=='' ? ' — ' . $sellerOwnerName : '')); ?></option><?php endforeach; ?></select></label><?php endif; ?>
<label>Product Name *<input name="product_name[]" maxlength="220" required value="<?=e((string)($marketplaceProductInputRows[0]['product_name']??''))?>"></label>
<label>Brand *<input name="brand[]" maxlength="140" required value="<?=e((string)($marketplaceProductInputRows[0]['brand']??''))?>"></label>
<label>Model<input name="model[]" maxlength="140" value="<?=e((string)($marketplaceProductInputRows[0]['model']??''))?>"></label><label>UOM<select name="uom[]"><option value="">Select UOM</option><?php foreach($marketplaceUoms as $uomOption): ?><option value="<?=e($uomOption)?>"><?=e($uomOption)?></option><?php endforeach; ?></select></label>
<label class="wide">Description<textarea name="description[]"><?=e((string)($marketplaceProductInputRows[0]['description']??''))?></textarea></label></div>
<div class="marketplace-product-panel" data-panel-index="1">
 <div class="marketplace-exact-variations"><p class="muted">Each row represents one exact variation. Choose applicable attributes only; no automatic combinations are generated. Upload one photo for each completed variation.</p>
  <div class="marketplace-exact-variation-rows" data-variation-rows><div class="marketplace-exact-variation-row" data-variation-row>
   <label>Color<select data-variation-attribute="color"><option value="">Select Color</option><option value="Black">Black</option><option value="White">White</option><option value="Gray">Gray</option><option value="Grey">Grey</option><option value="Silver">Silver</option><option value="Charcoal">Charcoal</option><option value="Slate">Slate</option><option value="Graphite">Graphite</option><option value="Ash">Ash</option><option value="Jet Black">Jet Black</option><option value="Midnight Black">Midnight Black</option><option value="Onyx">Onyx</option><option value="Obsidian">Obsidian</option><option value="Ivory">Ivory</option><option value="Cream">Cream</option><option value="Beige">Beige</option><option value="Tan">Tan</option><option value="Taupe">Taupe</option><option value="Brown">Brown</option><option value="Chocolate">Chocolate</option><option value="Coffee">Coffee</option><option value="Mocha">Mocha</option><option value="Caramel">Caramel</option><option value="Camel">Camel</option><option value="Khaki">Khaki</option><option value="Sand">Sand</option><option value="Champagne">Champagne</option><option value="Gold">Gold</option><option value="Rose Gold">Rose Gold</option><option value="Bronze">Bronze</option><option value="Copper">Copper</option><option value="Red">Red</option><option value="Crimson">Crimson</option><option value="Scarlet">Scarlet</option><option value="Burgundy">Burgundy</option><option value="Maroon">Maroon</option><option value="Wine">Wine</option><option value="Ruby">Ruby</option><option value="Cherry">Cherry</option><option value="Coral">Coral</option><option value="Salmon">Salmon</option><option value="Pink">Pink</option><option value="Hot Pink">Hot Pink</option><option value="Rose">Rose</option><option value="Blush">Blush</option><option value="Dusty Rose">Dusty Rose</option><option value="Magenta">Magenta</option><option value="Fuchsia">Fuchsia</option><option value="Purple">Purple</option><option value="Violet">Violet</option><option value="Lavender">Lavender</option><option value="Lilac">Lilac</option><option value="Mauve">Mauve</option><option value="Plum">Plum</option><option value="Indigo">Indigo</option><option value="Navy">Navy</option><option value="Midnight Blue">Midnight Blue</option><option value="Royal Blue">Royal Blue</option><option value="Cobalt Blue">Cobalt Blue</option><option value="Sapphire">Sapphire</option><option value="Sky Blue">Sky Blue</option><option value="Baby Blue">Baby Blue</option><option value="Powder Blue">Powder Blue</option><option value="Denim Blue">Denim Blue</option><option value="Steel Blue">Steel Blue</option><option value="Teal">Teal</option><option value="Turquoise">Turquoise</option><option value="Aqua">Aqua</option><option value="Cyan">Cyan</option><option value="Mint">Mint</option><option value="Seafoam">Seafoam</option><option value="Emerald">Emerald</option><option value="Forest Green">Forest Green</option><option value="Olive">Olive</option><option value="Lime">Lime</option><option value="Neon Green">Neon Green</option><option value="Sage">Sage</option><option value="Moss Green">Moss Green</option><option value="Jade">Jade</option><option value="Kelly Green">Kelly Green</option><option value="Pine Green">Pine Green</option><option value="Hunter Green">Hunter Green</option><option value="Yellow">Yellow</option><option value="Lemon">Lemon</option><option value="Mustard">Mustard</option><option value="Amber">Amber</option><option value="Honey">Honey</option><option value="Ochre">Ochre</option><option value="Orange">Orange</option><option value="Burnt Orange">Burnt Orange</option><option value="Tangerine">Tangerine</option><option value="Peach">Peach</option><option value="Apricot">Apricot</option><option value="Rust">Rust</option><option value="Terracotta">Terracotta</option><option value="Pumpkin">Pumpkin</option><option value="Cream Yellow">Cream Yellow</option><option value="White Gold">White Gold</option><option value="Pearl">Pearl</option><option value="Clear">Clear</option><option value="Transparent">Transparent</option><option value="Multicolor">Multicolor</option><option value="Rainbow">Rainbow</option><option value="Patterned">Patterned</option><option value="Other">Other</option></select></label>
   <label>Size<select data-variation-attribute="size"><option value="">Select Clothing Size</option><option value="XXS (EU 40–42 / US 0–2 / Asian S)">XXS (EU 40–42 / US 0–2 / Asian S)</option><option value="XS (EU 42–44 / US 2–4 / Asian M)">XS (EU 42–44 / US 2–4 / Asian M)</option><option value="S (EU 44–46 / US 4–6 / Asian L)">S (EU 44–46 / US 4–6 / Asian L)</option><option value="M (EU 46–48 / US 6–8 / Asian XL)">M (EU 46–48 / US 6–8 / Asian XL)</option><option value="L (EU 48–50 / US 8–10 / Asian 2XL)">L (EU 48–50 / US 8–10 / Asian 2XL)</option><option value="XL (EU 50–52 / US 10–12 / Asian 3XL)">XL (EU 50–52 / US 10–12 / Asian 3XL)</option><option value="2XL (EU 52–54 / US 12–14 / Asian 4XL)">2XL (EU 52–54 / US 12–14 / Asian 4XL)</option><option value="3XL (EU 54–56 / US 14–16 / Asian 5XL)">3XL (EU 54–56 / US 14–16 / Asian 5XL)</option><option value="4XL (EU 56–58 / US 16–18 / Asian 6XL)">4XL (EU 56–58 / US 16–18 / Asian 6XL)</option><option value="5XL (EU 58–60 / US 18–20 / Asian 7XL)">5XL (EU 58–60 / US 18–20 / Asian 7XL)</option><option value="6XL (EU 60–62 / US 20–22 / Asian 8XL)">6XL (EU 60–62 / US 20–22 / Asian 8XL)</option><option value="EU 34 (US 0 / Asian 1)">EU 34 (US 0 / Asian 1)</option><option value="EU 36 (US 2–3 / Asian 2)">EU 36 (US 2–3 / Asian 2)</option><option value="EU 38 (US 4–5 / Asian 3)">EU 38 (US 4–5 / Asian 3)</option><option value="EU 40 (US 6–7 / Asian 4)">EU 40 (US 6–7 / Asian 4)</option><option value="EU 42 (US 8–9 / Asian 5)">EU 42 (US 8–9 / Asian 5)</option><option value="EU 44 (US 10–11 / Asian 6)">EU 44 (US 10–11 / Asian 6)</option><option value="EU 46 (US 12–13 / Asian 7)">EU 46 (US 12–13 / Asian 7)</option><option value="EU 48 (US 14–15 / Asian 8)">EU 48 (US 14–15 / Asian 8)</option><option value="EU 50 (US 16–17 / Asian 9)">EU 50 (US 16–17 / Asian 9)</option><option value="EU 52 (US 18–19 / Asian 10)">EU 52 (US 18–19 / Asian 10)</option><option value="EU 54 (US 20–21 / Asian 11)">EU 54 (US 20–21 / Asian 11)</option><option value="EU 56 (US 22–23 / Asian 12)">EU 56 (US 22–23 / Asian 12)</option><option value="EU 58 (US 24–25 / Asian 13)">EU 58 (US 24–25 / Asian 13)</option><option value="EU 60 (US 26–27 / Asian 14)">EU 60 (US 26–27 / Asian 14)</option><option value="EU 62 (US 28–29 / Asian 15)">EU 62 (US 28–29 / Asian 15)</option><option value="EU 64 (US 30–31 / Asian 16)">EU 64 (US 30–31 / Asian 16)</option><option value="One Size (OS)">One Size (OS)</option><option value="One Size Fits Most (OSFM)">One Size Fits Most (OSFM)</option><option value="Petite XS">Petite XS</option><option value="Petite S">Petite S</option><option value="Petite M">Petite M</option><option value="Petite L">Petite L</option><option value="Petite XL">Petite XL</option><option value="Tall S">Tall S</option><option value="Tall M">Tall M</option><option value="Tall L">Tall L</option><option value="Tall XL">Tall XL</option><option value="Plus 1X">Plus 1X</option><option value="Plus 2X">Plus 2X</option><option value="Plus 3X">Plus 3X</option><option value="Plus 4X">Plus 4X</option><option value="Custom / Other">Custom / Other</option></select></label>
   <label>Storage<select data-variation-attribute="storage"><option value="">Select Storage</option><option value="1 GB">1 GB</option><option value="2 GB">2 GB</option><option value="4 GB">4 GB</option><option value="8 GB">8 GB</option><option value="16 GB">16 GB</option><option value="32 GB">32 GB</option><option value="64 GB">64 GB</option><option value="128 GB">128 GB</option><option value="256 GB">256 GB</option><option value="512 GB">512 GB</option><option value="1 TB">1 TB</option><option value="2 TB">2 TB</option><option value="4 TB">4 TB</option><option value="8 TB">8 TB</option><option value="16 TB">16 TB</option><option value="Other / Custom">Other / Custom</option></select></label>
   <label>Type<input type="text" data-variation-attribute="type" placeholder="e.g. Wireless"></label>
   <div class="marketplace-variation-dimensions" data-variation-dimensions><strong>Dimensions</strong>
    <label>Length (L)<span class="marketplace-dimension-control"><input type="number" min="0" step="any" data-variation-attribute="length" placeholder="Length"><select data-variation-attribute="length_unit" aria-label="Length unit"><option value="cm">cm</option><option value="mm">mm</option><option value="cm">cm</option><option value="m">m</option><option value="inch">inch</option><option value="foot">foot</option><option value="yard">yard</option></select></span></label>
    <label>Width (W)<span class="marketplace-dimension-control"><input type="number" min="0" step="any" data-variation-attribute="width" placeholder="Width"><select data-variation-attribute="width_unit" aria-label="Width unit"><option value="cm">cm</option><option value="mm">mm</option><option value="cm">cm</option><option value="m">m</option><option value="inch">inch</option><option value="foot">foot</option><option value="yard">yard</option></select></span></label>
    <label>Height (H)<span class="marketplace-dimension-control"><input type="number" min="0" step="any" data-variation-attribute="height" placeholder="Height"><select data-variation-attribute="height_unit" aria-label="Height unit"><option value="cm">cm</option><option value="mm">mm</option><option value="cm">cm</option><option value="m">m</option><option value="inch">inch</option><option value="foot">foot</option><option value="yard">yard</option></select></span></label>
    <label>Diameter (Ø)<span class="marketplace-dimension-control"><input type="number" min="0" step="any" data-variation-attribute="diameter" placeholder="Diameter"><select data-variation-attribute="diameter_unit" aria-label="Diameter unit"><option value="cm">cm</option><option value="mm">mm</option><option value="cm">cm</option><option value="m">m</option><option value="inch">inch</option><option value="foot">foot</option><option value="yard">yard</option></select></span></label>
   </div>
   <label>Others<input type="text" data-variation-attribute="others" placeholder="Other attribute"></label>
   <label class="variation-photo-field">Variation Photo *<input type="file" data-variation-photo accept=".jpg,.jpeg,.webp,.png,.avif,image/jpeg,image/png,image/webp,image/avif"></label>
   <button type="button" class="btn light marketplace-add-exact-variation">Add Row</button>
  </div></div>
 </div>
</div>
<div class="marketplace-product-panel" data-panel-index="2"><div class="wide marketplace-product-commercial-grid"><label>Retail Price (₱) *<input class="marketplace-price-input" name="retail_price[]" type="text" inputmode="decimal" data-format="currency" autocomplete="off" required></label><label>Value-Added Tax (%)<input class="marketplace-rate-input" name="vat_rate[]" type="text" inputmode="decimal" data-format="rate" autocomplete="off"></label><label>Withholding Tax (%)<input class="marketplace-rate-input" name="withholding_tax_rate[]" type="text" inputmode="decimal" data-format="rate" autocomplete="off"></label><label>Percentage Tax (%)<input class="marketplace-rate-input" name="percentage_tax_rate[]" type="text" inputmode="decimal" data-format="rate" autocomplete="off"></label><label>Income Tax (%)<input class="marketplace-rate-input" name="income_tax_rate[]" type="text" inputmode="decimal" data-format="rate" autocomplete="off"></label><label>Other Tax (%)<input class="marketplace-rate-input" name="other_tax_rate[]" type="text" inputmode="decimal" data-format="rate" autocomplete="off"></label><label>Discount<select name="discount_type[]" class="marketplace-discount-type"><option value="none">No Discount</option><option value="percent">Percentage (%)</option><option value="fixed">Fixed Peso (₱)</option></select></label><label>Discount Value<input class="marketplace-discount-value" name="discount_value[]" type="text" inputmode="decimal" data-format="rate" autocomplete="off"></label><label>Selling Price (₱) *<input class="marketplace-add-selling-price" type="text" value="" readonly required aria-readonly="true" tabindex="-1" style="background:#eeeeee!important;color:#666!important;cursor:not-allowed"></label><label>Status *<select name="product_status[]" required><option>Active</option><option>Discontinued</option><option>Draft</option></select></label></div>
</div>
<div class="marketplace-product-panel" data-panel-index="3"><div class="wide marketplace-product-commercial-grid"><label>Weight<input name="weight[]" type="number" min="0" step="0.001"></label><label>Weight Measurement<select name="weight_unit[]"><option value="">Select unit</option><?php foreach($marketplaceWeightUnits as $unitOption): ?><option value="<?=e($unitOption)?>"><?=e($unitOption)?></option><?php endforeach; ?></select></label><label>Length<input name="length[]" type="number" min="0" step="0.001"></label><label>Width<input name="width[]" type="number" min="0" step="0.001"></label><label>Dimension Measurement<select name="dimension_unit[]"><option value="">Select unit</option><?php foreach($marketplaceDimensionUnits as $unitOption): ?><option value="<?=e($unitOption)?>"><?=e($unitOption)?></option><?php endforeach; ?></select></label></div>
</div><input type="hidden" name="product_tags[]" class="marketplace-product-tags-json" value="{&quot;colors&quot;:[],&quot;sizes&quot;:[],&quot;storage&quot;:[],&quot;type&quot;:[],&quot;others&quot;:[]}">
<div class="marketplace-product-panel" data-panel-index="4"><div class="wide marketplace-product-main-photos"><label>Upload Main Photos *<input type="file" name="product_photos[0][]" class="marketplace-product-main-photo-input" accept=".jpg,.jpeg,.webp,.png,.avif,image/jpeg,image/png,image/webp,image/avif" multiple required></label><small>Required: upload 1 to 5 main photos. JPG, JPEG, WEBP, PNG or AVIF; each file under 5 MB.</small><small class="marketplace-product-main-photo-names">No photos selected.</small></div>
</div>
</div></div>
<div class="marketplace-product-modal-footer"><div><button type="button" class="btn light" id="marketplace-product-add-cancel" onclick="const a=document.getElementById('marketplace-product-add-modal');if(a){a.hidden=true;a.style.display='none';}">Cancel</button> <button type="submit" class="btn">Add</button></div></div>
</form></div></div>
<script>
/* Independent Add Product modal controller. */
(function(){
 const openButton=document.getElementById('marketplace-product-add-open');
 const modal=document.getElementById('marketplace-product-add-modal');
 const editModal=document.getElementById('marketplace-product-edit-modal');
 const form=document.getElementById('marketplace-product-add-form');
 const rows=document.getElementById('marketplace-product-entry-rows');
 if(!openButton||!modal||!form)return;
 const initialRow=rows?.querySelector('.marketplace-product-entry-row')?.cloneNode(true)||null;
 const show=()=>{
  if(editModal){editModal.hidden=true;editModal.style.setProperty('display','none','important');}
  if(rows&&initialRow)rows.replaceChildren(initialRow.cloneNode(true));
  form.reset();
  form.querySelectorAll('input[type="file"]').forEach(input=>{input.value='';});
  form.querySelectorAll('.marketplace-product-tag-input').forEach(input=>{input.dataset.values='[]';});
  modal.hidden=false;modal.removeAttribute('aria-hidden');
  modal.style.setProperty('display','flex','important');
  if(modal.parentElement!==document.body)document.body.appendChild(modal);
  modal.querySelector('[name="product_name[]"]')?.focus();
 };
 const hide=()=>{modal.hidden=true;modal.setAttribute('aria-hidden','true');modal.style.setProperty('display','none','important');};
 openButton.addEventListener('click',event=>{event.preventDefault();show();},true);
 document.getElementById('marketplace-product-add-cancel')?.addEventListener('click',event=>{event.preventDefault();hide();},true);
 document.addEventListener('keydown',event=>{if(event.key==='Escape'&&!modal.hidden)hide();});
})();
</script>
<?php if($marketplaceDuplicateProduct): ?>
<div class="marketplace-category-delete-success-overlay" id="marketplace-product-duplicate-modal">
 <section class="marketplace-category-delete-success-card" role="dialog" aria-modal="true" aria-labelledby="marketplace-product-duplicate-title">
  <h2 id="marketplace-product-duplicate-title">Duplicate Product</h2>
  <p>The product you are about to add already exist in the database. Please create a new one.</p>
  <button class="marketplace-category-delete-success-ok" type="button" id="marketplace-product-duplicate-close">OK</button>
 </section>
</div>
<?php endif; ?>
<?php if($marketplaceCreatedProducts !== null): ?>
<div class="marketplace-category-delete-success-overlay" id="marketplace-product-created-modal">
 <section class="marketplace-category-delete-success-card marketplace-product-created-card" role="dialog" aria-modal="true" aria-labelledby="marketplace-product-created-title">
  <div class="marketplace-category-delete-success-mark" aria-hidden="true">✓</div>
  <h2 id="marketplace-product-created-title">Add Product Successful</h2>
  <p>You have successfully added a new product.</p>
  <?php if(count($marketplaceCreatedProducts)===1): $created=$marketplaceCreatedProducts[0]; ?>
   <div class="marketplace-product-created-details">
    <p>Product Name: <strong class="marketplace-product-name-highlight"><?=e($created['name'])?></strong></p>
    <p>Product Code: <strong class="marketplace-product-id-highlight"><?=e($created['code'])?></strong></p>
    <p>Barcode: <strong class="marketplace-product-id-highlight"><?=e($created['barcode'])?></strong></p>
    <svg class="marketplace-generated-barcode" data-barcode-value="<?=e($created['barcode'])?>" role="img" aria-label="Barcode for <?=e($created['name'])?>"></svg>
    <p>Brand/Model: <strong class="marketplace-product-brand-model-highlight"><?=e((string)$created['brand'])?></strong> / <strong class="marketplace-product-brand-model-highlight"><?=e((string)($created['model'] !== '' ? $created['model'] : '—'))?></strong></p>
   </div>
  <?php else: ?>
   <p>The following products have been successfully added.</p>
   <ul class="marketplace-product-created-list"><?php foreach($marketplaceCreatedProducts as $created): ?><li><strong class="marketplace-product-name-highlight"><?=e($created['name'])?></strong> · Product Code: <strong class="marketplace-product-id-highlight"><?=e($created['code'])?></strong> · Barcode: <strong class="marketplace-product-id-highlight"><?=e($created['barcode'])?></strong><svg class="marketplace-generated-barcode" data-barcode-value="<?=e($created['barcode'])?>" role="img" aria-label="Barcode for <?=e($created['name'])?>"></svg> · <strong class="marketplace-product-brand-model-highlight"><?=e((string)$created['brand'])?> / <?=e((string)($created['model'] !== '' ? $created['model'] : '—'))?></strong></li><?php endforeach; ?></ul>
  <?php endif; ?>
  <button class="marketplace-category-delete-success-ok" type="button" id="marketplace-product-created-close">OK</button>
 </section>
</div>
<?php endif; ?>
<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
<style>.marketplace-generated-barcode{display:block;width:min(100%,420px);height:92px;margin:10px auto 16px;background:#fff;padding:8px;box-sizing:border-box}.marketplace-product-created-list .marketplace-generated-barcode{max-width:260px;height:65px;margin:6px 0}.marketplace-product-code-barcode-cell{min-width:190px}.marketplace-product-barcode-value{display:block;margin-top:5px;color:#666;font-size:10px}.marketplace-barcode-sticker{display:inline-flex;flex-direction:column;align-items:center;justify-content:center;gap:0;width:auto;max-width:100%;margin:6px 0 2px;padding:0;box-sizing:border-box;border:0;border-radius:0;background:transparent;box-shadow:none}.marketplace-barcode-sticker-caption{display:none}.marketplace-master-catalog-barcode{display:block;width:100%;max-width:190px;height:48px;margin:0;padding:0;background:transparent}.marketplace-product-view-barcode-sticker{display:flex;width:142px;max-width:100%;margin:8px auto 2px;padding:3px 4px;justify-content:center;box-sizing:border-box;background:#fff}.marketplace-product-view-barcode{display:block;width:100%;max-width:100%;height:38px;margin:0;padding:0;background:#fff}.marketplace-products-table .marketplace-product-taxes-discounts-cell small,.marketplace-products-table .marketplace-product-taxes-discounts-cell small strong{display:block;margin:0 0 3px;font-size:11px;font-weight:400;line-height:1.4;color:inherit}
/* Product Information view modal: five requested fieldsets and color hierarchy. */
.marketplace-product-view-card{width:min(700px,96vw)!important;max-width:700px!important;max-height:90vh;overflow:auto!important}
.marketplace-product-view-head h2{font-weight:800;color:#fff}
.marketplace-product-view-content{display:grid;grid-template-columns:minmax(0,1fr);grid-template-areas:"a" "b" "c" "d" "e";align-items:stretch;gap:14px}
.marketplace-product-view-section{min-width:0;margin:0;padding:13px;border:1px solid rgba(232,190,200,.2);border-radius:10px;background:rgba(255,255,255,.025)}
.marketplace-product-view-section legend{display:inline-block;padding:7px 12px;border-radius:7px;font-size:14px;font-weight:900;letter-spacing:.15px}
.marketplace-product-view-section.view-slot-a{background:rgba(125,190,235,.12);border-color:rgba(125,190,235,.32)}
.marketplace-product-view-section.view-slot-a legend{background:rgba(125,190,235,.88);color:#102b42}
.marketplace-product-view-section.view-slot-b{background:rgba(151,205,170,.12);border-color:rgba(151,205,170,.32)}
.marketplace-product-view-section.view-slot-b legend{background:rgba(151,205,170,.88);color:#173b27}
.marketplace-product-view-section.view-slot-c{background:rgba(235,190,132,.12);border-color:rgba(235,190,132,.32)}
.marketplace-product-view-section.view-slot-c legend{background:rgba(235,190,132,.9);color:#4a2d12}
.marketplace-product-view-section.view-slot-d{background:rgba(190,165,225,.12);border-color:rgba(190,165,225,.32)}
.marketplace-product-view-section.view-slot-d legend{background:rgba(190,165,225,.9);color:#35244d}
.marketplace-product-view-section.view-slot-e{background:rgba(225,165,185,.12);border-color:rgba(225,165,185,.32)}
.marketplace-product-view-section.view-slot-e legend{background:rgba(225,165,185,.9);color:#4b2433}
.marketplace-product-view-section.view-slot-a{grid-area:a}.marketplace-product-view-section.view-slot-b{grid-area:b}.marketplace-product-view-section.view-slot-c{grid-area:c}.marketplace-product-view-section.view-slot-d{grid-area:d}.marketplace-product-view-section.view-slot-e{grid-area:e}
.marketplace-product-view-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px 14px}
.marketplace-product-view-field{min-width:0;font-size:12px;overflow-wrap:anywhere}
.marketplace-product-view-field b{display:block;margin-bottom:3px;color:#fff;font-size:11px;font-weight:800}
.marketplace-product-view-field span{display:block;color:#f3d34a;font-weight:400;white-space:pre-wrap}
/* High-contrast, distinct label and value colors for every fieldset. */
 .marketplace-product-view-section.view-slot-a .marketplace-product-view-field b,.marketplace-product-view-section.view-slot-a .marketplace-product-view-variation-group>strong,.marketplace-product-view-section.view-slot-a .marketplace-product-view-photo-group>strong{color:#78caff}
 .marketplace-product-view-section.view-slot-a .marketplace-product-view-field span,.marketplace-product-view-section.view-slot-a .marketplace-product-view-variation-item,.marketplace-product-view-section.view-slot-a .marketplace-product-view-empty,.marketplace-product-view-section.view-slot-a .marketplace-product-view-variation-item small{color:#fff}
 .marketplace-product-view-section.view-slot-b .marketplace-product-view-field b,.marketplace-product-view-section.view-slot-b .marketplace-product-view-variation-group>strong,.marketplace-product-view-section.view-slot-b .marketplace-product-view-photo-group>strong{color:#83e6a2}
 .marketplace-product-view-section.view-slot-b .marketplace-product-view-field span,.marketplace-product-view-section.view-slot-b .marketplace-product-view-variation-item,.marketplace-product-view-section.view-slot-b .marketplace-product-view-empty,.marketplace-product-view-section.view-slot-b .marketplace-product-view-variation-item small{color:#fff}
 .marketplace-product-view-section.view-slot-c .marketplace-product-view-field b,.marketplace-product-view-section.view-slot-c .marketplace-product-view-variation-group>strong,.marketplace-product-view-section.view-slot-c .marketplace-product-view-photo-group>strong{color:#ffc477}
 .marketplace-product-view-section.view-slot-c .marketplace-product-view-field span,.marketplace-product-view-section.view-slot-c .marketplace-product-view-variation-item,.marketplace-product-view-section.view-slot-c .marketplace-product-view-empty,.marketplace-product-view-section.view-slot-c .marketplace-product-view-variation-item small{color:#fff}
 .marketplace-product-view-section.view-slot-d .marketplace-product-view-field b,.marketplace-product-view-section.view-slot-d .marketplace-product-view-variation-group>strong,.marketplace-product-view-section.view-slot-d .marketplace-product-view-photo-group>strong{color:#c9a5ff}
 .marketplace-product-view-section.view-slot-d .marketplace-product-view-field span,.marketplace-product-view-section.view-slot-d .marketplace-product-view-variation-item,.marketplace-product-view-section.view-slot-d .marketplace-product-view-empty,.marketplace-product-view-section.view-slot-d .marketplace-product-view-variation-item small{color:#fff}
 .marketplace-product-view-section.view-slot-e .marketplace-product-view-field b,.marketplace-product-view-section.view-slot-e .marketplace-product-view-variation-group>strong,.marketplace-product-view-section.view-slot-e .marketplace-product-view-photo-group>strong{color:#ff9fbd}
 .marketplace-product-view-section.view-slot-e .marketplace-product-view-field span,.marketplace-product-view-section.view-slot-e .marketplace-product-view-variation-item,.marketplace-product-view-section.view-slot-e .marketplace-product-view-empty,.marketplace-product-view-section.view-slot-e .marketplace-product-view-variation-item small{color:#fff}
 .marketplace-product-view-field b{font-size:12px!important;font-weight:800!important}
 .marketplace-product-view-field span{font-size:12px!important;line-height:1.55;color:#fff!important}
 .marketplace-product-view-variation-item{font-size:12px!important}
 .marketplace-product-view-variation-item small,.marketplace-product-view-empty{font-size:11px!important;color:#fff!important}
 .marketplace-product-view-variation-list{display:grid;grid-template-columns:1fr;gap:10px}
.marketplace-product-view-variation-group{display:grid;grid-template-columns:105px minmax(0,1fr);align-items:start;gap:8px;padding-bottom:9px;border-bottom:1px solid rgba(232,190,200,.1)}
.marketplace-product-view-variation-group:last-child{border-bottom:0;padding-bottom:0}
.marketplace-product-view-variation-group>strong,.marketplace-product-view-photo-group>strong{color:#fff;font-size:11px;font-weight:800}
.marketplace-product-view-variation-item{display:flex;align-items:center;flex-wrap:wrap;gap:8px;color:#f3d34a;font-size:11px;font-weight:400}
.marketplace-product-view-variation-item img{width:100px;height:100px;max-width:100%;object-fit:cover;border-radius:7px;border:1px solid rgba(232,190,200,.2)}
.marketplace-product-view-variation-group>img.marketplace-product-view-variation-photo{display:block!important;width:100px!important;height:100px!important;min-width:100px!important;max-width:100px!important;min-height:100px!important;max-height:100px!important;object-fit:cover!important;flex:0 0 100px!important;border-radius:7px;border:1px solid rgba(232,190,200,.2)}
.marketplace-product-view-variation-item small,.marketplace-product-view-empty{color:#f3d34a;font-size:10px}
.marketplace-product-view-photo-group+.marketplace-product-view-photo-group{margin-top:14px}
.marketplace-product-view-photos{display:flex;flex-wrap:wrap;gap:10px;margin-top:8px}
.marketplace-product-view-photo{width:112px}.marketplace-product-view-photo img{display:block;width:112px;height:100px;object-fit:cover;border-radius:7px}
.marketplace-product-view-photo small{display:block;margin-top:4px;color:#f3d34a;font-size:10px;overflow-wrap:anywhere}
.marketplace-product-view-actions{display:flex;justify-content:flex-end;margin-top:16px}
@media(max-width:700px){.marketplace-product-view-content{grid-template-columns:minmax(0,1fr);grid-template-areas:"a" "b" "c" "d" "e"}.marketplace-product-view-grid{grid-template-columns:1fr}.marketplace-product-view-variation-group{grid-template-columns:90px minmax(0,1fr)}}

/* Final inventory action control sizing and distinct action colors. */
.marketplace-inventory-actions{display:flex!important;align-items:center!important;justify-content:flex-start!important;gap:5px!important;flex-wrap:nowrap!important;min-width:0!important}
.marketplace-inventory-actions>a,
.marketplace-inventory-actions>form,
.marketplace-inventory-actions>form>button{
 flex:0 0 35px!important;width:35px!important;min-width:35px!important;max-width:35px!important;
 height:20px!important;min-height:20px!important;max-height:20px!important;
 box-sizing:border-box!important;padding:0!important;margin:0!important;
 display:inline-flex!important;align-items:center!important;justify-content:center!important;
 border-radius:4px!important;font-size:10px!important;line-height:1!important;font-weight:700!important;
 text-align:center!important;text-decoration:none!important;white-space:nowrap!important;
}
.marketplace-inventory-actions>form{display:flex!important;overflow:visible!important}
.marketplace-inventory-actions>form>input{display:none!important}
.marketplace-inventory-actions>a[href*="add_inventory_product"],
.marketplace-inventory-actions>form>button{background:#23864f!important;border:1px solid #23864f!important;color:#fff!important}
.marketplace-inventory-actions>a.marketplace-inventory-view-open{background:#fff!important;border:1px solid #d8d8d8!important;color:#242124!important}
.marketplace-inventory-actions>a[href*="edit_inventory"]{background:#c93645!important;border:1px solid #c93645!important;color:#fff!important}
#marketplace-inventory-edit-modal .marketplace-product-add-card{width:min(1050px,96vw)!important;max-width:1050px!important;box-sizing:border-box}
#marketplace-inventory-edit-modal .marketplace-inventory-product-summary{margin:0 0 16px;padding:10px 12px;border:1px solid rgba(225,185,55,.28);border-radius:9px;background:rgba(225,185,55,.07);color:var(--text);font-size:12px;line-height:1.6}
#marketplace-inventory-edit-modal .marketplace-inventory-product-summary strong{color:#f0c94a;font-weight:700}
#marketplace-inventory-edit-modal .marketplace-form{grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}
#marketplace-inventory-edit-modal .marketplace-form>label{display:flex!important;flex-direction:column!important;align-items:stretch!important;justify-content:flex-start!important;gap:6px!important;text-align:left!important;min-width:0}
#marketplace-inventory-edit-modal .marketplace-form>label>input,#marketplace-inventory-edit-modal .marketplace-form>label>select{display:block;width:100%;box-sizing:border-box;margin:0}
#marketplace-inventory-edit-modal .marketplace-form input[readonly]{background:#29252a!important;color:#d8d1d7!important;cursor:not-allowed}
#marketplace-inventory-edit-modal .marketplace-form>.wide{grid-column:1/-1}
#marketplace-inventory-edit-modal .marketplace-inventory-date-wrap{display:flex;align-items:center;gap:6px;position:relative}
/* Match the Add Inventory expiration-date field background exactly. */
#marketplace-inventory-edit-modal #marketplace-edit-expiration-date-display{background:#29252a!important;color:#d8d1d7!important;-webkit-text-fill-color:#d8d1d7!important;border:1px solid var(--line)!important;border-radius:8px!important;cursor:pointer!important;box-shadow:none!important}
#marketplace-inventory-edit-modal .marketplace-inventory-date-wrap>input[type="text"]{flex:1;min-width:0}
#marketplace-inventory-edit-modal .marketplace-inventory-date-trigger{width:38px;min-width:38px;height:38px;border:1px solid rgba(255,255,255,.18);border-radius:8px;background:rgba(255,255,255,.07);color:inherit;cursor:pointer}
#marketplace-inventory-edit-modal #marketplace-expiration-date-picker{position:absolute;width:1px;height:1px;opacity:0;pointer-events:none;right:0;bottom:0}
@media(max-width:850px){#marketplace-inventory-edit-modal .marketplace-form{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:520px){#marketplace-inventory-edit-modal .marketplace-form{grid-template-columns:1fr}}

/* Edit Inventory: keep the native date control invisible so only the formatted field and matching calendar button are shown. */
#marketplace-inventory-edit-modal .marketplace-inventory-date-wrap{display:flex!important;align-items:center!important;flex-direction:row!important;gap:6px!important;position:relative!important}
#marketplace-inventory-edit-modal .marketplace-inventory-date-wrap>input[type="text"]{display:block!important;flex:1 1 auto!important;min-width:0!important;width:auto!important;box-sizing:border-box!important}
#marketplace-inventory-edit-modal .marketplace-inventory-date-wrap>.marketplace-inventory-date-trigger{display:inline-flex!important;flex:0 0 38px!important;width:38px!important;min-width:38px!important;max-width:38px!important;height:38px!important;min-height:38px!important;max-height:38px!important;align-items:center!important;justify-content:center!important;box-sizing:border-box!important;border:1px solid rgba(255,255,255,.18)!important;border-radius:8px!important;background:rgba(255,255,255,.07)!important;color:inherit!important;cursor:pointer!important}
/* Force both visible Edit controls to use the same colors as Add Inventory. */
#marketplace-inventory-edit-modal #marketplace-edit-expiration-date-display{background:#29252a!important;color:#d8d1d7!important;-webkit-text-fill-color:#d8d1d7!important;border:1px solid var(--line)!important;border-radius:8px!important;box-shadow:none!important;cursor:pointer!important}
#marketplace-inventory-edit-modal #marketplace-edit-expiration-date-trigger{background:rgba(255,255,255,.07)!important;border:1px solid rgba(255,255,255,.18)!important;border-radius:8px!important;color:inherit!important;box-shadow:none!important}

#marketplace-inventory-edit-modal .marketplace-inventory-date-wrap>input[type="date"],#marketplace-inventory-edit-modal #marketplace-edit-expiration-date-picker{position:absolute!important;right:0!important;bottom:0!important;width:1px!important;min-width:1px!important;max-width:1px!important;height:1px!important;min-height:1px!important;max-height:1px!important;padding:0!important;margin:0!important;border:0!important;opacity:0!important;clip-path:inset(50%)!important;overflow:hidden!important;pointer-events:none!important}
/* Apply the requested expiration-date colors identically in Add and Edit Inventory. */
#marketplace-inventory-add-modal #marketplace-expiration-date-display,
#marketplace-inventory-edit-modal #marketplace-edit-expiration-date-display{
 background:#29252a!important;
 color:#d8d1d7!important;
 -webkit-text-fill-color:#d8d1d7!important;
 border:1px solid #4a444a!important;
 box-shadow:none!important;
}
#marketplace-inventory-add-modal #marketplace-expiration-date-trigger,
#marketplace-inventory-edit-modal #marketplace-edit-expiration-date-trigger{
 background:rgba(255,255,255,.07)!important;
 border:1px solid #4a444a!important;
 color:inherit!important;
 box-shadow:none!important;
}

/* Final authoritative sizing and colors for Stock Levels & Locations action buttons.
   The Add Stock form is layout-transparent so its button aligns with View and Edit. */
#marketplace-inventory-tbody .marketplace-inventory-actions{
 display:flex!important;align-items:center!important;justify-content:flex-start!important;
 flex-direction:row!important;flex-wrap:nowrap!important;gap:6px!important;
 width:max-content!important;min-width:0!important;
}
#marketplace-inventory-tbody .marketplace-inventory-actions>form.marketplace-add-stock-form{
 display:contents!important;margin:0!important;padding:0!important;border:0!important;
}
#marketplace-inventory-tbody .marketplace-inventory-actions>form.marketplace-add-stock-form>input{
 display:none!important;
}
#marketplace-inventory-tbody .marketplace-inventory-actions>a,
#marketplace-inventory-tbody .marketplace-inventory-actions>form.marketplace-add-stock-form>button{
 display:inline-flex!important;align-items:center!important;justify-content:center!important;
 flex:0 0 54px!important;width:54px!important;min-width:54px!important;max-width:54px!important;
 height:28px!important;min-height:28px!important;max-height:28px!important;
 box-sizing:border-box!important;margin:0!important;padding:0!important;
 border-radius:6px!important;font-family:Ubuntu,sans-serif!important;font-size:10px!important;
 font-weight:700!important;line-height:1!important;letter-spacing:0!important;
 text-align:center!important;text-decoration:none!important;white-space:nowrap!important;
 box-shadow:none!important;transform:none!important;cursor:pointer!important;
}
#marketplace-inventory-tbody .marketplace-inventory-actions>a[href*="add_inventory_product"],
#marketplace-inventory-tbody .marketplace-inventory-actions>form.marketplace-add-stock-form>button{
 background:#23864f!important;border:1px solid #23864f!important;color:#fff!important;
}
#marketplace-inventory-tbody .marketplace-inventory-actions>a.marketplace-inventory-view-open{
 background:#fff!important;border:1px solid #d8d8d8!important;color:#242124!important;
}
#marketplace-inventory-tbody .marketplace-inventory-actions>a[href*="edit_inventory"]{
 background:#c93645!important;border:1px solid #c93645!important;color:#fff!important;
}
#marketplace-inventory-tbody .marketplace-inventory-actions>a:hover,
#marketplace-inventory-tbody .marketplace-inventory-actions>form.marketplace-add-stock-form>button:hover{
 filter:brightness(1.08)!important;transform:none!important;
}

/* Keep Inventory row actions visible: the stock form remains a real inline-flex form. */
#marketplace-inventory-tbody .marketplace-inventory-actions{
 display:flex!important;flex-flow:row wrap!important;align-items:center!important;justify-content:flex-start!important;
 gap:6px!important;width:auto!important;max-width:100%!important;min-width:0!important;overflow:visible!important;
}
#marketplace-inventory-tbody .marketplace-inventory-actions>form.marketplace-add-stock-form{
 display:inline-flex!important;flex:0 0 auto!important;flex-flow:row nowrap!important;align-items:center!important;
 justify-content:flex-start!important;gap:5px!important;width:auto!important;max-width:100%!important;
 min-width:0!important;margin:0!important;padding:0!important;overflow:visible!important;visibility:visible!important;
}
#marketplace-inventory-tbody .marketplace-inventory-actions>form.marketplace-add-stock-form>input[type="hidden"]{display:none!important}
#marketplace-inventory-tbody .marketplace-inventory-actions>form.marketplace-add-stock-form>input[name="load_quantity"]{
 display:inline-block!important;visibility:visible!important;opacity:1!important;flex:0 0 54px!important;
 width:54px!important;min-width:54px!important;max-width:54px!important;height:28px!important;
 min-height:28px!important;max-height:28px!important;box-sizing:border-box!important;margin:0!important;padding:3px 5px!important;line-height:18px!important;
}
#marketplace-inventory-tbody .marketplace-inventory-actions>a,
#marketplace-inventory-tbody .marketplace-inventory-actions>form.marketplace-add-stock-form>button{
 display:inline-flex!important;visibility:visible!important;opacity:1!important;align-items:center!important;justify-content:center!important;
 flex:0 0 54px!important;width:54px!important;min-width:54px!important;max-width:54px!important;
 height:28px!important;min-height:28px!important;max-height:28px!important;box-sizing:border-box!important;
 margin:0!important;padding:0!important;border-radius:6px!important;font:700 10px Ubuntu,sans-serif!important;
 line-height:1!important;text-align:center!important;text-decoration:none!important;white-space:nowrap!important;
 box-shadow:none!important;transform:none!important;cursor:pointer!important;
}
#marketplace-inventory-tbody .marketplace-inventory-actions>a[href*="add_inventory_product"],
#marketplace-inventory-tbody .marketplace-inventory-actions>form.marketplace-add-stock-form>button{
 background:#23864f!important;border:1px solid #23864f!important;color:#fff!important;
}
#marketplace-inventory-tbody .marketplace-inventory-actions>a.marketplace-inventory-view-open{
 background:#fff!important;border:1px solid #d8d8d8!important;color:#242124!important;
}
#marketplace-inventory-tbody .marketplace-inventory-actions>a[href*="edit_inventory"]{
 background:#c93645!important;border:1px solid #c93645!important;color:#fff!important;
}

/* Stack Inventory Actions vertically: Add, View, then Edit. */
#marketplace-inventory-tbody .marketplace-inventory-actions{
 display:flex!important;
 flex-direction:column!important;
 flex-wrap:nowrap!important;
 align-items:flex-start!important;
 justify-content:flex-start!important;
 gap:6px!important;
 width:max-content!important;
 min-width:0!important;
 max-width:100%!important;
 overflow:visible!important;
}
#marketplace-inventory-tbody .marketplace-inventory-actions>form.marketplace-add-stock-form{
 order:1!important;
 display:inline-flex!important;
 flex-direction:row!important;
 flex-wrap:nowrap!important;
 align-items:center!important;
 gap:5px!important;
 width:auto!important;
 max-width:100%!important;
}
#marketplace-inventory-tbody .marketplace-inventory-actions>a[href*="add_inventory_product"]{
 order:1!important;
}
#marketplace-inventory-tbody .marketplace-inventory-actions>a.marketplace-inventory-view-open{
 order:2!important;
}
#marketplace-inventory-tbody .marketplace-inventory-actions>a[href*="edit_inventory"]{
 order:3!important;
}

/* Keep the Inventory table within its panel; scroll the table area rather than clipping its columns. */
.marketplace-inventory-table-wrap{
 display:block!important;
 width:100%!important;
 max-width:100%!important;
 min-width:0!important;
 overflow-x:auto!important;
 overflow-y:visible!important;
 box-sizing:border-box!important;
 -webkit-overflow-scrolling:touch;
}
.marketplace-inventory-table{
 width:1250px!important;
 min-width:1250px!important;
 max-width:none!important;
 table-layout:fixed!important;
}
.marketplace-inventory-table thead th:last-child,
.marketplace-inventory-table tbody#marketplace-inventory-tbody td:last-child{
 width:180px!important;
 min-width:180px!important;
 max-width:180px!important;
 box-sizing:border-box!important;
}
#marketplace-inventory-tbody .marketplace-inventory-actions{
 display:flex!important;
 flex-direction:column!important;
 align-items:flex-start!important;
 width:100%!important;
 min-width:0!important;
 max-width:100%!important;
}
#marketplace-inventory-tbody .marketplace-inventory-actions>form.marketplace-add-stock-form{
 display:inline-flex!important;
 flex-direction:column!important;
 flex-wrap:nowrap!important;
 align-items:flex-start!important;
 justify-content:flex-start!important;
 gap:5px!important;
 width:54px!important;
 min-width:54px!important;
 max-width:54px!important;
}

/* Match Stock Levels & Locations record typography and wrapping to My Inventory.
   Column headings retain their existing typography. */
.marketplace-inventory-table tbody td,
.marketplace-inventory-table tbody td *,
.marketplace-inventory-table tbody td small,
.marketplace-inventory-table tbody td strong,
.marketplace-inventory-table tbody td button{
 font-size:11px!important;
}
.marketplace-inventory-table tbody td{
 overflow-wrap:anywhere!important;
 word-break:normal!important;
 white-space:normal!important;
}
.marketplace-inventory-table tbody td small{
 white-space:normal!important;
}

/* The inline !important declarations on the five inventory header cells are
   intentional: they override the admin theme and responsive table typography. */
</style>
<script>
(()=>{
 document.querySelectorAll('.marketplace-generated-barcode').forEach(function(svg){if(window.JsBarcode){try{window.JsBarcode(svg,svg.dataset.barcodeValue,{format:'CODE128',displayValue:true,fontSize:12,height:54,margin:4,lineColor:'#111',background:'#fff'});}catch(error){svg.outerHTML='<p class="marketplace-barcode-fallback">'+svg.dataset.barcodeValue+'</p>';}}});
 const modal=document.getElementById('marketplace-product-add-modal'),form=document.getElementById('marketplace-product-add-form'),duplicateModal=document.getElementById('marketplace-product-duplicate-modal');
 form?.addEventListener('submit',event=>{for(const row of form.querySelectorAll('.marketplace-product-entry-row')){const main=row.querySelector('.marketplace-product-main-photo-input');const mainFiles=Array.from(main?.files||[]);if(mainFiles.length<1||mainFiles.length>5||mainFiles.some(file=>file.size>5*1024*1024)){event.preventDefault();alert('Upload 1 to 5 main photos per product. Each photo must be no larger than 5 MB.');return;}for(const photo of row.querySelectorAll('.marketplace-product-tag-photo')){if(!photo.files?.length||photo.files[0].size>5*1024*1024){event.preventDefault();alert('Each product variation needs one photo no larger than 5 MB.');return;}}}});
 if(duplicateModal&&modal)document.getElementById('marketplace-product-duplicate-close')?.addEventListener('click',()=>{duplicateModal.hidden=true;modal.hidden=false;form?.querySelector('input[name="product_name[]"]')?.focus();});
 const rows=document.getElementById('marketplace-product-entry-rows'),initialRowMarkup=rows?.querySelector('.marketplace-product-entry-row')?.outerHTML||'',tagTypes=['colors','sizes','storage','type','others'];

 const productTabNames=['Product Details','Product Variations','Pricing, Taxes & Discounts','Physical and Tracking Attributes','Photos'];
 const parseNumeric=value=>{const parsed=Number(String(value??'').replace(/[,%]/g,'').trim());return Number.isFinite(parsed)?parsed:0;};
 const formatGrouped=value=>{if(value==='')return '';const parts=value.split('.');parts[0]=(parts[0]||'0').replace(/\B(?=(\d{3})+(?!\d))/g,',');return parts.join('.');};
 const cleanNumericInput=(value,grouped)=>{let clean=String(value??'').replace(/,/g,'').replace(/[^0-9.]/g,'');if(clean==='')return '';const dot=clean.indexOf('.');if(dot!==-1)clean=clean.slice(0,dot+1)+clean.slice(dot+1).replace(/\\./g,'');let [whole='',fraction]=clean.split('.');whole=whole.replace(/^0+(?=\\d)/,'');if(whole==='')whole='0';if(fraction!==undefined)fraction=fraction.slice(0,2);return (grouped?formatGrouped(whole+(fraction!==undefined?'.'+fraction:'')):whole+(fraction!==undefined?'.'+fraction:''));};
 const formatTaxPercent=value=>{const clean=cleanNumericInput(String(value??'').replace(/%/g,''),false);return clean===''?'':clean+'%';};
 const formatFixed=(value,grouped)=>{if(value==='')return '';const amount=parseNumeric(value);return grouped?amount.toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2}):amount.toFixed(2);};
 const bindPricing=row=>{
  const panel=row.querySelector('.marketplace-product-panel[data-panel-index="2"]');if(!panel)return;
  const retail=panel.querySelector('[name="retail_price[]"]'),selling=panel.querySelector('.marketplace-add-selling-price'),discountType=panel.querySelector('[name="discount_type[]"]'),discountValue=panel.querySelector('[name="discount_value[]"]');
  const taxFields=['vat_rate[]','percentage_tax_rate[]','income_tax_rate[]','withholding_tax_rate[]','other_tax_rate[]'].map(name=>panel.querySelector('[name="'+name+'"]')).filter(Boolean);
  const formatField=field=>{if(taxFields.includes(field)||(field===discountValue&&discountType.value==='percent')){field.value=formatTaxPercent(field.value);return;}const grouped=field===retail||(field===discountValue&&discountType.value==='fixed');field.value=cleanNumericInput(field.value,grouped);};
  const recalculate=()=>{
   const rawRetail=retail.value.trim();if(!rawRetail){selling.value='';return;}
   const base=parseNumeric(rawRetail),taxRate=taxFields.reduce((sum,field)=>sum+parseNumeric(field.value)/100,0);
   const discount=parseNumeric(discountValue.value),taxed=base*(1+taxRate);
   const discountAmount=discountType.value==='percent'?taxed*(discount/100):(discountType.value==='fixed'?discount:0);
   selling.value=Math.max(0,taxed-discountAmount).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
  };
  [retail,...taxFields,discountValue].forEach(field=>{
   field.addEventListener('input',()=>{formatField(field);recalculate();});
   field.addEventListener('blur',()=>{field.value=(taxFields.includes(field)||(field===discountValue&&discountType.value==='percent'))?formatTaxPercent(field.value):formatFixed(field.value,field===retail||(field===discountValue&&discountType.value==='fixed'));recalculate();});
  });
  discountType.addEventListener('change',()=>{discountValue.dataset.format=discountType.value==='fixed'?'currency':'rate';discountValue.value=discountType.value==='percent'?formatTaxPercent(discountValue.value):cleanNumericInput(discountValue.value,discountType.value==='fixed');recalculate();});
  recalculate();
 };
 const initProductTabs=row=>{
  if(!row)return;
  row.querySelector('.marketplace-product-tabs')?.remove();
  const panels=Array.from(row.querySelectorAll('.marketplace-product-panel[data-panel-index]')).filter(panel=>panel.closest('.marketplace-product-entry-row')===row).sort((a,b)=>Number(a.dataset.panelIndex)-Number(b.dataset.panelIndex));
  const nav=document.createElement('div');nav.className='marketplace-product-tabs';nav.setAttribute('role','tablist');nav.setAttribute('aria-label','Product information sections');
  const activate=index=>{panels.forEach((panel,i)=>{const active=i===index;panel.hidden=!active;panel.toggleAttribute('hidden',!active);panel.style.setProperty('display',active?'block':'none','important');});nav.querySelectorAll('button').forEach((button,i)=>{button.setAttribute('aria-selected',i===index?'true':'false');button.tabIndex=i===index?0:-1;});};
  productTabNames.forEach((name,index)=>{const button=document.createElement('button');button.type='button';button.className='marketplace-product-tab';button.id='marketplace-product-tab-'+(row.dataset.rowIndex||'0')+'-'+index;button.setAttribute('role','tab');button.setAttribute('aria-controls','marketplace-product-panel-'+(row.dataset.rowIndex||'0')+'-'+index);button.textContent=name;button.addEventListener('click',()=>activate(index));button.addEventListener('keydown',event=>{if(event.key==='ArrowRight'||event.key==='ArrowLeft'){event.preventDefault();const next=(index+(event.key==='ArrowRight'?1:panels.length-1))%panels.length;nav.querySelectorAll('button')[next]?.focus();activate(next);}});nav.append(button);const panel=panels[index];if(panel){panel.id=button.getAttribute('aria-controls');panel.setAttribute('role','tabpanel');panel.setAttribute('aria-labelledby',button.id);}});
  row.insertBefore(nav,panels[0]||row.firstChild);activate(0);
 };
 form?.setAttribute('novalidate','novalidate');
 form?.addEventListener('submit',event=>{form.querySelectorAll('[data-variation-row]').forEach(item=>{const hasAttributes=Array.from(item.querySelectorAll('[data-variation-attribute]:not([data-variation-attribute$="_unit"])')).some(input=>input.value.trim()!=='');const photo=item.querySelector('[data-variation-photo]');const existingId=item.querySelector('[data-existing-variation-id]')?.value||'';const removePhoto=item.querySelector('[data-remove-variation-photo]')?.value==='1';if(photo)photo.required=hasAttributes&&(!existingId||removePhoto)&&!photo.files?.length;});const invalid=Array.from(form.querySelectorAll('input,select,textarea')).find(field=>!field.disabled&&!field.checkValidity());if(invalid){event.preventDefault();const row=invalid.closest('.marketplace-product-entry-row');if(row){const panels=Array.from(row.querySelectorAll(':scope > .marketplace-product-panel'));const index=panels.findIndex(panel=>panel.contains(invalid));if(index>=0){const tab=row.querySelectorAll('.marketplace-product-tab')[index];tab?.click();}}invalid.reportValidity();}},true);
 const bindExactVariations=row=>{
  const list=row.querySelector('[data-variation-rows]');if(!list)return;
  const rowTemplate=list.querySelector('[data-variation-row]')?.cloneNode(true);if(!rowTemplate)return;
  rowTemplate.querySelectorAll('.marketplace-remove-exact-variation').forEach(button=>button.remove());
  const reindex=()=>Array.from(list.querySelectorAll('[data-variation-row]')).forEach((item,index)=>{
   item.querySelectorAll('[data-variation-attribute]').forEach(input=>input.name='product_variations['+Number(row.dataset.rowIndex||0)+']['+index+']['+input.dataset.variationAttribute+']');const idField=item.querySelector('[data-existing-variation-id]');if(idField)idField.name='product_variations['+Number(row.dataset.rowIndex||0)+']['+index+'][id]';const removeField=item.querySelector('[data-remove-variation-photo]');if(removeField)removeField.name='product_variations['+Number(row.dataset.rowIndex||0)+']['+index+'][remove_photo]';
   const photo=item.querySelector('[data-variation-photo]');if(photo)photo.name='product_variation_photos['+Number(row.dataset.rowIndex||0)+']['+index+']';
  });
  row.addEventListener('click',event=>{
   if(event.target.closest('.marketplace-add-exact-variation')){const item=rowTemplate.cloneNode(true);item.querySelectorAll('input,select').forEach(input=>{if(input.type==='file')input.value='';else if(input.tagName==='SELECT')input.selectedIndex=0;else input.value='';});const current=item.querySelector('[data-current-variation-photo]');if(current){current.replaceChildren();current.hidden=true;current.classList.remove('is-marked');}const idField=item.querySelector('[data-existing-variation-id]');if(idField)idField.value='';const removeField=item.querySelector('[data-remove-variation-photo]');if(removeField)removeField.value='0';const remove=document.createElement('button');remove.type='button';remove.className='btn light marketplace-remove-exact-variation';remove.textContent='Remove';item.append(remove);list.append(item);reindex();}
   if(event.target.closest('.marketplace-remove-exact-variation')){event.target.closest('[data-variation-row]')?.remove();reindex();}
  });
  list.addEventListener('change',event=>{const file=event.target.closest('[data-variation-photo]');if(file&&file.files?.[0]&&file.files[0].size>5*1024*1024){file.setCustomValidity('Each variation photo must be no larger than 5 MB.');file.reportValidity();file.value='';}else if(file)file.setCustomValidity('');});
  reindex();
 };
 const syncTagsJson=row=>{const data={};tagTypes.forEach(type=>{const input=row.querySelector('[data-tag-type="'+type+'"]');try{data[type]=JSON.parse(input?.dataset.values||'[]');}catch(_){data[type]=[];}});const hidden=row.querySelector('.marketplace-product-tags-json');if(hidden)hidden.value=JSON.stringify(data);};
 const renderTagChips=(row,type)=>{const field=row.querySelector('[data-tag-field="'+type+'"]'),input=field?.querySelector('.marketplace-product-tag-input'),list=field?.querySelector('.marketplace-product-tag-chips');if(!input||!list)return;let values=[];try{values=JSON.parse(input.dataset.values||'[]');}catch(_){}list.innerHTML='';values.forEach((value,index)=>{const chip=document.createElement('span');chip.className='marketplace-product-tag-chip';const label=document.createElement('span');label.textContent=value;chip.append(label);const photo=document.createElement('input');photo.type='file';photo.accept='.jpg,.jpeg,.webp,.png,.avif,image/jpeg,image/png,image/webp,image/avif';photo.className='marketplace-product-tag-photo';photo.required=!row.closest("#marketplace-product-edit-modal");photo.title='Required photo for '+value;photo.name='product_tag_photos['+Number(row.dataset.rowIndex||0)+']['+type+']['+index+']';chip.append(photo);const remove=document.createElement('button');remove.type='button';remove.textContent='×';remove.title='Remove '+value;remove.addEventListener('click',()=>{input.dataset.values=JSON.stringify(values.filter((_,i)=>i!==index));renderTagChips(row,type);syncTagsJson(row);});chip.append(remove);list.append(chip);});};
 const addTag=(row,input,value)=>{const clean=value.trim().replace(/,/g,'');if(!clean)return;let values=[];try{values=JSON.parse(input.dataset.values||'[]');}catch(_){}if(!values.some(item=>item.toLowerCase()===clean.toLowerCase()))values.push(clean);input.dataset.values=JSON.stringify(values);renderTagChips(row,input.dataset.tagType);syncTagsJson(row);};
 const bindTags=row=>{row.querySelectorAll('.marketplace-product-tag-input').forEach(input=>{input.dataset.values=input.dataset.values||'[]';input.addEventListener('input',()=>{if(input.value.includes(',')){const parts=input.value.split(',');parts.slice(0,-1).forEach(value=>addTag(row,input,value));input.value=parts[parts.length-1];}});input.addEventListener('keydown',event=>{if(event.key==='Enter'){event.preventDefault();addTag(row,input,input.value);input.value='';}});const addButton=input.closest('[data-tag-field]')?.querySelector('.marketplace-add-variation');addButton?.addEventListener('click',()=>{addTag(row,input,input.value);input.value='';input.focus();});input.addEventListener('blur',()=>{if(input.value.trim()){addTag(row,input,input.value);input.value='';}});renderTagChips(row,input.dataset.tagType);});syncTagsJson(row);};
 const reindexRows=()=>{Array.from(rows?.querySelectorAll('.marketplace-product-entry-row')||[]).forEach((row,index)=>{row.dataset.rowIndex=String(index);const photos=row.querySelector('.marketplace-product-main-photo-input');if(photos)photos.name='product_photos['+index+'][]';row.querySelectorAll('.marketplace-product-tag-field').forEach(field=>{const type=field.dataset.tagField;field.querySelectorAll('.marketplace-product-tag-chip').forEach((chip,tagIndex)=>{const photo=chip.querySelector('input[type="file"]');if(photo)photo.name='product_tag_photos['+index+']['+type+']['+tagIndex+']';});});});};
 const bindSubcategory=row=>{const category=row.querySelector('.marketplace-product-category'),subcategory=row.querySelector('.marketplace-product-subcategory');if(!category||!subcategory)return;const sync=()=>{const parentId=category.value;let available=0;Array.from(subcategory.options).forEach(option=>{if(!option.value){option.hidden=false;return;}const matches=option.dataset.parentId===parentId;option.hidden=!matches;if(matches)available++;});if(!parentId||available===0){subcategory.value='';subcategory.disabled=true;subcategory.required=false;subcategory.options[0].textContent=parentId?'No subcategories available':'Select category first';}else{subcategory.disabled=false;subcategory.required=true;subcategory.options[0].textContent='Select subcategory';if(subcategory.selectedOptions[0]?.dataset.parentId!==parentId)subcategory.value='';}};category.addEventListener('change',sync);sync();};
 const bindProductRow=row=>{initProductTabs(row);bindSubcategory(row);bindTags(row);bindExactVariations(row);bindPricing(row);const photos=row.querySelector('.marketplace-product-main-photo-input');photos?.addEventListener('change',()=>{const files=Array.from(photos.files||[]),names=row.querySelector('.marketplace-product-main-photo-names'),isEdit=!!row.closest('#marketplace-product-edit-modal'),maxFiles=5;if(files.length>maxFiles||files.some(file=>file.size>5*1024*1024)){photos.setCustomValidity('Upload no more than 5 main photos, each no larger than 5 MB.');photos.reportValidity();photos.value='';if(names)names.textContent=isEdit?'No replacement photo selected.':'No photos selected.';return;}photos.setCustomValidity(isEdit?'':(files.length?'':'At least one main photo is required.'));if(names)names.textContent=files.length?(isEdit?'Replacement photo: ':'')+files.map(file=>file.name).join(', '):(isEdit?'No new photos selected.':'No photos selected.');});};
 const resetForm=()=>{if(!rows)return;form?.reset();rows.innerHTML=initialRowMarkup;rows.querySelectorAll('.marketplace-product-entry-row').forEach((row,index)=>{row.dataset.rowIndex=String(index);row.querySelectorAll('.marketplace-product-tag-input').forEach(input=>input.dataset.values='[]');bindProductRow(row);});reindexRows();};
 const close=()=>{try{resetForm();}catch(error){console.error('Unable to reset Add Product form:',error);}if(modal){modal.hidden=true;modal.style.display='none';}};
 document.getElementById('marketplace-product-add-open')?.addEventListener('click',()=>{
  const editOverlay=document.getElementById('marketplace-product-edit-modal');
  if(editOverlay){editOverlay.hidden=true;editOverlay.style.display='none';}
  try{resetForm();}catch(error){console.error('Unable to reset Add Product form:',error);}
  if(modal){modal.hidden=false;modal.removeAttribute('aria-hidden');modal.style.display='flex';}
 });
 document.getElementById('marketplace-product-add-cancel')?.addEventListener('click',close);
 rows?.querySelectorAll('.marketplace-product-entry-row').forEach(bindProductRow);
 rows?.querySelectorAll('.marketplace-product-entry-row').forEach(initProductTabs);
document.getElementById('marketplace-product-created-close')?.addEventListener('click',()=>{window.location.href='admin.php?section=marketplace&marketplace_tab=products';});document.getElementById('marketplace-product-edit-success-close')?.addEventListener('click',()=>{window.location.href='admin.php?section=marketplace&marketplace_tab=products';});
 const productEditModal=document.getElementById('marketplace-product-edit-modal');
 const productEditForm=document.getElementById('marketplace-product-edit-form');
 const productEditRow=productEditForm?.querySelector('.marketplace-product-entry-row');
 const editSet=(name,value)=>{const field=productEditRow?.querySelector('[name="'+name+'"]');if(field)field.value=value??'';};
 const editPercent=value=>{const number=Number(value||0)*100;return number?number.toFixed(2)+'%':'';};
 const editMoney=value=>Number(value||0).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
 const editPopulate=link=>{
  const d=link.dataset,row=productEditRow;if(!row)return;
  document.getElementById('marketplace-product-edit-id').value=d.productId||'';
  editSet('seller_account_id[]',d.productSellerAccountId||'');
  editSet('product_name[]',d.productName);editSet('brand[]',d.productBrand);editSet('model[]',d.productModel);
  editSet('manufacturer[]',d.productManufacturer);editSet('supply_chain_entity[]',d.productSupplyEntity);editSet('country_of_origin[]',d.productCountry);
  editSet('description[]',d.productDescription);editSet('uom[]',d.productUom);
  editSet('retail_price[]',editMoney(d.productRetailPrice));
  editSet('vat_rate[]',editPercent(d.productVatRate));editSet('percentage_tax_rate[]',editPercent(d.productPercentageTaxRate));
  editSet('income_tax_rate[]',editPercent(d.productIncomeTaxRate));editSet('withholding_tax_rate[]',editPercent(d.productWithholdingTaxRate));editSet('other_tax_rate[]',editPercent(d.productOtherTaxRate));
  editSet('discount_type[]',d.productDiscountType||'none');
  editSet('discount_value[]',d.productDiscountType==='percent'?editPercent(d.productDiscountValue):editMoney(d.productDiscountValue));
  // Recalculate the readonly Selling Price after all saved pricing fields have been populated.
  // bindPricing() attaches the calculator before the Edit modal is opened, so changing
  // Retail Price here must trigger its input handler to refresh the displayed result.
  const editRetailField=row.querySelector('[name="retail_price[]"]');
  editRetailField?.dispatchEvent(new Event('input',{bubbles:true}));
  editSet('product_status[]',d.productStatus||'Active');editSet('weight[]',d.productWeight);editSet('weight_unit[]',d.productWeightUnit);
  editSet('length[]',d.productLength);editSet('width[]',d.productWidth);editSet('dimension_unit[]',d.productDimensionUnit);editSet('batch_number[]',d.productBatchNumber);
  const category=row.querySelector('[name="category_id[]"]'),subcategory=row.querySelector('[name="subcategory_id[]"]');
  if(category){category.value=d.productCategoryId||'';category.dispatchEvent(new Event('change',{bubbles:true}));}
  if(subcategory)subcategory.value=d.productSubcategoryId||'';
  const variationList=row.querySelector('[data-variation-rows]');if(variationList){const template=variationList.querySelector('[data-variation-row]')?.cloneNode(true);if(template){const templatePhoto=template.querySelector('[data-current-variation-photo]');if(templatePhoto){templatePhoto.replaceChildren();templatePhoto.hidden=true;templatePhoto.classList.remove('is-marked');}template.querySelectorAll('.marketplace-remove-exact-variation').forEach(button=>button.remove());}variationList.replaceChildren();let savedVariations=[];try{savedVariations=JSON.parse(d.productExactVariations||'[]');}catch(_){}if(!Array.isArray(savedVariations))savedVariations=[];savedVariations.forEach((saved,index)=>{if(!template)return;const item=template.cloneNode(true);item.querySelectorAll('[data-variation-attribute]').forEach(field=>{const key=field.dataset.variationAttribute;const labelMap={color:'Color',size:'Size',storage:'Storage',type:'Type',others:'Others',length:'Length (L)',width:'Width (W)',height:'Height (H)',diameter:'Diameter (Ø)'};let value=saved.attributes?.[labelMap[key]]??'';if(key.endsWith('_unit')){const base=key.slice(0,-5);const dim=saved.attributes?.Dimensions||'';const match=dim.match(new RegExp(labelMap[base]+':\\s*([0-9.]+)\\s*([A-Za-z]+)'));value=match?.[2]||'cm';}field.value=value;});const idField=item.querySelector('[data-existing-variation-id]');if(idField)idField.value=String(saved.id||'');const current=item.querySelector('[data-current-variation-photo]');if(current&&saved.photo){current.hidden=false;const img=document.createElement('img');img.src=saved.photo;img.alt='Current variation photo';img.className='marketplace-product-edit-photo-preview';const removePhoto=document.createElement('button');removePhoto.type='button';removePhoto.className='marketplace-edit-photo-remove';removePhoto.textContent='X';removePhoto.title='Remove current variation photo';removePhoto.addEventListener('click',()=>{current.classList.toggle('is-marked');item.querySelector('[data-remove-variation-photo]').value=current.classList.contains('is-marked')?'1':'0';removePhoto.textContent=current.classList.contains('is-marked')?'Undo':'X';});current.append(img,removePhoto);}const removeRow=document.createElement('button');removeRow.type='button';removeRow.className='btn light marketplace-remove-exact-variation';removeRow.textContent='Remove';item.append(removeRow);variationList.append(item);});if(!savedVariations.length&&template){const item=template.cloneNode(true);variationList.append(item);}Array.from(variationList.querySelectorAll('[data-variation-row]')).forEach((item,index)=>{item.querySelectorAll('[data-variation-attribute]').forEach(field=>field.name='product_variations[0]['+index+']['+field.dataset.variationAttribute+']');const id=item.querySelector('[data-existing-variation-id]');if(id)id.name='product_variations[0]['+index+'][id]';const remove=item.querySelector('[data-remove-variation-photo]');if(remove)remove.name='product_variations[0]['+index+'][remove_photo]';const photo=item.querySelector('[data-variation-photo]');if(photo)photo.name='product_variation_photos[0]['+index+']';}); }
  tagTypes.forEach(type=>{const input=row.querySelector('[data-tag-type="'+type+'"]');if(input)input.dataset.values='[]';renderTagChips(row,type);});syncTagsJson(row);
  const photoLabel=row.querySelector('.marketplace-product-main-photo-names');if(photoLabel)photoLabel.textContent='No new photos selected.';
  const newPhotoPreview=row.querySelector('.marketplace-product-edit-new-photo-previews');if(newPhotoPreview)newPhotoPreview.replaceChildren();
  const photoInput=row.querySelector('.marketplace-product-main-photo-input');if(photoInput)photoInput.value='';
  const previewList=document.getElementById('marketplace-product-edit-existing-photos');
  if(previewList){
   previewList.replaceChildren();let currentPhotos=[];try{currentPhotos=JSON.parse(d.productPhotos||'[]');}catch(_){}
   if(!Array.isArray(currentPhotos)||!currentPhotos.length)currentPhotos=d.productPhoto?[{id:0,path:d.productPhoto}]:[];
   if(!currentPhotos.length){const empty=document.createElement('small');empty.textContent='No current main photos.';previewList.append(empty);}
   currentPhotos.forEach(photo=>{
    const card=document.createElement('div');card.className='marketplace-edit-photo-card';const image=document.createElement('img');image.src=photo.path;image.alt='Current main photo';card.append(image);
    const remove=document.createElement('button');remove.type='button';remove.className='marketplace-edit-photo-remove';remove.textContent='X';remove.title='Mark this photo for removal';
    const hidden=document.createElement('input');hidden.type='hidden';hidden.name='remove_main_photo_ids[]';hidden.value=Number(photo.id)>0?String(photo.id):'legacy';hidden.disabled=true;
    remove.addEventListener('click',()=>{const marked=card.classList.toggle('is-marked');hidden.disabled=!marked;remove.textContent=marked?'Undo':'X';remove.title=marked?'Undo photo removal':'Mark this photo for removal';syncNewPhotoUploadLimit();});
    card.append(remove,hidden);previewList.append(card);
   });
  }
  const syncNewPhotoUploadLimit=()=>{
   const currentCards=previewList?Array.from(previewList.children).filter(card=>card.classList?.contains('marketplace-edit-photo-card')):[];
   const marked=currentCards.filter(card=>card.querySelector('input[name="remove_main_photo_ids[]"]:not(:disabled)')).length;
   const currentCount=currentCards.length;
   const remainingCurrentCount=Math.max(0,currentCount-marked);
   const available=Math.max(0,5-remainingCurrentCount);
   const uploadInput=productEditForm?.querySelector('.marketplace-product-main-photo-input');
   const guidance=productEditForm?.querySelector('.marketplace-product-main-photo-guidance');
   if(uploadInput){uploadInput.disabled=available===0;uploadInput.dataset.maxFiles=String(available);}
   if(guidance)guidance.textContent=available>0?'You may upload up to '+available+' New Photo(s), based on the available spaces among the 5 Main Photos.':'The product already has 5 Main Photos. Mark Current Photos with X to create replacement spaces.';
  };
  syncNewPhotoUploadLimit();
  // Rebuild the Edit Product tabs after the record fields and photo previews are populated.
  // This ensures each tab points to the actual panel in the Edit form, not the Add form.
  initProductTabs(row);
  if(modal){modal.hidden=true;modal.style.display='none';}
  productEditModal.hidden=false;productEditModal.style.display='flex';row.querySelector('.marketplace-product-tab')?.click();row.querySelector('[name="product_name[]"]')?.focus();
 };
 if(productEditRow){productEditRow.dataset.rowIndex='0';bindProductRow(productEditRow);}
 const viewModal=document.getElementById('marketplace-product-view-modal');
 const viewContent=document.getElementById('marketplace-product-view-content');
 const viewField=(label,value)=>{
  const el=document.createElement('div');el.className='marketplace-product-view-field';
  const b=document.createElement('b');b.textContent=label;
  const v=document.createElement('span');v.textContent=String(value??'').trim()||'—';
  el.append(b,v);return el;
 };
 const viewSection=(title,slot)=>{
  const el=document.createElement('fieldset');el.className='marketplace-product-view-section'+(slot?' '+slot:'');
  const legend=document.createElement('legend');legend.textContent=title;el.append(legend);return el;
 };
 const viewGrid=section=>{const el=document.createElement('div');el.className='marketplace-product-view-grid';section.append(el);return el;};
 const viewNumber=value=>{
  const n=Number(String(value??'').replace(/,/g,''));
  return Number.isFinite(n)?n.toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2}):'—';
 };
 const viewRate=value=>{
  const storedFraction=Number(String(value??'').replace(/%/g,''));
  if(!Number.isFinite(storedFraction))return '—';
  const percentage=storedFraction*100;
  return (Number.isInteger(percentage)?String(percentage):String(Number(percentage.toFixed(2))))+'%';
 };
 const openView=link=>{
  const d=link.dataset;let photos=[],variationPhotos=[],exactVariations=[],tags={};
  try{photos=JSON.parse(d.productPhotos||'[]');}catch(e){}
  try{variationPhotos=JSON.parse(d.productVariationPhotos||'[]');}catch(e){}
  try{exactVariations=JSON.parse(d.productExactVariations||'[]');}catch(e){}
  try{tags=JSON.parse(d.productTags||'{}');}catch(e){}
  if(!Array.isArray(exactVariations))exactVariations=[];
  viewContent.replaceChildren();

  // A. Product details (upper-left)
  const details=viewSection('A. Product Details','view-slot-a');
  const detailsGrid=viewGrid(details);
  const category=[d.productCategoryName,d.productSubcategoryName].filter(Boolean).join(' / ');
  [['Category',category],['Product Name',d.productName],['Brand',d.productBrand],['Model',d.productModel],['UOM',d.productUom]].forEach(x=>detailsGrid.append(viewField(x[0],x[1])));
  const barcodeField=viewField('Barcode',d.productBarcode);
  const barcodeValue=String(d.productBarcode||'').trim();
  if(barcodeValue){
   const sticker=document.createElement('div');sticker.className='marketplace-barcode-sticker marketplace-product-view-barcode-sticker';
   sticker.setAttribute('aria-label','Printable barcode sticker for '+String(d.productName||'product'));
   const caption=document.createElement('span');caption.className='marketplace-barcode-sticker-caption';caption.textContent='PRODUCT BARCODE';
   const barcodeSvg=document.createElementNS('http://www.w3.org/2000/svg','svg');barcodeSvg.classList.add('marketplace-generated-barcode','marketplace-product-view-barcode');
   barcodeSvg.setAttribute('role','img');barcodeSvg.setAttribute('aria-label','Scannable Code 128 barcode for '+String(d.productName||'product'));
   sticker.append(barcodeSvg);barcodeField.append(sticker);
   if(window.JsBarcode){try{window.JsBarcode(barcodeSvg,barcodeValue,{format:'CODE128',displayValue:true,fontSize:9,height:34,margin:0,lineColor:'#111',background:'#fff'});}catch(error){const fallback=document.createElement('small');fallback.className='marketplace-barcode-fallback';fallback.textContent=barcodeValue;sticker.append(fallback);}}
  }
  detailsGrid.append(barcodeField);
  detailsGrid.append(viewField('Description',d.productDescription));
  viewContent.append(details);

  // B. Product Variations: show each saved exact combination with its own photo.
  const variations=viewSection('B. Product Variations','view-slot-b');
  const variationList=document.createElement('div');variationList.className='marketplace-product-view-variation-list';
  if(exactVariations.length){
   exactVariations.forEach((variation,index)=>{
    const group=document.createElement('div');group.className='marketplace-product-view-variation-group';
    const heading=document.createElement('strong');heading.textContent='Variation '+(index+1);group.append(heading);
    const attributes=variation&&typeof variation.attributes==='object'&&variation.attributes?variation.attributes:{};
    const attributeGrid=document.createElement('div');attributeGrid.className='marketplace-product-view-grid';
    Object.entries(attributes).forEach(([label,value])=>{if(value===null||String(value).trim()==='')return;attributeGrid.append(viewField(label,value));});
    if(attributeGrid.children.length)group.append(attributeGrid);
    if(variation.photo){const image=document.createElement('img');image.className='marketplace-product-view-variation-photo';image.src=variation.photo;image.alt='Variation '+(index+1)+' photo';group.append(image);}
    else {const noPhoto=document.createElement('small');noPhoto.className='marketplace-product-view-empty';noPhoto.textContent='No variation photo';group.append(noPhoto);}
    variationList.append(group);
   });
  }else{
   // Backward compatibility for products created before exact variation records existed.
   [['sizes','Sizes'],['colors','Colors'],['type','Type'],['storage','Storage'],['others','Others']].forEach(([key,label])=>{
    const group=document.createElement('div');group.className='marketplace-product-view-variation-group';
    const heading=document.createElement('strong');heading.textContent=label;group.append(heading);
    const values=Array.isArray(tags[key])?tags[key]:[];
    if(!values.length){const empty=document.createElement('span');empty.className='marketplace-product-view-empty';empty.textContent='—';group.append(empty);}
    values.forEach(value=>{
     const item=document.createElement('div');item.className='marketplace-product-view-variation-item';
     const name=document.createElement('span');name.textContent=String(value);item.append(name);
     const photo=variationPhotos.find(p=>String(p.type||'').toLowerCase()===key&&String(p.value||'')===String(value));
     if(photo&&photo.path){const img=document.createElement('img');img.src=photo.path;img.alt=label+' '+String(value);item.append(img);}
     else {const noPhoto=document.createElement('small');noPhoto.textContent='No photo';item.append(noPhoto);}
     group.append(item);
    });
    variationList.append(group);
   });
  }
  variations.append(variationList);viewContent.append(variations);

  // C. Pricing, taxes and discounts (upper-right)
  const pricing=viewSection('C. Pricing, Taxes, and Discounts','view-slot-c');
  const pricingGrid=viewGrid(pricing);
  const discountType=d.productDiscountType||'none';
  const discountValue=discountType==='percent'?viewRate(d.productDiscountValue):discountType==='fixed'?'₱'+viewNumber(d.productDiscountValue):'—';
  [
   ['Retail Price',d.productRetailPrice?'₱'+viewNumber(d.productRetailPrice):'—'],
   ['Value-Added Tax (%)',viewRate(d.productVatRate)],
   ['Percentage Tax (%)',viewRate(d.productPercentageTaxRate)],
   ['Withholding Tax (%)',viewRate(d.productWithholdingTaxRate)],
   ['Income Tax (%)',viewRate(d.productIncomeTaxRate)],
   ['Other Tax (%)',viewRate(d.productOtherTaxRate)],
   ['Discount Type',discountType==='percent'?'Percentage (%)':discountType==='fixed'?'Fixed Peso (₱)':'No Discount'],
   ['Discount Value',discountValue],
   ['Selling Price',d.productSellingPrice?'₱'+viewNumber(d.productSellingPrice):'—'],
   ['Status',d.productStatus]
  ].forEach(x=>pricingGrid.append(viewField(x[0],x[1])));
  viewContent.append(pricing);

  // D. Physical and tracking attributes (lower-right)
  const physical=viewSection('D. Physical and Tracking Attributes','view-slot-d');
  const physicalGrid=viewGrid(physical);
  [
   ['Weight',[d.productWeight,d.productWeightUnit].filter(Boolean).join(' ')],
   ['Width',d.productWidth],
   ['Length',d.productLength],
   ['Dimension Measurement',d.productDimensionUnit],
   ['Lot No. / Batch No.',d.productBatchNumber]
  ].forEach(x=>physicalGrid.append(viewField(x[0],x[1])));
  viewContent.append(physical);

  // E. Photos: show only the uploaded main product photos.
  const allPhotos=viewSection('E. Photos','view-slot-e');
  const mainPhotoGroup=document.createElement('div');mainPhotoGroup.className='marketplace-product-view-photo-group';
  const mainPhotoHeading=document.createElement('strong');mainPhotoHeading.textContent='Main Photos';mainPhotoGroup.append(mainPhotoHeading);
  const mainPhotoWrap=document.createElement('div');mainPhotoWrap.className='marketplace-product-view-photos';
  photos.forEach((p,i)=>{if(!p||!p.path)return;const card=document.createElement('div');card.className='marketplace-product-view-photo';const img=document.createElement('img');img.src=p.path;img.alt='Main product photo '+(i+1);card.append(img);mainPhotoWrap.append(card);});
  if(!mainPhotoWrap.children.length){const empty=document.createElement('span');empty.className='marketplace-product-view-empty';empty.textContent='No main photos available.';mainPhotoWrap.append(empty);}
  mainPhotoGroup.append(mainPhotoWrap);allPhotos.append(mainPhotoGroup);
  viewContent.append(allPhotos);
  viewModal.hidden=false;
  const viewCard=viewModal.querySelector('.marketplace-product-view-card');
  // Start each opening at the heading and first fieldset, not at the previously focused Close button.
  viewModal.scrollTop=0;
  if(viewCard)viewCard.scrollTop=0;
  viewModal.querySelector('.marketplace-product-view-close')?.focus({preventScroll:true});
  requestAnimationFrame(()=>{viewModal.scrollTop=0;if(viewCard)viewCard.scrollTop=0;});
 };
 document.querySelectorAll('.marketplace-product-row-view summary').forEach(btn=>btn.addEventListener('click',event=>{event.preventDefault();const link=btn.closest('tr')?.querySelector('.marketplace-product-edit-open');if(link)openView(link);}));
 viewModal?.querySelectorAll('.marketplace-product-view-close').forEach(btn=>btn.addEventListener('click',()=>viewModal.hidden=true));
 document.addEventListener('keydown',event=>{if(event.key==='Escape'&&viewModal&&!viewModal.hidden)viewModal.hidden=true;});
 document.querySelectorAll('.marketplace-product-edit-open').forEach(link=>link.addEventListener('click',event=>{event.preventDefault();if(modal){modal.hidden=true;modal.style.display='none';}editPopulate(link);}));
 document.getElementById('marketplace-product-edit-cancel')?.addEventListener('click',()=>{if(productEditModal){productEditModal.hidden=true;productEditModal.style.display='none';}const editId=document.getElementById('marketplace-product-edit-id');if(editId)editId.value='';});
 productEditForm?.addEventListener('submit',event=>{const invalid=Array.from(productEditForm.querySelectorAll('input,select,textarea')).find(field=>!field.disabled&&!field.checkValidity());if(invalid){event.preventDefault();const panels=Array.from(productEditRow.querySelectorAll('.marketplace-product-panel[data-panel-index]')).filter(panel=>panel.closest('.marketplace-product-entry-row')===productEditRow).sort((a,b)=>Number(a.dataset.panelIndex)-Number(b.dataset.panelIndex));const index=panels.findIndex(panel=>panel.contains(invalid));if(index>=0){productEditRow.querySelectorAll('.marketplace-product-tab')[index]?.click();}invalid.reportValidity();invalid.focus({preventScroll:false});return;}const submitButton=productEditForm.querySelector('button[type="submit"]');if(submitButton){submitButton.disabled=true;submitButton.dataset.originalText=submitButton.textContent;submitButton.textContent='Updating...';}});
 const showMainPhotoLimitModal=message=>{
  let overlay=document.getElementById('marketplace-edit-photo-limit-modal');
  if(!overlay){
   overlay=document.createElement('div');overlay.id='marketplace-edit-photo-limit-modal';overlay.className='marketplace-category-delete-success-overlay';overlay.hidden=true;
   const card=document.createElement('section');card.className='marketplace-category-delete-success-card';card.setAttribute('role','dialog');card.setAttribute('aria-modal','true');card.setAttribute('aria-labelledby','marketplace-edit-photo-limit-title');
   const mark=document.createElement('div');mark.className='marketplace-category-delete-success-mark marketplace-category-duplicate-mark';mark.setAttribute('aria-hidden','true');mark.textContent='!';
   const title=document.createElement('h2');title.id='marketplace-edit-photo-limit-title';title.textContent='Photo Upload Limit Reached';
   const copy=document.createElement('p');copy.className='marketplace-edit-photo-limit-copy';
   const ok=document.createElement('button');ok.type='button';ok.className='marketplace-category-delete-success-ok';ok.textContent='OK';ok.addEventListener('click',()=>{overlay.hidden=true;overlay.style.display='none';if(productEditModal){productEditModal.hidden=false;productEditModal.style.display='';}const photosTab=productEditRow?.querySelectorAll('.marketplace-product-tab')[4];if(photosTab){photosTab.click();photosTab.focus();}const uploadInput=productEditForm?.querySelector('.marketplace-product-main-photo-input');if(uploadInput&&!uploadInput.disabled){uploadInput.focus();}else{productEditForm?.querySelector('.marketplace-product-main-photo-guidance')?.focus?.();}});
   card.append(mark,title,copy,ok);overlay.append(card);document.body.append(overlay);
  }
  const copy=overlay.querySelector('.marketplace-edit-photo-limit-copy');if(copy)copy.textContent=message;
  overlay.hidden=false;overlay.style.display='flex';overlay.querySelector('button')?.focus();
 };
 productEditForm?.querySelector('.marketplace-product-main-photo-input')?.addEventListener('change',event=>{
  const files=Array.from(event.target.files||[]);
  const currentCards=Array.from(productEditForm.querySelectorAll('#marketplace-product-edit-existing-photos > .marketplace-edit-photo-card'));
  const marked=currentCards.filter(card=>card.querySelector('input[name="remove_main_photo_ids[]"]:not(:disabled)')).length;
  const currentCount=currentCards.length;
  const remainingCurrentCount=Math.max(0,currentCount-marked);
  const available=Math.max(0,5-remainingCurrentCount);
  const totalAfterSelection=remainingCurrentCount+files.length;
  const message='Upload up to '+available+' New Photo(s), based on the available spaces among the 5 Main Photos. Each photo must be no larger than 5 MB.';
  if(files.length>available||files.some(file=>file.size>5*1024*1024)){
   showMainPhotoLimitModal(message);event.target.value='';
   const preview=productEditForm.querySelector('.marketplace-product-edit-new-photo-previews');preview?.replaceChildren();
   const names=productEditForm.querySelector('.marketplace-product-main-photo-names');if(names)names.textContent='No new photos selected.';
   return;
  }
  const names=productEditForm.querySelector('.marketplace-product-main-photo-names');
  if(names)names.textContent=files.length?files.map(file=>file.name).join(', '):'No new photos selected.';
  const preview=productEditForm.querySelector('.marketplace-product-edit-new-photo-previews');
  if(preview){preview.replaceChildren();files.forEach(file=>{const card=document.createElement('div');card.className='marketplace-edit-new-photo-card';const image=document.createElement('img');image.src=URL.createObjectURL(file);image.alt='New photo preview';image.onload=()=>URL.revokeObjectURL(image.src);const caption=document.createElement('small');caption.textContent=file.name;card.append(image,caption);preview.append(card);});}
 });
 document.addEventListener('keydown',event=>{if(event.key==='Escape'&&productEditModal&&!productEditModal.hidden){productEditModal.hidden=true;productEditModal.style.display='none';const editId=document.getElementById('marketplace-product-edit-id');if(editId)editId.value='';}});
 document.addEventListener('keydown',event=>{if(event.key==='Escape'&&modal&&!modal.hidden)close();});
 // Products filter and pagination: same client-side behavior as Registered User Accounts.
 const productBulkForm=document.getElementById('marketplace-bulk-products');
 const productSelectAll=document.getElementById('marketplace-products-select-all');
 const productDeleteButton=document.getElementById('marketplace-products-delete-selected');
 const productDeleteModal=document.getElementById('marketplace-products-delete-confirm-modal');
 const productDeleteCopy=document.getElementById('marketplace-products-delete-confirm-copy');
 const productDeleteList=document.getElementById('marketplace-products-delete-confirm-list');
 const productDeleteConfirm=document.getElementById('marketplace-products-delete-confirm');
 const productDeleteCancel=document.getElementById('marketplace-products-delete-cancel');
 const productDeleteSuccess=document.getElementById('marketplace-products-delete-success-modal');
 const productDeleteSuccessClose=document.getElementById('marketplace-products-delete-success-close');
 let productDeleteConfirmed=false;
 const productCheckboxes=()=>Array.from(document.querySelectorAll('#marketplace-products-tbody .marketplace-product-select'));
 const selectedProductCount=()=>productCheckboxes().filter(box=>box.checked).length;
 const syncProductSelection=()=>{const boxes=productCheckboxes(),selected=selectedProductCount();if(productDeleteButton){const disabled=selected===0;productDeleteButton.disabled=disabled;productDeleteButton.toggleAttribute('disabled',disabled);productDeleteButton.setAttribute('aria-disabled',String(disabled));}if(productSelectAll){const filtered=matchingProducts().map(row=>row.querySelector('.marketplace-product-select')).filter(Boolean),checked=filtered.filter(box=>box.checked).length;productSelectAll.checked=filtered.length>0&&checked===filtered.length;productSelectAll.indeterminate=checked>0&&checked<filtered.length;productSelectAll.disabled=filtered.length===0;}boxes.forEach(box=>box.closest('tr')?.classList.toggle('is-selected',box.checked));};
 const closeProductDeleteModal=()=>{if(productDeleteModal)productDeleteModal.hidden=true;};
 const escapeProductText=value=>String(value??'').replace(/[&<>"']/g,char=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
 const prepareProductDeleteConfirmation=()=>{const selected=productCheckboxes().filter(box=>box.checked).map(box=>box.closest('tr')).filter(Boolean);if(!selected.length)return;const count=selected.length,hasInventory=selected.some(row=>row.dataset.productHasInventory==='1');if(productDeleteCopy)productDeleteCopy.innerHTML='<p>Are you sure you want to delete the selected product'+(count===1?'?':'s?')+(hasInventory?(count===1?' This product has inventory records assigned to it. Deleting this will also delete all inventory, purchases, invoices, and other transactions assigned to it. Click Delete to continue.':' The selected products have inventory records assigned to it. Deleting these will also delete all inventory, purchases, invoices, and other transactions assigned to it. Click Delete to continue.'):'')+'</p>';if(productDeleteList){productDeleteList.classList.toggle('is-single-product',count===1);productDeleteList.classList.toggle('is-multiple-products',count>1);productDeleteList.innerHTML=count===1?'<div class="marketplace-product-delete-detail"><span>Product Name:</span> <strong class="marketplace-delete-name">'+escapeProductText(selected[0].dataset.productName)+'</strong></div><div class="marketplace-product-delete-detail"><span>Product ID:</span> <strong class="marketplace-delete-code">'+escapeProductText(selected[0].dataset.productCode)+'</strong></div>':'<div class="marketplace-product-delete-table-wrap"><table class="marketplace-product-delete-table"><thead><tr><th scope="col" aria-label="Row number"></th><th scope="col">Product ID</th><th scope="col">Product Name</th></tr></thead><tbody>'+selected.map((row,index)=>'<tr><td class="marketplace-delete-row-number">'+(index+1)+'.</td><td class="marketplace-delete-product-id-cell"><strong class="marketplace-delete-code">'+escapeProductText(row.dataset.productCode)+'</strong></td><td class="marketplace-delete-product-name-cell"><strong class="marketplace-delete-name">'+escapeProductText(row.dataset.productName)+'</strong></td></tr>').join('')+'</tbody></table></div>';productDeleteList.hidden=false;}if(productDeleteModal)productDeleteModal.hidden=false;};
 productDeleteButton?.addEventListener('click',event=>{event.preventDefault();prepareProductDeleteConfirmation();});
 productDeleteCancel?.addEventListener('click',closeProductDeleteModal);
 productDeleteConfirm?.addEventListener('click',()=>{if(selectedProductCount()===0){closeProductDeleteModal();syncProductSelection();return;}productDeleteConfirmed=true;closeProductDeleteModal();productBulkForm?.requestSubmit();});
 productBulkForm?.addEventListener('submit',event=>{if(!productDeleteConfirmed){event.preventDefault();prepareProductDeleteConfirmation();return;}productDeleteConfirmed=false;});
 productDeleteSuccessClose?.addEventListener('click',()=>{window.location.href='admin.php?section=marketplace&marketplace_tab=products';});if(productDeleteSuccess)productDeleteSuccess.hidden=false;
 productSelectAll?.addEventListener('change',()=>{matchingProducts().forEach(row=>{const box=row.querySelector('.marketplace-product-select');if(box)box.checked=productSelectAll.checked;});syncProductSelection();});
 document.addEventListener('change',event=>{if(event.target instanceof HTMLInputElement&&event.target.matches('#marketplace-products-tbody .marketplace-product-select, #marketplace-products-select-all'))syncProductSelection();});
 const productTable=document.querySelector('.marketplace-products-table');
 const productRows=productTable?Array.from(productTable.querySelectorAll('tbody tr')):[];
 const productFilter=document.getElementById('marketplace-products-filter');
 const productPageSize=document.getElementById('marketplace-products-page-size');
 const productPageInfoTop=document.getElementById('marketplace-products-page-info-top');
 const productPageInfoBottom=document.getElementById('marketplace-products-page-info-bottom');
 const productPageNumbersTop=document.getElementById('marketplace-products-page-numbers-top');
 const productPageNumbersBottom=document.getElementById('marketplace-products-page-numbers-bottom');
 const productFirst=[document.getElementById('marketplace-products-first-top'),document.getElementById('marketplace-products-first-bottom')].filter(Boolean);
 const productPrevious=[document.getElementById('marketplace-products-prev-top'),document.getElementById('marketplace-products-prev-bottom')].filter(Boolean);
 const productNext=[document.getElementById('marketplace-products-next-top'),document.getElementById('marketplace-products-next-bottom')].filter(Boolean);
 const productLast=[document.getElementById('marketplace-products-last-top'),document.getElementById('marketplace-products-last-bottom')].filter(Boolean);
 let productPage=1;
 const matchingProducts=()=>{const query=(productFilter?.value||'').trim().toLocaleLowerCase();return productRows.filter(row=>row.textContent.toLocaleLowerCase().includes(query));};
 const renderProductPageNumbers=container=>{
  if(!container)return;
  container.replaceChildren();
  const found=matchingProducts(),perPage=Math.max(1,Number(productPageSize?.value)||10),pages=Math.max(1,Math.ceil(found.length/perPage)),maxVisible=7;
  let first=Math.max(1,productPage-Math.floor(maxVisible/2)),last=Math.min(pages,first+maxVisible-1);first=Math.max(1,last-maxVisible+1);
  const addNumber=number=>{const button=document.createElement('button');button.type='button';button.className='btn light gallery-page-number'+(number===productPage?' is-active':'');button.textContent=String(number);button.setAttribute('aria-label','Page '+number);if(number===productPage)button.setAttribute('aria-current','page');button.addEventListener('click',()=>{productPage=number;renderProducts();});container.append(button);};
  if(first>1){addNumber(1);if(first>2){const dots=document.createElement('span');dots.className='muted';dots.textContent='…';container.append(dots);}}
  for(let number=first;number<=last;number++)addNumber(number);
  if(last<pages){if(last<pages-1){const dots=document.createElement('span');dots.className='muted';dots.textContent='…';container.append(dots);}addNumber(pages);}
 };
 const renderProducts=()=>{
  if(!productTable)return;
  const found=matchingProducts(),perPage=Math.max(1,Number(productPageSize?.value)||10),pages=Math.max(1,Math.ceil(found.length/perPage));
  productPage=Math.min(productPage,pages);
  const start=found.length?(productPage-1)*perPage:0,end=Math.min(start+perPage,found.length),visible=new Set(found.slice(start,end));
  productRows.forEach(row=>{row.hidden=!visible.has(row);});
  const summary=found.length?'Showing '+(start+1)+'–'+end+' of '+found.length+' entries':'Showing 0–0 of 0 entries';
  if(productPageInfoTop)productPageInfoTop.textContent=summary;if(productPageInfoBottom)productPageInfoBottom.textContent=summary;
  renderProductPageNumbers(productPageNumbersTop);renderProductPageNumbers(productPageNumbersBottom);
  syncProductSelection();
  productFirst.forEach(button=>button.disabled=productPage<=1);productPrevious.forEach(button=>button.disabled=productPage<=1);
  productNext.forEach(button=>button.disabled=productPage>=pages);productLast.forEach(button=>button.disabled=productPage>=pages);
 };
 productFilter?.addEventListener('input',()=>{productPage=1;renderProducts();});
 productPageSize?.addEventListener('change',()=>{productPage=1;renderProducts();});
 productFirst.forEach(button=>button.addEventListener('click',()=>{productPage=1;renderProducts();}));
 productPrevious.forEach(button=>button.addEventListener('click',()=>{productPage=Math.max(1,productPage-1);renderProducts();}));
 productNext.forEach(button=>button.addEventListener('click',()=>{productPage=Math.min(Math.max(1,Math.ceil(matchingProducts().length/Math.max(1,Number(productPageSize?.value)||10))),productPage+1);renderProducts();}));
 productLast.forEach(button=>button.addEventListener('click',()=>{productPage=Math.max(1,Math.ceil(matchingProducts().length/Math.max(1,Number(productPageSize?.value)||10)));renderProducts();}));
 renderProducts();
})();
</script>

<?php elseif($marketplaceTab==='inventory'): ?>
<section class="panel admin-panel">
 <div class="admin-panel-head"><h2>Stock Levels &amp; Locations</h2></div>
 <div class="marketplace-toolbar"><span class="muted">Inventory records, stock quantities, pricing and status.</span></div>
 <?php if(!$marketplaceInventory): ?><div class="marketplace-empty">No inventory records have been created yet. Add an inventory record from the Products page.</div><?php else: ?>
 <div class="marketplace-products-controls"><label class="marketplace-products-filter">Filter inventory<input type="search" id="marketplace-inventory-filter" placeholder="Search inventory details..." aria-label="Search inventory"></label><label class="marketplace-products-page-size">Show<select id="marketplace-inventory-page-size" aria-label="Inventory records per page"><option value="10">10</option><option value="25">25</option><option value="50">50</option><option value="100">100</option></select> entries</label></div>
 <div class="marketplace-products-pagination marketplace-products-pagination-top"><span class="muted" id="marketplace-inventory-page-info-top" aria-live="polite"></span><div class="gallery-page-controls"><button type="button" class="btn light" id="marketplace-inventory-first-top">First</button><button type="button" class="btn light" id="marketplace-inventory-prev-top">Previous</button><span id="marketplace-inventory-page-numbers-top" class="gallery-page-numbers" aria-label="Inventory page numbers"></span><button type="button" class="btn light" id="marketplace-inventory-next-top">Next</button><button type="button" class="btn light" id="marketplace-inventory-last-top">Last</button></div><div class="admin-panel-head marketplace-products-bulk-toolbar" style="margin:0 0 14px;justify-content:flex-end"><button class="btn bulk-delete" type="button" id="marketplace-inventory-delete-selected" disabled aria-disabled="true">Delete Selected</button></div></div>
 <div class="table-wrap marketplace-inventory-table-wrap"><table class="marketplace-table marketplace-inventory-table"><thead><tr><th class="marketplace-inventory-select-all-cell"><input type="checkbox" id="marketplace-inventory-select-all" aria-label="Select all inventory records"></th><th class="marketplace-inventory-column-header" style="font-size:12px!important;line-height:1.25!important">Product Information</th><th class="marketplace-inventory-column-header" style="font-size:12px!important;line-height:1.25!important">Batch No./Lot No.</th><th class="marketplace-inventory-column-header" style="font-size:12px!important;line-height:1.25!important">Stock Information</th><th class="marketplace-inventory-column-header" style="font-size:12px!important;line-height:1.25!important">Reorder Information</th><th class="marketplace-inventory-column-header" style="font-size:12px!important;line-height:1.25!important">Actions</th></tr></thead><tbody id="marketplace-inventory-tbody">
 <?php foreach($marketplaceInventory as $item): $itemBatches=$item['batches']??[]; $rowBatches=$itemBatches?:[null]; $batchRowspan=count($rowBatches); $batchFirst=true; ?>
 <?php foreach($rowBatches as $batchItem): ?>
 <?php
 $batchId=$batchItem?(int)$batchItem['id']:0;
 $batchStatuses=$batchItem?$deriveMarketplaceInventoryStatuses($batchItem):['stock_status'=>'Out of Stock','reorder_status'=>'Sufficient'];
 $batchStockClass=['Available'=>'available','On Hand'=>'on-hand','Reserved'=>'reserved','In Transit'=>'in-transit','Expired'=>'expired','Damaged'=>'damaged','Quarantined'=>'quarantined','Out of Stock'=>'out-of-stock'][$batchStatuses['stock_status']]??'';
 $batchReorderClass=['Low Stock'=>'low-stock','Critical'=>'critical','Sufficient'=>'sufficient','On Order'=>'on-order','Overstocked'=>'overstocked'][$batchStatuses['reorder_status']]??'';
 ?>
 <tr data-inventory-group="<?=e((string)($item['product_code']??$item['product_name']).'|'.(string)($item['variation_label']??''))?>" data-inventory-name="<?=e((string)$item['product_name'])?>" data-inventory-code="<?=e((string)($item['product_code']??''))?>" data-inventory-batch="<?=e((string)($batchItem['batch_number']??''))?>">
  <td class="marketplace-product-select-cell"><?php if($batchItem && ($item['linked_seller_account_id'] ?? null) === null): ?><input type="checkbox" class="marketplace-inventory-select" name="selected_inventory[]" value="<?=$batchId?>" aria-label="Select <?=e((string)$item['product_name'])?> batch <?=e((string)($batchItem['batch_number']??''))?>"><?php else: ?>—<?php endif; ?></td>
  <?php if($batchFirst): ?>
  <td class="marketplace-inventory-product" rowspan="<?=$batchRowspan?>">
   <strong><?=e((string)$item['product_name'])?></strong>
   <small>Product ID: <?=e((string)($item['product_code']??'—'))?> / Barcode: <?=e((string)($item['barcode_value']??'—'))?></small>
   <small>Brand / Model: <?=e(trim((string)($item['brand']??'') . ' / ' . (string)($item['model']??''),' /') ?: '—')?></small>
   <small class="marketplace-inventory-variation-highlight"><strong>Variation:</strong> <span><?=e((string)($item['variation_label']??'—') ?: '—')?></span></small>
   <small>Retail Price: <?=$money($item['product_retail_price']??0)?></small>
   <small>Selling Price: <?=$money($item['product_selling_price']??0)?></small>
  </td>
  <?php endif; ?>
  <td class="marketplace-inventory-batch-cell">
   <?php if($batchItem): ?>
    <strong><?=e((string)($batchItem['batch_number']??'') ?: '—')?></strong>
    <small>Added: <?=$quantityFormat($batchItem['added_quantity']??0)?></small>
    <?php if(($item['linked_seller_account_id'] ?? null) === null): ?><a class="btn light marketplace-edit-batch-lot" href="admin.php?section=marketplace&amp;marketplace_tab=inventory&amp;edit_inventory=<?=$batchId?>">Edit Batch/Lot</a><?php endif; ?>
   <?php else: ?><small class="marketplace-inventory-no-batches">No batches created</small><?php endif; ?>
  </td>
  <td class="marketplace-inventory-stock-info">
   <?php if($batchItem): ?>
    <div><strong>Stock Status:</strong> <span class="marketplace-inventory-status marketplace-stock-status-<?=e($batchStockClass)?>"><?=e($batchStatuses['stock_status'])?></span></div>
    <small><strong>Added Quantity:</strong> <?=$quantityFormat($batchItem['added_quantity']??0)?></small>
    <small><strong>Safety Stock Level:</strong> <?=$quantityFormat($batchItem['safety_stock_level']??0)?></small>
    <small><strong>Stock on Hand:</strong> <?=$quantityFormat($batchItem['stock_on_hand']??0)?></small>
    <small><strong>On Order Stock:</strong> <?=$quantityFormat($batchItem['on_order_stock']??0)?></small>
   <?php else: ?>—<?php endif; ?>
  </td>
  <td class="marketplace-inventory-reorder-info">
   <?php if($batchItem): ?>
    <small><strong>Reorder Status:</strong> <span class="marketplace-inventory-status marketplace-reorder-status-<?=e($batchReorderClass)?>"><?=e($batchStatuses['reorder_status'])?></span></small>
    <small><strong>Reorder Quantity:</strong> <?=$quantityFormat($batchItem['reorder_quantity']??0)?></small>
    <small><strong>Reorder Point:</strong> <?=$quantityFormat($batchItem['reorder_point']??0)?></small>
   <?php else: ?>—<?php endif; ?>
  </td>

  <td class="marketplace-inventory-actions-cell">
   <div class="marketplace-inventory-actions">
    <?php if($batchFirst && ($item['linked_seller_account_id'] ?? null) === null): ?><a class="btn light marketplace-inventory-action-button marketplace-add-batch-lot" title="Add Batch/Lot" aria-label="Add Batch/Lot for <?=e((string)$item['product_name'])?> <?=e((string)($item['variation_label']??''))?>" href="admin.php?section=marketplace&amp;marketplace_tab=inventory&amp;add_inventory_product=<?=(int)$item['linked_product_id']?><?php if(!empty($item['linked_variation_id'])): ?>&amp;add_inventory_variation=<?=(int)$item['linked_variation_id']?><?php endif; ?>">Add Batch/Lot</a><?php endif; ?>
    <?php if($batchItem): ?><a class="btn light marketplace-inventory-action-button marketplace-inventory-view-open" title="View this batch/lot inventory record" href="admin.php?section=marketplace&amp;marketplace_tab=inventory&amp;view_inventory=<?=$batchId?>">View</a><?php endif; ?>
   </div>
  </td>
 </tr>
 <?php $batchFirst=false; endforeach; endforeach; ?>
</tbody></table></div>
 <div class="marketplace-products-pagination marketplace-products-pagination-bottom><span class="muted" id="marketplace-inventory-page-info-bottom" aria-live="polite"></span><div class="gallery-page-controls"><button type="button" class="btn light" id="marketplace-inventory-first-bottom">First</button><button type="button" class="btn light" id="marketplace-inventory-prev-bottom">Previous</button><span id="marketplace-inventory-page-numbers-bottom" class="gallery-page-numbers" aria-label="Inventory page numbers"></span><button type="button" class="btn light" id="marketplace-inventory-next-bottom">Next</button><button type="button" class="btn light" id="marketplace-inventory-last-bottom">Last</button></div></div>
 <script>
 (function(){
  const table=document.querySelector('.marketplace-inventory-table');if(!table)return;
  const rows=Array.from(table.querySelectorAll('tbody tr')),filter=document.getElementById('marketplace-inventory-filter'),size=document.getElementById('marketplace-inventory-page-size');
  const infoTop=document.getElementById('marketplace-inventory-page-info-top'),infoBottom=document.getElementById('marketplace-inventory-page-info-bottom'),numbersTop=document.getElementById('marketplace-inventory-page-numbers-top'),numbersBottom=document.getElementById('marketplace-inventory-page-numbers-bottom');
  const first=[document.getElementById('marketplace-inventory-first-top'),document.getElementById('marketplace-inventory-first-bottom')].filter(Boolean),previous=[document.getElementById('marketplace-inventory-prev-top'),document.getElementById('marketplace-inventory-prev-bottom')].filter(Boolean),next=[document.getElementById('marketplace-inventory-next-top'),document.getElementById('marketplace-inventory-next-bottom')].filter(Boolean),last=[document.getElementById('marketplace-inventory-last-top'),document.getElementById('marketplace-inventory-last-bottom')].filter(Boolean);
  let page=1;
  const inventoryGroups=(()=>{const groups=new Map();rows.forEach(row=>{const key=row.dataset.inventoryGroup||('row-'+rows.indexOf(row));if(!groups.has(key))groups.set(key,[]);groups.get(key).push(row);});return Array.from(groups.values());})();
  const matches=()=>{const query=(filter?.value||'').trim().toLocaleLowerCase();return inventoryGroups.map(group=>{if(!query)return {rows:group,batchOnly:false};const batchMatches=group.filter(row=>(row.dataset.inventoryBatch||'').toLocaleLowerCase().includes(query));if(batchMatches.length)return {rows:batchMatches,batchOnly:true};const productMatch=group.some(row=>(row.dataset.inventoryName+' '+row.dataset.inventoryCode+' '+row.textContent).toLocaleLowerCase().includes(query));return productMatch?{rows:group,batchOnly:false}:null;}).filter(Boolean);};
  const drawNumbers=container=>{if(!container)return;container.replaceChildren();const found=matches(),per=Math.max(1,Number(size?.value)||10),pages=Math.max(1,Math.ceil(found.length/per)),max=7;let start=Math.max(1,page-Math.floor(max/2)),end=Math.min(pages,start+max-1);start=Math.max(1,end-max+1);const add=n=>{const button=document.createElement('button');button.type='button';button.className='btn light gallery-page-number'+(n===page?' is-active':'');button.textContent=String(n);button.setAttribute('aria-label','Page '+n);if(n===page)button.setAttribute('aria-current','page');button.addEventListener('click',()=>{page=n;render();});container.append(button);};if(start>1){add(1);if(start>2){const dots=document.createElement('span');dots.className='muted';dots.textContent='…';container.append(dots);}}for(let n=start;n<=end;n++)add(n);if(end<pages){if(end<pages-1){const dots=document.createElement('span');dots.className='muted';dots.textContent='…';container.append(dots);}add(pages);}};
  const render=()=>{const found=matches(),per=Math.max(1,Number(size?.value)||10),pages=Math.max(1,Math.ceil(found.length/per));page=Math.min(page,pages);const start=found.length?(page-1)*per:0,end=Math.min(start+per,found.length),pageResults=found.slice(start,end),visibleRows=new Set(pageResults.flatMap(result=>result.rows));table.querySelectorAll('.marketplace-inventory-product-search-clone').forEach(cell=>cell.remove());table.querySelectorAll('td.marketplace-inventory-product').forEach(cell=>cell.hidden=false);pageResults.filter(result=>result.batchOnly).forEach(result=>{const source=inventoryGroups.find(group=>group.includes(result.rows[0]))?.map(row=>row.querySelector('td.marketplace-inventory-product')).find(Boolean);if(!source||!result.rows.length)return;source.hidden=true;const clone=source.cloneNode(true);clone.hidden=false;clone.classList.add('marketplace-inventory-product-search-clone');clone.rowSpan=result.rows.length;result.rows[0].insertBefore(clone,result.rows[0].children[1]||null);});rows.forEach(row=>{row.hidden=!visibleRows.has(row);});const summary=found.length?'Showing '+(start+1)+'–'+end+' of '+found.length+' variations':'Showing 0–0 of 0 variations';if(infoTop)infoTop.textContent=summary;if(infoBottom)infoBottom.textContent=summary;drawNumbers(numbersTop);drawNumbers(numbersBottom);first.forEach(button=>button.disabled=page<=1);previous.forEach(button=>button.disabled=page<=1);next.forEach(button=>button.disabled=page>=pages);last.forEach(button=>button.disabled=page>=pages);};
  filter?.addEventListener('input',()=>{page=1;render();});size?.addEventListener('change',()=>{page=1;render();});first.forEach(button=>button.addEventListener('click',()=>{page=1;render();}));previous.forEach(button=>button.addEventListener('click',()=>{page=Math.max(1,page-1);render();}));next.forEach(button=>button.addEventListener('click',()=>{page=Math.min(Math.max(1,Math.ceil(matches().length/Math.max(1,Number(size?.value)||10))),page+1);render();}));last.forEach(button=>button.addEventListener('click',()=>{page=Math.max(1,Math.ceil(matches().length/Math.max(1,Number(size?.value)||10)));render();}));render();
 })();
 </script>
 <form id="marketplace-inventory-bulk-form" method="post" action="admin.php?section=marketplace&amp;marketplace_tab=inventory"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="marketplace_delete_inventory"></form>
 
 <div class="account-status-modal users-delete-confirm-modal marketplace-product-delete-confirm-overlay" id="marketplace-inventory-delete-confirm-modal" hidden><div class="account-status-modal-card marketplace-product-delete-confirm-card" role="dialog" aria-modal="true" aria-labelledby="marketplace-inventory-delete-confirm-title"><div class="account-status-modal-icon" aria-hidden="true">!</div><h2 id="marketplace-inventory-delete-confirm-title">Delete Confirmation Notice</h2><div id="marketplace-inventory-delete-confirm-copy"><p>Are you sure you want to delete the selected inventory record?</p></div><div id="marketplace-inventory-delete-confirm-list" class="marketplace-product-delete-list"></div><div class="users-delete-modal-actions"><button type="button" class="btn light" id="marketplace-inventory-delete-cancel">Cancel</button><button type="button" class="btn bulk-delete" id="marketplace-inventory-delete-confirm">Delete</button></div></div></div>
 <?php if($marketplaceDeletedInventoryCount>0): ?><div class="account-status-modal users-delete-success-modal marketplace-product-delete-success-overlay" id="marketplace-inventory-delete-success-modal" role="dialog" aria-modal="true" aria-labelledby="marketplace-inventory-delete-success-title"><div class="account-status-modal-card marketplace-product-delete-success-card"><div class="account-status-modal-icon" aria-hidden="true">✓</div><h2 id="marketplace-inventory-delete-success-title">Delete Inventory Successful</h2><p><?php if($marketplaceDeletedInventoryCount===1): $deletedInventory=$marketplaceDeletedInventoryDetails[0]; ?>The inventory record for <strong class="marketplace-delete-name"><?=e((string)$deletedInventory['product_name'])?></strong> with product ID <strong class="marketplace-delete-code"><?=e((string)($deletedInventory['product_code']??''))?></strong> has been successfully deleted<?php else: ?><strong class="marketplace-delete-count"><?=number_format($marketplaceDeletedInventoryCount)?></strong> selected inventory records have been successfully deleted<?php endif; ?>.</p><button type="button" class="btn" id="marketplace-inventory-delete-success-close">OK</button></div></div><?php endif; ?>
 <script>
 (()=>{
  const table=document.querySelector('.marketplace-inventory-table');if(!table)return;
  const selectAll=document.getElementById('marketplace-inventory-select-all'),deleteButton=document.getElementById('marketplace-inventory-delete-selected'),bulkForm=document.getElementById('marketplace-inventory-bulk-form');
  const modal=document.getElementById('marketplace-inventory-delete-confirm-modal'),copy=document.getElementById('marketplace-inventory-delete-confirm-copy'),list=document.getElementById('marketplace-inventory-delete-confirm-list'),confirmButton=document.getElementById('marketplace-inventory-delete-confirm'),cancelButton=document.getElementById('marketplace-inventory-delete-cancel');
  let confirmed=false;
  const boxes=()=>Array.from(table.querySelectorAll('.marketplace-inventory-select'));
  const selected=()=>boxes().filter(box=>box.checked);
  const escapeText=value=>String(value??'').replace(/[&<>"']/g,char=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
  const sync=()=>{const allBoxes=boxes(),chosen=selected(),disabled=chosen.length===0;if(deleteButton){deleteButton.disabled=disabled;deleteButton.setAttribute('aria-disabled',String(disabled));}if(selectAll){const checked=allBoxes.filter(box=>box.checked).length;selectAll.checked=allBoxes.length>0&&checked===allBoxes.length;selectAll.indeterminate=checked>0&&checked<allBoxes.length;selectAll.disabled=allBoxes.length===0;}allBoxes.forEach(box=>box.closest('tr')?.classList.toggle('is-selected',box.checked));};
  const close=()=>{if(modal)modal.hidden=true;};
  const prepare=()=>{const chosen=selected().map(box=>box.closest('tr')).filter(Boolean);if(!chosen.length)return;const count=chosen.length;if(copy)copy.innerHTML='<p>Are you sure you want to delete the selected inventory record'+(count===1?'?':'s?')+' This will permanently remove the selected inventory data. The associated product records will remain in the Products page.</p>';if(list){list.classList.toggle('is-single-product',count===1);list.classList.toggle('is-multiple-products',count>1);list.innerHTML=count===1?'<div class="marketplace-product-delete-detail"><span>Product Name:</span> <strong class="marketplace-delete-name">'+escapeText(chosen[0].dataset.inventoryName)+'</strong></div><div class="marketplace-product-delete-detail"><span>Product ID:</span> <strong class="marketplace-delete-code">'+escapeText(chosen[0].dataset.inventoryCode)+'</strong></div>':'<div class="marketplace-product-delete-table-wrap"><table class="marketplace-product-delete-table"><thead><tr><th scope="col" aria-label="Row number"></th><th scope="col">Product ID</th><th scope="col">Product Name</th></tr></thead><tbody>'+chosen.map((row,index)=>'<tr><td class="marketplace-delete-row-number">'+(index+1)+'.</td><td class="marketplace-delete-product-id-cell"><strong class="marketplace-delete-code">'+escapeText(row.dataset.inventoryCode)+'</strong></td><td class="marketplace-delete-product-name-cell"><strong class="marketplace-delete-name">'+escapeText(row.dataset.inventoryName)+'</strong></td></tr>').join('')+'</tbody></table></div>';}if(modal)modal.hidden=false;};
  deleteButton?.addEventListener('click',event=>{event.preventDefault();prepare();});
  cancelButton?.addEventListener('click',close);
  confirmButton?.addEventListener('click',()=>{if(!selected().length){close();sync();return;}confirmed=true;close();bulkForm?.requestSubmit();});
  bulkForm?.addEventListener('submit',event=>{if(!confirmed){event.preventDefault();prepare();return;}confirmed=false;selected().forEach(box=>{const input=document.createElement('input');input.type='hidden';input.name='selected_inventory[]';input.value=box.value;bulkForm.append(input);});});
  selectAll?.addEventListener('change',()=>{boxes().forEach(box=>{box.checked=selectAll.checked;});sync();});
  table.addEventListener('change',event=>{if(event.target instanceof HTMLInputElement&&event.target.matches('.marketplace-inventory-select'))sync();});
  document.getElementById('marketplace-inventory-filter')?.addEventListener('input',sync);
  document.getElementById('marketplace-inventory-delete-success-close')?.addEventListener('click',()=>{window.location.href='admin.php?section=marketplace&marketplace_tab=inventory';});
  sync();
 })();
 </script><?php endif; ?>
</section>
<?php if($marketplaceAddInventoryProduct): ?>
<div class="account-status-modal marketplace-category-modal" id="marketplace-inventory-add-modal">
 <div class="account-status-modal-card marketplace-product-add-card" role="dialog" aria-modal="true" aria-labelledby="marketplace-inventory-add-title">
  <h2 id="marketplace-inventory-add-title">Add Inventory</h2>
  <p class="marketplace-inventory-product-summary">You are about to add inventory records for the Product Name: <strong><?=e((string)$marketplaceAddInventoryProduct['product_name'])?></strong> / <strong><?=e((string)($marketplaceAddInventoryProduct['brand']??'—'))?></strong> / <strong><?=e((string)($marketplaceAddInventoryProduct['model']??'—'))?></strong> with Product ID: <strong><?=e((string)($marketplaceAddInventoryProduct['product_code']??''))?></strong>.</p><?php if(!empty($marketplaceAddInventoryProduct['variation_label'])): ?><p class="marketplace-inventory-product-summary">Variation: <strong><?=e((string)$marketplaceAddInventoryProduct['variation_label'])?></strong></p><?php endif; ?>
  <form class="marketplace-form" id="marketplace-add-inventory-form" method="post" action="admin.php?section=marketplace&amp;marketplace_tab=inventory">
   <input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="marketplace_save_inventory"><input type="hidden" name="inventory_id" value="0">
   <input type="hidden" name="inventory_product_id" value="<?=(int)$marketplaceAddInventoryProduct['id']?>"><input type="hidden" name="inventory_variation_id" value="<?=(int)$marketplaceAddInventoryVariationId?>">
   <input type="hidden" name="source_inventory_id" value="<?=(int)$marketplaceAddInventorySourceId?>">
   <input type="hidden" name="sold" value="0">
   <div class="wide marketplace-batch-entry-group">
    <label>Batch No. / Lot No. *</label>
    <input name="batch_number" required maxlength="100" placeholder="Enter batch/lot number" autofocus>
   </div>
   <label>Quantity to Add *<input type="text" inputmode="decimal" class="marketplace-formatted-number" data-decimals="2" name="quantity_to_add" id="marketplace-quantity-to-add" required value=""></label>
   <label>Current Stock on Hand<input type="text" inputmode="decimal" class="marketplace-formatted-number" data-decimals="2" id="marketplace-current-stock-on-hand" readonly value="<?=e(number_format($marketplaceAddInventoryCurrentStock,2,'.',','))?>"></label>
   <label>Stock Value<input type="text" inputmode="decimal" class="marketplace-formatted-number" data-decimals="2" id="marketplace-stock-value" readonly value=""></label>
   <fieldset class="wide marketplace-inventory-formula-fieldset">
    <legend>A. Safety Stock Level</legend>
    <p class="marketplace-inventory-formula-note">Calculated automatically using maximum demand and lead time compared with average demand and lead time.</p>
    <p class="marketplace-inventory-formula-equation">Safety Stock Level = (Max Daily Usage * Max Lead Time) - (Average Daily Usage * Average Lead Time)</p>
    <label>Average Daily Usage (quantity/day)<input type="text" inputmode="decimal" class="marketplace-formatted-number" data-decimals="2" name="average_daily_usage" id="marketplace-average-daily-usage" value=""></label>
    <label>Max Daily Usage (quantity/day)<input type="text" inputmode="decimal" class="marketplace-formatted-number" data-decimals="2" name="max_daily_usage" id="marketplace-max-daily-usage" value=""></label>
    <label>Average Lead Time (number of days)<input type="text" inputmode="decimal" class="marketplace-formatted-number" data-decimals="2" name="average_lead_time" id="marketplace-average-lead-time" value=""></label>
    <label>Max Lead Time (number of days)<input type="text" inputmode="decimal" class="marketplace-formatted-number" data-decimals="2" name="max_lead_time" id="marketplace-max-lead-time" value=""></label>
    <label>Safety Stock Level<input type="text" inputmode="decimal" class="marketplace-formatted-number" data-decimals="2" name="safety_stock_level" id="marketplace-safety-stock-level" readonly value=""></label>
    <label>Reorder Point<input type="text" inputmode="decimal" class="marketplace-formatted-number" data-decimals="2" name="reorder_point" id="marketplace-reorder-point" readonly value=""></label>
   </fieldset>
   <fieldset class="wide marketplace-inventory-formula-fieldset">
    <legend>B. Reorder Quantity</legend>
    <p class="marketplace-inventory-formula-note">Calculated automatically from target stock, stock on hand, incoming stock, and backorders.</p>
    <p class="marketplace-inventory-formula-equation">Reorder Quantity = Target Stock Level - (Stock on Hand + On Order Stock - Backorders)</p>
    <label>Target Stock Level<input type="text" inputmode="decimal" class="marketplace-formatted-number" data-decimals="2" name="target_stock_level" id="marketplace-target-stock-level" value=""></label>
    <label>On Order Stock<input type="text" inputmode="decimal" class="marketplace-formatted-number" data-decimals="2" name="on_order_stock" id="marketplace-on-order-stock" value=""></label>
    <label>Backorders<input type="text" inputmode="decimal" class="marketplace-formatted-number" data-decimals="2" name="backorders" id="marketplace-backorders" value=""></label>
    <label>Reorder Quantity<input type="text" inputmode="decimal" class="marketplace-formatted-number" data-decimals="2" name="reorder_quantity" id="marketplace-reorder-quantity" readonly value=""></label>
   </fieldset>
   <label>Expiration Date<div class="marketplace-inventory-date-wrap"><input type="text" id="marketplace-expiration-date-display" placeholder="MMMM dd, YYYY" readonly autocomplete="off" aria-label="Expiration Date, formatted as Month day, year"><button type="button" class="marketplace-inventory-date-trigger" id="marketplace-expiration-date-trigger" aria-label="Choose expiration date"><span aria-hidden="true">▦</span></button><input type="date" id="marketplace-expiration-date-picker" aria-hidden="true" tabindex="-1"></div><input type="hidden" name="expiration_date" id="marketplace-expiration-date"></label>
   <label>Reorder Status<select id="marketplace-reorder-status-display" disabled aria-disabled="true" tabindex="-1" style="background:#3b393b!important;color:#d8d1d7!important;opacity:.78;cursor:not-allowed"><option value="Sufficient">Sufficient</option><option value="Low Stock">Low Stock</option><option value="Critical">Critical</option><option value="On Order">On Order</option><option value="Overstocked">Overstocked</option></select><input type="hidden" name="inventory_status" id="marketplace-reorder-status" value="Sufficient"></label>
   <label>Stock Status<select name="stock_status" required><option>Available</option><option>On Hand</option><option>Reserved</option><option>In Transit</option><option>Expired</option><option>Damaged</option><option>Quarantined</option><option>Out of Stock</option></select></label>
   <div class="wide marketplace-category-modal-actions"><a class="btn light" href="admin.php?section=marketplace&amp;marketplace_tab=inventory">Cancel</a><button class="btn" type="submit">Save</button></div>
  </form>
 </div>
</div>
<script>
(()=> {
 const form=document.getElementById('marketplace-add-inventory-form');
 if(!form)return;
 const $=selector=>form.querySelector(selector.startsWith('#')?selector:'[name="'+selector+'"]');
 const raw=name=>String($(name)?.value||'').replace(/,/g,'').trim();
 const num=name=>{const value=parseFloat(raw(name));return Number.isFinite(value)?value:0;};
 const fmt=value=>Math.max(0,value).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
 const reorderStatusDisplay=$('#marketplace-reorder-status-display');
 const reorderStatusHidden=$('#marketplace-reorder-status');
 const statusColors={'Sufficient':'#23864f','Low Stock':'#c47a20','Critical':'#b8323b','Overstocked':'#b59a24','On Order':'#75c9e8'};
 const updateReorderStatus=(stock,reorderPoint,onOrder)=>{
   let status='Sufficient';
   if(onOrder>0)status='On Order';
   else if(reorderPoint>0 && stock<reorderPoint*0.20)status='Critical';
   else if(reorderPoint>0 && stock<reorderPoint)status='Low Stock';
   else if(reorderPoint>0 && stock>reorderPoint*1.20)status='Overstocked';
   reorderStatusDisplay.value=status;
   reorderStatusHidden.value=status;
   reorderStatusDisplay.style.setProperty('background-color',statusColors[status],'important');
   reorderStatusDisplay.style.setProperty('border-color',statusColors[status],'important');
   reorderStatusDisplay.style.setProperty('color','#fff','important');
 };
 const productPrice=<?=json_encode((float)($marketplaceAddInventoryProduct['selling_price']??$marketplaceAddInventoryProduct['retail_price']??0))?>;
 const originalStock=<?=json_encode($marketplaceAddInventoryCurrentStock)?>;
 const refresh=()=>{
   // Always read the current raw values (not formatted display strings) before recalculating.

   const safetyInputsEntered=['average_daily_usage','max_daily_usage','average_lead_time','max_lead_time'].some(name=>raw(name)!=='');
   const reorderInputsEntered=['add_quantity','target_stock_level','on_order_stock','backorders'].some(name=>raw(name)!=='');
   const quantity=num('add_quantity');
   const stock=originalStock+quantity;
   const averageDemand=num('average_daily_usage');
   const maximumDemand=num('max_daily_usage');
   const averageLeadDays=num('average_lead_time');
   const maximumLeadDays=num('max_lead_time');
   // Safety Stock = (Maximum Daily Usage × Maximum Lead Time)
   //              - (Average Daily Usage × Average Lead Time).
   const safetyStock=(maximumDemand*maximumLeadDays)-(averageDemand*averageLeadDays);
   const safety=Math.max(0,safetyStock);
   const reorderPoint=(averageDemand*averageLeadDays)+safety;
   // Reorder Quantity = Target Stock - (Stock on Hand + On Order - Backorders).
   const reorderQty=Math.max(0,num('target_stock_level')-(stock+num('on_order_stock')-num('backorders')));
   $('#marketplace-stock-on-hand').value=fmt(stock);
   $('#marketplace-stock-value').value=fmt(quantity*productPrice);
   $('#marketplace-safety-stock-level').value=safetyInputsEntered?fmt(safety):'';
   $('#marketplace-reorder-point').value=safetyInputsEntered?fmt(reorderPoint):'';
   $('#marketplace-reorder-quantity').value=reorderInputsEntered?fmt(reorderQty):'';
   updateReorderStatus(stock,reorderPoint,num('on_order_stock'));
 };
 const groupInteger=value=>value.replace(/\B(?=(\d{3})+(?!\d))/g,',');
 form.querySelectorAll('input[data-decimals]').forEach(input=>{
   input.addEventListener('input',()=>{
     const start=input.selectionStart??input.value.length;
     const before=input.value.slice(0,start);
     const clean=input.value.replace(/,/g,'').replace(/[^0-9.]/g,'');
     const pieces=clean.split('.');
     const integer=pieces.shift();
     const decimals=pieces.join('').slice(0,2);
     const formatted=groupInteger(integer)+(clean.includes('.')?'.'+decimals:'');
     const commasBefore=(before.match(/,/g)||[]).length;
     input.value=formatted;
     const commasAfter=(formatted.slice(0,Math.max(0,start+((formatted.match(/,/g)||[]).length-commasBefore))).match(/,/g)||[]).length;
     const newPosition=Math.min(formatted.length,start+(commasAfter-commasBefore));
     try{input.setSelectionRange(newPosition,newPosition);}catch(e){}
     refresh();
   });
   input.addEventListener('blur',()=>{
     const value=raw(input.name);
     input.value=value===''?'':fmt(parseFloat(value)||0);
     refresh();
   });
 });
 // Explicitly recalculate whenever any formula input changes. This also covers
 // keyboard, paste, autofill, and native input/change interactions.
 ['add_quantity','average_daily_usage','max_daily_usage','average_lead_time','max_lead_time','target_stock_level','on_order_stock','backorders'].forEach(name=>{
   const field=$(name);
   if(!field)return;
   field.addEventListener('input',refresh);
   field.addEventListener('change',refresh);
   field.addEventListener('keyup',refresh);
 });
 const display=$('#marketplace-expiration-date-display');
 const picker=$('#marketplace-expiration-date-picker');
 const hidden=$('#marketplace-expiration-date');
 const openPicker=()=>{
   if(typeof picker.showPicker==='function'){try{picker.showPicker();return;}catch(e){}}
   picker.focus();picker.click();
 };
 display.addEventListener('click',openPicker);
 $('#marketplace-expiration-date-trigger').addEventListener('click',openPicker);
 picker.addEventListener('change',()=>{
   if(!picker.value){display.value='';hidden.value='';return;}
   const [year,month,day]=picker.value.split('-').map(Number);
   const selected=new Date(year,month-1,day);
   display.value=selected.toLocaleDateString('en-US',{month:'long',day:'2-digit',year:'numeric'});
   hidden.value=display.value;
 });
 form.addEventListener('submit',()=>{
   // The visible date is always submitted in the required Month dd, YYYY format.
   hidden.value=display.value;
 });
 refresh();
})();
</script>
<?php endif; ?>
<?php if($marketplaceEditInventoryId > 0 && $marketplaceInventoryForm): ?>
<div class="account-status-modal marketplace-category-modal" id="marketplace-inventory-edit-modal">
 <div class="account-status-modal-card marketplace-product-add-card" role="dialog" aria-modal="true" aria-labelledby="marketplace-inventory-edit-title">
  <h2 id="marketplace-inventory-edit-title">Edit Inventory</h2>
  <p class="marketplace-inventory-product-summary">You are updating inventory records for the Product Name: <strong style="color:#e7c94b;font-weight:900"><?=e((string)$marketplaceInventoryForm['product_name'])?></strong> with Brand/Model: <strong style="color:#e7c94b;font-weight:900"><?=e((string)($marketplaceInventoryForm['brand']??'—'))?></strong> / <strong style="color:#e7c94b;font-weight:900"><?=e((string)($marketplaceInventoryForm['model']??'—'))?></strong> under Product ID: <strong style="color:#e7c94b;font-weight:900"><?=e((string)($marketplaceInventoryForm['product_code']??''))?></strong>.</p>
  <form class="marketplace-form" id="marketplace-edit-inventory-form" method="post" action="admin.php?section=marketplace&amp;marketplace_tab=inventory">
   <input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="marketplace_save_inventory"><input type="hidden" name="inventory_id" value="<?=(int)$marketplaceInventoryForm['id']?>">
   <input type="hidden" name="inventory_product_id" value="<?=(int)$marketplaceInventoryForm['product_id']?>"><input type="hidden" name="inventory_variation_id" value="<?=(int)($marketplaceInventoryForm['variation_id']??0)?>">
   <input type="hidden" name="sold" value="<?=e((string)($marketplaceInventoryForm['sold']??0))?>">
   <input type="hidden" name="supply_chain_type" value="<?=e((string)($marketplaceInventoryForm['supply_chain_type']??$marketplaceInventoryForm['supply_chain_entity']??'Manufacturer'))?>">
   <input type="hidden" name="manufacturer" value="<?=e((string)($marketplaceInventoryForm['manufacturer']??''))?>">
   <input type="hidden" name="country_of_origin" value="<?=e((string)($marketplaceInventoryForm['country_of_origin']??''))?>">
   <input type="hidden" name="retail_price" value="<?=e((string)($marketplaceInventoryForm['retail_price']??0))?>">
   <input type="hidden" name="vat_rate" value="<?=e((string)((float)($marketplaceInventoryForm['vat_rate']??0)*100))?>">
   <input type="hidden" name="percentage_tax_rate" value="<?=e((string)((float)($marketplaceInventoryForm['percentage_tax_rate']??0)*100))?>">
   <input type="hidden" name="income_tax_rate" value="<?=e((string)((float)($marketplaceInventoryForm['income_tax_rate']??0)*100))?>">
   <input type="hidden" name="withholding_tax_rate" value="<?=e((string)((float)($marketplaceInventoryForm['withholding_tax_rate']??0)*100))?>">
   <input type="hidden" name="other_tax_rate" value="<?=e((string)((float)($marketplaceInventoryForm['other_tax_rate']??0)*100))?>">
   <div class="wide marketplace-batch-entry-group">
    <label for="marketplace-edit-batch-number">Batch No. / Lot No. *</label>
    <input type="text" name="batch_number" id="marketplace-edit-batch-number" value="<?=e((string)($marketplaceInventoryForm['batch_number']??''))?>" readonly aria-readonly="true" style="background:#e5e7eb!important;color:#6b7280!important;border-color:#cbd5e1!important;cursor:not-allowed!important">
   </div>
   <label>Added Quantity (Latest Update)<input type="text" inputmode="decimal" class="marketplace-formatted-number" data-decimals="2" name="quantity_to_add" id="marketplace-quantity-to-add" readonly value="<?=e($quantityFormat($marketplaceInventoryForm['added_quantity']??0))?>"></label>
   <label>Add Quantity<input type="text" inputmode="decimal" class="marketplace-formatted-number" data-decimals="2" name="add_quantity" id="marketplace-add-quantity" value="" placeholder="Enter additional quantity"></label>
   <label>Current Stock on Hand<input type="text" inputmode="decimal" class="marketplace-formatted-number" data-decimals="2" id="marketplace-current-stock-on-hand-edit" readonly value="<?=e($quantityFormat($marketplaceInventoryForm['stock_on_hand']??0))?>"></label>
   <label>Stock Value<input type="text" inputmode="decimal" class="marketplace-formatted-number" data-decimals="2" id="marketplace-stock-value" readonly value="<?=e($quantityFormat((float)($marketplaceInventoryForm['stock_on_hand']??0)*(float)($marketplaceInventoryForm['selling_price']??$marketplaceInventoryForm['unit_price']??0)))?>"></label>
   <fieldset class="wide marketplace-inventory-formula-fieldset">
    <legend>A. Safety Stock Level</legend>
    <p class="marketplace-inventory-formula-note">Calculated automatically using maximum demand and lead time compared with average demand and lead time.</p>
    <p class="marketplace-inventory-formula-equation">Safety Stock Level = (Max Daily Usage * Max Lead Time) - (Average Daily Usage * Average Lead Time)</p>
    <label>Average Daily Usage (quantity/day)<input type="text" inputmode="decimal" class="marketplace-formatted-number" data-decimals="2" name="average_daily_usage" id="marketplace-average-daily-usage" value="<?=e($quantityFormat($marketplaceInventoryForm['average_daily_usage']??0))?>"></label>
    <label>Max Daily Usage (quantity/day)<input type="text" inputmode="decimal" class="marketplace-formatted-number" data-decimals="2" name="max_daily_usage" id="marketplace-max-daily-usage" value="<?=e($quantityFormat($marketplaceInventoryForm['max_daily_usage']??0))?>"></label>
    <label>Average Lead Time (number of days)<input type="text" inputmode="decimal" class="marketplace-formatted-number" data-decimals="2" name="average_lead_time" id="marketplace-average-lead-time" value="<?=e($quantityFormat($marketplaceInventoryForm['average_lead_time']??0))?>"></label>
    <label>Max Lead Time (number of days)<input type="text" inputmode="decimal" class="marketplace-formatted-number" data-decimals="2" name="max_lead_time" id="marketplace-max-lead-time" value="<?=e($quantityFormat($marketplaceInventoryForm['max_lead_time']??0))?>"></label>
    <label>Safety Stock Level<input type="text" inputmode="decimal" class="marketplace-formatted-number" data-decimals="2" name="safety_stock_level" id="marketplace-safety-stock-level" readonly value=""></label>
    <label>Reorder Point<input type="text" inputmode="decimal" class="marketplace-formatted-number" data-decimals="2" name="reorder_point" id="marketplace-reorder-point" readonly value=""></label>
   </fieldset>
   <fieldset class="wide marketplace-inventory-formula-fieldset">
    <legend>B. Reorder Quantity</legend>
    <p class="marketplace-inventory-formula-note">Calculated automatically from target stock, stock on hand, incoming stock, and backorders.</p>
    <p class="marketplace-inventory-formula-equation">Reorder Quantity = Target Stock Level - (Stock on Hand + On Order Stock - Backorders)</p>
    <label>Stock on Hand<input type="text" inputmode="decimal" class="marketplace-formatted-number" data-decimals="2" name="stock_on_hand" id="marketplace-stock-on-hand" readonly value="<?=e($quantityFormat($marketplaceInventoryForm['stock_on_hand']??0))?>"></label>
    <label>Target Stock Level<input type="text" inputmode="decimal" class="marketplace-formatted-number" data-decimals="2" name="target_stock_level" id="marketplace-target-stock-level" value="<?=e($quantityFormat($marketplaceInventoryForm['target_stock_level']??0))?>"></label>
    <label>On Order Stock<input type="text" inputmode="decimal" class="marketplace-formatted-number" data-decimals="2" name="on_order_stock" id="marketplace-on-order-stock" value="<?=e($quantityFormat($marketplaceInventoryForm['on_order_stock']??0))?>"></label>
    <label>Backorders<input type="text" inputmode="decimal" class="marketplace-formatted-number" data-decimals="2" name="backorders" id="marketplace-backorders" value="<?=e($quantityFormat($marketplaceInventoryForm['backorders']??0))?>"></label>
    <label>Reorder Quantity<input type="text" inputmode="decimal" class="marketplace-formatted-number" data-decimals="2" name="reorder_quantity" id="marketplace-reorder-quantity" readonly value=""></label>
   </fieldset>
   <label>Expiration Date<div class="marketplace-inventory-date-wrap" style="display:flex!important;flex-direction:row!important;align-items:center!important;gap:6px!important;position:relative!important;width:100%!important;min-width:0!important"><input type="text" id="marketplace-edit-expiration-date-display" placeholder="MMMM dd, YYYY" value="<?=!empty($marketplaceInventoryForm['expiration_date'])?e(date('F d, Y',strtotime((string)$marketplaceInventoryForm['expiration_date']))):''?>" readonly autocomplete="off" aria-label="Expiration Date, formatted as Month day, year" style="display:block!important;flex:1 1 auto!important;width:1px!important;min-width:0!important;box-sizing:border-box!important"><button type="button" class="marketplace-inventory-date-trigger" id="marketplace-edit-expiration-date-trigger" aria-label="Choose expiration date" style="display:inline-flex!important;flex:0 0 38px!important;width:38px!important;min-width:38px!important;height:38px!important;min-height:38px!important;align-items:center!important;justify-content:center!important;box-sizing:border-box!important"><span aria-hidden="true">▦</span></button><input type="date" id="marketplace-edit-expiration-date-picker" aria-hidden="true" tabindex="-1" style="position:absolute!important;right:0!important;bottom:0!important;width:1px!important;min-width:1px!important;max-width:1px!important;height:1px!important;min-height:1px!important;max-height:1px!important;padding:0!important;margin:0!important;border:0!important;opacity:0!important;clip-path:inset(50%)!important;overflow:hidden!important;pointer-events:none!important"></div><input type="hidden" name="expiration_date" id="marketplace-edit-expiration-date" value="<?=!empty($marketplaceInventoryForm['expiration_date'])?e(date('F d, Y',strtotime((string)$marketplaceInventoryForm['expiration_date']))):''?>"></label>
   <label>Reorder Status<select id="marketplace-reorder-status-display" disabled aria-disabled="true" tabindex="-1" style="background:#3b393b!important;color:#d8d1d7!important;opacity:.78;cursor:not-allowed"><option value="Sufficient">Sufficient</option><option value="Low Stock">Low Stock</option><option value="Critical">Critical</option><option value="On Order">On Order</option><option value="Overstocked">Overstocked</option></select><input type="hidden" name="inventory_status" id="marketplace-reorder-status" value="Sufficient"></label>
   <label>Stock Status<select name="stock_status" required><?php foreach(['Available','On Hand','Reserved','In Transit','Expired','Damaged','Quarantined','Out of Stock'] as $stockOption): ?><option <?=((string)($marketplaceInventoryForm['stock_status']??'Available')===$stockOption)?'selected':''?>><?=e($stockOption)?></option><?php endforeach; ?></select></label>
   <div class="wide marketplace-category-modal-actions"><a class="btn light" href="admin.php?section=marketplace&amp;marketplace_tab=inventory">Cancel</a><button class="btn" type="submit">Update Inventory</button></div>
  </form>
 </div>
</div>
<script>
(()=> {
 const form=document.getElementById('marketplace-edit-inventory-form');
 if(!form)return;
 const $=selector=>form.querySelector(selector.startsWith('#')?selector:'[name="'+selector+'"]');
 const raw=name=>String($(name)?.value||'').replace(/,/g,'').trim();
 const num=name=>{const value=parseFloat(raw(name));return Number.isFinite(value)?value:0;};
 const fmt=value=>Math.max(0,value).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
 const reorderStatusDisplay=$('#marketplace-reorder-status-display');
 const reorderStatusHidden=$('#marketplace-reorder-status');
 const statusColors={'Sufficient':'#23864f','Low Stock':'#c47a20','Critical':'#b8323b','Overstocked':'#b59a24','On Order':'#75c9e8'};
 const updateReorderStatus=(stock,reorderPoint,onOrder)=>{
   let status='Sufficient';
   if(onOrder>0)status='On Order';
   else if(reorderPoint>0 && stock<reorderPoint*0.20)status='Critical';
   else if(reorderPoint>0 && stock<reorderPoint)status='Low Stock';
   else if(reorderPoint>0 && stock>reorderPoint*1.20)status='Overstocked';
   reorderStatusDisplay.value=status;
   reorderStatusHidden.value=status;
   reorderStatusDisplay.style.setProperty('background-color',statusColors[status],'important');
   reorderStatusDisplay.style.setProperty('border-color',statusColors[status],'important');
   reorderStatusDisplay.style.setProperty('color','#fff','important');
 };
 const productPrice=<?=json_encode((float)($marketplaceInventoryForm['retail_price']??0))?>;
 const originalStock=<?=json_encode((float)($marketplaceInventoryForm['stock_on_hand']??0))?>;
 const refresh=()=>{
   // Always read the current raw values (not formatted display strings) before recalculating.
   const quantityEntered=true;
   const safetyInputsEntered=['average_daily_usage','max_daily_usage','average_lead_time','max_lead_time'].some(name=>raw(name)!=='');
   const reorderInputsEntered=['quantity_to_add','target_stock_level','on_order_stock','backorders'].some(name=>raw(name)!=='');
   const quantity=num('add_quantity');
   const stock=originalStock+quantity;
   const averageDemand=num('average_daily_usage');
   const maximumDemand=num('max_daily_usage');
   const averageLeadDays=num('average_lead_time');
   const maximumLeadDays=num('max_lead_time');
   // Safety Stock = (Maximum Daily Usage × Maximum Lead Time)
   //              - (Average Daily Usage × Average Lead Time).
   const safetyStock=(maximumDemand*maximumLeadDays)-(averageDemand*averageLeadDays);
   const safety=Math.max(0,safetyStock);
   const reorderPoint=(averageDemand*averageLeadDays)+safety;
   // Reorder Quantity = Target Stock - (Stock on Hand + On Order - Backorders).
   const reorderQty=Math.max(0,num('target_stock_level')-(stock+num('on_order_stock')-num('backorders')));
   $('#marketplace-current-stock-on-hand-edit').value=fmt(stock);$('#marketplace-stock-on-hand').value=fmt(stock);
   $('#marketplace-stock-value').value=fmt(stock*productPrice);
   $('#marketplace-safety-stock-level').value=safetyInputsEntered?fmt(safety):'';
   $('#marketplace-reorder-point').value=safetyInputsEntered?fmt(reorderPoint):'';
   $('#marketplace-reorder-quantity').value=reorderInputsEntered?fmt(reorderQty):'';
   updateReorderStatus(stock,reorderPoint,num('on_order_stock'));
 };
 const groupInteger=value=>value.replace(/\B(?=(\d{3})+(?!\d))/g,',');
 form.querySelectorAll('input[data-decimals]').forEach(input=>{
   input.addEventListener('input',()=>{
     const start=input.selectionStart??input.value.length;
     const before=input.value.slice(0,start);
     const clean=input.value.replace(/,/g,'').replace(/[^0-9.]/g,'');
     const pieces=clean.split('.');
     const integer=pieces.shift();
     const decimals=pieces.join('').slice(0,2);
     const formatted=groupInteger(integer)+(clean.includes('.')?'.'+decimals:'');
     const commasBefore=(before.match(/,/g)||[]).length;
     input.value=formatted;
     const commasAfter=(formatted.slice(0,Math.max(0,start+((formatted.match(/,/g)||[]).length-commasBefore))).match(/,/g)||[]).length;
     const newPosition=Math.min(formatted.length,start+(commasAfter-commasBefore));
     try{input.setSelectionRange(newPosition,newPosition);}catch(e){}
     refresh();
   });
   input.addEventListener('blur',()=>{
     const value=raw(input.name);
     input.value=value===''?'':fmt(parseFloat(value)||0);
     refresh();
   });
 });
 // Explicitly recalculate whenever any formula input changes. This also covers
 // keyboard, paste, autofill, and native input/change interactions.
 ['quantity_to_add','average_daily_usage','max_daily_usage','average_lead_time','max_lead_time','target_stock_level','on_order_stock','backorders'].forEach(name=>{
   const field=$(name);
   if(!field)return;
   field.addEventListener('input',refresh);
   field.addEventListener('change',refresh);
   field.addEventListener('keyup',refresh);
 });
 const display=$('#marketplace-edit-expiration-date-display');
 const picker=$('#marketplace-edit-expiration-date-picker');
 const hidden=$('#marketplace-edit-expiration-date');
 const openPicker=()=>{
   if(typeof picker.showPicker==='function'){try{picker.showPicker();return;}catch(e){}}
   picker.focus();picker.click();
 };
 display.addEventListener('click',openPicker);
 $('#marketplace-edit-expiration-date-trigger').addEventListener('click',openPicker);
 picker.addEventListener('change',()=>{
   if(!picker.value){display.value='';hidden.value='';return;}
   const [year,month,day]=picker.value.split('-').map(Number);
   const selected=new Date(year,month-1,day);
   display.value=selected.toLocaleDateString('en-US',{month:'long',day:'2-digit',year:'numeric'});
   hidden.value=display.value;
 });
 form.addEventListener('submit',()=>{
   // The visible date is always submitted in the required Month dd, YYYY format.
   hidden.value=display.value;
 });
 refresh();
})();
</script>
<?php endif; ?>
<?php if($marketplaceInventoryCreateSuccess !== null): ?><div class="marketplace-category-delete-success-overlay" id="marketplace-inventory-create-success-modal"><section class="marketplace-category-delete-success-card" role="dialog" aria-modal="true" aria-labelledby="marketplace-inventory-create-success-title"><div class="marketplace-category-delete-success-mark" aria-hidden="true">✓</div><h2 id="marketplace-inventory-create-success-title">Add Inventory Successful</h2><p>Inventory records of <strong style="color:#e34b62;font-weight:900"><?=e($marketplaceInventoryCreateSuccess['product_name'])?></strong> with product ID <strong style="color:#e7c94b;font-weight:900"><?=e($marketplaceInventoryCreateSuccess['product_id'])?></strong> has been successfully updated.</p><a class="marketplace-category-delete-success-ok" href="admin.php?section=marketplace&amp;marketplace_tab=inventory">OK</a></section></div><?php endif; ?>
<?php if($marketplaceInventoryUpdateSuccess !== null): ?><div class="marketplace-category-delete-success-overlay" id="marketplace-inventory-update-success-modal"><section class="marketplace-category-delete-success-card" role="dialog" aria-modal="true" aria-labelledby="marketplace-inventory-update-success-title"><div class="marketplace-category-delete-success-mark" aria-hidden="true">✓</div><h2 id="marketplace-inventory-update-success-title">Update Inventory Successful</h2><p>Inventory records of <strong style="color:#e34b62;font-weight:900"><?=e($marketplaceInventoryUpdateSuccess['product_name'])?></strong> with product ID <strong style="color:#e7c94b;font-weight:900"><?=e($marketplaceInventoryUpdateSuccess['product_id'])?></strong> has been successfully updated.</p><a class="marketplace-category-delete-success-ok" href="admin.php?section=marketplace&amp;marketplace_tab=inventory">OK</a></section></div><?php endif; ?>
<script>
(function(){
 const taxFields=['vat_rate','percentage_tax_rate','income_tax_rate','withholding_tax_rate','other_tax_rate'];
 document.querySelectorAll('#marketplace-inventory-add-modal form,#marketplace-inventory-edit-modal form').forEach(function(form){
  const retail=form.querySelector('[name="retail_price"]');
  const selling=form.querySelector('[name="selling_price"]');
  if(!retail||!selling)return;
  function recalculate(){
   const totalRate=taxFields.reduce(function(sum,name){
    const field=form.querySelector('[name="'+name+'"]');
    const value=field?Number(String(field.value).replace(/[,%]/g,'')):0;
    return sum+(Number.isFinite(value)&&value>0?value/100:0);
   },0);
   const base=Math.max(0,Number(String(retail.value).replace(/,/g,''))||0);
   selling.value=(Math.round((base*(1+totalRate)+Number.EPSILON)*100)/100).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
  }
  taxFields.forEach(function(name){const field=form.querySelector('[name="'+name+'"]');if(field)field.addEventListener('input',recalculate);});
  retail.addEventListener('input',recalculate);
  recalculate();
 });
 document.querySelectorAll('.marketplace-tax-formatted').forEach(function(field){
   const formatTaxInput=function(){
    let value=String(field.value).replace(/%/g,'').replace(/[^0-9.]/g,'');
    const dot=value.indexOf('.');
    if(dot!==-1)value=value.slice(0,dot+1)+value.slice(dot+1).replace(/\\./g,'').slice(0,2);
    field.value=value===''?'':value+'%';
    field.setSelectionRange(field.value.length,field.value.length);
   };
   field.addEventListener('input',formatTaxInput);
   field.addEventListener('blur',function(){
    if(field.value==='')return;
    const value=Number(String(field.value).replace('%',''));
    field.value=Number.isFinite(value)?Math.min(100,Math.max(0,value)).toFixed(2)+'%':'';
   });
   if(field.value!==''){
    const value=Number(String(field.value).replace('%',''));
    field.value=Number.isFinite(value)?Math.min(100,Math.max(0,value)).toFixed(2)+'%':'';
   }
  });
 document.querySelectorAll('.marketplace-formatted-number').forEach(function(field){
  const decimals=Number(field.dataset.decimals||2);
  const clean=value=>{
   let raw=String(value).replace(/,/g,'').replace(/[^0-9.]/g,'');
   const dot=raw.indexOf('.');
   if(dot!==-1)raw=raw.slice(0,dot+1)+raw.slice(dot+1).replace(/\./g,'');
   if(dot!==-1)raw=raw.slice(0,dot+1)+raw.slice(dot+1,dot+1+decimals);
   return raw;
  };
  const format=value=>{
   const raw=clean(value);
   if(raw==='')return '';
   const parts=raw.split('.');
   const integer=(parts[0]||'0').replace(/\B(?=(\d{3})+(?!\d))/g,',');
   return integer+(parts.length>1?'.'+parts[1].padEnd(decimals,'0').slice(0,decimals):'.'+'0'.repeat(decimals));
  };
  const formatWhileTyping=()=>{
   const start=field.selectionStart??field.value.length;
   const before=clean(field.value.slice(0,start));
   const raw=clean(field.value);
   if(raw===''){field.value='';return;}
   const parts=raw.split('.');
   const integer=(parts[0]||'0');
   const next=integer.replace(/\B(?=(\d{3})+(?!\d))/g,',')+(parts.length>1?'.'+parts[1]:'');
   field.value=next;
   let caret=0,seen=0;
   while(caret<next.length&&seen<before.length){if(/[0-9.]/.test(next[caret]))seen++;caret++;}
   field.setSelectionRange(caret,caret);
  };
  field.addEventListener('input',formatWhileTyping);
  field.addEventListener('focus',()=>{field.value=String(field.value).replace(/,/g,'');});
  field.addEventListener('blur',()=>{field.value=format(field.value);});
  field.form?.addEventListener('submit',()=>{field.value=String(field.value).replace(/,/g,'');});
  field.value=format(field.value);
 });
})();
</script>
<?php if($marketplaceInventoryReadOnly && $marketplaceInventoryForm): ?><div class="account-status-modal marketplace-category-modal" id="marketplace-inventory-view-modal"><div class="account-status-modal-card marketplace-product-add-card" role="dialog" aria-modal="true" aria-labelledby="marketplace-inventory-view-title"><h2 id="marketplace-inventory-view-title">Batch/Lot Inventory Details</h2><p><strong>Product:</strong> <?=e((string)$marketplaceInventoryForm['product_name'])?></p><p><strong>Product ID:</strong> <?=e((string)($marketplaceInventoryForm['product_code']??'—'))?></p><p><strong>Batch No./Lot No.:</strong> <?=e((string)($marketplaceInventoryForm['batch_number']??'—'))?></p><p><strong>SKU:</strong> <?=e((string)$marketplaceInventoryForm['sku'])?></p><p><strong>Storage Location:</strong> <?=e((string)($marketplaceInventoryForm['storage_location']??'—'))?></p><p><strong>Stock Status:</strong> <?=e($deriveMarketplaceInventoryStatuses($marketplaceInventoryForm)['stock_status'])?></p><p><strong>Reorder Status:</strong> <?=e($deriveMarketplaceInventoryStatuses($marketplaceInventoryForm)['reorder_status'])?></p><p><strong>Added Quantity:</strong> <?=$quantityFormat($marketplaceInventoryForm['added_quantity']??0)?></p><p><strong>Stock on Hand:</strong> <?=$quantityFormat($marketplaceInventoryForm['stock_on_hand'])?></p><p><strong>Sold Quantity:</strong> <?=$quantityFormat($marketplaceInventoryForm['sold'])?></p><p><strong>Available Stock:</strong> <?=$quantityFormat(max(0,(float)$marketplaceInventoryForm['stock_on_hand']-(float)$marketplaceInventoryForm['sold']))?></p><p><strong>On Order Stock:</strong> <?=$quantityFormat($marketplaceInventoryForm['on_order_stock']??0)?></p><p><strong>Safety Stock Level:</strong> <?=$quantityFormat($marketplaceInventoryForm['safety_stock_level']??0)?></p><p><strong>Reorder Point:</strong> <?=$quantityFormat($marketplaceInventoryForm['reorder_point']??0)?></p><p><strong>Reorder Quantity:</strong> <?=$quantityFormat($marketplaceInventoryForm['reorder_quantity']??0)?></p><p><strong>Target Stock Level:</strong> <?=$quantityFormat($marketplaceInventoryForm['target_stock_level']??0)?></p><p><strong>Backorders:</strong> <?=$quantityFormat($marketplaceInventoryForm['backorders']??0)?></p><p><strong>Stock Value:</strong> <?=$money($marketplaceInventoryForm['stock_value']??0)?></p><p><strong>Retail Price:</strong> <?=$money($marketplaceInventoryForm['retail_price'])?></p><p><strong>Selling Price:</strong> <?=$money($marketplaceInventoryForm['selling_price'])?></p><p><strong>Unit Price:</strong> <?=$money($marketplaceInventoryForm['unit_price'])?></p><p><strong>Value-Added Tax:</strong> <?=$taxFormat($marketplaceInventoryForm['vat_rate'])?></p><p><strong>Percentage Tax:</strong> <?=$taxFormat($marketplaceInventoryForm['percentage_tax_rate'])?></p><p><strong>Income Tax:</strong> <?=$taxFormat($marketplaceInventoryForm['income_tax_rate'])?></p><p><strong>Withholding Tax:</strong> <?=$taxFormat($marketplaceInventoryForm['withholding_tax_rate'])?></p><p><strong>Other Taxes:</strong> <?=$taxFormat($marketplaceInventoryForm['other_tax_rate'])?></p><p><strong>All Taxes:</strong> <?=$taxFormat($marketplaceInventoryForm['tax_rate'])?></p><p><strong>Manufacturer:</strong> <?=e((string)($marketplaceInventoryForm['manufacturer']??''))?></p><p><strong>Supply Chain Entity:</strong> <?=e((string)($marketplaceInventoryForm['supply_chain_type']??$marketplaceInventoryForm['supply_chain_entity']??''))?></p><p><strong>Country of Origin:</strong> <?=e((string)($marketplaceInventoryForm['country_of_origin']??''))?></p><p><strong>Expiration Date:</strong> <?=!empty($marketplaceInventoryForm['expiration_date'])?e(date('F d, Y',strtotime((string)$marketplaceInventoryForm['expiration_date']))):'—'?></p><p><strong>Last Updated:</strong> <?=e((string)($marketplaceInventoryForm['last_updated_details']??$marketplaceInventoryForm['updated_at']??'—'))?></p><a class="btn light" href="admin.php?section=marketplace&amp;marketplace_tab=inventory">Close</a></div></div><?php endif; ?>
<?php elseif($marketplaceTab==='purchases'): ?>
<section class="panel admin-panel"><div class="admin-panel-head"><h2>Purchase Orders &amp; Receiving</h2><span class="status"><?=count($marketplacePurchaseRows)?> product lines</span></div>
<?php if(!$marketplacePurchaseRows): ?><div class="marketplace-empty">No purchases have been recorded yet. Purchase records will appear here when a checkout or sales workflow is connected.</div><?php else: ?>
<div class="table-wrap"><table class="marketplace-table"><thead><tr><th>Product Photo</th><th>Purchase Order No.</th><th>Product Name / Details</th><th>Total Purchases</th><th>Net Income</th><th>Last Purchase</th><th>Actions</th></tr></thead><tbody>
<?php foreach($marketplacePurchaseRows as $purchase): ?><tr id="purchase-record-<?=(int)$purchase['id']?>"><td><?php if($purchase['photo_path']): ?><img class="marketplace-photo" src="<?=e((string)$purchase['photo_path'])?>" alt="<?=e($purchase['product_name_snapshot'])?>"><?php else: ?><div class="marketplace-photo"></div><?php endif; ?></td><td><strong><?=e($purchase['purchase_order_no'])?></strong></td><td><strong><?=e($purchase['product_name_snapshot'])?></strong><small><?=e((string)$purchase['category_snapshot'])?> · <?=e((string)$purchase['brand_snapshot'])?> · <?=e((string)$purchase['model_snapshot'])?></small><small><?=e((string)$purchase['description_snapshot'])?></small></td><td><?=(int)$purchase['quantity']?></td><td><?=$money($purchase['net_income'])?></td><td><?=$date($purchase['purchased_at'])?></td><td><div class="marketplace-actions"><a class="btn light" href="#purchase-record-<?=(int)$purchase['id']?>">View</a><button class="btn" type="button" onclick="window.print()">Print</button></div></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></section>

<?php elseif($marketplaceTab==='invoices'): ?>
<section class="panel admin-panel"><div class="admin-panel-head"><h2>Sales Billing &amp; Outflow</h2><span class="status"><?=count($marketplaceInvoiceRows)?> invoice lines</span></div>
<?php if(!$marketplaceInvoiceRows): ?><div class="marketplace-empty">No invoices have been issued yet. Invoice records will appear here when a checkout or sales workflow is connected.</div><?php else: ?>
<div class="table-wrap"><table class="marketplace-table"><thead><tr><th>Invoice No.</th><th>Product Name / Details</th><th>Buyer</th><th>Quantity Purchased</th><th>Unit Price</th><th>Tax</th><th>Total Price</th><th>Actions</th></tr></thead><tbody>
<?php foreach($marketplaceInvoiceRows as $invoice): ?><tr id="invoice-record-<?=e(rawurlencode((string)$invoice['invoice_no']))?>"><td><strong><?=e($invoice['invoice_no'])?></strong></td><td><strong><?=e($invoice['product_name_snapshot'])?></strong><small><?=e((string)$invoice['category_snapshot'])?> · <?=e((string)$invoice['brand_snapshot'])?> · <?=e((string)$invoice['model_snapshot'])?></small><small><?=e((string)$invoice['description_snapshot'])?></small></td><td><?=e($invoice['buyer_name'])?></td><td><?=(int)$invoice['quantity']?></td><td><?=$money($invoice['unit_price'])?></td><td><?=number_format((float)$invoice['tax_rate'],3)?>%</td><td><?=$money($invoice['total_price'])?></td><td><div class="marketplace-actions"><a class="btn light" href="#invoice-record-<?=e(rawurlencode((string)$invoice['invoice_no']))?>">View</a><button class="btn" type="button" onclick="window.print()">Print</button></div></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></section>
<?php endif; ?>


<style id="marketplace-inventory-match-my-inventory">
.marketplace-inventory-table-wrap{width:100%!important;max-width:100%!important;overflow-x:hidden!important;box-sizing:border-box!important}
.marketplace-inventory-table{width:100%!important;min-width:0!important;max-width:100%!important;table-layout:fixed!important;border-collapse:collapse!important;color:#f2e8ec!important;font:11px Ubuntu,sans-serif!important}
.marketplace-inventory-table th,.marketplace-inventory-table td{box-sizing:border-box!important;padding:7px 4px!important;border-bottom:1px solid #49313a!important;text-align:left!important;vertical-align:top!important;overflow-wrap:anywhere!important;word-break:normal!important;font-family:Ubuntu,sans-serif!important;font-size:11px!important;line-height:normal!important}
.marketplace-inventory-table th{background:#241820!important;color:#f1dce3!important;letter-spacing:0!important;white-space:normal!important}
.marketplace-inventory-table th:first-child,.marketplace-inventory-table td:first-child{width:40px!important;min-width:40px!important;max-width:40px!important;text-align:center!important}
.marketplace-inventory-table th:nth-child(2),.marketplace-inventory-table td:nth-child(2){width:24%!important}
.marketplace-inventory-table th:nth-child(3),.marketplace-inventory-table td:nth-child(3){width:13%!important}
.marketplace-inventory-table th:nth-child(4),.marketplace-inventory-table td:nth-child(4){width:23%!important}
.marketplace-inventory-table th:nth-child(5),.marketplace-inventory-table td:nth-child(5){width:17%!important}
.marketplace-inventory-table th:nth-child(6),.marketplace-inventory-table td:nth-child(6){width:160px!important}
.marketplace-inventory-product{min-width:0!important;max-width:none!important;overflow-wrap:anywhere!important;word-break:normal!important}
.marketplace-inventory-product strong{display:block!important;margin:0 0 5px!important;color:var(--text)!important;font:700 11px Ubuntu,sans-serif!important}
.marketplace-inventory-product small,.marketplace-inventory-table td small{display:block!important;margin-top:4px!important;white-space:normal!important;line-height:normal!important;font:11px Ubuntu,sans-serif!important;overflow-wrap:anywhere!important;word-break:normal!important}
.marketplace-inventory-batch-cell{min-width:0!important;overflow-wrap:anywhere!important;word-break:normal!important}
.marketplace-inventory-batch-entry,.marketplace-inventory-batch-metrics{display:grid!important;gap:5px!important;padding:0 0 7px!important;margin:0!important;border-bottom:1px solid rgba(255,255,255,.10)!important}
.marketplace-inventory-record,.marketplace-inventory-checkbox-record{min-height:0!important;gap:5px!important;padding:0 0 7px!important;margin:0!important;align-content:start!important}
.marketplace-inventory-status{display:inline-block!important;max-width:100%!important;padding:4px 6px!important;border-radius:5px!important;font:700 11px/1.3 Ubuntu,sans-serif!important;white-space:normal!important;overflow-wrap:anywhere!important}
.marketplace-inventory-table .marketplace-edit-batch-lot{display:inline-flex!important;justify-self:start!important;width:max-content!important;min-width:0!important;max-width:100%!important;margin-top:2px!important;padding:5px 8px!important;border:1px solid rgba(104,196,235,.7)!important;border-radius:6px!important;background:#add8e6!important;color:#17242b!important;font:700 11px Ubuntu,sans-serif!important;line-height:normal!important;white-space:normal!important;overflow-wrap:anywhere!important;text-decoration:none!important}
.marketplace-inventory-table .marketplace-inventory-actions{min-width:0!important;display:flex!important;flex-direction:row!important;align-items:flex-start!important;justify-content:flex-start!important;gap:7px!important;white-space:normal!important}
.marketplace-inventory-table .marketplace-inventory-actions .btn,.marketplace-inventory-table .marketplace-inventory-action-button{width:auto!important;min-width:54px!important;max-width:100%!important;flex:0 1 auto!important;height:auto!important;min-height:28px!important;padding:5px 8px!important;font:700 11px Ubuntu,sans-serif!important;line-height:normal!important;white-space:normal!important}
.marketplace-inventory-checkbox-record{display:flex!important;align-items:flex-start!important;justify-content:center!important}
.marketplace-inventory-checkbox-record input{margin:0 auto!important}
.marketplace-inventory-table .marketplace-inventory-variation-highlight{display:block!important;margin-top:4px!important;padding:4px 7px!important;border:1px solid #68c4eb!important;border-radius:5px!important;background:#4bb4e129!important;color:#c7efff!important}
.marketplace-inventory-table .marketplace-inventory-variation-highlight strong,.marketplace-inventory-table .marketplace-inventory-variation-highlight span{font:11px Ubuntu,sans-serif!important}
</style>


<style id="marketplace-batch-row-dividers">
/* One continuous divider for each batch/lot across the aligned inventory columns. */
.marketplace-inventory-table .marketplace-inventory-batch-metrics{border-bottom:0!important}
.marketplace-inventory-table .marketplace-inventory-batch-entry,
.marketplace-inventory-table .marketplace-inventory-record,
.marketplace-inventory-table .marketplace-inventory-checkbox-record{
 box-sizing:border-box!important;
 border-bottom:1px solid rgba(255,255,255,.18)!important;
 padding-bottom:7px!important;
 margin-bottom:0!important;
}
.marketplace-inventory-table .marketplace-inventory-batch-entry:last-child,
.marketplace-inventory-table .marketplace-inventory-record:last-child,
.marketplace-inventory-table .marketplace-inventory-checkbox-record:last-child{border-bottom:0!important}
</style>
<script id="marketplace-batch-row-divider-alignment">
(function(){
 const table=document.querySelector('.marketplace-inventory-table');
 if(!table)return;
 const alignBatchDividers=()=>{
  table.querySelectorAll('tbody tr').forEach(row=>{
   const columns=[
    row.querySelector('.marketplace-product-select-cell .marketplace-inventory-batch-metrics'),
    row.querySelector('.marketplace-inventory-batch-cell > .marketplace-inventory-batch-metrics'),
    row.querySelector('.marketplace-inventory-stock-info > .marketplace-inventory-batch-metrics'),
    row.querySelector('.marketplace-inventory-reorder-info > .marketplace-inventory-batch-metrics'),
    row.querySelector('.marketplace-inventory-actions-cell > .marketplace-inventory-actions-metrics')
   ].filter(Boolean);
   columns.forEach(group=>group.querySelectorAll(':scope > .marketplace-inventory-batch-entry,:scope > .marketplace-inventory-record,:scope > .marketplace-inventory-checkbox-record').forEach(entry=>{entry.style.minHeight='0px';}));
   const entries=columns.map(group=>Array.from(group.children).filter(el=>el.matches('.marketplace-inventory-batch-entry,.marketplace-inventory-record,.marketplace-inventory-checkbox-record')));
   const count=Math.max(0,...entries.map(list=>list.length));
   for(let i=0;i<count;i++){
    const batchEntries=entries.map(list=>list[i]).filter(Boolean);
    const height=Math.max(0,...batchEntries.map(el=>el.getBoundingClientRect().height));
    batchEntries.forEach(el=>{el.style.minHeight=Math.ceil(height)+'px';});
   }
  });
 };
 alignBatchDividers();
 window.addEventListener('load',alignBatchDividers,{once:true});
 window.addEventListener('resize',alignBatchDividers);
 if(document.fonts&&document.fonts.ready)document.fonts.ready.then(alignBatchDividers);
 const observer=new MutationObserver(alignBatchDividers);
 observer.observe(table,{childList:true,subtree:true,characterData:true});
})();
</script>


<style id="marketplace-actions-per-batch-alignment">
.marketplace-inventory-table .marketplace-inventory-actions-cell{min-width:0!important}
.marketplace-inventory-table .marketplace-inventory-actions-metrics{display:grid!important;gap:0!important}
.marketplace-inventory-table .marketplace-inventory-actions-metrics .marketplace-inventory-record{display:flex!important;flex-direction:column!important;align-items:flex-start!important;justify-content:flex-start!important;gap:6px!important;min-width:0!important}
.marketplace-inventory-table .marketplace-inventory-actions-metrics .marketplace-inventory-action-button{display:inline-flex!important;flex:0 1 auto!important;width:auto!important;min-width:54px!important;max-width:100%!important;height:auto!important;min-height:28px!important;padding:5px 8px!important;font:700 11px Ubuntu,sans-serif!important;white-space:normal!important}
</style>


<style id="marketplace-batch-record-horizontal-separators">
/* The horizontal rule is the batch/lot row separator: one aligned rule beneath
   the same batch record in Batch/Lot, Stock, Reorder and Actions columns. */
.marketplace-inventory-table td.marketplace-inventory-batch-cell > .marketplace-inventory-batch-metrics,
.marketplace-inventory-table td.marketplace-inventory-stock-info > .marketplace-inventory-batch-metrics,
.marketplace-inventory-table td.marketplace-inventory-reorder-info > .marketplace-inventory-batch-metrics,
.marketplace-inventory-table td.marketplace-inventory-actions-cell > .marketplace-inventory-actions-metrics,
.marketplace-inventory-table td.marketplace-product-select-cell > .marketplace-inventory-batch-metrics{border:0!important}
.marketplace-inventory-table .marketplace-inventory-batch-entry.marketplace-inventory-record,
.marketplace-inventory-table .marketplace-inventory-checkbox-record{
 display:flex!important;
 box-sizing:border-box!important;
 border-bottom:1px solid rgba(255,255,255,.22)!important;
 padding-bottom:8px!important;
 margin:0!important;
}
.marketplace-inventory-table .marketplace-inventory-stock-info .marketplace-inventory-record,
.marketplace-inventory-table .marketplace-inventory-reorder-info .marketplace-inventory-record{
 display:flex!important;
 flex-direction:column!important;
 align-items:flex-start!important;
}
.marketplace-inventory-table .marketplace-inventory-batch-entry:last-child,
.marketplace-inventory-table .marketplace-inventory-checkbox-record:last-child{border-bottom:0!important}
</style>


<style id="marketplace-inventory-exact-my-inventory-layout">
.marketplace-inventory-table-wrap{width:100%;max-width:100%;overflow-x:hidden;border:1px solid #4b303b;border-radius:9px}
.marketplace-inventory-table{width:100%;min-width:0;max-width:100%;table-layout:fixed;border-collapse:collapse;color:#f2e8ec;font:11px Ubuntu,sans-serif}
.marketplace-inventory-table th,.marketplace-inventory-table td{box-sizing:border-box;padding:7px 4px;border-bottom:1px solid #49313a;text-align:left;vertical-align:top;overflow-wrap:anywhere;word-break:normal;font:11px Ubuntu,sans-serif}
.marketplace-inventory-table th,.marketplace-inventory-table td,.marketplace-inventory-table td small,.marketplace-inventory-table td strong,.marketplace-inventory-table td button{font-size:11px}
.marketplace-inventory-table td small{display:block;margin-top:4px;color:#c8b4bc;font-size:11px}
.marketplace-inventory-table th{background:#241820;color:#f1dce3}
.marketplace-inventory-table th:first-child,.marketplace-inventory-table td:first-child{width:40px;text-align:center}
.marketplace-inventory-table th:nth-child(2){width:24%}
.marketplace-inventory-table th:nth-child(3){width:13%}
.marketplace-inventory-table th:nth-child(4){width:23%}
.marketplace-inventory-table th:nth-child(5){width:17%}
.marketplace-inventory-table th:nth-child(6){width:160px}
.marketplace-inventory-table .marketplace-inventory-product{vertical-align:top;text-align:left}
.marketplace-inventory-table .marketplace-inventory-variation-highlight{display:inline-block;padding:4px 7px;border:1px solid #68c4eb;border-radius:5px;background:#4bb4e129;color:#c7efff}
.marketplace-inventory-table .marketplace-edit-batch-lot{display:flex;width:max-content;max-width:100%;margin-top:7px;padding:5px 8px;border:1px solid rgba(226,174,111,.45);border-radius:6px;background:#add8e6;color:#17242b;font:700 11px Ubuntu,sans-serif;cursor:pointer;text-decoration:none}
.marketplace-inventory-table .marketplace-inventory-status{display:inline-block;padding:4px 6px;border-radius:5px;font-weight:700;line-height:1.3;white-space:normal}
.marketplace-inventory-table .marketplace-inventory-actions{display:flex;gap:5px;flex-wrap:wrap;align-items:flex-start}
.marketplace-inventory-table .marketplace-inventory-actions .btn,.marketplace-inventory-table .marketplace-inventory-action-button{display:inline-flex;width:auto;max-width:100%;min-height:28px;padding:6px 8px;font:600 11px Ubuntu,sans-serif;white-space:normal}
.marketplace-inventory-table .marketplace-inventory-actions .marketplace-add-batch-lot{background:#185b39;color:#c8f0d7}
.marketplace-inventory-table .marketplace-inventory-actions .marketplace-inventory-view-open{background:#21171d;color:#f0c4cf}
.marketplace-inventory-table tbody tr:last-child td{border-bottom:0}
</style>
<style id="marketplace-total-stock-column">.marketplace-inventory-table .marketplace-inventory-total-stock{vertical-align:top!important;text-align:left!important;font:11px Ubuntu,sans-serif!important;overflow-wrap:anywhere!important}.marketplace-inventory-table .marketplace-inventory-total-stock strong{display:block!important;font:700 11px Ubuntu,sans-serif!important}.marketplace-inventory-table .marketplace-inventory-total-stock b{display:block!important;margin-top:5px!important;color:#f0c94a!important;font:700 11px Ubuntu,sans-serif!important}.marketplace-inventory-table th:nth-child(6){width:14%!important}.marketplace-inventory-table th:nth-child(7){width:130px!important}</style>

<style id="marketplace-my-inventory-checkbox-style">
.marketplace-table input[type="checkbox"],
.marketplace-inventory-table input[type="checkbox"],
#marketplace-sellers-select-all,#marketplace-category-select-all,#marketplace-products-select-all,#marketplace-inventory-select-all{
 appearance:none!important;-webkit-appearance:none!important;
 width:19px!important;height:19px!important;min-width:19px!important;min-height:19px!important;
 margin:0!important;border:1.5px solid #a72d48!important;border-radius:5px!important;
 background:linear-gradient(145deg,#35131f,#1b1016)!important;cursor:pointer;
 display:inline-grid!important;place-content:center!important;vertical-align:middle;box-sizing:border-box!important;
}
.marketplace-table input[type="checkbox"]:checked,
.marketplace-inventory-table input[type="checkbox"]:checked,
#marketplace-sellers-select-all:checked,#marketplace-category-select-all:checked,#marketplace-products-select-all:checked,#marketplace-inventory-select-all:checked{
 background:linear-gradient(135deg,#8f243b,#c43d57)!important;border-color:#ed8498!important;
 box-shadow:0 0 0 2px rgba(190,52,75,.14)!important;
}
.marketplace-table input[type="checkbox"]:checked:after,
.marketplace-inventory-table input[type="checkbox"]:checked:after,
#marketplace-sellers-select-all:checked:after,#marketplace-category-select-all:checked:after,#marketplace-products-select-all:checked:after,#marketplace-inventory-select-all:checked:after{
 content:"✓";font:700 13px Ubuntu,sans-serif;color:#fff;
}
.marketplace-table input[type="checkbox"]:indeterminate,
.marketplace-inventory-table input[type="checkbox"]:indeterminate,
#marketplace-sellers-select-all:indeterminate,#marketplace-category-select-all:indeterminate,#marketplace-products-select-all:indeterminate,#marketplace-inventory-select-all:indeterminate{background:#a72d48!important}
.marketplace-table input[type="checkbox"]:focus-visible,.marketplace-inventory-table input[type="checkbox"]:focus-visible{outline:2px solid #ed8498!important;outline-offset:2px!important}
</style>


<style id="marketplace-my-inventory-selected-row-highlight">
/* Match My Inventory selection feedback: selected records receive a maroon row highlight. */
.marketplace-table tbody tr:has(input[type="checkbox"]:checked) > td,
.marketplace-inventory-table tbody tr:has(input[type="checkbox"]:checked) > td{
 background:linear-gradient(90deg,rgba(151,35,61,.28),rgba(151,35,61,.16))!important;
 border-top:1px solid rgba(237,132,152,.38)!important;
 border-bottom:1px solid rgba(237,132,152,.38)!important;
}
.marketplace-table tbody tr:has(input[type="checkbox"]:checked) > td:first-child,
.marketplace-inventory-table tbody tr:has(input[type="checkbox"]:checked) > td:first-child{
 box-shadow:inset 3px 0 0 #c43d57!important;
}
.marketplace-table tbody tr:has(input[type="checkbox"]:checked):hover > td,
.marketplace-inventory-table tbody tr:has(input[type="checkbox"]:checked):hover > td{
 background:linear-gradient(90deg,rgba(177,43,72,.36),rgba(177,43,72,.22))!important;
}
</style>

<style id="marketplace-exact-my-inventory-row-highlight">
/* Exact My Inventory selection treatment: a single subtle background on the row. */
.marketplace-table tbody tr.is-selected,
.marketplace-inventory-table tbody tr.is-selected{background:#8b1f3024!important}
.marketplace-table tbody tr.is-selected>td,
.marketplace-inventory-table tbody tr.is-selected>td{
 background:transparent!important;border-top-color:inherit!important;border-bottom-color:inherit!important;box-shadow:none!important
}
</style>
<script id="marketplace-exact-my-inventory-selection-sync">
(()=>{const sync=box=>{if(!(box instanceof HTMLInputElement)||box.type!=='checkbox')return;const row=box.closest('.marketplace-table tbody tr,.marketplace-inventory-table tbody tr');if(row)row.classList.toggle('is-selected',!!row.querySelector('input[type="checkbox"]:checked'));};document.addEventListener('change',event=>sync(event.target));document.addEventListener('DOMContentLoaded',()=>document.querySelectorAll('.marketplace-table tbody tr,.marketplace-inventory-table tbody tr').forEach(row=>{const box=row.querySelector('input[type="checkbox"]');if(box)sync(box);}));})();
</script>

<style id="marketplace-seller-accounts-my-inventory-table-design">
/* Seller Accounts: mirror My Inventory's compact fixed-width table presentation. */
.marketplace-seller-overview .table-wrap{
 width:100%;max-width:100%;overflow-x:hidden;border:1px solid #4b303b;border-radius:9px
}
.marketplace-seller-overview .marketplace-seller-table{
 width:100%!important;min-width:0!important;max-width:100%;table-layout:fixed!important;
 border-collapse:collapse!important;color:#f2e8ec;font:11px Ubuntu,sans-serif!important
}
.marketplace-seller-overview .marketplace-seller-table th,
.marketplace-seller-overview .marketplace-seller-table td{
 box-sizing:border-box;padding:7px 4px!important;border-bottom:1px solid #49313a!important;
 text-align:left;vertical-align:top!important;overflow-wrap:anywhere;word-break:normal;
 font:11px Ubuntu,sans-serif!important;line-height:1.35
}
.marketplace-seller-overview .marketplace-seller-table th{
 background:#241820!important;color:#f1dce3!important;font-size:11px!important;
 font-weight:700;text-transform:none;letter-spacing:normal
}
.marketplace-seller-overview .marketplace-seller-table td strong,
.marketplace-seller-overview .marketplace-seller-table td small{font-size:11px!important;line-height:1.35}
.marketplace-seller-overview .marketplace-seller-table th:first-child,
.marketplace-seller-overview .marketplace-seller-table td:first-child{
 width:5%!important;text-align:center
}
.marketplace-seller-overview .marketplace-seller-table th:nth-child(2){width:19%}
.marketplace-seller-overview .marketplace-seller-table th:nth-child(3){width:18%}
.marketplace-seller-overview .marketplace-seller-table th:nth-child(4){width:12%}
.marketplace-seller-overview .marketplace-seller-table th:nth-child(5){width:13%}
.marketplace-seller-overview .marketplace-seller-table th:nth-child(6){width:12%}
.marketplace-seller-overview .marketplace-seller-table th:nth-child(7){width:21%}
.marketplace-seller-overview .marketplace-seller-actions{
 min-height:0!important;gap:5px!important;align-items:flex-start!important;flex-wrap:wrap
}
.marketplace-seller-overview .marketplace-seller-actions .marketplace-seller-view-open{
 min-width:48px!important;padding:5px 7px!important;font:11px Ubuntu,sans-serif!important
}
.marketplace-seller-overview .marketplace-seller-actions .user-toggle{
 min-width:88px!important;height:28px!important;padding:3px 7px!important;font:11px Ubuntu,sans-serif!important
}
.marketplace-seller-overview .marketplace-seller-actions .user-toggle .toggle-knob{
 width:20px!important;height:20px!important;flex-basis:20px!important
}
.marketplace-seller-overview .marketplace-seller-table tr.is-selected{background:#8b1f3024!important}
.marketplace-seller-overview .marketplace-seller-table tr.is-selected>td{background:transparent!important}
@media(max-width:760px){
 .marketplace-seller-overview .marketplace-seller-table th,
 .marketplace-seller-overview .marketplace-seller-table td{padding:6px 3px!important}
}
</style>


<style id="marketplace-seller-accounts-my-inventory-header-format">
/* Seller Accounts column headers exactly follow My Inventory typography and header treatment. */
.marketplace-seller-overview .marketplace-seller-table thead th,
.marketplace-seller-overview .marketplace-seller-table thead th *{
 font-family:Ubuntu,sans-serif!important;font-size:11px!important;font-weight:700!important;
 line-height:1.35!important;letter-spacing:normal!important;text-transform:none!important;
 color:#f1dce3!important;
}
.marketplace-seller-overview .marketplace-seller-table thead th{background:#241820!important;padding:7px 4px!important;text-align:left!important;vertical-align:top!important}
.marketplace-seller-overview .marketplace-seller-table thead th:first-child{text-align:center!important}
</style>


<style id="marketplace-seller-accounts-uppercase-column-headers">
/* Capitalize every Seller Accounts column heading. */
.marketplace-seller-overview .marketplace-seller-table thead th{text-transform:uppercase!important}
.marketplace-seller-overview .marketplace-seller-table thead th *{text-transform:uppercase!important}
</style>

<style id="marketplace-stock-levels-checkbox-alignment-and-clean-selection">
/* Stock Levels & Locations: keep selection clean and align row checkboxes to the left. */
.marketplace-inventory-table th:first-child,
.marketplace-inventory-table td:first-child{
 text-align:left!important;
 padding-left:8px!important;
 padding-right:4px!important;
}
#marketplace-inventory-tbody tr:has(.marketplace-inventory-select:checked)>td{
 background:#8b1f3024!important;
 border-top:0!important;
 border-bottom:1px solid #49313a!important;
 box-shadow:none!important;
}
#marketplace-inventory-tbody tr.is-selected>td{
 background:#8b1f3024!important;
 border-top:0!important;
 border-bottom:1px solid #49313a!important;
 box-shadow:none!important;
}
#marketplace-inventory-tbody tr:has(.marketplace-inventory-select:checked)>td:first-child,
#marketplace-inventory-tbody tr.is-selected>td:first-child{
 box-shadow:none!important;
}
#marketplace-inventory-tbody .marketplace-inventory-select{
 margin-left:0!important;
 margin-right:auto!important;
}
</style>

<style id="marketplace-stock-levels-product-column-and-actions-layout">
/* Give each checkbox at least 15px of breathing room while keeping the
   Product Information column immediately beside the checkbox column. */
.marketplace-inventory-table th:first-child,
.marketplace-inventory-table td:first-child{
 width:44px!important;
 min-width:44px!important;
 max-width:44px!important;
 padding-left:8px!important;
 padding-right:0!important;
}
.marketplace-inventory-table th:nth-child(2),
.marketplace-inventory-table td:nth-child(2){
 padding-left:2px!important;
}
#marketplace-inventory-tbody .marketplace-inventory-select{
 margin-left:0!important;
 margin-right:15px!important;
}
/* Keep Add Batch/Lot and View on one horizontal line in the Actions column. */
.marketplace-inventory-table td.marketplace-inventory-actions-cell .marketplace-inventory-actions{
 display:flex!important;
 flex-direction:row!important;
 flex-wrap:nowrap!important;
 align-items:flex-start!important;
 justify-content:flex-start!important;
 gap:4px!important;
 min-width:0!important;
 width:100%!important;
 white-space:nowrap!important;
}
.marketplace-inventory-table td.marketplace-inventory-actions-cell .marketplace-add-batch-lot{
 display:inline-flex!important;
 flex:0 0 90px!important;
 width:90px!important;
 min-width:90px!important;
 max-width:90px!important;
 height:28px!important;
 min-height:28px!important;
 padding:0 4px!important;
 box-sizing:border-box!important;
 justify-content:center!important;
 align-items:center!important;
 white-space:nowrap!important;
 font:700 9px Ubuntu,sans-serif!important;
}
.marketplace-inventory-table td.marketplace-inventory-actions-cell .marketplace-inventory-view-open{
 display:inline-flex!important;
 flex:0 0 48px!important;
 width:48px!important;
 min-width:48px!important;
 max-width:48px!important;
 height:28px!important;
 min-height:28px!important;
 padding:0 4px!important;
 box-sizing:border-box!important;
 justify-content:center!important;
 align-items:center!important;
 white-space:nowrap!important;
 font:700 10px Ubuntu,sans-serif!important;
}
</style>


<style id="marketplace-stock-levels-product-information-left-alignment">
/* Keep Product Information text immediately beside the checkbox column.
   The cell was inheriting centered text alignment, creating a large visual gap. */
.marketplace-inventory-table td.marketplace-inventory-product,
.marketplace-inventory-table td.marketplace-inventory-product-search-clone{
 text-align:left!important;
 padding-left:4px!important;
 padding-right:4px!important;
}
.marketplace-inventory-table td.marketplace-inventory-product > strong,
.marketplace-inventory-table td.marketplace-inventory-product > small,
.marketplace-inventory-table td.marketplace-inventory-product-search-clone > strong,
.marketplace-inventory-table td.marketplace-inventory-product-search-clone > small{
 margin-left:0!important;
 text-align:left!important;
}
</style>


<style id="marketplace-stock-levels-product-cell-horizontal-offset-fix">
/* Pull the Product Information content left toward its checkbox.
   The column's existing width is preserved so the remaining columns do not shift. */
#marketplace-inventory-tbody > tr > td.marketplace-inventory-product > *,
#marketplace-inventory-tbody > tr > td.marketplace-inventory-product-search-clone > *{
 position:relative!important;
 left:-65px!important;
}
</style>


<style id="marketplace-stock-levels-header-alignment-and-bold-weight">
/* Align Product Information heading with the visibly shifted product records.
   Keep the table columns themselves and all other header positions unchanged. */
.marketplace-inventory-table thead th.marketplace-inventory-column-header:first-of-type{
 font-weight:800!important;
}
.marketplace-inventory-table thead th:nth-child(2){
 position:static!important;
 left:auto!important;
 text-indent:-65px!important;
 font-weight:800!important;
}
.marketplace-inventory-table thead th:not(:nth-child(2)){
 font-weight:800!important;
}
</style>

<style id="marketplace-inventory-delete-modal-button-spacing">
#marketplace-inventory-delete-confirm-modal .users-delete-modal-actions{display:flex!important;justify-content:center!important;gap:16px!important}
</style>


<style id="marketplace-inventory-delete-confirm-larger-text">
/* Confirmation title is 25px; message and record details retain requested sizes. */
#marketplace-inventory-delete-confirm-modal #marketplace-inventory-delete-confirm-title{
 font-size:25px!important;
 line-height:1.35!important;
}
#marketplace-inventory-delete-confirm-modal #marketplace-inventory-delete-confirm-copy,
#marketplace-inventory-delete-confirm-modal #marketplace-inventory-delete-confirm-copy p{
 font-size:15px!important;
 line-height:1.7!important;
}
#marketplace-inventory-delete-confirm-modal #marketplace-inventory-delete-confirm-list,
#marketplace-inventory-delete-confirm-modal #marketplace-inventory-delete-confirm-list .marketplace-product-delete-detail{
 font-size:15px!important;
 line-height:1.7!important;
}
#marketplace-inventory-delete-confirm-modal #marketplace-inventory-delete-confirm-list .marketplace-delete-name,
#marketplace-inventory-delete-confirm-modal #marketplace-inventory-delete-confirm-list .marketplace-delete-code{
 font-size:15px!important;
}
#marketplace-inventory-delete-confirm-modal .marketplace-product-delete-table th,
#marketplace-inventory-delete-confirm-modal .marketplace-product-delete-table td,
#marketplace-inventory-delete-confirm-modal .marketplace-product-delete-table .marketplace-delete-row-number,
#marketplace-inventory-delete-confirm-modal .marketplace-product-delete-table .marketplace-delete-product-id-cell,
#marketplace-inventory-delete-confirm-modal .marketplace-product-delete-table .marketplace-delete-product-name-cell{
 font-size:14px!important;
 line-height:1.65!important;
}
</style>

<style id="marketplace-inventory-success-ok-sizing">
/* Keep Add/Delete Inventory success actions compact and rectangular. */
#marketplace-inventory-create-success-modal .marketplace-category-delete-success-ok,
#marketplace-inventory-delete-success-modal #marketplace-inventory-delete-success-close{
  display:inline-flex!important;
  align-items:center!important;
  justify-content:center!important;
  height:36px!important;
  min-height:36px!important;
  max-height:36px!important;
  min-width:68px!important;
  padding:0 16px!important;
  box-sizing:border-box!important;
  border-radius:4px!important;
  font-size:12px!important;
  line-height:1!important;
}
</style>

<style id="marketplace-inventory-delete-success-heading-size">
/* Set the Delete Inventory Successful confirmation header to 25px. */
#marketplace-inventory-delete-success-modal #marketplace-inventory-delete-success-title{
  font-size:25px!important;
}
</style>

<style id="marketplace-master-catalog-stock-levels-table-layout">
/* Match the Stock Levels & Locations table's compact layout and visual treatment,
   while keeping Master Catalog's ten product-specific columns. */
.marketplace-products-table-wrap{
 width:100%!important;max-width:100%!important;overflow-x:hidden!important;
 border:1px solid #4b303b!important;border-radius:9px!important;
}
.marketplace-products-table{
 width:100%!important;min-width:0!important;max-width:100%!important;
 table-layout:fixed!important;border-collapse:collapse!important;
 color:#f2e8ec!important;font:11px Ubuntu,sans-serif!important;
}
.marketplace-products-table th,.marketplace-products-table td{
 box-sizing:border-box!important;padding:7px 4px!important;
 border-bottom:1px solid #49313a!important;text-align:left!important;
 vertical-align:top!important;overflow-wrap:anywhere!important;word-break:normal!important;
 font:11px Ubuntu,sans-serif!important;
}
.marketplace-products-table th{
 background:#241820!important;color:#f1dce3!important;
 font-size:11px!important;font-weight:800!important;line-height:1.3!important;
}
.marketplace-products-table td small{
 display:block!important;margin-top:4px!important;color:#c8b4bc!important;
 font:11px Ubuntu,sans-serif!important;line-height:1.4!important;
}
.marketplace-products-table th:first-child,.marketplace-products-table td:first-child{
 width:40px!important;text-align:left!important;padding-left:8px!important;padding-right:4px!important;
}
.marketplace-products-table th:nth-child(2),.marketplace-products-table td:nth-child(2){width:12%!important}
.marketplace-products-table th:nth-child(3),.marketplace-products-table td:nth-child(3){width:11%!important}
.marketplace-products-table th:nth-child(4),.marketplace-products-table td:nth-child(4){width:13%!important}
.marketplace-products-table th:nth-child(5),.marketplace-products-table td:nth-child(5){width:5%!important}
.marketplace-products-table th:nth-child(6),.marketplace-products-table td:nth-child(6){width:9%!important}
.marketplace-products-table th:nth-child(7),.marketplace-products-table td:nth-child(7){width:18%!important}
.marketplace-products-table th:nth-child(8),.marketplace-products-table td:nth-child(8){width:9%!important}
.marketplace-products-table th:nth-child(9),.marketplace-products-table td:nth-child(9){width:7%!important}
.marketplace-products-table th:nth-child(10),.marketplace-products-table td:nth-child(10){width:11%!important}
.marketplace-products-table .marketplace-product-code-barcode-cell,
.marketplace-products-table .marketplace-product-taxes-discounts-cell{vertical-align:top!important}
.marketplace-products-table .marketplace-product-code-barcode-cell strong,
.marketplace-products-table td>strong{display:block!important;font:700 11px Ubuntu,sans-serif!important}
.marketplace-products-table .marketplace-product-barcode-value{font-size:10px!important}
.marketplace-products-table .marketplace-barcode-sticker{max-width:100%!important;overflow:hidden!important}
.marketplace-products-table .marketplace-product-master-status{
 display:inline-block!important;max-width:100%!important;padding:4px 6px!important;
 border-radius:5px!important;font:700 10px Ubuntu,sans-serif!important;
 white-space:normal!important;line-height:1.3!important;
}
.marketplace-products-table .marketplace-actions{
 display:flex!important;align-items:flex-start!important;justify-content:flex-start!important;
 gap:5px!important;flex-wrap:wrap!important;min-width:0!important;
}
.marketplace-products-table .marketplace-actions .btn{
 display:inline-flex!important;align-items:center!important;justify-content:center!important;
 min-height:28px!important;padding:6px 8px!important;
 font:600 10px Ubuntu,sans-serif!important;white-space:normal!important;
}
.marketplace-products-table .marketplace-product-row-view summary{list-style:none!important;cursor:pointer!important}
.marketplace-products-table .marketplace-product-row-view>div{
 min-width:200px!important;max-width:min(320px,80vw)!important;white-space:normal!important;
}
.marketplace-products-table tbody tr:last-child td{border-bottom:0!important}
/* Selected Master Catalog rows use a plain solid tint only:
   no side bar, accent stripe, gradient, outline, shadow, or separator highlight. */
.marketplace-products-table tbody tr.is-selected,
.marketplace-products-table tbody tr.is-selected>td,
.marketplace-products-table tbody tr.is-selected:hover,
.marketplace-products-table tbody tr.is-selected:hover>td{
 background:#8b1f3024!important;
 background-image:none!important;
 border-top:0!important;
 border-bottom:0!important;
 border-left:0!important;
 border-right:0!important;
 box-shadow:none!important;
 outline:0!important;
}
.marketplace-products-table tbody tr.is-selected>td::before,
.marketplace-products-table tbody tr.is-selected>td::after{
 content:none!important;display:none!important;
}
.marketplace-products-table input[type="checkbox"]{vertical-align:top!important}
.marketplace-products-table thead th:not(:first-child){font-weight:800!important}
.marketplace-products-table-wrap+.marketplace-products-pagination{margin-top:14px!important}
@media(max-width:900px){
 .marketplace-products-table-wrap{overflow-x:auto!important}
 .marketplace-products-table{min-width:980px!important}
}
</style>


<style id="marketplace-master-catalog-checked-row-override">
/* Master Catalog also carries the shared .marketplace-table class.
   Override its generic selected-row decorations at the actual table/tbody level. */
#marketplace-products-tbody > tr.is-selected,
#marketplace-products-tbody > tr:has(> td .marketplace-product-select:checked){
 background:#8b1f3024!important;
 background-image:none!important;
 border:0!important;
 outline:0!important;
 box-shadow:none!important;
}
#marketplace-products-tbody > tr.is-selected > td,
#marketplace-products-tbody > tr:has(> td .marketplace-product-select:checked) > td{
 background:#8b1f3024!important;
 background-image:none!important;
 border-top:0!important;
 border-bottom:0!important;
 border-left:0!important;
 border-right:0!important;
 border-color:transparent!important;
 outline:0!important;
 box-shadow:none!important;
}
#marketplace-products-tbody > tr.is-selected > td:first-child,
#marketplace-products-tbody > tr:has(> td .marketplace-product-select:checked) > td:first-child{
 border-left:0!important;
 box-shadow:none!important;
}
#marketplace-products-tbody > tr.is-selected > td::before,
#marketplace-products-tbody > tr.is-selected > td::after,
#marketplace-products-tbody > tr:has(> td .marketplace-product-select:checked) > td::before,
#marketplace-products-tbody > tr:has(> td .marketplace-product-select:checked) > td::after{
 content:none!important;
 display:none!important;
}
#marketplace-products-tbody .marketplace-product-select:checked{
 outline:0!important;
 box-shadow:none!important;
}
</style>

<style id="marketplace-master-catalog-selection-no-bars-or-lines">
/* Ensure selection never draws a vertical bar or horizontal highlight line. */
.marketplace-products-table tr.is-selected,
.marketplace-products-table tr.is-selected td{
 background:#8b1f3024!important;background-image:none!important;
 border-color:transparent!important;box-shadow:none!important;outline:0!important;
}
.marketplace-products-table tr.is-selected td:first-child,
.marketplace-products-table tr.is-selected td:last-child{
 border-left:0!important;border-right:0!important;
}
.marketplace-products-table tr.is-selected td::before,
.marketplace-products-table tr.is-selected td::after{
 content:none!important;display:none!important;
}
</style>


<style id="marketplace-category-master-catalog-table-layout">
/* Match the Master Catalog table's compact sizing, dark header, spacing and responsive behavior. */
.marketplace-category-table-wrap{
 width:100%!important;max-width:100%!important;overflow-x:hidden!important;
 border:1px solid #4b303b!important;border-radius:9px!important;box-sizing:border-box!important;
}
.marketplace-category-table{
 width:100%!important;min-width:0!important;max-width:100%!important;
 table-layout:fixed!important;border-collapse:collapse!important;
 color:#f2e8ec!important;font:11px Ubuntu,sans-serif!important;
}
.marketplace-category-table th,.marketplace-category-table td{
 box-sizing:border-box!important;padding:7px 4px!important;
 border-bottom:1px solid #49313a!important;text-align:left!important;
 vertical-align:middle!important;overflow-wrap:anywhere!important;word-break:normal!important;
 white-space:normal!important;font:11px Ubuntu,sans-serif!important;
}
.marketplace-category-table th{
 background:#241820!important;color:#f1dce3!important;
 font-size:11px!important;font-weight:800!important;line-height:1.3!important;
}
.marketplace-category-table th:first-child,.marketplace-category-table td:first-child{
 width:40px!important;text-align:left!important;padding-left:8px!important;padding-right:4px!important;
}
.marketplace-category-table th:nth-child(2),.marketplace-category-table td:nth-child(2){width:29%!important;min-width:0!important}
.marketplace-category-table th:nth-child(3),.marketplace-category-table td:nth-child(3){width:35%!important;min-width:0!important}
.marketplace-category-table th:nth-child(4),.marketplace-category-table td:nth-child(4){width:19%!important}
.marketplace-category-table th:nth-child(5),.marketplace-category-table td:nth-child(5){width:12%!important}
.marketplace-category-table td small{
 display:block!important;margin-top:4px!important;color:#c8b4bc!important;
 font:11px Ubuntu,sans-serif!important;line-height:1.4!important;
}
.marketplace-category-table .marketplace-category-actions{white-space:nowrap!important}
.marketplace-category-table .marketplace-category-edit-open{
 display:inline-flex!important;align-items:center!important;justify-content:center!important;
 min-width:58px!important;min-height:28px!important;padding:5px 13px!important;
 border:1px solid rgba(208,139,158,.38)!important;border-radius:4px!important;
 background:rgba(125,45,67,.16)!important;color:#f0c4cf!important;
 font:600 10px Ubuntu,sans-serif!important;line-height:1!important;
 text-decoration:none!important;cursor:pointer!important;box-sizing:border-box!important;
}
.marketplace-category-table .marketplace-category-edit-open:hover{
 background:rgba(154,55,81,.28)!important;border-color:rgba(226,157,175,.7)!important;
 color:#f0c4cf!important;transform:translateY(-1px)!important;
}
.marketplace-category-table .marketplace-category-edit-open:focus-visible{
 outline:2px solid #e17a8d!important;outline-offset:2px!important;
}
.marketplace-category-table input[type="checkbox"]{vertical-align:middle!important}
#marketplace-category-table-body>tr.is-selected,
#marketplace-category-table-body>tr:has(>td .marketplace-category-select:checked){
 background:#8b1f3024!important;background-image:none!important;
 border:0!important;outline:0!important;box-shadow:none!important;
}
#marketplace-category-table-body>tr.is-selected>td,
#marketplace-category-table-body>tr:has(>td .marketplace-category-select:checked)>td{
 background:#8b1f3024!important;background-image:none!important;
 border:0!important;border-color:transparent!important;
 outline:0!important;box-shadow:none!important;
}
#marketplace-category-table-body>tr.is-selected>td:first-child,
#marketplace-category-table-body>tr:has(>td .marketplace-category-select:checked)>td:first-child{
 border-left:0!important;box-shadow:none!important;
}
#marketplace-category-table-body>tr.is-selected>td::before,
#marketplace-category-table-body>tr.is-selected>td::after,
#marketplace-category-table-body>tr:has(>td .marketplace-category-select:checked)>td::before,
#marketplace-category-table-body>tr:has(>td .marketplace-category-select:checked)>td::after{
 content:none!important;display:none!important;
}
#marketplace-category-table-body .marketplace-category-select:checked{
 outline:0!important;box-shadow:none!important;
}
.marketplace-category-table-wrap+.marketplace-category-pagination{margin-top:14px!important}
@media(max-width:900px){
 .marketplace-category-table-wrap{overflow-x:auto!important}
 .marketplace-category-table{min-width:760px!important}
}
</style>
