-- Update OTP Verification Table to ensure security improvements
-- Run this SQL to update the existing table structure

USE loan_tracking_db;

-- Check if attempts column exists, if not add it
SET @sql = (
    SELECT
IF(
        COUNT(*) = 0,
        'ALTER TABLE otp_verification ADD COLUMN attempts INT DEFAULT 0 AFTER is_verified',
        'SELECT "attempts column already exists" as result'
    )
    FROM INFORMATION_SCHEMA.COLUMNS 
    WHERE TABLE_SCHEMA = 'loan_tracking_db' 
    AND TABLE_NAME = 'otp_verification' 
    AND COLUMN_NAME = 'attempts'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Add indexes for better performance
CREATE INDEX
IF NOT EXISTS idx_attempts ON otp_verification
(attempts);
CREATE INDEX
IF NOT EXISTS idx_created_at ON otp_verification
(created_at);

-- Clean up any existing expired OTPs
DELETE FROM otp_verification WHERE expiry_time < NOW();

-- Display current table structure
DESCRIBE otp_verification;

SELECT 'OTP Verification table updated successfully!' as Result;