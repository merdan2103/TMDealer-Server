<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../app/api_auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    api_json_response(405, [
        'success' => false,
        'message' => 'Method not allowed'
    ]);
}

try {
    $user = api_require_user();
    $db = tm_db();

    $stmt = $db->prepare(
        "SELECT
            COUNT(*) AS total_scans,
            COALESCE(SUM(result = 'found'), 0) AS found_scans,
            COALESCE(SUM(result = 'not_found'), 0) AS not_found_scans,
            MAX(scanned_at) AS last_scanned_at
         FROM scan_history
         WHERE user_id = :user_id"
    );

    $stmt->execute(['user_id' => $user['id']]);
    $stats = $stmt->fetch(PDO::FETCH_ASSOC);

    api_json_response(200, [
        'success' => true,
        'statistics' => [
            'total_scans' => (int)$stats['total_scans'],
            'found_scans' => (int)$stats['found_scans'],
            'not_found_scans' => (int)$stats['not_found_scans'],
            'last_scanned_at' => $stats['last_scanned_at']
        ]
    ]);

} catch (Throwable $e) {
    error_log('TMDealer API statistics error: ' . $e->getMessage());

    api_json_response(500, [
        'success' => false,
        'message' => 'Internal server error'
    ]);
}
