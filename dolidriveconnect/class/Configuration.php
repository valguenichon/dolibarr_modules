<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace DoliDriveConnect;

final class Configuration
{
    private string $table;

    public function __construct(private object $db, private int $entity)
    {
        $this->table = MAIN_DB_PREFIX.'dolidriveconnect_config';
    }

    /** Null indicates a missing/unreadable table. Empty strings indicate a fresh installation. */
    public function read(): ?array
    {
        $result = $this->db->query("SELECT project_id, project_number FROM {$this->table} WHERE entity = ".$this->entity);
        if (!$result) {
            return null;
        }
        $row = $this->db->fetch_object($result);
        $this->db->free($result);
        return [$row->project_id ?? '', $row->project_number ?? ''];
    }

    public static function valid(string $id, string $number): bool
    {
        return ($id === '' || preg_match('/^[a-z][a-z0-9-]{4,28}[a-z0-9]$/D', $id))
            && ($number === '' || preg_match('/^[1-9][0-9]{0,19}$/D', $number));
    }

    public function save(string $id, string $number): bool
    {
        if (!self::valid($id, $number) || $this->entity < 1 || !$this->db->begin()) {
            return false;
        }
        $ok = $this->db->query("DELETE FROM {$this->table} WHERE entity = ".$this->entity);
        if ($ok && ($id !== '' || $number !== '')) {
            $ok = $this->db->query("INSERT INTO {$this->table} (entity, project_id, project_number) VALUES ("
                .$this->entity.", '".$this->db->escape($id)."', '".$this->db->escape($number)."')");
        }
        if (!$ok) {
            $this->db->rollback();
            return false;
        }
        return (bool) $this->db->commit();
    }
}
