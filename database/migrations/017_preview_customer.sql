-- 017: Fictional preview customer for admins ("Kundenansicht"). Hidden from all customer lists and counts.
ALTER TABLE customers ADD COLUMN is_preview INTEGER NOT NULL DEFAULT 0;
