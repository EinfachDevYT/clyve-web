-- 014: Prepaid balance for bot hosting. Customers top up by bank transfer, renewals are paid from the balance.
CREATE TABLE IF NOT EXISTS balance_entries (
  id           INTEGER PRIMARY KEY AUTOINCREMENT,
  customer_id  INTEGER NOT NULL REFERENCES customers(id) ON DELETE RESTRICT,
  amount_cents INTEGER NOT NULL CHECK (amount_cents <> 0),
  kind         TEXT    NOT NULL CHECK (kind IN ('topup','renewal','payout','correction')),
  service_id   INTEGER REFERENCES services(id) ON DELETE SET NULL,
  invoice_id   INTEGER REFERENCES invoices(id) ON DELETE SET NULL,
  note         TEXT    NOT NULL DEFAULT '',
  created_by   INTEGER REFERENCES staff(id) ON DELETE SET NULL,
  created_at   TEXT    NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS idx_balance_customer ON balance_entries(customer_id, id);

-- Renewals customers book themselves (proof of consent, like offer_consents).
CREATE TABLE IF NOT EXISTS renewal_consents (
  id               INTEGER PRIMARY KEY AUTOINCREMENT,
  service_id       INTEGER NOT NULL REFERENCES services(id) ON DELETE CASCADE,
  balance_entry_id INTEGER REFERENCES balance_entries(id) ON DELETE SET NULL,
  terms_id         INTEGER REFERENCES legal_documents(id),
  early_start      INTEGER NOT NULL DEFAULT 0,
  ip_hash          TEXT    NOT NULL DEFAULT '',
  created_at       TEXT    NOT NULL DEFAULT (datetime('now'))
);
