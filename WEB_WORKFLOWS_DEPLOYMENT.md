# Web workflows deployment

Add Nginx exact routes for /retail-seller -> public/retail-seller.php, /verify -> public/verify.php, /api/web-sell -> public/api/web-sell.php, and /api/web-purchase -> public/api/web-purchase.php before the generic PHP deny rule. Use the configured PHP-FPM socket. Also ensure /verify/CODE routes to public/verify.php with CODE passed as the code query parameter. The /verify page must be accessible without a code and display the manual product-code lookup form.

Both web endpoints require the signed-in PHP session and CSRF header. Retail Seller profiles must be approved and owned by the account. Camera scanning uses BarcodeDetector when supported; manual entry remains available. Buyer contact fields are submitted only after explicit consent.

The endpoints serialize on the product_codes row and reject sold codes; seller sales also check product_purchases. Verify the deployed product_purchases schema before deployment; do not apply a create-table migration when the table already exists.
