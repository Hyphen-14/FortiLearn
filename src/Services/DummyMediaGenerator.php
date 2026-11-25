<?php

declare(strict_types=1);

namespace App\Services;

final class DummyMediaGenerator
{
    public static function storageRoot(): string
    {
        return dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'private';
    }

    public static function ensureLessonMediaExists(array $course, array $lesson): string
    {
        $rawPath = (string) ($lesson['file_path'] ?? '');
        if ($rawPath === '') {
            $ext = ($lesson['content_type'] ?? 'video') === 'video' ? 'mp4' : 'pdf';
            $rawPath = 'private/courses/sample-' . (int) $course['id'] . '-' . (int) ($lesson['lesson_order'] ?? 1) . '.' . $ext;
        }

        $diskRelativePath = preg_replace('#^private/#', '', ltrim($rawPath, '/')) ?: $rawPath;
        $fullPath = self::storageRoot() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $diskRelativePath);
        $dir = dirname($fullPath);

        if (! is_dir($dir)) {
            mkdir($dir, 0770, true);
        }

        if (($lesson['content_type'] ?? 'video') === 'pdf') {
            $pdfBytes = self::buildValidPdfDocument(
                (string) ($course['title'] ?? 'Kursus FortiLearn'),
                (string) ($course['category'] ?? 'Program Profesional'),
                (int) ($lesson['lesson_order'] ?? 1) . '. ' . (string) ($lesson['title'] ?? 'Modul'),
                (string) ($course['instructor_name'] ?? 'Instruktur FortiLearn')
            );
            file_put_contents($fullPath, $pdfBytes);
        } else {
            if (! is_file($fullPath)) {
                $mp4Bytes = self::buildValidMp4Container(
                    (string) ($course['title'] ?? 'Kursus FortiLearn'),
                    (string) ($lesson['title'] ?? 'Modul')
                );
                file_put_contents($fullPath, $mp4Bytes);
            }
        }

        return $diskRelativePath;
    }

    public static function buildValidPdfDocument(
        string $courseTitle,
        string $category,
        string $lessonTitle,
        string $instructorName
    ): string {
        $escape = static fn (string $text): string => str_replace(
            ['\\', '(', ')'],
            ['\\\\', '\\(', '\\)'],
            preg_replace('/[^\x20-\x7E]/', '', $text) ?? ''
        );

        $cTitle = $escape($courseTitle);
        $cat = $escape(strtoupper($category));
        $lTitle = $escape($lessonTitle);
        $inst = $escape($instructorName);

        $lines = [
            'BT',
            '/F1 10 Tf',
            '50 760 Td',
            '(FORTILEARN ACADEMY - MODUL PANDUAN RESMI) Tj',
            '0 -18 Td',
            '/F1 9 Tf',
            '(Kategori Bidang: ' . $cat . '  |  Instruktur: ' . $inst . ') Tj',
            '0 -32 Td',
            '/F1 16 Tf',
            '(' . substr($cTitle, 0, 62) . ') Tj',
            '0 -26 Td',
            '/F1 13 Tf',
            '(Modul: ' . substr($lTitle, 0, 68) . ') Tj',
            '0 -30 Td',
            '/F1 10 Tf',
            '(--------------------------------------------------------------------------------) Tj',
            '0 -24 Td',
            '(Ringkasan Materi & Panduan Praktik:) Tj',
            '0 -20 Td',
            '(1. Pelajari konsep inti yang dijelaskan pada modul video pendamping.) Tj',
            '0 -16 Td',
            '(2. Terapkan struktur arsitektur dan studi kasus pada proyek latihan Anda.) Tj',
            '0 -16 Td',
            '(3. Gunakan daftar periksa kualitas sebelum mempublikasikan hasil kerja.) Tj',
            '0 -16 Td',
            '(4. Seluruh materi ini dilindungi hak akses member terdaftar FortiLearn.) Tj',
            '0 -36 Td',
            '(Status Dokumen: Terverifikasi & Aktif Seumur Hidup) Tj',
            'ET',
        ];

        $streamContent = implode("\n", $lines);
        $streamLen = strlen($streamContent);

        $objects = [
            1 => "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n",
            2 => "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n",
            3 => "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>\nendobj\n",
            4 => "4 0 obj\n<< /Length {$streamLen} >>\nstream\n{$streamContent}\nendstream\nendobj\n",
            5 => "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n",
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $num => $objBody) {
            $offsets[$num] = strlen($pdf);
            $pdf .= $objBody;
        }

        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        $pdf .= "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF";

        return $pdf;
    }

    public static function buildValidMp4Container(string $courseTitle, string $lessonTitle): string
    {
        $ftyp = (string) hex2bin('000000186674797069736f6d0000020069736f6d69736f32');
        $metaText = "FortiLearn Video Stream | {$courseTitle} | {$lessonTitle}";
        $freePayload = str_pad($metaText, 256, "\0");
        $freeBox = pack('N', strlen($freePayload) + 8) . 'free' . $freePayload;

        return $ftyp . $freeBox;
    }
}
