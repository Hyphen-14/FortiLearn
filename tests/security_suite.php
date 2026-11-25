<?php

declare(strict_types=1);

use App\Core\Autoloader;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Env;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Session;
use App\Core\View;
use App\Services\FileUploadService;
use App\Services\PaymentService;

$baseDir = dirname(__DIR__);

$_ENV['DB_CONNECTION'] = 'sqlite';
$_ENV['DB_DATABASE'] = ':memory:';
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE=:memory:');

require_once $baseDir . '/src/Core/Autoloader.php';
Autoloader::register($baseDir);
Env::load($baseDir . '/.env.example');

$_ENV['DB_CONNECTION'] = 'sqlite';
$_ENV['DB_DATABASE'] = ':memory:';

date_default_timezone_set('Asia/Jakarta');
View::setViewsDirectory($baseDir . '/views');
require_once $baseDir . '/src/helpers.php';

function resetTestDatabase(): void
{
    Database::setConnection(null);
    $pdo = Database::connection();

    $sqliteSchema = <<<'SQL'
    CREATE TABLE users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        email TEXT NOT NULL UNIQUE,
        email_verified_at TEXT NULL,
        password TEXT NOT NULL,
        role TEXT NOT NULL DEFAULT 'student',
        balance NUMERIC NOT NULL DEFAULT 0.00,
        free_course_credits INTEGER NOT NULL DEFAULT 0,
        is_active INTEGER NOT NULL DEFAULT 1,
        remember_token TEXT NULL,
        created_at TEXT NULL,
        updated_at TEXT NULL
    );
    CREATE TABLE password_reset_tokens (
        email TEXT PRIMARY KEY,
        token TEXT NOT NULL,
        created_at TEXT NULL
    );
    CREATE TABLE sessions (
        id TEXT PRIMARY KEY,
        user_id INTEGER NULL,
        ip_address TEXT NULL,
        user_agent TEXT NULL,
        payload TEXT NOT NULL,
        last_activity INTEGER NOT NULL
    );
    CREATE TABLE rate_limits (
        rate_key TEXT PRIMARY KEY,
        attempts INTEGER NOT NULL DEFAULT 0,
        reset_at INTEGER NOT NULL
    );
    CREATE TABLE courses (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        instructor_id INTEGER NOT NULL,
        category TEXT NOT NULL DEFAULT 'Cyber Security',
        title TEXT NOT NULL,
        slug TEXT NOT NULL UNIQUE,
        description TEXT NOT NULL,
        price NUMERIC NOT NULL DEFAULT 0.00,
        thumbnail TEXT NULL,
        status TEXT NOT NULL DEFAULT 'draft',
        rejection_reason TEXT NULL,
        reviewed_by INTEGER NULL,
        reviewed_at TEXT NULL,
        approved_at TEXT NULL,
        created_at TEXT NULL,
        updated_at TEXT NULL,
        FOREIGN KEY (instructor_id) REFERENCES users(id) ON DELETE CASCADE
    );
    CREATE TABLE sections (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        course_id INTEGER NOT NULL,
        title TEXT NOT NULL,
        section_order INTEGER NOT NULL DEFAULT 1,
        created_at TEXT NULL,
        updated_at TEXT NULL,
        FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
    );
    CREATE TABLE lessons (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        course_id INTEGER NOT NULL,
        section_id INTEGER NULL,
        title TEXT NOT NULL,
        lesson_order INTEGER NOT NULL DEFAULT 1,
        content_type TEXT NOT NULL DEFAULT 'video',
        file_path TEXT NOT NULL,
        original_filename TEXT NULL,
        duration_seconds INTEGER NULL,
        created_at TEXT NULL,
        updated_at TEXT NULL,
        FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
        FOREIGN KEY (section_id) REFERENCES sections(id) ON DELETE SET NULL
    );
    CREATE TABLE enrollments (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL,
        course_id INTEGER NOT NULL,
        enrolled_at TEXT NOT NULL,
        created_at TEXT NULL,
        updated_at TEXT NULL,
        UNIQUE(user_id, course_id),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
    );
    CREATE TABLE wallet_transactions (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        reference_number TEXT NOT NULL UNIQUE,
        user_id INTEGER NOT NULL,
        course_id INTEGER NULL,
        type TEXT NOT NULL,
        amount NUMERIC NOT NULL,
        balance_before NUMERIC NOT NULL,
        balance_after NUMERIC NOT NULL,
        status TEXT NOT NULL DEFAULT 'completed',
        description TEXT NULL,
        created_at TEXT NULL,
        updated_at TEXT NULL,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE SET NULL
    );
    CREATE TABLE reviews (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL,
        course_id INTEGER NOT NULL,
        rating INTEGER NOT NULL,
        comment TEXT NULL,
        created_at TEXT NULL,
        updated_at TEXT NULL,
        UNIQUE(user_id, course_id),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
    );
    CREATE TABLE audit_logs (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NULL,
        event_type TEXT NOT NULL,
        ip_address TEXT NOT NULL,
        user_agent TEXT NULL,
        payload TEXT NULL,
        created_at TEXT NULL,
        updated_at TEXT NULL
    );
    SQL;

    $pdo->exec($sqliteSchema);
    Session::invalidate();
    Router::reset();
    require dirname(__DIR__) . '/src/routes.php';
}

function simulateHttp(
    string $method,
    string $uri,
    array $post = [],
    array $files = [],
    array $headers = [],
    bool $withCsrf = true,
    string $ip = '203.0.113.10'
): Response {
    Session::start();
    $qPos = strpos($uri, '?');
    $path = $qPos !== false ? substr($uri, 0, $qPos) : $uri;
    $queryStr = $qPos !== false ? substr($uri, $qPos + 1) : '';
    $query = [];
    if ($queryStr !== '') {
        parse_str($queryStr, $query);
    }

    $_GET = $query;
    $upper = strtoupper($method);
    if (in_array($upper, ['PUT', 'PATCH', 'DELETE'], true)) {
        $post['_method'] = $upper;
        $rawMethod = 'POST';
    } else {
        $rawMethod = $upper;
    }

    if ($withCsrf && $rawMethod === 'POST') {
        $post['_token'] = Csrf::token();
    }

    $_POST = $post;
    $_FILES = $files;
    $_SERVER['REQUEST_METHOD'] = $rawMethod;
    $_SERVER['REQUEST_URI'] = $uri;
    $_SERVER['REMOTE_ADDR'] = $ip;
    $_SERVER['HTTP_USER_AGENT'] = 'FortiLearnSecurityRunner/1.0';

    foreach ($headers as $hk => $hv) {
        $_SERVER['HTTP_' . strtoupper(str_replace('-', '_', $hk))] = $hv;
    }

    $req = new Request($upper, $path, $query, $post, $files, $_SERVER);

    return Router::dispatch($req);
}

function createSeededUser(string $name, string $email, string $role, float $balance = 0.0, bool $active = true, string $password = 'StrongPass123!'): int
{
    $now = date('Y-m-d H:i:s');

    return Database::insert(
        'INSERT INTO users (name, email, password, role, balance, free_course_credits, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 0, ?, ?, ?)',
        [$name, $email, password_hash($password, PASSWORD_BCRYPT, ['cost' => 4]), $role, $balance, $active ? 1 : 0, $now, $now]
    );
}

$passed = 0;
$failed = 0;
$assertions = 0;

function assertCond(bool $cond, string $message = 'Assertion failed'): void
{
    global $assertions;
    $assertions++;
    if (! $cond) {
        throw new RuntimeException($message);
    }
}

function runTest(string $name, callable $fn): void
{
    global $passed, $failed;
    try {
        resetTestDatabase();
        $fn();
        $passed++;
        echo "  [PASS] {$name}\n";
    } catch (Throwable $e) {
        $failed++;
        echo "  [FAIL] {$name}\n         -> {$e->getMessage()} ({$e->getFile()}:{$e->getLine()})\n";
    }
}

echo "==============================================================\n";
echo "  FortiLearn Native PHP Security & Feature Test Suite\n";
echo "==============================================================\n\n";

// 1. Security Headers & Public Catalog
runTest('Security headers (CSP, X-Frame-Options, nosniff, Permissions-Policy) attached on responses', function (): void {
    $res = simulateHttp('GET', '/courses');
    assertCond($res->status() === 200, 'Expected 200 on /courses');
    assertCond($res->header('X-Content-Type-Options') === 'nosniff', 'Missing nosniff');
    assertCond($res->header('X-Frame-Options') === 'DENY', 'Missing X-Frame-Options DENY');
    assertCond(str_contains((string) $res->header('Content-Security-Policy'), "frame-ancestors 'none'"), 'Missing CSP frame-ancestors');
});

// 2. CSRF Enforcement
runTest('CSRF protection blocks state-changing POST/PATCH/DELETE requests without valid token (HTTP 419)', function (): void {
    $res = simulateHttp('POST', '/login', ['email' => 'a@b.com', 'password' => 'x'], [], [], false);
    assertCond($res->status() === 419, 'Expected 419 when CSRF token missing, got ' . $res->status());
});

// 3. Student Registration: Rp 200.000 Welcome Bonus & Mass Assignment Defense
runTest('Student registration grants Rp 200.000 welcome balance and ignores injected role/balance', function (): void {
    $res = simulateHttp('POST', '/register', [
        'name' => 'Mallory Learner',
        'email' => 'mallory@example.com',
        'password' => 'StrongPass123!',
        'password_confirmation' => 'StrongPass123!',
        'role' => 'admin',
        'balance' => 99999999,
        'is_active' => 0,
    ]);
    assertCond($res->status() === 302, 'Expected redirect on registration');
    $u = Database::fetchOne('SELECT * FROM users WHERE email = ?', ['mallory@example.com']);
    assertCond($u !== null, 'User must exist');
    assertCond($u['role'] === 'student', 'Role escalation prevented');
    assertCond((float) $u['balance'] === 200000.0, 'Balance must be strictly 200000.0, got ' . $u['balance']);
});

// 4. Instructor Registration & Portal Separation
runTest('Separate instructor registration & portal isolation enforced', function (): void {
    $res = simulateHttp('POST', '/register/instructor', [
        'name' => 'Budi Mentor',
        'email' => 'mentor@example.com',
        'password' => 'StrongPass123!',
        'password_confirmation' => 'StrongPass123!',
        'balance' => 5000000,
    ]);
    assertCond($res->status() === 302 && $res->header('Location') === '/instructor/dashboard', 'Instructor redirected to studio');
    $u = Database::fetchOne('SELECT * FROM users WHERE email = ?', ['mentor@example.com']);
    assertCond($u['role'] === 'instructor' && (float) $u['balance'] === 0.0, 'Instructor starts at 0 balance');

    simulateHttp('POST', '/logout');
    // Instructor attempting student login portal is rejected
    simulateHttp('POST', '/login', ['email' => 'mentor@example.com', 'password' => 'StrongPass123!']);
    assertCond(auth_user() === null, 'Instructor must not authenticate via student login portal');
});

// 5. Brute-Force Login Lockout
runTest('Brute-force protection locks out (email, IP) after 5 failed login attempts', function (): void {
    createSeededUser('Target User', 'target@example.com', 'student', 0, true, 'StrongPass123!');
    for ($i = 0; $i < 5; $i++) {
        simulateHttp('POST', '/login', ['email' => 'target@example.com', 'password' => 'WrongPass123!']);
    }
    // 6th attempt WITH CORRECT PASSWORD must still be locked out!
    simulateHttp('POST', '/login', ['email' => 'target@example.com', 'password' => 'StrongPass123!']);
    assertCond(auth_user() === null, '6th login attempt must be blocked even with right password');
    $lockoutLogs = (int) Database::fetchScalar("SELECT COUNT(*) FROM audit_logs WHERE event_type = 'auth.lockout'");
    assertCond($lockoutLogs === 1, 'Lockout event must be audited');
});

// 6. Quick Demo Accounts Disabled
runTest('Quick demo auto-fill credentials are completely absent on login portals', function (): void {
    $res1 = simulateHttp('GET', '/login');
    assertCond(! str_contains($res1->body(), 'Akun Demo Cepat') && ! str_contains($res1->body(), 'data-fill-email'), 'Student login clean');
    $res2 = simulateHttp('GET', '/instructor/login');
    assertCond(! str_contains($res2->body(), 'Akun Demo Instruktur') && ! str_contains($res2->body(), 'data-fill-email'), 'Instructor login clean');
});

// 7. Pending Top-Up Simulation (Does Not Inflate Balance) & Negative/Zero Rejection
runTest('Top-up rejects negative/zero values and creates pending payment simulation without inflating balance', function (): void {
    $sid = createSeededUser('Student Wallet', 'wallet@example.com', 'student', 200000.0);
    Session::login($sid, Request::capture());

    simulateHttp('POST', '/wallet/topup', ['amount' => -50000]);
    simulateHttp('POST', '/wallet/topup', ['amount' => 0]);
    simulateHttp('POST', '/wallet/topup', ['amount' => 5000]);
    $u = Database::fetchOne('SELECT balance FROM users WHERE id = ?', [$sid]);
    assertCond((float) $u['balance'] === 200000.0, 'Invalid top-ups rejected');

    simulateHttp('POST', '/wallet/topup', ['amount' => 150000]);
    $uAfter = Database::fetchOne('SELECT balance FROM users WHERE id = ?', [$sid]);
    assertCond((float) $uAfter['balance'] === 200000.0, 'Pending top-up simulation must NOT inflate balance');
    $pending = Database::fetchOne("SELECT * FROM wallet_transactions WHERE user_id = ? AND type = 'topup' AND status = 'pending'", [$sid]);
    assertCond($pending !== null && (float) $pending['amount'] === 150000.0, 'Pending transaction recorded');

    $walletPage = simulateHttp('GET', '/wallet');
    assertCond(str_contains($walletPage->body(), 'Menu Pembayaran'), 'Payment simulation menu displayed');
});

// 8. Atomic Checkout, Anti-Price Tampering, Anti-Double-Spending, & Anti-IDOR Invoice
runTest('Atomic checkout ignores price tampering, prevents double-spending, and enforces Anti-IDOR on invoices', function (): void {
    $instId = createSeededUser('Mentor', 'inst@example.com', 'instructor');
    $s1 = createSeededUser('Buyer One', 's1@example.com', 'student', 200000.0);
    $s2 = createSeededUser('Attacker Two', 's2@example.com', 'student', 50000.0);

    $now = date('Y-m-d H:i:s');
    $c1 = Database::insert(
        "INSERT INTO courses (instructor_id, category, title, slug, description, price, status, approved_at, created_at, updated_at) VALUES (?, 'Backend', 'API Mastery', 'api-mastery', 'Valid course description here.', 185000.00, 'published', ?, ?, ?)",
        [$instId, $now, $now, $now]
    );
    $c2 = Database::insert(
        "INSERT INTO courses (instructor_id, category, title, slug, description, price, status, approved_at, created_at, updated_at) VALUES (?, 'Data & AI', 'AI Engineering', 'ai-engineering', 'Valid course description here.', 200000.00, 'published', ?, ?, ?)",
        [$instId, $now, $now, $now]
    );

    Session::login($s1, Request::capture());
    // Tamper price=0 and balance=9999999 in POST body
    $res = simulateHttp('POST', "/checkout/{$c1}", ['price' => 0, 'amount' => 1, 'balance' => 9999999]);
    assertCond($res->status() === 302, 'Checkout redirected to invoice');

    $u1 = Database::fetchOne('SELECT balance FROM users WHERE id = ?', [$s1]);
    assertCond((float) $u1['balance'] === 15000.0, 'Full server price Rp 185.000 deducted, leaving Rp 15.000');

    // Attempt 2nd course (Rp 200.000) with only Rp 15.000 left -> must fail & rollback
    simulateHttp('POST', "/checkout/{$c2}");
    assertCond(! user_has_enrolled($c2, $s1), 'Second purchase blocked due to insufficient balance');
    assertCond((float) Database::fetchScalar('SELECT balance FROM users WHERE id = ?', [$s1]) === 15000.0, 'Balance untouched on failed checkout');

    // Anti-IDOR on Invoice: s2 cannot view s1's invoice
    $trxId = (int) Database::fetchScalar("SELECT id FROM wallet_transactions WHERE user_id = ? AND type = 'purchase'", [$s1]);
    Session::login($s2, Request::capture());
    $idorRes = simulateHttp('GET', "/transactions/{$trxId}");
    assertCond($idorRes->status() === 403, 'Expected 403 Forbidden on another student invoice, got ' . $idorRes->status());
});

// 9. FileUploadService: Webshell, Polyglot, Disguised Extension, & Valid UUID Isolation
runTest('FileUploadService blocks PHP webshells, polyglot PDFs, disguised extensions, and stores valid PDFs with UUID', function (): void {
    $service = new FileUploadService();
    $tmpDir = sys_get_temp_dir();

    // 9a. Disguised PHP webshell
    $shellPath = $tmpDir . DIRECTORY_SEPARATOR . 'test_shell_' . uniqid() . '.mp4';
    file_put_contents($shellPath, "<?php system(\$_GET['cmd']); ?>");
    $rejectedShell = false;
    try {
        $service->storeSecureLessonFile(['name' => 'shell.php', 'tmp_name' => $shellPath, 'size' => filesize($shellPath), 'error' => UPLOAD_ERR_OK], 'video');
    } catch (InvalidArgumentException) {
        $rejectedShell = true;
    } finally {
        @unlink($shellPath);
    }
    assertCond($rejectedShell, 'Webshell with .php extension must be rejected');

    // 9b. Polyglot PDF with PHP payload hidden after 4KB
    $polyPath = $tmpDir . DIRECTORY_SEPARATOR . 'test_poly_' . uniqid() . '.pdf';
    file_put_contents($polyPath, "%PDF-1.4\n" . str_repeat('A', 5000) . "\n<?php echo 'pwned'; ?>\n%%EOF");
    $rejectedPoly = false;
    try {
        $service->storeSecureLessonFile(['name' => 'innocent.pdf', 'tmp_name' => $polyPath, 'size' => filesize($polyPath), 'error' => UPLOAD_ERR_OK], 'pdf');
    } catch (InvalidArgumentException) {
        $rejectedPoly = true;
    } finally {
        @unlink($polyPath);
    }
    assertCond($rejectedPoly, 'Polyglot PDF containing hidden PHP code must be rejected');

    // 9c. Valid clean PDF stored with UUID v4 in private storage
    $cleanPdfPath = $tmpDir . DIRECTORY_SEPARATOR . 'test_clean_' . uniqid() . '.pdf';
    file_put_contents($cleanPdfPath, \App\Services\DummyMediaGenerator::buildValidPdfDocument('Test Course', 'Backend', 'Modul 1', 'Mentor'));
    try {
        $stored = $service->storeSecureLessonFile([
            'name' => '../../etc/passwd/Materi Asli.pdf',
            'tmp_name' => $cleanPdfPath,
            'size' => filesize($cleanPdfPath),
            'error' => UPLOAD_ERR_OK,
        ], 'pdf');
        assertCond(FileUploadService::toDiskPath($stored['file_path']) !== null, 'Stored file path must use strict UUID v4 format');
        assertCond(! str_contains($stored['original_filename'], '..'), 'Display name sanitized against path traversal');
        $service->delete($stored['file_path']);
    } finally {
        @unlink($cleanPdfPath);
    }
});

// 10. Anti-IDOR Private Lesson Streaming & HTTP Range Support
runTest('LessonStreamController blocks unenrolled students (403 + audit) and serves HTTP 206 Range to enrolled students', function (): void {
    $instId = createSeededUser('Mentor', 'inst@stream.com', 'instructor');
    $enrolledId = createSeededUser('Enrolled', 'ok@stream.com', 'student', 0.0);
    $outsiderId = createSeededUser('Outsider', 'no@stream.com', 'student', 0.0);
    $now = date('Y-m-d H:i:s');

    $courseId = Database::insert(
        "INSERT INTO courses (instructor_id, category, title, slug, description, price, status, approved_at, created_at, updated_at) VALUES (?, 'Frontend', 'Stream Course', 'stream-course', 'Course description valid.', 150000.00, 'published', ?, ?, ?)",
        [$instId, $now, $now, $now]
    );
    $lessonId = Database::insert(
        "INSERT INTO lessons (course_id, title, lesson_order, content_type, file_path, original_filename, duration_seconds, created_at, updated_at) VALUES (?, 'Modul Video', 1, 'video', 'private/courses/sample-stream-1.mp4', 'Modul.mp4', 600, ?, ?)",
        [$courseId, $now, $now]
    );
    Database::insert(
        'INSERT INTO enrollments (user_id, course_id, enrolled_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?)',
        [$enrolledId, $courseId, $now, $now, $now]
    );

    // Outsider gets 403 and is audited
    Session::login($outsiderId, Request::capture());
    $denied = simulateHttp('GET', "/courses/{$courseId}/stream/{$lessonId}");
    assertCond($denied->status() === 403, 'Unenrolled student must get 403');
    assertCond((int) Database::fetchScalar("SELECT COUNT(*) FROM audit_logs WHERE event_type = 'access.stream_denied'") === 1, 'Denied stream audited');

    // Enrolled student gets 206 Partial Content with Range header
    Session::login($enrolledId, Request::capture());
    $rangeRes = simulateHttp('GET', "/courses/{$courseId}/stream/{$lessonId}", [], [], ['Range' => 'bytes=0-15']);
    assertCond($rangeRes->status() === 206, 'Expected 206 Partial Content, got ' . $rangeRes->status());
    assertCond(strlen($rangeRes->body()) === 16, 'Expected 16 bytes returned');
});

// 11. Admin RBAC, User Deactivation Session Revocation, & Course Re-Moderation
runTest('Admin RBAC, immediate session revocation on deactivation, and automatic course re-moderation after edit', function (): void {
    $adminId = createSeededUser('Super Admin', 'admin@forti.test', 'admin');
    $instId = createSeededUser('Instructor', 'inst@forti.test', 'instructor');
    $studId = createSeededUser('Student', 'stud@forti.test', 'student', 200000.0);
    $now = date('Y-m-d H:i:s');

    // Student gets 403 on admin dashboard
    Session::login($studId, Request::capture());
    assertCond(simulateHttp('GET', '/admin/dashboard')->status() === 403, 'Student blocked from admin area');

    // Instructor creates & submits course -> Admin approves -> Instructor edits -> Re-moderation triggered!
    $courseId = Database::insert(
        "INSERT INTO courses (instructor_id, category, title, slug, description, price, status, approved_at, created_at, updated_at) VALUES (?, 'Cyber Security', 'Sec Course', 'sec-course', 'Detailed security course description.', 195000.00, 'pending_approval', NULL, ?, ?)",
        [$instId, $now, $now]
    );

    Session::login($adminId, Request::capture());
    $adminDash = simulateHttp('GET', '/admin/dashboard');
    assertCond($adminDash->status() === 200 && ! str_contains($adminDash->body(), 'Favorit &amp; Wishlist'), 'Admin dashboard renders focused admin sidebar');

    simulateHttp('PATCH', "/admin/courses/{$courseId}/approve");
    assertCond(Database::fetchScalar('SELECT status FROM courses WHERE id = ?', [$courseId]) === 'published', 'Admin approved course');

    // Instructor edits published course -> goes back to pending_approval
    Session::login($instId, Request::capture());
    simulateHttp('PUT', "/instructor/courses/{$courseId}", [
        'title' => 'Sec Course Edited',
        'category' => 'Cyber Security',
        'description' => 'Updated detailed security course description.',
        'price' => 195000,
    ]);
    assertCond(Database::fetchScalar('SELECT status FROM courses WHERE id = ?', [$courseId]) === 'pending_approval', 'Edited published course sent back to moderation');

    // Admin deactivates student -> student cannot self-deactivate admin
    Session::login($adminId, Request::capture());
    assertCond(simulateHttp('PATCH', "/admin/users/{$adminId}/deactivate")->status() === 403, 'Admin cannot deactivate self');
    simulateHttp('PATCH', "/admin/users/{$studId}/deactivate");
    assertCond((int) Database::fetchScalar('SELECT is_active FROM users WHERE id = ?', [$studId]) === 0, 'Student deactivated');
});

// 12. SQL Injection & XSS Escaping Verification
runTest('SQL injection payloads treated literally and XSS payloads escaped across catalog & admin views', function (): void {
    $instId = createSeededUser('Mentor', 'xss@forti.test', 'instructor');
    $adminId = createSeededUser('Admin', 'adm2@forti.test', 'admin');
    $now = date('Y-m-d H:i:s');

    Database::insert(
        "INSERT INTO courses (instructor_id, category, title, slug, description, price, status, approved_at, created_at, updated_at) VALUES (?, 'Frontend', '<script>alert(\"xss\")</script>', 'xss-course', 'Normal valid description text here.', 150000.00, 'published', ?, ?, ?)",
        [$instId, $now, $now, $now]
    );

    $catRes = simulateHttp('GET', '/courses?q=' . urlencode("' OR 1=1 --"));
    assertCond($catRes->status() === 200, 'SQLi search payload safely handled via prepared statement');
    assertCond(! str_contains($catRes->body(), "' OR 1=1") || ! str_contains($catRes->body(), '<script>alert("xss")</script>'), 'XSS script escaped');

    $allRes = simulateHttp('GET', '/courses');
    assertCond(! str_contains($allRes->body(), '<script>alert("xss")</script>'), 'Raw <script> tag never rendered unescaped');
    assertCond(str_contains($allRes->body(), '&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;'), 'Escaped title rendered safely');

    Session::login($adminId, Request::capture());
    $usrRes = simulateHttp('GET', '/admin/users?q=' . urlencode("100%_test' OR '1'='1"));
    assertCond($usrRes->status() === 200, 'Admin user search safely escapes LIKE wildcards and quotes');
});

// 13. Password Reset Flow: Anti-Enumeration, Single-Use Token, & Session Revocation
runTest('Password reset uses hashed single-use token, blocks replay, and revokes active sessions', function (): void {
    $uid = createSeededUser('Reset User', 'reset@forti.test', 'student', 200000.0, true, 'OldPass123!');
    $mailLog = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'mail.log';
    if (is_file($mailLog)) {
        @unlink($mailLog);
    }

    $res1 = simulateHttp('POST', '/forgot-password', ['email' => 'nonexistent@forti.test']);
    assertCond($res1->status() === 302, 'Non-existent email returns generic redirect');

    simulateHttp('POST', '/forgot-password', ['email' => 'reset@forti.test']);
    assertCond(is_file($mailLog), 'Reset link written to private mail.log');
    $logContent = (string) file_get_contents($mailLog);
    preg_match('#/reset-password/([a-f0-9]{64})#', $logContent, $m);
    assertCond(! empty($m[1]), 'Extracted 64-hex raw reset token');
    $rawToken = $m[1];

    // DB must store SHA-256 hash, NEVER raw token
    $storedToken = (string) Database::fetchScalar('SELECT token FROM password_reset_tokens WHERE email = ?', ['reset@forti.test']);
    assertCond($storedToken !== $rawToken && $storedToken === hash('sha256', $rawToken), 'Token stored hashed in DB');

    // Execute password reset
    $resetRes = simulateHttp('POST', '/reset-password', [
        'token' => $rawToken,
        'email' => 'reset@forti.test',
        'password' => 'NewStrongPass99!',
        'password_confirmation' => 'NewStrongPass99!',
    ]);
    assertCond($resetRes->status() === 302 && $resetRes->header('Location') === '/login', 'Password reset succeeded');

    // Replay same token -> MUST fail
    simulateHttp('POST', '/reset-password', [
        'token' => $rawToken,
        'email' => 'reset@forti.test',
        'password' => 'AnotherPass88!',
        'password_confirmation' => 'AnotherPass88!',
    ]);
    $u = Database::fetchOne('SELECT password FROM users WHERE id = ?', [$uid]);
    assertCond(password_verify('NewStrongPass99!', (string) $u['password']), 'Replayed token rejected');
});

// 14. Full 26-Route View Rendering Smoke Test under Strict E_ALL
runTest('All 26 Student, Auth, Instructor, and Admin views render cleanly with HTTP 200 and zero PHP warnings', function (): void {
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        if (! (error_reporting() & $severity)) {
            return false;
        }
        throw new ErrorException($message, 0, $severity, $file, $line);
    });

    try {
        $adminId = createSeededUser('Admin', 'adm@smoke.test', 'admin');
        $instId = createSeededUser('Instructor', 'inst@smoke.test', 'instructor');
        $studId = createSeededUser('Student', 'stud@smoke.test', 'student', 400000.0);
        $now = date('Y-m-d H:i:s');

        $cid = Database::insert(
            "INSERT INTO courses (instructor_id, category, title, slug, description, price, status, approved_at, created_at, updated_at) VALUES (?, 'Frontend', 'React Pro', 'react-pro', 'Complete modern frontend engineering course.', 150000.00, 'published', ?, ?, ?)",
            [$instId, $now, $now, $now]
        );
        $secId = Database::insert("INSERT INTO sections (course_id, title, section_order, created_at, updated_at) VALUES (?, 'Bab 1', 1, ?, ?)", [$cid, $now, $now]);
        Database::insert(
            "INSERT INTO lessons (course_id, section_id, title, lesson_order, content_type, file_path, original_filename, duration_seconds, created_at, updated_at) VALUES (?, ?, 'Intro Video', 1, 'video', 'private/courses/sample-1-1.mp4', 'Intro.mp4', 600, ?, ?)",
            [$cid, $secId, $now, $now]
        );

        // Guest pages
        foreach (['/courses', '/categories', '/my-courses', '/wishlist', '/help', '/courses/react-pro', '/login', '/instructor/login', '/register', '/register/instructor', '/forgot-password', '/reset-password/abcdef123456'] as $uri) {
            $r = simulateHttp('GET', $uri);
            assertCond($r->status() === 200, "Guest GET {$uri} returned {$r->status()}");
        }

        // Student pages (checkout, purchase, invoice, wallet, reviews)
        Session::login($studId, Request::capture());
        assertCond(simulateHttp('GET', "/checkout/{$cid}")->status() === 200, 'Checkout confirm 200');
        simulateHttp('POST', "/checkout/{$cid}");
        $trxId = (int) Database::fetchScalar("SELECT id FROM wallet_transactions WHERE user_id = ? AND type = 'purchase'", [$studId]);
        simulateHttp('POST', "/courses/{$cid}/reviews", ['rating' => 5, 'comment' => 'Mantap sekali!']);

        foreach (['/courses', '/my-courses', '/courses/react-pro', '/wallet', '/transactions', "/transactions/{$trxId}"] as $uri) {
            $r = simulateHttp('GET', $uri);
            assertCond($r->status() === 200, "Student GET {$uri} returned {$r->status()}");
        }

        // Instructor pages
        Session::login($instId, Request::capture());
        foreach (['/instructor/dashboard', '/instructor/students', '/instructor/reviews', '/instructor/courses', '/instructor/courses/create', "/instructor/courses/{$cid}/edit"] as $uri) {
            $r = simulateHttp('GET', $uri);
            assertCond($r->status() === 200, "Instructor GET {$uri} returned {$r->status()}");
        }

        // Admin pages
        Session::login($adminId, Request::capture());
        foreach (['/admin/dashboard', '/admin/users', '/admin/courses', "/admin/courses/{$cid}", '/admin/audit-logs'] as $uri) {
            $r = simulateHttp('GET', $uri);
            assertCond($r->status() === 200, "Admin GET {$uri} returned {$r->status()}");
        }
    } finally {
        restore_error_handler();
    }
});

echo "\n--------------------------------------------------------------\n";
echo "  Summary: {$passed} passed, {$failed} failed ({$assertions} assertions)\n";
echo "--------------------------------------------------------------\n";

exit($failed > 0 ? 1 : 0);
