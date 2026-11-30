-- Migration 003: prevent reuse of a previously accepted TOTP time counter.
-- Apply once after database/migrations/002_globalgle_modules.sql.
ALTER TABLE user_two_factor_methods
  ADD COLUMN last_accepted_counter BIGINT UNSIGNED NULL
  AFTER verified_at;
