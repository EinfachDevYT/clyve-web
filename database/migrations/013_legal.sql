-- 013: AGB/Widerrufsbelehrung mit Versionen, Zustimmung bei Angebotsannahme, Widerruf- und Kündigungserklärungen
CREATE TABLE IF NOT EXISTS legal_documents (
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  kind        TEXT    NOT NULL CHECK (kind IN ('terms','withdrawal')),
  version     INTEGER NOT NULL,
  body        TEXT    NOT NULL,
  created_by  INTEGER REFERENCES staff(id) ON DELETE SET NULL,
  created_at  TEXT    NOT NULL DEFAULT (datetime('now')),
  UNIQUE (kind, version)
);

-- What the customer agreed to when accepting an offer (proof for § 312j / § 356 BGB).
CREATE TABLE IF NOT EXISTS offer_consents (
  id               INTEGER PRIMARY KEY AUTOINCREMENT,
  offer_id         INTEGER NOT NULL UNIQUE REFERENCES request_offers(id) ON DELETE CASCADE,
  request_id       INTEGER NOT NULL REFERENCES requests(id) ON DELETE CASCADE,
  terms_id         INTEGER REFERENCES legal_documents(id),
  withdrawal_id    INTEGER REFERENCES legal_documents(id),
  early_start      INTEGER NOT NULL DEFAULT 0,
  withdrawal_until TEXT    NOT NULL,
  ip_hash          TEXT    NOT NULL DEFAULT '',
  user_agent       TEXT    NOT NULL DEFAULT '',
  confirmation_sent INTEGER NOT NULL DEFAULT 0,
  created_at       TEXT    NOT NULL DEFAULT (datetime('now'))
);

-- Declarations through the withdrawal function (§ 356a BGB) and the cancellation button (§ 312k BGB).
CREATE TABLE IF NOT EXISTS contract_declarations (
  id               INTEGER PRIMARY KEY AUTOINCREMENT,
  public_id        TEXT    NOT NULL UNIQUE,
  kind             TEXT    NOT NULL CHECK (kind IN ('withdrawal','termination')),
  name             TEXT    NOT NULL,
  email            TEXT    NOT NULL,
  contract_ref     TEXT    NOT NULL,
  termination_type TEXT    NOT NULL DEFAULT '' CHECK (termination_type IN ('','ordinary','extraordinary')),
  termination_date TEXT    NOT NULL DEFAULT '',
  reason           TEXT    NOT NULL DEFAULT '',
  request_id       INTEGER REFERENCES requests(id) ON DELETE SET NULL,
  service_id       INTEGER REFERENCES services(id) ON DELETE SET NULL,
  customer_id      INTEGER REFERENCES customers(id) ON DELETE SET NULL,
  ip_hash          TEXT    NOT NULL DEFAULT '',
  receipt_sent     INTEGER NOT NULL DEFAULT 0,
  status           TEXT    NOT NULL DEFAULT 'open' CHECK (status IN ('open','done')),
  handled_by       INTEGER REFERENCES staff(id) ON DELETE SET NULL,
  handled_at       TEXT,
  note             TEXT    NOT NULL DEFAULT '',
  created_at       TEXT    NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_declarations_status ON contract_declarations(status, created_at);
