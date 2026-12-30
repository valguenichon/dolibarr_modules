<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace DoliDriveConnect;

final class Failure extends \RuntimeException {}

final class Vault
{
    private string $table;
    private string $master;

    public function __construct(private object $db, private int $entity, string $material)
    {
        if ($entity < 1 || strlen($material) < 32 || !function_exists('sodium_crypto_secretbox')
            || !function_exists('sodium_crypto_secretbox_open') || !function_exists('hash_hkdf')) {
            throw new Failure('DdcKey');
        }
        $this->table = MAIN_DB_PREFIX.'dolidriveconnect_vault';
        $this->master = $material;
    }

    private function key(int $owner, string $revision): string
    {
        return hash_hkdf('sha256', $this->master, SODIUM_CRYPTO_SECRETBOX_KEYBYTES,
            'dolidriveconnect/v1/'.$this->entity.'/'.$owner.'/'.$revision);
    }

    private function query(string $sql)
    {
        $result = $this->db->query($sql);
        if (!$result) {
            throw new Failure('DdcStorageError');
        }
        return $result;
    }

    private function where(int $owner): string
    {
        return ' WHERE entity = '.$this->entity.' AND owner_id = '.$owner;
    }

    private function row(int $owner, bool $lock = false): ?object
    {
        $result = $this->query("SELECT revision, payload FROM {$this->table}".$this->where($owner).($lock ? ' FOR UPDATE' : ''));
        $row = $this->db->fetch_object($result);
        $this->db->free($result);
        return $row ?: null;
    }

    public function revision(int $owner): string
    {
        return $this->row($owner)->revision ?? '';
    }

    public function countLinks(): int
    {
        $result = $this->query("SELECT COUNT(*) AS nb FROM {$this->table} WHERE entity = ".$this->entity.' AND owner_id > 0');
        $count = (int) $this->db->fetch_object($result)->nb;
        $this->db->free($result);
        return $count;
    }

    public function read(int $owner): ?array
    {
        $row = $this->row($owner);
        if (!$row) {
            return null;
        }
        $bytes = base64_decode($row->payload, true);
        $n = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
        if ($bytes === false || strlen($bytes) < $n + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            throw new Failure('DdcDecrypt');
        }
        $raw = sodium_crypto_secretbox_open(substr($bytes, $n), substr($bytes, 0, $n), $this->key($owner, $row->revision));
        $data = $raw === false ? null : json_decode($raw, true);
        if (!is_array($data)) {
            throw new Failure('DdcDecrypt');
        }
        return ['revision' => $row->revision] + $data;
    }

    // Owner 0 holds the client. A late OAuth response cannot resurrect a removed link.
    // Always acquire the client lock first, after any external HTTP request.
    public function write(int $owner, ?array $value, string $expected, string $clientRevision = '', bool $purge = false): void
    {
        if ($owner < 0 || !$this->db->begin()) {
            throw new Failure('DdcStorageError');
        }
        try {
            $client = $this->row(0, true);
            if ($owner > 0 && $value !== null && (!$client || $client->revision !== $clientRevision)) {
                throw new Failure('DdcChanged');
            }
            $old = $owner === 0 ? $client : $this->row($owner, true);
            if (($old->revision ?? '') !== $expected) {
                throw new Failure('DdcChanged');
            }
            if ($owner === 0 && $purge && $value === null) {
                $this->query("DELETE FROM {$this->table} WHERE entity = ".$this->entity);
            } else {
                if ($owner === 0 && $this->countLinks() && (!$value || $this->read(0)['id'] !== $value['id'])) {
                    throw new Failure('DdcChangeClient');
                }
                $this->query("DELETE FROM {$this->table}".$this->where($owner));
                if ($value !== null) {
                    unset($value['revision']);
                    $rev = bin2hex(random_bytes(16));
                    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
                    $json = json_encode($value, JSON_THROW_ON_ERROR);
                    $payload = base64_encode($nonce.sodium_crypto_secretbox($json, $nonce, $this->key($owner, $rev)));
                    $this->query("INSERT INTO {$this->table} (entity,owner_id,revision,payload) VALUES ("
                        .$this->entity.",".$owner.",'".$rev."','".$this->db->escape($payload)."')");
                }
            }
            if (!$this->db->commit()) {
                throw new Failure('DdcStorageError');
            }
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }
}
