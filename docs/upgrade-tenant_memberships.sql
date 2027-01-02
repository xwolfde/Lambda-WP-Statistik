ALTER TABLE tenant_memberships
    MODIFY role_key ENUM('admin','editor','viewer') NOT NULL,
    ADD active BOOLEAN NOT NULL DEFAULT TRUE;
