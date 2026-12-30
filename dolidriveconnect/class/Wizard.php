<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace DoliDriveConnect;

require_once __DIR__.'/Picker.php';

/** Entity declarations (owner zero) and per-admin progress. Never store form data here. */
final class Wizard
{
    public const MODES = ['unknown'=>'DdcUnknown', 'test'=>'DdcModeTest', 'live'=>'DdcModeLive', 'internal'=>'DdcModeInternal'];
    private string $table;
    private Configuration $config;
    private array $shared = [];
    private array $mine = [];
    private array $project;
    private string $revision;
    private array $context = [];

    public function __construct(private object $db, private int $entity, private int $owner, private array $addresses)
    {
        if ($entity < 1 || $owner < 1) throw new Failure('DdcStorageError');
        $this->table = MAIN_DB_PREFIX.'dolidriveconnect_progress';
        $this->config = new Configuration($db, $entity);
        $this->load();
    }

    private function query(string $sql)
    {
        return $this->db->query($sql) ?: throw new Failure('DdcStorageError');
    }

    private function load(bool $lock = false): void
    {
        $where = ' WHERE entity = '.$this->entity;
        $prefix = MAIN_DB_PREFIX.'dolidriveconnect_';
        $suffix = $lock ? ' FOR UPDATE' : '';
        $r = $this->query("SELECT revision FROM {$prefix}vault".$where.' AND owner_id = 0'.$suffix);
        $this->revision = $this->db->fetch_object($r)->revision ?? '';
        $this->db->free($r);
        $r = $this->query("SELECT project_id, project_number FROM {$prefix}config".$where.$suffix);
        $row = $this->db->fetch_object($r);
        $this->project = [$row->project_id ?? '', $row->project_number ?? ''];
        $this->db->free($r);
        $r = $this->query("SELECT owner_id, payload FROM {$this->table}".$where
            ." AND owner_id IN (0, {$this->owner}) ORDER BY owner_id".$suffix);
        $this->shared = $this->mine = [];
        while ($row = $this->db->fetch_object($r)) {
            $value = json_decode($row->payload, true, 8, JSON_THROW_ON_ERROR);
            if ($row->owner_id) $this->mine = $value;
            else $this->shared = $value;
        }
        $this->db->free($r);
    }

    private function write(int $owner, array $data): void
    {
        $payload = $this->db->escape(json_encode($data, JSON_THROW_ON_ERROR));
        $this->query("DELETE FROM {$this->table} WHERE entity = {$this->entity} AND owner_id = $owner");
        $this->query("INSERT INTO {$this->table} (entity,owner_id,payload) VALUES ({$this->entity},$owner,'$payload')");
    }

    /** Bind successful trials to the installation, never to the testing account. */
    private static function validationRef(int $entity, array $addresses, string $revision, array $project, array $shared): string
    {
        return hash('sha256', json_encode([1, Connection::SCOPE, $entity, $addresses,
            $revision, $project, $shared['generation'] ?? ''], JSON_THROW_ON_ERROR));
    }

    public static function validated(object $db, int $entity, array $addresses, Vault $vault): bool
    {
        $client = $vault->read(0);
        $project = (new Configuration($db, $entity))->read();
        if (!$project || empty($client['id']) || empty($client['secret'])
            || !Configuration::valid(...$project) || Picker::issue($client, $project[1]) !== '') return false;
        $r = $db->query('SELECT payload FROM '.MAIN_DB_PREFIX.'dolidriveconnect_progress WHERE entity = '.$entity.' AND owner_id = 0');
        if (!$r) return false;
        $payload = $db->fetch_object($r)->payload ?? '{}';
        $db->free($r);
        $shared = json_decode($payload, true, 8, JSON_THROW_ON_ERROR);
        $ref = self::validationRef($entity, $addresses, $client['revision'], $project, $shared);
        foreach (['renew', 'picker', 'demo'] as $test) {
            if (($shared['passed'][$test] ?? null) !== $ref) return false;
        }
        return true;
    }

    public function snapshot(): string
    {
        return hash('sha256', json_encode([$this->entity, $this->owner, $this->addresses,
            $this->revision, $this->project, array_diff_key($this->shared, ['passed'=>true])], JSON_THROW_ON_ERROR));
    }

    public function step(): int { return (int) ($this->mine['step'] ?? 0); }
    public function existing(): bool { return !empty($this->mine['existing']); }
    public function mode(): string { return $this->valid('mode') ? $this->shared['mode']['value'] : 'unknown'; }

    private function context(string $name): string
    {
        $values = match ($name) {
            'network' => $this->addresses,
            'origin', 'redirect' => [$this->addresses, $this->context['auth'] ?? ''],
            'renew' => [$this->addresses, $this->context],
            'restrictions' => [$this->addresses, $this->revision, $this->project],
            'picker', 'demo' => [$this->addresses, $this->revision, $this->project, $this->context, $this->shared['generation'] ?? '', Connection::SCOPE],
            default => [$this->project[0]],
        };
        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
    }

    public function bind(?Vault $vault): void
    {
        $this->context = [];
        if (!$vault) return;
        $client = $vault->read(0);
        $link = $vault->read($this->owner);
        $this->context = ['auth'=>$client['authStamp'] ?? $client['revision'] ?? '',
            'since'=>$link && Connection::compatible($link) ? $link['since'] : 0];
    }

    public static function trial(): string
    {
        global $db, $conf, $user;
        if (($_GET['ddc_check'] ?? '') !== '1' || !Web::allowed(true)) return '';
        $wizard = new self($db, (int) $conf->entity, (int) $user->id, Web::addresses());
        $wizard->bind(Web::vault());
        return $wizard->testId();
    }

    public function result(string $name): ?array
    {
        $value = $this->shared[$name] ?? $this->mine[$name] ?? null;
        if (!$value) return null;
        return [$value['ref'] === $this->context($name) && $value['value'] !== false, $value['at'], $value['value']];
    }

    public function valid(string $name): bool { return $this->result($name)[0] ?? false; }
    public function testId(): string { return $this->context('picker'); }

    private function stamp(string $name, bool|string $value): array
    {
        return ['at'=>time(), 'ref'=>$this->context($name), 'value'=>$value];
    }

    private function change(callable $edit, ?string $expected = null): void
    {
        if (!$this->db->begin()) throw new Failure('DdcStorageError');
        try {
            $this->load(true);
            if ($expected !== null && !hash_equals($this->snapshot(), $expected)) throw new Failure('DdcChanged');
            $old = $this->shared;
            $edit();
            if ($old !== $this->shared) $this->write(0, $this->shared);
            $this->write($this->owner, $this->mine);
            if (!$this->db->commit()) throw new Failure('DdcStorageError');
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    public function record(string $name, bool $ok, string $testId, ?Vault $vault): void
    {
        $this->change(function () use ($name, $ok, $testId, $vault) {
            if ($name === 'network') {
                $this->shared['network'] = $this->stamp('network', $ok);
                return;
            }
            $this->bind($vault);
            if (!in_array($name, ['renew','picker','demo'], true) || empty($this->context['since'])
                || !hash_equals($this->testId(), $testId)) throw new Failure('DdcChanged');
            $ref = self::validationRef($this->entity, $this->addresses, $this->revision, $this->project, $this->shared);
            if ($ok) {
                $this->shared['passed'][$name] = $ref;
                // A received Drive file also proves Picker access, as in the personal history.
                if ($name === 'demo') $this->shared['passed']['picker'] = $ref;
            } else {
                unset($this->shared['passed'][$name]);
            }
            $this->mine[$name] = $this->stamp($name, $ok);
            if ($name === 'demo' && $ok) $this->mine['picker'] = $this->stamp('picker', true);
        });
    }

    public function updateProject(string $id, string $number): void
    {
        $this->change(fn() => $this->saveProject($id, $number));
    }

    private function saveProject(string $id, string $number): void
    {
        if (!Configuration::valid($id, $number)) throw new Failure('DdcInvalid');
        if ([$id, $number] === $this->project) return;
        if (!$this->config->save($id, $number)) throw new Failure('DdcFailed');
        // A -> B -> A must not restore old proofs or accept an old open trial.
        $this->shared['generation'] = bin2hex(random_bytes(16));
        unset($this->shared['passed']);
        $this->project = [$id, $number];
    }

    private function confirm(string $key, bool $checked): void
    {
        if (!$checked) unset($this->shared[$key]);
        elseif (!$this->valid($key)) $this->shared[$key] = $this->stamp($key, true);
    }

    /** The caller has already checked admin rights and CSRF. Lock and recheck before saving. */
    public function submit(string $action, ?Vault $vault, string $secret, string $key): int
    {
        $target = (int) Web::post('target');
        if ($target < 0 || $target > 8) throw new Failure('DdcInvalid');
        $this->change(function () use ($action, $vault, $secret, $key, $target) {
            [$id, $number] = $this->project;
            $revision = $this->revision;
            $this->mine['step'] = $target;
            switch ($action) {
                case 'navigate':
                    if (Web::post('route') !== '') $this->mine['existing'] = Web::post('route') === 'existing';
                    break;
                case 'project':
                    $this->saveProject(Web::post('project_id'), Web::post('project_number'));
                    break;
                case 'services':
                case 'consent':
                    foreach ($action === 'services' ? ['drive','pickerApi'] : ['branding','audience','scope'] as $name) {
                        $this->confirm($name, Web::post($name) === 'yes');
                    }
                    break;
                case 'json':
                    if (!$vault || !$this->addresses[0]) throw new Failure('DdcHttpsRequired');
                    $provided = Web::post('project_id');
                    if ($id && $provided && $provided !== $id) throw new Failure('DdcProjectMismatch');
                    foreach (['origin','redirect'] as $i => $name) {
                        $address = Web::post($name);
                        if ($address !== '' && $address !== $this->addresses[$i]) throw new Failure('DdcWrongUrl');
                        if ($address === '' && Web::post('manual') !== 'yes') throw new Failure('DdcMissingUrl');
                    }
                    if (!Configuration::valid($provided, $number)) throw new Failure('DdcInvalid');
                    Connection::saveClient($vault, Web::post('ddc_client'), $secret, $revision);
                    $this->saveProject($provided ?: $id, $number);
                    // Filling a previously blank project ID preserves the declarations just made.
                    if (!$id && $provided) {
                        foreach (['drive','pickerApi','branding','audience','scope'] as $field) {
                            if (($this->shared[$field]['ref'] ?? '') === hash('sha256', json_encode(['']))) {
                                $this->shared[$field]['ref'] = $this->context($field);
                            }
                        }
                    }
                    $this->bind($vault);
                    foreach (['origin','redirect'] as $name) {
                        $this->shared[$name] = $this->stamp($name, Web::post($name) !== '' ? 'match' : 'manual');
                    }
                    break;
                case 'key':
                    if (!$vault) throw new Failure('DdcHttpsRequired');
                    $number = Web::post('project_number');
                    if (!$number) throw new Failure('DdcPickerNumber');
                    if (!Configuration::valid($id, $number)) throw new Failure('DdcInvalid');
                    if ($key !== '') Picker::changeKey($vault, $key, $revision);
                    $issue = Picker::issue($vault->read(0), $number);
                    if ($issue) throw new Failure($issue);
                    $this->saveProject($id, $number);
                    $this->revision = $vault->revision(0);
                    $this->confirm('restrictions', Web::post('restrictions') === 'yes');
                    break;
                case 'finish':
                    $mode = Web::post('publication');
                    if (!isset(self::MODES[$mode])) throw new Failure('DdcInvalid');
                    $this->shared['mode'] = $this->stamp('mode', $mode);
                    break;
                default: throw new Failure('DdcInvalid');
            }
        }, Web::post('snapshot'));
        return $target;
    }
}
