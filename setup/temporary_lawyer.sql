-- =====================================================
-- Temporary Lawyer Accounts for Development
-- =====================================================
-- This file creates test lawyer accounts for development and testing purposes
-- DO NOT RUN THIS IN PRODUCTION ENVIRONMENT
-- =====================================================

USE simpleclose;

-- =====================================================
-- 1. Lawyer Account - Alberta
-- =====================================================
-- Full Name: John Smith
-- Email: lawyer1@test.com
-- Password: lawyer123
-- Law Firm: Smith & Associates
-- Province: AB (Alberta)
-- Status: active
-- =====================================================

INSERT INTO lawyer (
    full_name,
    email,
    password_hash,
    law_firm_name,
    province,
    license_number,
    trust_account_name,
    trust_bank_name,
    trust_account_number,
    status
)
VALUES (
    'John Smith',
    'lawyer1@test.com',
    '$2y$12$sj3ikmhQN.w1VwwcE/VraOsXeJNfUUdEAInb3xIJC0jWo/8mHpKey',
    'Smith & Associates',
    'AB',
    'AB-12345',
    'Smith & Associates Trust Account',
    'Royal Bank of Canada',
    '1234567890',
    'active'
)
ON DUPLICATE KEY UPDATE
    full_name = VALUES(full_name),
    law_firm_name = VALUES(law_firm_name),
    province = VALUES(province),
    status = VALUES(status);

-- =====================================================
-- 2. Lawyer Account - British Columbia
-- =====================================================
-- Full Name: Sarah Johnson
-- Email: lawyer2@test.com
-- Password: lawyer123
-- Law Firm: Johnson Legal Group
-- Province: BC (British Columbia)
-- Status: active
-- =====================================================

INSERT INTO lawyer (
    full_name,
    email,
    password_hash,
    law_firm_name,
    province,
    license_number,
    trust_account_name,
    trust_bank_name,
    trust_account_number,
    status
)
VALUES (
    'Sarah Johnson',
    'lawyer2@test.com',
    '$2y$12$sj3ikmhQN.w1VwwcE/VraOsXeJNfUUdEAInb3xIJC0jWo/8mHpKey',
    'Johnson Legal Group',
    'BC',
    'BC-67890',
    'Johnson Legal Group Trust Account',
    'TD Canada Trust',
    '0987654321',
    'active'
)
ON DUPLICATE KEY UPDATE
    full_name = VALUES(full_name),
    law_firm_name = VALUES(law_firm_name),
    province = VALUES(province),
    status = VALUES(status);

-- =====================================================
-- 3. Lawyer Account - Ontario
-- =====================================================
-- Full Name: Michael Chen
-- Email: lawyer3@test.com
-- Password: lawyer123
-- Law Firm: Chen Law Office
-- Province: ON (Ontario)
-- Status: active
-- =====================================================

INSERT INTO lawyer (
    full_name,
    email,
    password_hash,
    law_firm_name,
    province,
    license_number,
    trust_account_name,
    trust_bank_name,
    trust_account_number,
    status
)
VALUES (
    'Michael Chen',
    'lawyer3@test.com',
    '$2y$12$sj3ikmhQN.w1VwwcE/VraOsXeJNfUUdEAInb3xIJC0jWo/8mHpKey',
    'Chen Law Office',
    'ON',
    'ON-11111',
    'Chen Law Office Trust Account',
    'Bank of Montreal',
    '1122334455',
    'active'
)
ON DUPLICATE KEY UPDATE
    full_name = VALUES(full_name),
    law_firm_name = VALUES(law_firm_name),
    province = VALUES(province),
    status = VALUES(status);

-- =====================================================
-- 4. Lawyer Account - Saskatchewan
-- =====================================================
-- Full Name: Emily Brown
-- Email: lawyer4@test.com
-- Password: lawyer123
-- Law Firm: Brown & Partners
-- Province: SK (Saskatchewan)
-- Status: active
-- =====================================================

INSERT INTO lawyer (
    full_name,
    email,
    password_hash,
    law_firm_name,
    province,
    license_number,
    trust_account_name,
    trust_bank_name,
    trust_account_number,
    status
)
VALUES (
    'Emily Brown',
    'lawyer4@test.com',
    '$2y$12$sj3ikmhQN.w1VwwcE/VraOsXeJNfUUdEAInb3xIJC0jWo/8mHpKey',
    'Brown & Partners',
    'SK',
    'SK-22222',
    'Brown & Partners Trust Account',
    'Scotiabank',
    '2233445566',
    'active'
)
ON DUPLICATE KEY UPDATE
    full_name = VALUES(full_name),
    law_firm_name = VALUES(law_firm_name),
    province = VALUES(province),
    status = VALUES(status);

-- =====================================================
-- 5. Lawyer Account - Manitoba
-- =====================================================
-- Full Name: David Wilson
-- Email: lawyer5@test.com
-- Password: lawyer123
-- Law Firm: Wilson Legal Services
-- Province: MB (Manitoba)
-- Status: active
-- =====================================================

INSERT INTO lawyer (
    full_name,
    email,
    password_hash,
    law_firm_name,
    province,
    license_number,
    trust_account_name,
    trust_bank_name,
    trust_account_number,
    status
)
VALUES (
    'David Wilson',
    'lawyer5@test.com',
    '$2y$12$sj3ikmhQN.w1VwwcE/VraOsXeJNfUUdEAInb3xIJC0jWo/8mHpKey',
    'Wilson Legal Services',
    'MB',
    'MB-33333',
    'Wilson Legal Services Trust Account',
    'CIBC',
    '3344556677',
    'active'
)
ON DUPLICATE KEY UPDATE
    full_name = VALUES(full_name),
    law_firm_name = VALUES(law_firm_name),
    province = VALUES(province),
    status = VALUES(status);

-- =====================================================
-- Account Summary
-- =====================================================
-- All lawyers use the same password: lawyer123
--
-- Lawyer 1 (Alberta):
--   Name: John Smith
--   Email: lawyer1@test.com
--   Firm: Smith & Associates
--   Province: AB
--
-- Lawyer 2 (British Columbia):
--   Name: Sarah Johnson
--   Email: lawyer2@test.com
--   Firm: Johnson Legal Group
--   Province: BC
--
-- Lawyer 3 (Ontario):
--   Name: Michael Chen
--   Email: lawyer3@test.com
--   Firm: Chen Law Office
--   Province: ON
--
-- Lawyer 4 (Saskatchewan):
--   Name: Emily Brown
--   Email: lawyer4@test.com
--   Firm: Brown & Partners
--   Province: SK
--
-- Lawyer 5 (Manitoba):
--   Name: David Wilson
--   Email: lawyer5@test.com
--   Firm: Wilson Legal Services
--   Province: MB
-- =====================================================

SELECT 'Lawyer accounts created successfully!' AS result;
SELECT 'All lawyers use password: lawyer123' AS password_info;
SELECT COUNT(*) AS total_lawyers FROM lawyer WHERE status = 'active';

