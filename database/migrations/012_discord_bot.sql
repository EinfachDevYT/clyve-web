-- 012: Discord-Bot – verknüpfte Discord-Konten, Verknüpfungs-Links und Ereignisse für den Bot
ALTER TABLE customers ADD COLUMN discord_id TEXT;
ALTER TABLE customers ADD COLUMN discord_linked_at TEXT;
CREATE UNIQUE INDEX IF NOT EXISTS idx_customers_discord_id ON customers(discord_id) WHERE discord_id IS NOT NULL;

ALTER TABLE staff ADD COLUMN discord_id TEXT;
ALTER TABLE staff ADD COLUMN discord_linked_at TEXT;
CREATE UNIQUE INDEX IF NOT EXISTS idx_staff_discord_id ON staff(discord_id) WHERE discord_id IS NOT NULL;

-- One-time links the bot hands out (/verknuepfen). Only the hash is stored.
CREATE TABLE IF NOT EXISTS discord_link_tokens (
  id           INTEGER PRIMARY KEY AUTOINCREMENT,
  account_type TEXT    NOT NULL CHECK (account_type IN ('customer','staff')),
  discord_id   TEXT    NOT NULL,
  discord_name TEXT    NOT NULL DEFAULT '',
  token_hash   TEXT    NOT NULL UNIQUE,
  expires_at   TEXT    NOT NULL,
  used_at      TEXT,
  created_at   TEXT    NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_discord_link_tokens ON discord_link_tokens(discord_id, account_type);

-- Queue the bot polls (GET /api/v1/bot/events?after=…): links, tickets, closed accounts.
CREATE TABLE IF NOT EXISTS bot_events (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  type       TEXT    NOT NULL,
  payload    TEXT    NOT NULL DEFAULT '{}',
  created_at TEXT    NOT NULL DEFAULT (datetime('now'))
);

-- Where a ticket message was written: on the website or from Discord via the bot.
ALTER TABLE ticket_messages ADD COLUMN via TEXT NOT NULL DEFAULT 'web';
