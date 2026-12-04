-- 015: Prepaid hosting – no free days after the paid term ends (can be changed again under Verwaltung → Hosting).
UPDATE settings SET value = '0', updated_at = datetime('now') WHERE key = 'hosting_grace_days';
