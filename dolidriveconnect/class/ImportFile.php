<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace DoliDriveConnect;

final class ImportFile
{
    private const TYPES = [
        'pdf' => ['application/pdf'], 'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'],
        'png' => ['image/png'], 'gif' => ['image/gif'], 'webp' => ['image/webp'],
        'tif' => ['image/tiff'], 'tiff' => ['image/tiff'],
        'csv' => ['text/plain', 'text/csv', 'text/tab-separated-values'],
        'txt' => ['text/plain'], 'tsv' => ['text/plain', 'text/tab-separated-values'],
        'doc' => ['application/msword', 'application/x-ole-storage', 'application/CDFV2'],
        'xls' => ['application/vnd.ms-excel', 'application/x-ole-storage', 'application/CDFV2'],
        'ppt' => ['application/vnd.ms-powerpoint', 'application/x-ole-storage', 'application/CDFV2'],
    ];
    private const OFFICE = ['xlsx' => 'xl/workbook.xml', 'docx' => 'word/document.xml',
        'pptx' => 'ppt/presentation.xml', 'ods' => 'content.xml', 'odt' => 'content.xml', 'odp' => 'content.xml'];

    public static function extensions(): array
    {
        return array_keys(self::TYPES + self::OFFICE);
    }

    public static function name(string $raw): string
    {
        global $dolibarr_main_restrict_os_commands;
        $raw = trim($raw);
        if ($raw === '' || str_starts_with($raw, '.') || str_contains($raw, '..')
            || strpbrk($raw, "/\\") !== false || preg_match('/[\p{Cc}\p{Cf}]/u', $raw)) {
            throw new Failure('DdcBadName');
        }
        $name = trim(dol_string_nohtmltag(dol_sanitizeFileName($raw, '_', 1, 1)));
        $dot = strrpos($name, '.');
        if (!$dot || str_starts_with($name, '.') || str_starts_with($name, '-') || strlen($name) > 235
            || in_array($name, array_map('trim', explode(',', $dolibarr_main_restrict_os_commands ?? '')), true)) {
            throw new Failure('DdcBadName');
        }
        $ext = strtolower(substr($name, $dot + 1));
        $blocked = explode(',', strtolower(getDolGlobalString('MAIN_FILE_EXTENSION_UPLOAD_RESTRICTION')));
        if ((!isset(self::TYPES[$ext]) && !isset(self::OFFICE[$ext])) || in_array($ext, array_map('trim', $blocked), true)
            || array_intersect(explode('.', strtolower($name)), getExecutableContent())) {
            throw new Failure('DdcUnsupported');
        }
        return substr($name, 0, $dot + 1).$ext;
    }

    public static function validate(string $path, string $name): void
    {
        if (dolCheckVirus($path, $name)) {
            throw new Failure('DdcScanFailed');
        }
        $ext = pathinfo($name, PATHINFO_EXTENSION);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if (isset(self::OFFICE[$ext])) {
            if (!class_exists(\ZipArchive::class)) throw new Failure('DdcZipRequired');
            $zip = new \ZipArchive();
            if ($zip->open($path, \ZipArchive::RDONLY) !== true) throw new Failure('DdcMismatch');
            try {
                if ($zip->locateName(self::OFFICE[$ext]) === false || $zip->numFiles > 10000) {
                    throw new Failure('DdcMismatch');
                }
                if (str_starts_with($ext, 'od')) {
                    $kind = ['ods' => 'spreadsheet', 'odt' => 'text', 'odp' => 'presentation'][$ext];
                    if ($zip->getFromName('mimetype', 128) !== 'application/vnd.oasis.opendocument.'.$kind) {
                        throw new Failure('DdcMismatch');
                    }
                } elseif ($zip->locateName('[Content_Types].xml') === false
                    || $zip->locateName('vbaProject.bin', \ZipArchive::FL_NODIR | \ZipArchive::FL_NOCASE) !== false) {
                    throw new Failure('DdcMismatch');
                }
            } finally {
                $zip->close();
            }
        } elseif (!in_array($mime, self::TYPES[$ext], true)) {
            throw new Failure('DdcMismatch');
        }
    }
}
