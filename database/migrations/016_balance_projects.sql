-- 016: Projects are paid from the balance too. Charges ('renewal' = any charge) can now point to a request.
ALTER TABLE balance_entries ADD COLUMN request_id INTEGER REFERENCES requests(id) ON DELETE SET NULL;
