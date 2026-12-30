<?php
// SPDX-License-Identifier: GPL-3.0-or-later
use DoliDriveConnect\{DriveDownload, Failure, Ged, ImportFile, Web};

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_DDC_PICKER'] ?? '') !== '1'
    || ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin') !== 'same-origin') {
    http_response_code(403);
    exit;
}
define('DDC_PAGE', 'picker');
require __DIR__.'/../bootstrap.inc.php';
require_once __DIR__.'/../class/DriveDownload.php';
require_once __DIR__.'/../class/ImportFile.php';
require_once __DIR__.'/../class/Ged.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cross-Origin-Resource-Policy: same-origin');
header_remove('Access-Control-Allow-Origin');

try {
    $ged = new Ged();
    $ref = Web::post('folder');
    $ged->resolve($ref);
    $policy = Web::post('duplicates');
    if (!in_array($policy, ['skip', 'rename'], true)) throw new Failure('DdcInvalidSelection');
    $connection = Web::connection(Web::vault());
    $stream = tmpfile();
    if (!$stream) throw new Failure('DdcGedWrite');
    try {
        for ($attempt = 0; $attempt < 2; $attempt++) {
            try {
                $source = new DriveDownload(Web::post('fileid'), Web::post('resourcekey'), $connection->accessToken($attempt > 0));
                $metadata = $source->metadata($ged->maxBytes, Web::post('version'));
                $name = ImportFile::name($metadata['name']);
                $source->download($metadata, $stream);
                break;
            } catch (Failure $e) {
                if ($attempt || $e->getMessage() !== 'DdcRefreshNeeded') throw $e;
                if (!ftruncate($stream, 0) || !rewind($stream)) throw new Failure('DdcGedWrite');
            }
        }
        ImportFile::validate(stream_get_meta_data($stream)['uri'], $name);
        $reply = $ged->save($ref, $name, $stream, $policy);
    } finally {
        fclose($stream);
    }
} catch (Throwable $e) {
    http_response_code(409);
    $reply = ['status' => 'failed', 'error' => $langs->transnoentitiesnoconv(Web::message($e))];
}
echo json_encode($reply + ['csrf' => newToken()], JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG);
exit;
