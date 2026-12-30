CREATE TABLE IF NOT EXISTS llx_dolidriveconnect_vault (
    entity integer NOT NULL,
    owner_id integer NOT NULL,
    revision varchar(32) NOT NULL,
    payload text NOT NULL,
    PRIMARY KEY (entity, owner_id)
) ENGINE=innodb;
