<?php
declare(strict_types=1);

/**
 * Shared one-time QR consumption rules.
 *
 * Call tm_lock_available_qr() only after beginning a transaction. The SELECT
 * FOR UPDATE serializes customer confirmations and Retail Seller sales.
 */
final class TMDealerQrUseException extends RuntimeException
{
    public function __construct(
        public readonly int $httpStatus,
        string $message
    ) {
        parent::__construct($message);
    }
}

/**
 * Lock a QR code and reject any code already consumed by a sale or purchase.
 *
 * @return array{id:int,product_id:int,code_type:string,sold_at:?string}
 */
function tm_lock_available_qr(PDO $db, string $code): array
{
    $stmt = $db->prepare(
        "SELECT id, product_id, code_type, sold_at
         FROM product_codes
         WHERE code_value = :code
         LIMIT 1
         FOR UPDATE"
    );
    $stmt->execute(['code' => $code]);
    $qr = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$qr) {
        throw new TMDealerQrUseException(404, 'QR code not found');
    }

    if (strtoupper((string)$qr['code_type']) !== 'QR') {
        throw new TMDealerQrUseException(400, 'Only QR codes can be used');
    }

    if ($qr['sold_at'] !== null) {
        throw new TMDealerQrUseException(409, 'This QR code has already been used');
    }

    // Historical records also consume a code, even if an older code path
    // failed to populate product_codes.sold_at.
    $history = $db->prepare(
        "SELECT
            EXISTS(SELECT 1 FROM product_sales WHERE product_code_id = :sale_code)
            OR
            EXISTS(SELECT 1 FROM product_purchases WHERE product_code_id = :purchase_code)"
    );
    $history->execute([
        'sale_code' => $qr['id'],
        'purchase_code' => $qr['id'],
    ]);

    if ((int)$history->fetchColumn() === 1) {
        throw new TMDealerQrUseException(409, 'This QR code has already been used');
    }

    return [
        'id' => (int)$qr['id'],
        'product_id' => (int)$qr['product_id'],
        'code_type' => (string)$qr['code_type'],
        'sold_at' => $qr['sold_at'],
    ];
}

/** Mark a customer-confirmed QR as consumed without seller attribution. */
function tm_mark_customer_qr_used(PDO $db, int $qrId): void
{
    $stmt = $db->prepare(
        "UPDATE product_codes
         SET sold_at = NOW()
         WHERE id = :id AND sold_at IS NULL"
    );
    $stmt->execute(['id' => $qrId]);

    if ($stmt->rowCount() !== 1) {
        throw new TMDealerQrUseException(409, 'This QR code has already been used');
    }
}

/** Mark a seller-registered QR as consumed and record the seller attribution. */
function tm_mark_seller_qr_used(PDO $db, int $qrId, int $userId, int $profileId): void
{
    $stmt = $db->prepare(
        "UPDATE product_codes
         SET sold_at = NOW(),
             sold_by = :user_id,
             sold_by_profile_id = :profile_id
         WHERE id = :id AND sold_at IS NULL"
    );
    $stmt->execute([
        'user_id' => $userId,
        'profile_id' => $profileId,
        'id' => $qrId,
    ]);

    if ($stmt->rowCount() !== 1) {
        throw new TMDealerQrUseException(409, 'This QR code has already been used');
    }
}
