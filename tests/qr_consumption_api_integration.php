<?php
declare(strict_types=1);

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
if ($databaseName !== 'tmdealer_qr_api_itest') {
    fwrite(STDERR, "Refusing to run: expected isolated database tmdealer_qr_api_itest, got {$databaseName}.\n");
    exit(2);
}

$tables = [
    'users', 'api_tokens', 'api_token_profiles', 'business_profiles',
    'manufacturers', 'products', 'product_codes', 'product_sales', 'product_purchases',
];
foreach ($tables as $table) {
    $check = $db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=:table_name');
    $check->execute(['table_name' => $table]);
    if ((int)$check->fetchColumn() !== 0) {
        fwrite(STDERR, "Refusing to run: {$table} already exists. Use a fresh empty {$databaseName} schema.\n");
        exit(2);
    }
}

$db->exec("CREATE TABLE users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(150) NOT NULL,
    username VARCHAR(50) NOT NULL,
    email VARCHAR(150) NULL,
    phone VARCHAR(30) NULL,
    role VARCHAR(30) NOT NULL,
    status VARCHAR(30) NOT NULL
) ENGINE=InnoDB");
$db->exec("CREATE TABLE api_tokens (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL UNIQUE,
    device_name VARCHAR(100) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NOT NULL,
    last_used_at DATETIME NULL,
    revoked_at DATETIME NULL
) ENGINE=InnoDB");
$db->exec("CREATE TABLE api_token_profiles (
    token_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    profile_id BIGINT UNSIGNED NOT NULL
) ENGINE=InnoDB");
$db->exec("CREATE TABLE business_profiles (
    id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    profile_type VARCHAR(30) NOT NULL,
    status VARCHAR(30) NOT NULL
) ENGINE=InnoDB");
$db->exec("CREATE TABLE manufacturers (
    id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    status VARCHAR(30) NOT NULL
) ENGINE=InnoDB");
$db->exec("CREATE TABLE products (
    id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    manufacturer_id BIGINT UNSIGNED NOT NULL,
    status VARCHAR(30) NOT NULL
) ENGINE=InnoDB");
$db->exec("CREATE TABLE product_codes (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    product_id BIGINT UNSIGNED NOT NULL,
    code_type VARCHAR(30) NOT NULL,
    code_value VARCHAR(255) NOT NULL UNIQUE,
    sold_at DATETIME NULL,
    sold_by BIGINT UNSIGNED NULL,
    sold_by_profile_id BIGINT UNSIGNED NULL
) ENGINE=InnoDB");
$db->exec("CREATE TABLE product_sales (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    product_code_id BIGINT UNSIGNED NOT NULL UNIQUE,
    product_id BIGINT UNSIGNED NOT NULL,
    seller_profile_id BIGINT UNSIGNED NOT NULL,
    seller_user_id BIGINT UNSIGNED NOT NULL,
    buyer_name VARCHAR(150) NULL,
    buyer_phone VARCHAR(40) NULL,
    buyer_consent TINYINT(1) NOT NULL DEFAULT 0,
    sold_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB");
$db->exec("CREATE TABLE product_purchases (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    product_code_id BIGINT UNSIGNED NOT NULL UNIQUE,
    product_id BIGINT UNSIGNED NOT NULL,
    purchased_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB");

function api_test_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException("ASSERTION FAILED: {$message}");
    }
}

$customerToken = bin2hex(random_bytes(32));
$sellerToken = bin2hex(random_bytes(32));
$db->exec("INSERT INTO users(id,full_name,username,role,status) VALUES
    (1001,'Integration Customer','itest_customer','user','active'),
    (2002,'Integration Retail Seller','itest_seller','manufacturer','active')");
$tokenInsert = $db->prepare("INSERT INTO api_tokens(id,user_id,token_hash,expires_at) VALUES
    (1001,1001,:customer_hash,'2099-12-31 23:59:59'),
    (2002,2002,:seller_hash,'2099-12-31 23:59:59')");
$tokenInsert->execute([
    'customer_hash' => hash('sha256', $customerToken),
    'seller_hash' => hash('sha256', $sellerToken),
]);
$db->exec("INSERT INTO business_profiles(id,user_id,profile_type,status)
    VALUES(3002,2002,'retail_seller','approved')");
$db->exec("INSERT INTO api_token_profiles(token_id,profile_id) VALUES(2002,3002)");
$db->exec("INSERT INTO manufacturers(id,status) VALUES(1,'approved')");
$db->exec("INSERT INTO products(id,manufacturer_id,status) VALUES(1,1,'published')");

$prefix = 'API-ITEST-' . bin2hex(random_bytes(5));
$customerFirst = $prefix . '-CUSTOMER-FIRST';
$sellerFirst = $prefix . '-SELLER-FIRST';
$codeInsert = $db->prepare("INSERT INTO product_codes(product_id,code_type,code_value) VALUES(1,'QR',:code)");
$codeInsert->execute(['code' => $customerFirst]);
$codeInsert->execute(['code' => $sellerFirst]);

// Start a real PHP HTTP server with the isolated DSN. The application only
// honors this override under PHP_SAPI=cli-server; PHP-FPM keeps production config.
$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errorMessage);
if ($socket === false) {
    throw new RuntimeException("Could not reserve local test port: {$errorMessage}");
}
$address = stream_socket_get_name($socket, false);
fclose($socket);
$port = (int)substr(strrchr((string)$address, ':'), 1);

$environment = array_merge(getenv(), [
    'TMDEALER_TEST_DB_DSN' => $dsn,
    'TMDEALER_TEST_DB_USER' => $dbUser,
    'TMDEALER_TEST_DB_PASSWORD' => $dbPassword,
]);
$null = fopen('/dev/null', 'w');
$server = proc_open(
    [PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', __DIR__ . '/../public'],
    [0 => ['pipe', 'r'], 1 => $null, 2 => $null],
    $pipes,
    dirname(__DIR__),
    $environment
);
if (!is_resource($server)) {
    throw new RuntimeException('Could not start PHP built-in test server');
}
fclose($pipes[0]);

try {
    $ready = false;
    $deadline = microtime(true) + 10;
    while (microtime(true) < $deadline) {
        $probe = @stream_socket_client("tcp://127.0.0.1:{$port}", $probeErrno, $probeError, 0.2);
        if ($probe !== false) {
            fclose($probe);
            $ready = true;
            break;
        }
        usleep(100000);
    }
    api_test_assert($ready, 'isolated PHP HTTP server starts');

    $request = static function (string $path, string $token, array $payload) use ($port): array {
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\nAuthorization: Bearer {$token}\r\n",
                'content' => json_encode($payload, JSON_THROW_ON_ERROR),
                'ignore_errors' => true,
                'timeout' => 10,
            ],
        ]);
        $body = file_get_contents("http://127.0.0.1:{$port}{$path}", false, $context);
        $status = 0;
        foreach (($http_response_header ?? []) as $header) {
            if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $header, $matches)) {
                $status = (int)$matches[1];
            }
        }
        $json = is_string($body) ? json_decode($body, true) : null;
        return ['status' => $status, 'body' => $json];
    };

    // Customer first: purchase endpoint succeeds; seller endpoint must conflict.
    $response = $request('/api/v1/purchase.php', $customerToken, ['code' => $customerFirst]);
    api_test_assert($response['status'] === 200 && ($response['body']['success'] ?? false) === true, 'customer-first purchase API returns 200');
    $response = $request('/api/v1/sell.php', $sellerToken, ['code' => $customerFirst, 'buyer_consent' => false]);
    api_test_assert($response['status'] === 409, 'seller API returns 409 after customer confirmation');

    $state = $db->prepare("SELECT pc.sold_at,pc.sold_by,pc.sold_by_profile_id,
        (SELECT COUNT(*) FROM product_purchases pp WHERE pp.product_code_id=pc.id) AS purchases,
        (SELECT COUNT(*) FROM product_sales ps WHERE ps.product_code_id=pc.id) AS sales
        FROM product_codes pc WHERE pc.code_value=:code");
    $state->execute(['code' => $customerFirst]);
    $row = $state->fetch();
    api_test_assert($row['sold_at'] !== null, 'customer-first endpoint sets sold_at');
    api_test_assert($row['sold_by'] === null && $row['sold_by_profile_id'] === null, 'customer-first endpoint does not set seller attribution');
    api_test_assert((int)$row['purchases'] === 1 && (int)$row['sales'] === 0, 'customer-first endpoint creates only a purchase');

    // Seller first: seller endpoint succeeds; customer endpoint must conflict.
    $response = $request('/api/v1/sell.php', $sellerToken, ['code' => $sellerFirst, 'buyer_consent' => false]);
    api_test_assert($response['status'] === 200 && ($response['body']['success'] ?? false) === true, 'seller-first sale API returns 200');
    $response = $request('/api/v1/purchase.php', $customerToken, ['code' => $sellerFirst]);
    api_test_assert($response['status'] === 409, 'customer API returns 409 after seller sale');

    $state->execute(['code' => $sellerFirst]);
    $row = $state->fetch();
    api_test_assert($row['sold_at'] !== null, 'seller-first endpoint sets sold_at');
    api_test_assert((int)$row['sold_by'] === 2002 && (int)$row['sold_by_profile_id'] === 3002, 'seller-first endpoint records seller attribution');
    api_test_assert((int)$row['purchases'] === 0 && (int)$row['sales'] === 1, 'seller-first endpoint creates only a sale');

    echo "PASS: real HTTP customer purchase and Retail Seller sale endpoints, both orderings, and attribution checks.\n";
} finally {
    proc_terminate($server);
    proc_close($server);
    if (is_resource($null)) {
        fclose($null);
    }
}
