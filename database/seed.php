<?php

declare(strict_types=1);

use App\Core\Autoloader;
use App\Core\Database;
use App\Core\Env;
use App\Core\Validator;
use App\Services\DummyMediaGenerator;

$baseDir = dirname(__DIR__);
require_once $baseDir . '/src/Core/Autoloader.php';
Autoloader::register($baseDir);
Env::load($baseDir . '/.env');
date_default_timezone_set('Asia/Jakarta');

$pdo = Database::connection();

if (! Database::isSqlite()) {
    $schemaSql = file_get_contents($baseDir . '/database/schema.sql');
    if ($schemaSql !== false) {
        $pdo->exec($schemaSql);
    }
}

$now = date('Y-m-d H:i:s');

Database::execute("UPDATE users SET is_active = 0 WHERE email LIKE '%@secureacademy.test'");

$adminEmail = (string) Env::get('ADMIN_SEED_EMAIL', 'admin@fortilearn.local');
$rawAdminPass = (string) Env::get('ADMIN_SEED_PASSWORD', '');
if ($rawAdminPass === '') {
    $adminHash = password_hash(Validator::randomAlnum(32), PASSWORD_BCRYPT, ['cost' => 12]);
} elseif ((password_get_info($rawAdminPass)['algoName'] ?? 'unknown') !== 'unknown') {
    $adminHash = $rawAdminPass;
} else {
    $adminHash = password_hash($rawAdminPass, PASSWORD_BCRYPT, ['cost' => 12]);
}

$existingAdmin = Database::fetchOne('SELECT id FROM users WHERE email = ?', [$adminEmail]);
if ($existingAdmin !== null) {
    if ($rawAdminPass !== '') {
        Database::execute(
            'UPDATE users SET name = ?, password = ?, role = ?, is_active = 1, updated_at = ? WHERE id = ?',
            ['Administrator Utama', $adminHash, 'admin', $now, (int) $existingAdmin['id']]
        );
    } else {
        Database::execute(
            'UPDATE users SET role = ?, is_active = 1, updated_at = ? WHERE id = ?',
            ['admin', $now, (int) $existingAdmin['id']]
        );
    }
} else {
    Database::insert(
        'INSERT INTO users (name, email, password, role, balance, free_course_credits, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, 0.00, 0, 1, ?, ?)',
        ['Administrator Utama', $adminEmail, $adminHash, 'admin', $now, $now]
    );
}

$upsertInactiveSeedUser = static function (string $email, string $name, string $role) use ($now): int {
    $found = Database::fetchOne('SELECT id FROM users WHERE email = ?', [$email]);
    $randomHash = password_hash(Validator::randomAlnum(40), PASSWORD_BCRYPT, ['cost' => 10]);
    if ($found !== null) {
        Database::execute(
            'UPDATE users SET name = ?, role = ?, balance = 0.00, is_active = 0, updated_at = ? WHERE id = ?',
            [$name, $role, $now, (int) $found['id']]
        );

        return (int) $found['id'];
    }

    return Database::insert(
        'INSERT INTO users (name, email, password, role, balance, free_course_credits, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, 0.00, 0, 0, ?, ?)',
        [$name, $email, $randomHash, $role, $now, $now]
    );
};

$instructorTechId = $upsertInactiveSeedUser('instructor@fortilearn.local', 'Rizky Pratama, M.Kom.', 'instructor');
$instructorDesignId = $upsertInactiveSeedUser('design.mentor@fortilearn.local', 'Nadia Kusuma, S.Ds.', 'instructor');
$student1Id = $upsertInactiveSeedUser('student1@fortilearn.local', 'Alice Maharani', 'student');
$upsertInactiveSeedUser('student2@fortilearn.local', 'Budi Hartono', 'student');

$coursesData = [
    [
        'instructor_id' => $instructorTechId,
        'instructor_name' => 'Rizky Pratama, M.Kom.',
        'category' => 'Frontend',
        'title' => 'Front-End Web Development Modern dengan React & TypeScript',
        'slug' => 'frontend-web-development-react-typescript',
        'description' => 'Pelajari pembuatan antarmuka web modern dari dasar hingga mahir. Bangun komponen interaktif, manajemen state, dan proyek portofolio siap kerja.',
        'price' => 185000.00,
        'status' => 'published',
        'lessons' => [
            ['title' => 'Arsitektur Komponen Modern & JSX Dasar', 'content_type' => 'video', 'duration_seconds' => 960],
            ['title' => 'State Management, Hooks & Integrasi REST API', 'content_type' => 'video', 'duration_seconds' => 1320],
            ['title' => 'Panduan Praktik Proyek Portofolio E-Commerce (PDF)', 'content_type' => 'pdf', 'duration_seconds' => 600],
        ],
    ],
    [
        'instructor_id' => $instructorTechId,
        'instructor_name' => 'Rizky Pratama, M.Kom.',
        'category' => 'Backend',
        'title' => 'Backend Engineering: RESTful API, Cloud & Database Skalabel',
        'slug' => 'backend-engineering-restful-api-database',
        'description' => 'Kuasai perancangan server berkinerja tinggi, arsitektur database relasional, autentikasi pengguna, dan deployment aplikasi skala industri.',
        'price' => 240000.00,
        'status' => 'published',
        'lessons' => [
            ['title' => 'Desain Skema Database & Optimasi Indeks', 'content_type' => 'video', 'duration_seconds' => 1140],
            ['title' => 'Membangun Layanan API Cepat & Terstruktur', 'content_type' => 'video', 'duration_seconds' => 1440],
            ['title' => 'Checklist Arsitektur Produksi & Cloud Deployment', 'content_type' => 'pdf', 'duration_seconds' => 720],
        ],
    ],
    [
        'instructor_id' => $instructorDesignId,
        'instructor_name' => 'Nadia Kusuma, S.Ds.',
        'category' => 'UI/UX Design',
        'title' => 'Masterclass UI/UX Design: Riset Pengguna hingga Design System Figma',
        'slug' => 'masterclass-ui-ux-design-figma-system',
        'description' => 'Rancang produk digital yang intuitif dan dicintai pengguna. Pelajari tipografi, sistem warna, auto-layout Figma, hingga pengujian prototipe interaktif.',
        'price' => 175000.00,
        'status' => 'published',
        'lessons' => [
            ['title' => 'Prinsip Hierarki Visual, Grid & Tipografi Antarmuka', 'content_type' => 'video', 'duration_seconds' => 1020],
            ['title' => 'Merakit Komponen Design System & Prototipe Interaktif', 'content_type' => 'video', 'duration_seconds' => 1260],
            ['title' => 'Template Studi Kasus Portofolio Product Designer', 'content_type' => 'pdf', 'duration_seconds' => 540],
        ],
    ],
    [
        'instructor_id' => $instructorTechId,
        'instructor_name' => 'Rizky Pratama, M.Kom.',
        'category' => 'Data & AI',
        'title' => 'Data Analytics & Machine Learning Terapan dengan Python',
        'slug' => 'data-analytics-machine-learning-python',
        'description' => 'Olahan data bisnis menjadi keputusan strategis. Pelajari eksplorasi data, visualisasi insight, hingga pembuatan model prediksi Machine Learning.',
        'price' => 265000.00,
        'status' => 'published',
        'lessons' => [
            ['title' => 'Eksplorasi Data & Visualisasi Insight Bisnis', 'content_type' => 'video', 'duration_seconds' => 1200],
            ['title' => 'Pemodelan Prediktif & Evaluasi Akurasi Algoritma', 'content_type' => 'video', 'duration_seconds' => 1500],
        ],
    ],
    [
        'instructor_id' => $instructorDesignId,
        'instructor_name' => 'Nadia Kusuma, S.Ds.',
        'category' => 'Bisnis',
        'title' => 'Digital Product Management & Strategi Pertumbuhan Startup',
        'slug' => 'digital-product-management-strategi-bisnis',
        'description' => 'Pelajari cara menyusun roadmap produk, menentukan prioritas fitur bernilai tinggi, kolaborasi lintas tim, serta metrik pertumbuhan bisnis digital.',
        'price' => 150000.00,
        'status' => 'published',
        'lessons' => [
            ['title' => 'Menemukan Peluang Pasar & Validasi Kebutuhan Pelanggan', 'content_type' => 'video', 'duration_seconds' => 900],
            ['title' => 'Framework Prioritas Roadmap & Pengukuran KPI Produk', 'content_type' => 'pdf', 'duration_seconds' => 780],
        ],
    ],
    [
        'instructor_id' => $instructorTechId,
        'instructor_name' => 'Rizky Pratama, M.Kom.',
        'category' => 'Cyber Security',
        'title' => 'Keamanan Aplikasi Web & Perlindungan Infrastruktur Modern',
        'slug' => 'keamanan-aplikasi-web-perlindungan-infrastruktur',
        'description' => 'Pahami cara melindungi aplikasi bisnis dari ancaman digital modern, pengujian celah keamanan secara etis, dan praktik terbaik pengamanan data pelanggan.',
        'price' => 195000.00,
        'status' => 'published',
        'lessons' => [
            ['title' => 'Pemetaan Risiko & Audit Keamanan Aplikasi Web', 'content_type' => 'video', 'duration_seconds' => 1080],
            ['title' => 'Strategi Pertahanan Data & Standar Kepatuhan Industri', 'content_type' => 'video', 'duration_seconds' => 1320],
        ],
    ],
];

foreach ($coursesData as $item) {
    $existingCourse = Database::fetchOne('SELECT id FROM courses WHERE slug = ?', [$item['slug']]);
    if ($existingCourse !== null) {
        $courseId = (int) $existingCourse['id'];
        Database::execute(
            'UPDATE courses SET instructor_id = ?, category = ?, title = ?, description = ?, price = ?, status = ?, updated_at = ? WHERE id = ?',
            [$item['instructor_id'], $item['category'], $item['title'], $item['description'], $item['price'], $item['status'], $now, $courseId]
        );
    } else {
        $courseId = Database::insert(
            'INSERT INTO courses (instructor_id, category, title, slug, description, price, status, approved_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$item['instructor_id'], $item['category'], $item['title'], $item['slug'], $item['description'], $item['price'], $item['status'], $now, $now, $now]
        );
    }

    $courseRow = [
        'id' => $courseId,
        'title' => $item['title'],
        'category' => $item['category'],
        'instructor_name' => $item['instructor_name'],
    ];

    foreach ($item['lessons'] as $idx => $lessonItem) {
        $order = $idx + 1;
        $ext = $lessonItem['content_type'] === 'video' ? 'mp4' : 'pdf';
        $filePath = "private/courses/sample-{$courseId}-{$order}.{$ext}";
        $origName = $lessonItem['title'] . '.' . $ext;

        $existingLesson = Database::fetchOne(
            'SELECT id FROM lessons WHERE course_id = ? AND title = ?',
            [$courseId, $lessonItem['title']]
        );

        if ($existingLesson !== null) {
            $lessonId = (int) $existingLesson['id'];
            Database::execute(
                'UPDATE lessons SET lesson_order = ?, content_type = ?, file_path = ?, original_filename = ?, duration_seconds = ?, updated_at = ? WHERE id = ?',
                [$order, $lessonItem['content_type'], $filePath, $origName, $lessonItem['duration_seconds'], $now, $lessonId]
            );
        } else {
            $lessonId = Database::insert(
                'INSERT INTO lessons (course_id, title, lesson_order, content_type, file_path, original_filename, duration_seconds, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$courseId, $lessonItem['title'], $order, $lessonItem['content_type'], $filePath, $origName, $lessonItem['duration_seconds'], $now, $now]
            );
        }

        DummyMediaGenerator::ensureLessonMediaExists($courseRow, [
            'id' => $lessonId,
            'lesson_order' => $order,
            'title' => $lessonItem['title'],
            'content_type' => $lessonItem['content_type'],
            'file_path' => $filePath,
        ]);
    }
}

echo "[FortiLearn] Database schema & seed completed successfully.\n";
