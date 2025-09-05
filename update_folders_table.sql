-- Add created_at column to folders table if it doesn't exist
ALTER TABLE folders ADD COLUMN IF NOT EXISTS created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP;

-- Update existing records to have a created_at value if it's null
UPDATE folders SET created_at = CURRENT_TIMESTAMP WHERE created_at IS NULL;