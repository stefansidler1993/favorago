-- Run after bank-withdrawals-migration.sql and cash-offsets-migration.sql.
CREATE TABLE IF NOT EXISTS provider_bank_details (
 provider CHAR(32) PRIMARY KEY, details TEXT NOT NULL, updated BIGINT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS manual_bank_receipts (
 withdrawal CHAR(32) PRIMARY KEY, reference VARCHAR(150) NOT NULL UNIQUE,
 actor CHAR(32) NOT NULL, recorded BIGINT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
