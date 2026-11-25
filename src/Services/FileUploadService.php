<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Validator;
use InvalidArgumentException;

final class FileUploadService
{
    private const ALLOWED_MIME_TYPES = [
        'video/mp4' => 'mp4',
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
    ];

    private const SLOT_EXTENSIONS = [
        'video' => ['mp4'],
        'pdf' => ['pdf'],
        'image' => ['jpg', 'png'],
    ];

    private const MAX_VIDEO_SIZE = 52428800; // 50MB
    private const MAX_DOC_SIZE = 10485760;   // 10MB

    private const DISK_DIR = 'courses';
    private const DB_PREFIX = 'private/';
    private const FORBIDDEN_SIGNATURES = ['<?php', '<?=', '<script'];

    public static function storageRoot(): string
    {
        return dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'private';
    }

    /**
     * @param  array{name?:string, tmp_name?:string, size?:int, error?:int, type?:string}  $file
     * @return array{file_path:string, original_filename:string, mime_type:string, extension:string}
     */
    public function storeSecureLessonFile(array $file, string $expectedType): array
    {
        if (! isset(self::SLOT_EXTENSIONS[$expectedType])) {
            throw new InvalidArgumentException('Jenis unggahan tidak dikenal.');
        }

        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        $filePath = (string) ($file['tmp_name'] ?? '');
        $clientName = (string) ($file['name'] ?? '');

        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            $limitMb = $expectedType === 'video' ? 50 : 10;
            throw new InvalidArgumentException("Ukuran file melebihi batas maksimum yang diizinkan. (Maksimal {$limitMb}MB)");
        }

        if ($error !== UPLOAD_ERR_OK || $filePath === '' || ! is_file($filePath)) {
            throw new InvalidArgumentException('File upload gagal atau korup.');
        }

        $clientReportedSize = (int) ($file['size'] ?? 0);
        $realSize = filesize($filePath);
        $maxSize = $expectedType === 'video' ? self::MAX_VIDEO_SIZE : self::MAX_DOC_SIZE;
        $limitMb = (int) ($maxSize / 1048576);

        if ($clientReportedSize > $maxSize || ($realSize !== false && $realSize > $maxSize)) {
            throw new InvalidArgumentException("Ukuran file melebihi batas maksimum yang diizinkan. (Maksimal {$limitMb}MB)");
        }

        if (($realSize === 0 && $clientReportedSize === 0) || ($realSize === false && $clientReportedSize <= 0)) {
            throw new InvalidArgumentException('File kosong tidak diperbolehkan.');
        }

        $clientExt = strtolower((string) pathinfo($clientName, PATHINFO_EXTENSION));
        $dangerousExtensions = ['php', 'php3', 'php4', 'php5', 'phtml', 'phar', 'sh', 'exe', 'bat', 'pl', 'py', 'cgi'];
        if (in_array($clientExt, $dangerousExtensions, true)) {
            throw new InvalidArgumentException('Ekstensi file berbahaya terdeteksi dan diblokir.');
        }

        $realMime = null;
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo !== false) {
            $detected = @finfo_file($finfo, $filePath);
            finfo_close($finfo);
            if (is_string($detected) && $detected !== '') {
                $realMime = $detected;
            }
        }

        if ($realMime === null) {
            $headerBytes = @file_get_contents($filePath, false, null, 0, 4096);
            if (is_string($headerBytes) && $headerBytes !== '') {
                $finfoBuf = finfo_open(FILEINFO_MIME_TYPE);
                if ($finfoBuf !== false) {
                    $bufMime = finfo_buffer($finfoBuf, $headerBytes);
                    finfo_close($finfoBuf);
                    if (is_string($bufMime)) {
                        $realMime = $bufMime;
                    }
                }
            }
        }

        if ($realMime === null || ! array_key_exists($realMime, self::ALLOWED_MIME_TYPES)) {
            throw new InvalidArgumentException('Tipe file tidak diizinkan. Hanya MP4, PDF, JPG, PNG yang valid.');
        }

        $validatedExtension = self::ALLOWED_MIME_TYPES[$realMime];

        if (! in_array($validatedExtension, self::SLOT_EXTENSIONS[$expectedType], true)) {
            $messages = [
                'video' => 'Materi video harus berformat MP4 yang valid.',
                'pdf' => 'Materi dokumen harus berformat PDF yang valid.',
                'image' => 'Thumbnail harus berformat JPG atau PNG yang valid.',
            ];
            throw new InvalidArgumentException($messages[$expectedType]);
        }

        if ($this->containsForbiddenSignature($filePath)) {
            throw new InvalidArgumentException('File mengandung signature kode berbahaya (Webshell/Script injection dicegah).');
        }

        if ($expectedType === 'image' && @getimagesize($filePath) === false) {
            throw new InvalidArgumentException('Thumbnail bukan gambar yang valid.');
        }

        $secureFilename = Validator::uuidV4() . '.' . $validatedExtension;
        $destDir = self::storageRoot() . DIRECTORY_SEPARATOR . self::DISK_DIR;
        if (! is_dir($destDir)) {
            mkdir($destDir, 0770, true);
        }

        $destPath = $destDir . DIRECTORY_SEPARATOR . $secureFilename;
        if (is_uploaded_file($filePath)) {
            if (! move_uploaded_file($filePath, $destPath)) {
                throw new InvalidArgumentException('Gagal menyimpan berkas ke ruang penyimpanan privat.');
            }
        } else {
            if (! copy($filePath, $destPath)) {
                throw new InvalidArgumentException('Gagal menyimpan berkas ke ruang penyimpanan privat.');
            }
        }

        return [
            'file_path' => self::DB_PREFIX . self::DISK_DIR . '/' . $secureFilename,
            'original_filename' => $this->sanitizeDisplayName($clientName, $validatedExtension),
            'mime_type' => $realMime,
            'extension' => $validatedExtension,
        ];
    }

    public function delete(?string $dbPath): void
    {
        $diskPath = self::toDiskPath($dbPath);
        if ($diskPath === null) {
            return;
        }
        $fullPath = self::storageRoot() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $diskPath);
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }

    public static function toDiskPath(?string $dbPath): ?string
    {
        if ($dbPath === null || $dbPath === '') {
            return null;
        }

        $pattern = '#^private/courses/[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\.(mp4|pdf|jpg|png)$#';
        if (preg_match($pattern, $dbPath) !== 1) {
            return null;
        }

        return substr($dbPath, strlen(self::DB_PREFIX));
    }

    private function containsForbiddenSignature(string $path): bool
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return true;
        }

        $overlap = max(array_map('strlen', self::FORBIDDEN_SIGNATURES)) - 1;
        $carry = '';

        try {
            while (! feof($handle)) {
                $chunk = fread($handle, 1048576);
                if ($chunk === false) {
                    return true;
                }
                $buffer = strtolower($carry . $chunk);
                foreach (self::FORBIDDEN_SIGNATURES as $signature) {
                    if (str_contains($buffer, $signature)) {
                        return true;
                    }
                }
                $carry = substr($buffer, -$overlap);
            }
        } finally {
            fclose($handle);
        }

        return false;
    }

    private function sanitizeDisplayName(string $clientName, string $extension): string
    {
        $base = (string) pathinfo(basename(str_replace('\\', '/', $clientName)), PATHINFO_FILENAME);
        $base = preg_replace('/[^a-zA-Z0-9_\- ]/', '', $base) ?? '';
        $base = trim(substr($base, 0, 80));

        return ($base !== '' ? $base : 'materi') . '.' . $extension;
    }
}
