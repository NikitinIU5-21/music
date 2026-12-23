-- Application-owned pending claims; no unique constraint on destination.
CREATE TABLE mvd_registration_claims (
 application_id text NOT NULL,
 claim_id uuid NOT NULL,
 credential_digest text NOT NULL CHECK (credential_digest ~ '^[0-9a-f]{64}$'),
 channel text NOT NULL CHECK (channel IN ('email','phone')),
 destination_digest text NOT NULL CHECK (destination_digest ~ '^[0-9a-f]{64}$'),
 destination_envelope jsonb NOT NULL,
 code_digest text NOT NULL CHECK (code_digest ~ '^[0-9a-f]{64}$'),
 expires_at timestamptz NOT NULL,
 attempts_remaining integer NOT NULL CHECK (attempts_remaining BETWEEN 0 AND 5),
 consumed_at timestamptz,
 PRIMARY KEY (application_id, claim_id)
);
CREATE INDEX mvd_registration_claim_expiry ON mvd_registration_claims(expires_at);
-- Proof consumption and verified contact assignment must share a transaction.
-- This schema alone does not authorize an account or issue a session.
