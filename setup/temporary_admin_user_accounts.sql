-- =====================================================
-- Temporary Test Accounts for Development
-- =====================================================
-- This file creates test accounts for development and testing purposes
-- DO NOT RUN THIS IN PRODUCTION ENVIRONMENT
-- =====================================================

USE simpleclose;

-- =====================================================
-- 1. Admin Account
-- =====================================================
-- Username: 0000
-- Password: 0000
-- =====================================================

INSERT INTO admin (username, password)
VALUES (
    '0000',
    '$2y$12$uI41HDY72e3Abn3E84ZnXe.3YSjgMfzZj.FOFpJCzeN828nyWZhw6'
)
ON DUPLICATE KEY UPDATE
    password = VALUES(password);

-- =====================================================
-- 2. Buyer Test Account
-- =====================================================
-- Username: buy
-- Password: a10233
-- Email: buy@test.com
-- Phone: +1234567890
-- Email Verified: Yes
-- Phone Verified: Yes
-- Registration Status: Completed
-- =====================================================

INSERT INTO user (
    user_name,
    user_password,
    first_name,
    last_name,
    email,
    phone,
    email_verified,
    phone_verified,
    registration_status
)
VALUES (
    'buy',
    '$2y$12$HPM6ti1NGleBcqNFPUal4.jnwcTjRsxxX6pmaJIe9sG9goFigiIcG',
    'Buyer',
    'Test',
    'buy@test.com',
    '+1234567890',
    1,
    1,
    'completed'
)
ON DUPLICATE KEY UPDATE
    email_verified = VALUES(email_verified),
    phone_verified = VALUES(phone_verified),
    registration_status = VALUES(registration_status);

-- =====================================================
-- 3. Seller Test Account
-- =====================================================
-- Username: sell
-- Password: a10233
-- Email: sell@test.com
-- Phone: +1234567891
-- Email Verified: Yes
-- Phone Verified: Yes
-- Registration Status: Completed
-- =====================================================

INSERT INTO user (
    user_name,
    user_password,
    first_name,
    last_name,
    email,
    phone,
    email_verified,
    phone_verified,
    registration_status
)
VALUES (
    'sell',
    '$2y$12$HPM6ti1NGleBcqNFPUal4.jnwcTjRsxxX6pmaJIe9sG9goFigiIcG',
    'Seller',
    'Test',
    'sell@test.com',
    '+1234567891',
    1,
    1,
    'completed'
)
ON DUPLICATE KEY UPDATE
    email_verified = VALUES(email_verified),
    phone_verified = VALUES(phone_verified),
    registration_status = VALUES(registration_status);

-- =====================================================
-- Account Summary
-- =====================================================
-- Admin:
--   Username: 0000
--   Password: 0000
--
-- Buyer:
--   Username: buy
--   Password: a10233
--   Email: buy@test.com
--   Phone: +1234567890
--
-- Seller:
--   Username: sell
--   Password: a10233
--   Email: sell@test.com
--   Phone: +1234567891
-- =====================================================

SELECT 'Test accounts created successfully!' AS result;
SELECT 'Admin: 0000 / 0000' AS admin_account;
SELECT 'Buyer: buy / a10233' AS buyer_account;
SELECT 'Seller: sell / a10233' AS seller_account;

