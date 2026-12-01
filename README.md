# TMDealer-Server
TMDealer Server — Backend API, PHP application, database schema and deployment configuration.


## Buyer purchase confirmation

Apply `product_purchases.sql` once before deploying the Buyer purchase-confirmation API. The migration creates one purchase record per QR code, enforced by a unique key on `product_code_id`.

The authenticated endpoint is `POST /api/v1/purchase` with JSON body `{"code":"<QR code value>"}`. It accepts only QR codes for published products from approved manufacturers. It locks the matching `product_codes` row in a transaction, refuses codes already sold by a Retail Seller, and records the authenticated buyer. Retail Seller sale registration checks the same purchase table and refuses a QR code already confirmed by a buyer. The QR row lock serializes both operations.

QR verification responses include `is_purchased`, `purchase_id`, and `purchased_at`. The authenticated purchase-history endpoint is `GET /api/v1/purchases`; it reads directly from `product_purchases` and accepts optional `limit` and `offset` query parameters.

Deploy the migration before the updated `scan.php`, `sell.php`, and new `purchase.php`. Do not deploy the PHP files before the table exists.
