-- Run after workflows-migration.sql. Additive: does not change historical payments.
CREATE TABLE IF NOT EXISTS bank_withdrawals (
 id CHAR(32) PRIMARY KEY, provider CHAR(32) NOT NULL, account VARCHAR(255) NOT NULL,
 amount INT NOT NULL, status VARCHAR(30) NOT NULL DEFAULT 'queued', reason VARCHAR(1000) NOT NULL DEFAULT '',
 payout_id VARCHAR(255) NULL UNIQUE, payload JSON NULL, submitted BIGINT NULL,
 arrival_date BIGINT NULL, actor CHAR(32) NOT NULL, created BIGINT NOT NULL, updated BIGINT NOT NULL,
 INDEX(provider,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS bank_withdrawal_items (
 booking CHAR(32) PRIMARY KEY, withdrawal CHAR(32) NOT NULL, amount INT NOT NULL,
 INDEX(withdrawal)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
