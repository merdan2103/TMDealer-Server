-- Run once on the TMDealer database before deploying the updated sell API.
-- Keeps existing sales anonymous by default; no historical buyer data is inferred.
ALTER TABLE product_sales
    ADD COLUMN buyer_consent TINYINT(1) NOT NULL DEFAULT 0 AFTER buyer_phone;
