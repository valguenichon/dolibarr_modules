CREATE TABLE IF NOT EXISTS llx_dolidriveconnect_config (
    entity integer NOT NULL PRIMARY KEY,
    project_id varchar(30) NOT NULL,
    project_number varchar(20) NOT NULL
) ENGINE=innodb;
