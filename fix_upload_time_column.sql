-- Add missing upload_time column to uploads table
ALTER TABLE uploads ADD upload_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP;