-- Run after platform-migration.sql; additive, preserves existing records.
CREATE TABLE IF NOT EXISTS withdrawal_requests (
 booking CHAR(32) PRIMARY KEY, provider CHAR(32) NOT NULL, amount INT NOT NULL,
 status VARCHAR(30) NOT NULL DEFAULT 'requested', reason VARCHAR(1000) NOT NULL DEFAULT '',
 actor CHAR(32) NULL, version INT NOT NULL DEFAULT 0, created BIGINT NOT NULL, updated BIGINT NOT NULL,
 INDEX(provider,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS recurring_packages (
 id CHAR(32) PRIMARY KEY, data JSON NOT NULL, active TINYINT NOT NULL DEFAULT 0,
 version INT NOT NULL DEFAULT 0, created BIGINT NOT NULL, updated BIGINT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS recurring_enrollments (
 id CHAR(32) PRIMARY KEY, owner CHAR(32) NOT NULL, package CHAR(32) NOT NULL,
 subscription VARCHAR(255) NULL UNIQUE, session_id VARCHAR(255) NULL UNIQUE, data JSON NOT NULL,
 status VARCHAR(30) NOT NULL DEFAULT 'checkout', created BIGINT NOT NULL, updated BIGINT NOT NULL,
 INDEX(owner,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS recurring_cycles (
 invoice VARCHAR(255) PRIMARY KEY, enrollment CHAR(32) NOT NULL, intent_id VARCHAR(255) NULL,
 period_start BIGINT NOT NULL, period_end BIGINT NOT NULL, amount INT NOT NULL,
 status VARCHAR(30) NOT NULL, data JSON NOT NULL, created BIGINT NOT NULL,
 INDEX(enrollment), INDEX(intent_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Remember fraud warnings even if the invoice webhook arrives later.
CREATE TABLE IF NOT EXISTS payment_risk_flags (
 intent_id VARCHAR(255) PRIMARY KEY, data JSON NOT NULL, updated BIGINT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
