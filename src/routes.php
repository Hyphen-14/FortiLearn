<?php

declare(strict_types=1);

use App\Controllers\Admin\AuditLogController as AdminAuditLogController;
use App\Controllers\Admin\CourseModerationController as AdminCourseController;
use App\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Controllers\Admin\UserController as AdminUserController;
use App\Controllers\Auth\AuthController;
use App\Controllers\Auth\PasswordResetController;
use App\Controllers\CourseThumbnailController;
use App\Controllers\Instructor\CourseController as InstructorCourseController;
use App\Controllers\Instructor\DashboardController as InstructorDashboardController;
use App\Controllers\Instructor\LessonController as InstructorLessonController;
use App\Controllers\Instructor\ReviewController as InstructorReviewController;
use App\Controllers\Instructor\SalesController as InstructorSalesController;
use App\Controllers\Instructor\SectionController as InstructorSectionController;
use App\Controllers\LessonStreamController;
use App\Controllers\Student\CatalogController;
use App\Controllers\Student\CheckoutController;
use App\Controllers\Student\ReviewController as StudentReviewController;
use App\Controllers\Student\TransactionController;
use App\Controllers\Student\WalletController;
use App\Core\Response;
use App\Core\Router;

Router::add('GET', '/', static fn () => Response::redirect(Router::route('catalog.index')));

Router::add('GET', '/courses', [CatalogController::class, 'index'], 'catalog.index');
Router::add('GET', '/categories', [CatalogController::class, 'categories'], 'catalog.categories');
Router::add('GET', '/my-courses', [CatalogController::class, 'myCourses'], 'catalog.my-courses');
Router::add('GET', '/wishlist', [CatalogController::class, 'wishlist'], 'catalog.wishlist');
Router::add('GET', '/help', [CatalogController::class, 'help'], 'catalog.help');
Router::add('GET', '/courses/{slug}', [CatalogController::class, 'show'], 'catalog.show');
Router::add('GET', '/courses/{course}/thumbnail', [CourseThumbnailController::class, 'show'], 'course.thumbnail', [], ['course' => '\d+']);

Router::add('GET', '/courses/{course}/stream/{lesson}', [LessonStreamController::class, 'show'], 'lesson.stream', ['auth'], ['course' => '\d+', 'lesson' => '\d+']);
Router::add('GET', '/courses/{slug}/lessons/{lesson}/stream', [LessonStreamController::class, 'showBySlug'], 'catalog.lesson.stream', ['auth'], ['lesson' => '\d+']);

Router::add('GET', '/login', [AuthController::class, 'showLogin'], 'login', ['guest']);
Router::add('POST', '/login', [AuthController::class, 'login'], 'login.submit', ['guest', 'throttle:20,1']);

Router::add('GET', '/instructor/login', [AuthController::class, 'showInstructorLogin'], 'instructor.login', ['guest']);
Router::add('POST', '/instructor/login', [AuthController::class, 'loginInstructor'], 'instructor.login.submit', ['guest', 'throttle:20,1']);

Router::add('GET', '/register', [AuthController::class, 'showRegister'], 'register', ['guest']);
Router::add('POST', '/register', [AuthController::class, 'register'], 'register.submit', ['guest', 'throttle:5,1']);

Router::add('GET', '/register/instructor', [AuthController::class, 'showRegisterInstructor'], 'register.instructor', ['guest']);
Router::add('POST', '/register/instructor', [AuthController::class, 'registerInstructor'], 'register.instructor.submit', ['guest', 'throttle:6,1']);

Router::add('GET', '/forgot-password', [PasswordResetController::class, 'showForgotForm'], 'password.request', ['guest']);
Router::add('POST', '/forgot-password', [PasswordResetController::class, 'sendResetLink'], 'password.email', ['guest', 'throttle:5,1']);
Router::add('GET', '/reset-password/{token}', [PasswordResetController::class, 'showResetForm'], 'password.reset', ['guest']);
Router::add('POST', '/reset-password', [PasswordResetController::class, 'reset'], 'password.update', ['guest', 'throttle:5,1']);

Router::add('POST', '/logout', [AuthController::class, 'logout'], 'logout', ['auth']);

Router::add('GET', '/wallet', [WalletController::class, 'index'], 'wallet.index', ['auth', 'role:student']);
Router::add('POST', '/wallet/topup', [WalletController::class, 'topUp'], 'wallet.topup', ['auth', 'role:student', 'throttle:15,1']);

Router::add('GET', '/checkout/{course}', [CheckoutController::class, 'showCheckout'], 'checkout.confirm', ['auth', 'role:student'], ['course' => '\d+']);
Router::add('POST', '/checkout/{course}', [CheckoutController::class, 'processCheckout'], 'checkout.process', ['auth', 'role:student', 'throttle:15,1'], ['course' => '\d+']);

Router::add('GET', '/transactions', [TransactionController::class, 'index'], 'transactions.index', ['auth', 'role:student']);
Router::add('GET', '/transactions/{transaction}', [TransactionController::class, 'show'], 'transactions.show', ['auth', 'role:student'], ['transaction' => '\d+']);

Router::add('POST', '/courses/{course}/reviews', [StudentReviewController::class, 'store'], 'reviews.store', ['auth', 'role:student', 'throttle:10,1'], ['course' => '\d+']);
Router::add('DELETE', '/courses/{course}/reviews', [StudentReviewController::class, 'destroy'], 'reviews.destroy', ['auth', 'role:student'], ['course' => '\d+']);

Router::add('GET', '/admin/dashboard', [AdminDashboardController::class, 'index'], 'admin.dashboard', ['auth', 'role:admin']);
Router::add('GET', '/admin/users', [AdminUserController::class, 'index'], 'admin.users.index', ['auth', 'role:admin']);
Router::add('PATCH', '/admin/users/{user}/deactivate', [AdminUserController::class, 'deactivate'], 'admin.users.deactivate', ['auth', 'role:admin'], ['user' => '\d+']);
Router::add('PATCH', '/admin/users/{user}/activate', [AdminUserController::class, 'activate'], 'admin.users.activate', ['auth', 'role:admin'], ['user' => '\d+']);

Router::add('GET', '/admin/courses', [AdminCourseController::class, 'index'], 'admin.courses.index', ['auth', 'role:admin']);
Router::add('GET', '/admin/courses/{course}', [AdminCourseController::class, 'show'], 'admin.courses.show', ['auth', 'role:admin'], ['course' => '\d+']);
Router::add('PATCH', '/admin/courses/{course}/approve', [AdminCourseController::class, 'approve'], 'admin.courses.approve', ['auth', 'role:admin'], ['course' => '\d+']);
Router::add('PATCH', '/admin/courses/{course}/reject', [AdminCourseController::class, 'reject'], 'admin.courses.reject', ['auth', 'role:admin'], ['course' => '\d+']);

Router::add('GET', '/admin/audit-logs', [AdminAuditLogController::class, 'index'], 'admin.audit-logs.index', ['auth', 'role:admin']);

Router::add('GET', '/instructor', static fn () => Response::redirect(Router::route('instructor.dashboard')), 'instructor.home', ['auth', 'role:instructor']);
Router::add('GET', '/instructor/dashboard', [InstructorDashboardController::class, 'index'], 'instructor.dashboard', ['auth', 'role:instructor']);
Router::add('GET', '/instructor/students', [InstructorSalesController::class, 'index'], 'instructor.sales.index', ['auth', 'role:instructor']);
Router::add('GET', '/instructor/reviews', [InstructorReviewController::class, 'index'], 'instructor.reviews.index', ['auth', 'role:instructor']);

Router::add('GET', '/instructor/courses', [InstructorCourseController::class, 'index'], 'instructor.courses.index', ['auth', 'role:instructor']);
Router::add('GET', '/instructor/courses/create', [InstructorCourseController::class, 'create'], 'instructor.courses.create', ['auth', 'role:instructor']);
Router::add('POST', '/instructor/courses', [InstructorCourseController::class, 'store'], 'instructor.courses.store', ['auth', 'role:instructor', 'throttle:20,1']);
Router::add('GET', '/instructor/courses/{course}/edit', [InstructorCourseController::class, 'edit'], 'instructor.courses.edit', ['auth', 'role:instructor'], ['course' => '\d+']);
Router::add('PUT', '/instructor/courses/{course}', [InstructorCourseController::class, 'update'], 'instructor.courses.update', ['auth', 'role:instructor', 'throttle:20,1'], ['course' => '\d+']);
Router::add('POST', '/instructor/courses/{course}/submit', [InstructorCourseController::class, 'submit'], 'instructor.courses.submit', ['auth', 'role:instructor'], ['course' => '\d+']);
Router::add('DELETE', '/instructor/courses/{course}', [InstructorCourseController::class, 'destroy'], 'instructor.courses.destroy', ['auth', 'role:instructor'], ['course' => '\d+']);

Router::add('POST', '/instructor/courses/{course}/sections', [InstructorSectionController::class, 'store'], 'instructor.sections.store', ['auth', 'role:instructor'], ['course' => '\d+']);
Router::add('PUT', '/instructor/sections/{section}', [InstructorSectionController::class, 'update'], 'instructor.sections.update', ['auth', 'role:instructor'], ['section' => '\d+']);
Router::add('DELETE', '/instructor/sections/{section}', [InstructorSectionController::class, 'destroy'], 'instructor.sections.destroy', ['auth', 'role:instructor'], ['section' => '\d+']);

Router::add('POST', '/instructor/courses/{course}/lessons', [InstructorLessonController::class, 'store'], 'instructor.lessons.store', ['auth', 'role:instructor', 'throttle:30,1'], ['course' => '\d+']);
Router::add('DELETE', '/instructor/lessons/{lesson}', [InstructorLessonController::class, 'destroy'], 'instructor.lessons.destroy', ['auth', 'role:instructor'], ['lesson' => '\d+']);
Router::add('POST', '/instructor/courses/{course}/lessons/upload', [InstructorLessonController::class, 'directUpload'], 'instructor.lessons.upload', ['auth', 'role:instructor'], ['course' => '\d+']);
