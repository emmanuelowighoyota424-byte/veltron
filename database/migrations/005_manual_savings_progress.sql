-- Migration 005: explicitly identify user-entered savings progress.
-- Manual contributions are records only; they do not move money or post to the ledger.
ALTER TABLE savings_contributions
  ADD COLUMN source ENUM('manual') NOT NULL DEFAULT 'manual' AFTER ledger_transaction_id,
  ADD COLUMN notes VARCHAR(255) NULL AFTER currency;
