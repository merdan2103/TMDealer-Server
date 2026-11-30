<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/qr_consumption.php';

$dsn = getenv('TMDEALER_TEST_DB_DSN') ?: '';
$dbUser = getenv('TMDEALER_TEST_DB_USER') ?: '';
$dbPassword = getenv('TMDEALER_TEST_DB_PASSWORD') ?: '';

if ($dsn === '' || $dbUser === '') {
    fwrite(STDERR, "Set TMDEALER_TEST_DB_DSN and TMDEALER_TEST_DB_USER.\n");
    exit(2);
}

$db = new PDO($dsn, $dbUser, $dbPassword, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);

$databaseName = (string)$db->query('SELECT DATABASE()')->fetchColumn();
if ($databaseName !== 'tmdealer_qr_itest') {
    fwrite(STDERR, "Refusing to run: expected isolated database tmdealer_qr_itest, got {$databaseName}.\n");
    exit(2);
}

// This harness owns a brand-new, disposable schema. It refuses to run against
// an existing clone or application database, even if the name looks correct.
foreach (['product_codes', 'product_sales', 'product_purchases'] as $table) {
    $check = $db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :table_name');
    $check->execute(['table_name' => $table]);
    if ($check->fetchColumn()) {
        fwrite(STDERR, "Refusing to run: {$table} already exists in {$databaseName}. Use a fresh empty test schema.\n");
        exit(2);
    }
}

$db->exec("CREATE TABLE product_codes (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_id BIGINT UNSIGNED NOT NULL,
    code_type VARCHAR(30) NOT NULL,
    code_value VARCHAR(255) NOT NULL,
    sold_at DATETIME NULL,
    sold_by BIGINT UNSIGNED NULL,
    sold_by_profile_id BIGINT UNSIGNED NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_test_code_value (code_value)
) ENGINE=InnoDB");

$db->exec("CREATE TABLE product_sales (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_code_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_test_sale_code (product_code_id)
) ENGINE=InnoDB");

$db->exec("CREATE TABLE product_purchases (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_code_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_test_purchase_code (product_code_id)
) ENGINE=InnoDB");

function assert_true(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException("ASSERTION FAILED: {$message}");
    }
}

function insert_test_code(PDO $db, string $code): int
{
    $stmt = $db->prepare("INSERT INTO product_codes(product_id,code_type,code_value) VALUES(1,'QR',:code)");
    $stmt->execute(['code' => $code]);
    return (int)$db->lastInsertId();
}

function expect_conflict(PDO $db, string $code, string $scenario): void
{
    $db->beginTransaction();
    try {
        tm_lock_available_qr($db, $code);
        $db->rollBack();
        throw new RuntimeException("Expected HTTP 409 conflict for {$scenario}");
    } catch (TMDealerQrUseException $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        assert_true($e->httpStatus === 409, "{$scenario} must return conflict, got {$e->httpStatus}");
    }
}

function record_customer_purchase(PDO $db, string $code): void
{
    $db->beginTransaction();
    $qr = tm_lock_available_qr($db, $code);
    $stmt = $db->prepare("INSERT INTO product_purchases(product_code_id) VALUES(:id)");
    $stmt->execute(['id' => $qr['id']]);
    tm_mark_customer_qr_used($db, $qr['id']);
    $db->commit();
}

function record_seller_sale(PDO $db, string $code): void
{
    $db->beginTransaction();
    $qr = tm_lock_available_qr($db, $code);
    $stmt = $db->prepare("INSERT INTO product_sales(product_code_id) VALUES(:id)");
    $stmt->execute(['id' => $qr['id']]);
    tm_mark_seller_qr_used($db, $qr['id'], 2002, 3002);
    $db->commit();
}

function row_for_code(PDO $db, string $code): array
{
    $stmt = $db->prepare("SELECT pc.*,
        (SELECT COUNT(*) FROM product_sales ps WHERE ps.product_code_id=pc.id) AS sale_count,
        (SELECT COUNT(*) FROM product_purchases pp WHERE pp.product_code_id=pc.id) AS purchase_count
        FROM product_codes pc WHERE pc.code_value=:code");
    $stmt->execute(['code' => $code]);
    $row = $stmt->fetch();
    assert_true(is_array($row), "test QR {$code} exists");
    return $row;
}

$prefix = 'ITEST-' . bin2hex(random_bytes(5));

// Case 1: customer confirmation consumes the QR and blocks a later seller sale.
$customerFirst = $prefix . '-CUSTOMER-FIRST';
insert_test_code($db, $customerFirst);
record_customer_purchase($db, $customerFirst);
expect_conflict($db, $customerFirst, 'seller after customer purchase');
$row = row_for_code($db, $customerFirst);
assert_true($row['sold_at'] !== null, 'customer-first QR is consumed');
assert_true($row['sold_by'] === null && $row['sold_by_profile_id'] === null, 'customer purchase has no seller attribution');
assert_true((int)$row['purchase_count'] === 1 && (int)$row['sale_count'] === 0, 'customer-first creates only product_purchases');

// Case 2: seller sale consumes the QR and blocks a later customer confirmation.
$sellerFirst = $prefix . '-SELLER-FIRST';
insert_test_code($db, $sellerFirst);
record_seller_sale($db, $sellerFirst);
expect_conflict($db, $sellerFirst, 'customer after seller sale');
$row = row_for_code($db, $sellerFirst);
assert_true($row['sold_at'] !== null, 'seller-first QR is consumed');
assert_true((int)$row['sold_by'] === 2002 && (int)$row['sold_by_profile_id'] === 3002, 'seller attribution is retained');
assert_true((int)$row['sale_count'] === 1 && (int)$row['purchase_count'] === 0, 'seller-first creates only product_sales');

// Case 3: legacy sales and purchases block use even if sold_at is NULL.
$legacySale = $prefix . '-LEGACY-SALE';
$saleId = insert_test_code($db, $legacySale);
$stmt = $db->prepare('INSERT INTO product_sales(product_code_id) VALUES(:id)');
$stmt->execute(['id' => $saleId]);
expect_conflict($db, $legacySale, 'legacy sale with NULL sold_at');

$legacyPurchase = $prefix . '-LEGACY-PURCHASE';
$purchaseId = insert_test_code($db, $legacyPurchase);
$stmt = $db->prepare('INSERT INTO product_purchases(product_code_id) VALUES(:id)');
$stmt->execute(['id' => $purchaseId]);
expect_conflict($db, $legacyPurchase, 'legacy purchase with NULL sold_at');

// Case 4: two independent connections race to consume the same QR.
assert_true(function_exists('pcntl_fork'), 'pcntl is required for the concurrent-request test');
$concurrentCode = $prefix . '-CONCURRENT';
insert_test_code($db, $concurrentCode);
$barrier = sys_get_temp_dir() . '/tmdealer-qr-' . bin2hex(random_bytes(6));
$readyBuyer = $barrier . '-ready-buyer';
$readySeller = $barrier . '-ready-seller';
$go = $barrier . '-go';
$resultBuyer = $barrier . '-result-buyer';
$resultSeller = $barrier . '-result-seller';

$worker = static function (string $kind) use ($dsn, $dbUser, $dbPassword, $concurrentCode, $readyBuyer, $readySeller, $go, $resultBuyer, $resultSeller): never {
    $ready = $kind === 'buyer' ? $readyBuyer : $readySeller;
    $result = $kind === 'buyer' ? $resultBuyer : $resultSeller;
    try {
        $connection = new PDO($dsn, $dbUser, $dbPassword, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        touch($ready);
        $deadline = microtime(true) + 10;
        while (!file_exists($go) && microtime(true) < $deadline) {
            usleep(1000);
        }
        if (!file_exists($go)) {
            throw new RuntimeException('Concurrency start barrier timed out');
        }

        $connection->beginTransaction();
        $qr = tm_lock_available_qr($connection, $concurrentCode);
        if ($kind === 'buyer') {
            $stmt = $connection->prepare('INSERT INTO product_purchases(product_code_id) VALUES(:id)');
            $stmt->execute(['id' => $qr['id']]);
            tm_mark_customer_qr_used($connection, $qr['id']);
        } else {
            $stmt = $connection->prepare('INSERT INTO product_sales(product_code_id) VALUES(:id)');
            $stmt->execute(['id' => $qr['id']]);
            tm_mark_seller_qr_used($connection, $qr['id'], 2002, 3002);
        }
        $connection->commit();
        file_put_contents($result, 'success');
    } catch (TMDealerQrUseException $e) {
        if (isset($connection) && $connection instanceof PDO && $connection->inTransaction()) {
            $connection->rollBack();
        }
        file_put_contents($result, $e->httpStatus === 409 ? 'conflict' : 'unexpected-status-' . $e->httpStatus);
    } catch (Throwable $e) {
        if (isset($connection) && $connection instanceof PDO && $connection->inTransaction()) {
            $connection->rollBack();
        }
        file_put_contents($result, 'error: ' . $e->getMessage());
    }
    exit(0);
};

$buyerPid = pcntl_fork();
if ($buyerPid === -1) {
    throw new RuntimeException('Could not fork buyer worker');
}
if ($buyerPid === 0) {
    $worker('buyer');
}

$sellerPid = pcntl_fork();
if ($sellerPid === -1) {
    throw new RuntimeException('Could not fork seller worker');
}
if ($sellerPid === 0) {
    $worker('seller');
}

$deadline = microtime(true) + 10;
while ((!file_exists($readyBuyer) || !file_exists($readySeller)) && microtime(true) < $deadline) {
    usleep(1000);
}
assert_true(file_exists($readyBuyer) && file_exists($readySeller), 'both concurrent workers reached the barrier');
touch($go);
pcntl_waitpid($buyerPid, $buyerStatus);
pcntl_waitpid($sellerPid, $sellerStatus);

// Forked workers inherit the parent's PDO socket descriptor. Reconnect the
// parent explicitly before checking the final state to avoid using that socket.
unset($db);
$db = new PDO($dsn, $dbUser, $dbPassword, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);

$buyerResult = file_exists($resultBuyer) ? trim((string)file_get_contents($resultBuyer)) : 'missing';
$sellerResult = file_exists($resultSeller) ? trim((string)file_get_contents($resultSeller)) : 'missing';
foreach ([$readyBuyer, $readySeller, $go, $resultBuyer, $resultSeller] as $file) {
    if (file_exists($file)) {
        unlink($file);
    }
}
assert_true(
    ($buyerResult === 'success' && $sellerResult === 'conflict')
    || ($sellerResult === 'success' && $buyerResult === 'conflict'),
    "concurrent requests must produce exactly one success and one conflict (buyer={$buyerResult}, seller={$sellerResult})"
);

$row = row_for_code($db, $concurrentCode);
assert_true($row['sold_at'] !== null, 'concurrent QR is consumed');
assert_true((int)$row['sale_count'] + (int)$row['purchase_count'] === 1, 'concurrent requests create exactly one event');
if ((int)$row['purchase_count'] === 1) {
    assert_true($row['sold_by'] === null && $row['sold_by_profile_id'] === null, 'concurrent customer win has no seller attribution');
} else {
    assert_true((int)$row['sold_by'] === 2002 && (int)$row['sold_by_profile_id'] === 3002, 'concurrent seller win has seller attribution');
}

echo "PASS: customer-first, seller-first, legacy-history, and concurrent QR consumption tests.\n";
