-- D27: a private method cannot override anything, so the override rule never protects it. Digs before this read as 0.
ALTER TABLE artifacts ADD COLUMN private INTEGER NOT NULL DEFAULT 0;
