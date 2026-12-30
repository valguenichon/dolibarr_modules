<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace DoliDriveConnect;

require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/security.lib.php';
require_once DOL_DOCUMENT_ROOT.'/ecm/class/ecmdirectory.class.php';

/** Only manual ECM folders belonging to this entity. No client-supplied paths. */
final class Ged
{
    private string $root;
    private object $db;
    private int $entity;
    public readonly int $maxBytes;

    public function __construct()
    {
        global $db, $user, $conf;
        if (!isModEnabled('ecm')) throw new Failure('DdcGedFail');
        if (!$user->hasRight('ecm', 'read') || !$user->hasRight('ecm', 'upload')) {
            throw new Failure('DdcGedRights');
        }
        if (!class_exists('finfo')) throw new Failure('DdcMimeFail');
        if (getDolGlobalString('MAIN_FORCE_SHARING_ON_ANY_UPLOADED_FILE')) throw new Failure('DdcForcedShare');
        $this->maxBytes = min(20480, (int) getMaxFileSizeArray()['maxmin']) * 1024;
        if ($this->maxBytes < 1) throw new Failure('DdcUploadOff');
        $this->db = $db;
        $this->entity = (int) $conf->entity;
        $this->root = rtrim($conf->ecm->dir_output ?? '', '/');
        if (!str_starts_with($this->root, DOL_DATA_ROOT.'/') || is_link($this->root)) {
            throw new Failure('DdcFolderError');
        }
    }

    private function query(string $sql)
    {
        $result = $this->db->query($sql);
        if (!$result) throw new Failure('DdcStorageError');
        return $result;
    }

    public function folders(?int $only = null): array
    {
        $result = $this->query('SELECT rowid, label, fk_parent FROM '.MAIN_DB_PREFIX.'ecm_directories'
            .' WHERE entity = '.$this->entity." AND (acl IS NULL OR acl = '')");
        $nodes = $folders = [];
        while ($node = $this->db->fetch_object($result)) {
            $nodes[(int) $node->rowid] = $node;
        }
        $this->db->free($result);
        foreach ($nodes as $id => $node) {
            if ($only !== null && $id !== $only) continue;
            $parts = [];
            for ($n = $id; $n; $n = (int) $nodes[$n]->fk_parent) {
                if (!isset($nodes[$n]) || isset($parts[$n]) || count($parts) >= 32) continue 2;
                $label = $nodes[$n]->label;
                if ($label === '' || $label[0] === '.' || strpbrk($label, "/\\<>|'\0") !== false
                    || str_contains($label, '..') || preg_match('/^(temp$|thumbs)|\.meta$|[[:cntrl:]]/i', $label)) {
                    continue 2;
                }
                $parts[$n] = $label;
            }
            $path = implode('/', array_reverse($parts));
            if (strlen($this->relative($path)) <= 255 && $this->writable($path)) $folders[$id] = $path;
        }
        natcasesort($folders);
        return $folders;
    }

    private function relative(string $folder): string
    {
        return substr($this->root.'/'.$folder, strlen(DOL_DATA_ROOT) + 1);
    }

    private function writable(string $folder): bool
    {
        $base = realpath($this->root);
        $path = $this->root.'/'.$folder;
        return $base && realpath($path) === $base.'/'.$folder && is_dir($path) && is_writable($path);
    }

    public function ref(int $id, string $folder): string
    {
        return $id.'-'.hash('sha256', $this->entity.'/'.$id.'/'.$folder);
    }

    public function resolve(string $ref): array
    {
        $id = (int) $ref;
        $folder = $this->folders($id)[$id] ?? null;
        if ($folder === null || $ref !== $this->ref($id, $folder)) throw new Failure('DdcFolderError');
        return [$id, $folder];
    }

    private function indexed(string $folder, string $condition)
    {
        return $this->query('SELECT filename FROM '.MAIN_DB_PREFIX.'ecm_files WHERE entity = '.$this->entity
            ." AND filepath = '".$this->db->escape($this->relative($folder))."' AND ".$condition);
    }

    // Dolibarr indexes content by MD5. Verify the actual bytes with SHA-256 before skipping.
    private function identical(string $folder, string $tmp): bool
    {
        $result = $this->indexed($folder, "label = '".hash_file('md5', $tmp)."' AND (acl IS NULL OR acl = '')");
        $found = false;
        while ($entry = $this->db->fetch_object($result)) {
            $name = $entry->filename;
            if ($name === '' || $name[0] === '.' || strpbrk($name, "/\\") !== false) continue;
            $file = $this->root.'/'.$folder.'/'.$name;
            if (!is_link($file) && is_file($file) && filesize($file) === filesize($tmp)
                && hash_file('sha256', $file) === hash_file('sha256', $tmp)) {
                $found = true;
                break;
            }
        }
        $this->db->free($result);
        return $found;
    }

    /** @param resource $stream */
    public function save(string $ref, string $name, $stream, string $policy): array
    {
        clearstatcache(true);
        [$id, $folder] = $this->resolve($ref);
        $dir = $this->root.'/'.$folder;
        $tmp = stream_get_meta_data($stream)['uri'];
        $same = $this->identical($folder, $tmp);
        $dot = strrpos($name, '.');
        for ($i = 1; $i <= 1000; $i++) {
            $candidate = $i === 1 ? $name : substr($name, 0, $dot).' ('.$i.')'.substr($name, $dot);
            $dest = $dir.'/'.$candidate;
            $result = $this->indexed($folder, "filename = '".$this->db->escape($candidate)."'");
            $exists = (bool) $this->db->fetch_object($result);
            $this->db->free($result);
            if (($same && $i === 1) || $exists || file_exists($dest) || is_link($dest)) {
                if ($policy === 'skip') return ['status' => 'skipped', 'reason' => $same ? 'SameContent' : 'SameName'];
                continue;
            }
            // Exclusive creation also protects files added between the check and the write.
            $out = @fopen($dest, 'xb');
            if (!$out) {
                if (file_exists($dest) || is_link($dest)) {
                    if ($policy === 'skip') return ['status' => 'skipped', 'reason' => 'SameName'];
                    continue;
                }
                throw new Failure('DdcGedWrite');
            }
            $stat = fstat($out);
            $transaction = false;
            try {
                if (!rewind($stream) || stream_copy_to_stream($stream, $out) !== filesize($tmp) || !fflush($out)) {
                    throw new Failure('DdcGedWrite');
                }
                fclose($out);
                dolChmod($dest);
                $directory = new \EcmDirectory($this->db);
                $directory->id = $id;
                $transaction = (bool) $this->db->begin();
                if (!$transaction || addFileIntoDatabaseIndex($dir, $candidate) <= 0
                    || $directory->changeNbOfFiles('+') <= 0 || !$this->db->commit()) {
                    throw new Failure('DdcGedIndex');
                }
                return ['status' => 'saved', 'name' => $candidate];
            } catch (\Throwable $e) {
                if (is_resource($out)) fclose($out);
                if ($transaction) $this->db->rollback();
                clearstatcache(true);
                $current = @lstat($dest);
                if ($current && $current['ino'] === $stat['ino'] && $current['dev'] === $stat['dev']) {
                    if (!@unlink($dest)) throw new Failure('DdcCleanup');
                }
                throw $e;
            }
        }
        throw new Failure('DdcGedWrite');
    }
}
