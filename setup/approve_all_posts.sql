-- =====================================================
-- Approve All Posts
-- =====================================================
-- This script approves all posts by setting their listing_status to 'active'
-- and updating the reviewed_at timestamp
-- =====================================================

USE simpleclose;

-- Update all posts to 'active' status
-- This will approve:
--   - Draft posts
--   - Under review posts
--   - Rejected posts (if you want to re-approve them)
-- Note: This will NOT change 'sold' or 'cancelled' posts
-- 
-- IMPORTANT: Both 'listing_status' and 'status' columns need to be updated
-- because the listing pages check 'status = active' while admin uses 'listing_status'

UPDATE post 
SET 
    listing_status = 'active',
    status = 'active',
    reviewed_at = NOW(),
    published_at = COALESCE(published_at, NOW())
WHERE 
    listing_status IN ('draft', 'under_review', 'rejected')
    AND status != 'sold';

-- Show summary of updated posts
SELECT 
    listing_status,
    COUNT(*) as count
FROM post
GROUP BY listing_status;

SELECT CONCAT('Successfully approved ', ROW_COUNT(), ' post(s).') AS result;

-- =====================================================
-- Alternative: Approve only specific status posts
-- =====================================================
-- If you want to approve only 'under_review' posts:
-- UPDATE post 
-- SET 
--     listing_status = 'active',
--     status = 'active',
--     reviewed_at = NOW(),
--     published_at = COALESCE(published_at, NOW())
-- WHERE listing_status = 'under_review'
--     AND status != 'sold';

-- =====================================================
-- Alternative: Approve with specific admin ID
-- =====================================================
-- If you want to set reviewed_by to a specific admin:
-- UPDATE post 
-- SET 
--     listing_status = 'active',
--     status = 'active',
--     reviewed_at = NOW(),
--     reviewed_by = 1,  -- Replace 1 with actual admin user_id
--     published_at = COALESCE(published_at, NOW())
-- WHERE listing_status IN ('draft', 'under_review', 'rejected')
--     AND status != 'sold';

