-- Releases of the Windows agent (product 'agent') next to the POS; "urgent" installs at once, not in the night window.
ALTER TABLE releases ADD COLUMN urgent INTEGER NOT NULL DEFAULT 0;
ALTER TABLE installations ADD COLUMN agent_version VARCHAR(32) NOT NULL DEFAULT '';
