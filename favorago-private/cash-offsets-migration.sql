-- Run after bank-withdrawals-migration.sql. No historical balances are changed.
CREATE TABLE IF NOT EXISTS cash_offset_settlements (
 booking CHAR(32) PRIMARY KEY, provider CHAR(32) NOT NULL,
 gross INT NOT NULL, offset_amount INT NOT NULL, net INT NOT NULL,
 restored INT NOT NULL DEFAULT 0, created BIGINT NOT NULL,
 INDEX(provider)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS cash_offset_items (
 earning_booking CHAR(32) NOT NULL, cash_booking CHAR(32) NOT NULL,
 amount INT NOT NULL, restored INT NOT NULL DEFAULT 0,
 PRIMARY KEY(earning_booking,cash_booking), INDEX(cash_booking)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
