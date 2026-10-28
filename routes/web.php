<?php

use App\Http\Controllers\AboutController;
use App\Http\Controllers\ActivityController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\DiscoveryController as AdminDiscoveryController;
use App\Http\Controllers\Admin\EvaluationController as AdminEvaluationController;
use App\Http\Controllers\Admin\LessonController as AdminLessonController;
use App\Http\Controllers\Admin\ManualActivityController;
use App\Http\Controllers\Admin\QuestionController as AdminQuestionController;
use App\Http\Controllers\Admin\SectionController as AdminSectionController;
use App\Http\Controllers\Admin\StudentProgressController as AdminStudentProgressController;
use App\Http\Controllers\Admin\TermController as AdminTermController;
use App\Http\Controllers\Admin\TopicController as AdminTopicController;
use App\Http\Controllers\Admin\TopicDocumentSyncController;
use App\Http\Controllers\Admin\TopicDocumentUploadController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\AssessmentController;
use App\Http\Controllers\AuthenticatedSessionController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EvaluationController;
use App\Http\Controllers\GenerationController;
use App\Http\Controllers\NewPasswordController;
use App\Http\Controllers\PasswordResetLinkController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProgressController;
use App\Http\Controllers\RegisteredUserController;
use App\Http\Controllers\ResultController;
use App\Http\Controllers\Teacher\DashboardController as TeacherDashboardController;
use App\Http\Controllers\Teacher\FinalExamController;
use App\Http\Controllers\Teacher\TermAccessController;
use App\Http\Controllers\TermController;
use App\Http\Controllers\TopicController;
use App\Http\Controllers\TopicNoteController;
use App\Http\Controllers\WelcomeController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public
|--------------------------------------------------------------------------
*/

Route::get('/', [WelcomeController::class, 'show'])
    ->name('welcome')
    ->middleware('guest:web');
Route::get('/about', [AboutController::class, 'show'])->name('about');
Route::get('/contact', [ContactController::class, 'show'])->name('contact');
Route::post('/contact', [ContactController::class, 'store'])
    ->middleware('throttle:5,1,contact.submit')
    ->name('contact.store');
Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

/*
|--------------------------------------------------------------------------
| Guest
|--------------------------------------------------------------------------
*/

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:6,1,auth.login')
        ->name('login.store');

    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])
        ->middleware('throttle:5,1,auth.register')
        ->name('register.store');

    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:5,1,auth.forgot')
        ->name('password.email');

    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])
        ->middleware('throttle:5,1,auth.reset')
        ->name('password.update');
});

/*
|--------------------------------------------------------------------------
| Student
|--------------------------------------------------------------------------
*/

Route::middleware('auth')->group(function () {
    Route::post('/generation/topics/{topic}/{kind}', [GenerationController::class, 'store'])->middleware('throttle:6,1')->name('generation.topics');
    Route::post('/generation/terms/{term}/exam', [GenerationController::class, 'exam'])->middleware('throttle:6,1')->name('generation.exam');
    Route::get('/generation/{generation}', [GenerationController::class, 'show'])->name('generation.show');
    Route::get('/dashboard', [DashboardController::class, 'show'])->name('dashboard');

    Route::get('/learn', [TermController::class, 'index'])->name('terms.index');
    Route::get('/learn/{term:slug}', [TopicController::class, 'index'])->name('topics.index');
    Route::get('/learn/{term:slug}/{topic:slug}', [TopicController::class, 'show'])->name('topics.show');
    Route::post('/learn/{term:slug}/{topic:slug}/start', [TopicController::class, 'start'])->name('topics.start');
    Route::post('/learn/{term:slug}/{topic:slug}/lesson-viewed', [TopicController::class, 'lessonViewed'])
        ->name('topics.lesson-viewed');

    Route::put('/learn/{term:slug}/{topic:slug}/note', [TopicNoteController::class, 'update'])
        ->name('topics.note');

    Route::get('/learn/{term:slug}/{topic:slug}/evaluation', [EvaluationController::class, 'show'])
        ->name('evaluations.show');
    Route::post('/learn/{term:slug}/{topic:slug}/evaluation/generate', [EvaluationController::class, 'generate'])
        ->middleware('throttle:6,1')->name('evaluations.generate');
    Route::post('/learn/{term:slug}/{topic:slug}/activity/generate', [ActivityController::class, 'generate'])
        ->middleware('throttle:6,1')->name('activities.generate');
    Route::post('/learn/{term:slug}/{topic:slug}/evaluation', [EvaluationController::class, 'submit'])
        ->middleware('throttle:30,1,eval.submit')
        ->name('evaluations.submit');

    Route::post('/learn/{term:slug}/{topic:slug}/activity', [ActivityController::class, 'submit'])
        ->middleware('throttle:60,1,activity.submit')
        ->name('activities.submit');
    Route::post('/learn/{term:slug}/{topic:slug}/activity/check', [ActivityController::class, 'check'])
        ->middleware('throttle:120,1,activity.play')->name('activities.check');

    Route::get('/progress', [ProgressController::class, 'show'])->name('progress');
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::patch('/profile/username', [ProfileController::class, 'changeUsername'])->name('profile.username');
    Route::patch('/profile/password', [ProfileController::class, 'changePassword'])->name('profile.password');

    Route::get('/assessments/{assessment}', [AssessmentController::class, 'show'])->name('assessments.show');
    Route::post('/learn/{term:slug}/final-exam/generate', [AssessmentController::class, 'generate'])
        ->middleware('throttle:6,1')->name('assessments.generate');
    Route::post('/assessments/{assessment}', [AssessmentController::class, 'submit'])
        ->middleware('throttle:30,1,assessment.submit')
        ->name('assessments.submit');

    Route::get('/results/evaluations/{attempt}', [ResultController::class, 'evaluation'])->name('results.evaluation');
    Route::get('/results/assessments/{attempt}', [ResultController::class, 'assessment'])->name('results.assessment');
});

/*
|--------------------------------------------------------------------------
| Teaching
|--------------------------------------------------------------------------
*/

Route::prefix('teacher')->name('teacher.')->middleware('auth')->group(function () {
    Route::get('/', [TeacherDashboardController::class, 'show'])->name('dashboard');
    Route::post('/sections/{section}/terms/{term}/final-exam', [FinalExamController::class, 'store'])->middleware('throttle:6,1')->name('final-exams.store');
    Route::put('/sections/{section}/terms/{term}/final-exam', [FinalExamController::class, 'update'])->name('final-exams.update');
    Route::patch('/sections/{section}/terms/{term}', [TermAccessController::class, 'update'])->name('terms.access');
});

/*
|--------------------------------------------------------------------------
| Administration
|--------------------------------------------------------------------------
*/

Route::prefix('admin')->name('admin.')->middleware('auth')->group(function () {
    Route::get('/', [AdminDashboardController::class, 'show'])->name('dashboard');

    Route::get('/terms', [AdminTermController::class, 'index'])->name('terms.index');
    Route::post('/terms', [AdminTermController::class, 'store'])->name('terms.store');
    Route::put('/terms/{term}', [AdminTermController::class, 'update'])->name('terms.update');

    Route::get('/topics', [AdminTopicController::class, 'index'])->name('topics.index');
    Route::post('/topic-document-uploads', [TopicDocumentUploadController::class, 'store'])->middleware('throttle:10,1')->name('document-uploads.store');
    Route::post('/topic-document-uploads/{upload}', [TopicDocumentUploadController::class, 'update'])->middleware('throttle:180,1')->name('document-uploads.update');
    Route::delete('/topic-document-uploads/{upload}', [TopicDocumentUploadController::class, 'destroy'])->name('document-uploads.destroy');
    Route::post('/topics', [AdminTopicController::class, 'store'])->name('topics.store');
    Route::post('/topics/{topic}/document', [AdminTopicController::class, 'document'])->name('topics.document');
    Route::get('/topics/{topic}/document/sync', [TopicDocumentSyncController::class, 'show'])->name('topics.document-sync.show');
    Route::post('/topics/{topic}/document/sync', [TopicDocumentSyncController::class, 'store'])->middleware('throttle:60,1')->name('topics.document-sync.store');
    Route::get('/topics/{topic}/edit', [AdminTopicController::class, 'edit'])->name('topics.edit');
    Route::put('/topics/{topic}', [AdminTopicController::class, 'update'])->name('topics.update');
    Route::patch('/topics/{topic}/status', [AdminTopicController::class, 'status'])->name('topics.status');
    Route::put('/topics/{topic}/lesson', [AdminLessonController::class, 'update'])->name('topics.lesson');
    Route::post('/topics/{topic}/video/discover', [AdminDiscoveryController::class, 'video'])->name('topics.video');
    Route::post('/topics/{topic}/activity/generate', [AdminDiscoveryController::class, 'activity'])->name('topics.activity');
    Route::put('/topics/{topic}/activity/manual', [ManualActivityController::class, 'update'])->name('topics.activity.manual');
    Route::put('/topics/{topic}/evaluation', [AdminEvaluationController::class, 'update'])->name('topics.evaluation');
    Route::post('/topics/{topic}/questions', [AdminQuestionController::class, 'store'])->name('topics.questions.store');
    Route::put('/questions/{question}', [AdminQuestionController::class, 'update'])->name('questions.update');
    Route::delete('/questions/{question}', [AdminQuestionController::class, 'destroy'])->name('questions.destroy');

    Route::get('/students', [AdminStudentProgressController::class, 'index'])->name('students.index');
    Route::get('/students/{student}', [AdminStudentProgressController::class, 'show'])->name('students.show');

    Route::redirect('/assessments', '/admin')->middleware('can:manage-content')->name('assessments.index');

    Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
    Route::post('/users', [AdminUserController::class, 'store'])->name('users.store');
    Route::patch('/users/{userId}/role', [AdminUserController::class, 'updateRole'])->name('users.role');
    Route::patch('/users/{userId}/approval', [AdminUserController::class, 'updateApproval'])->name('users.approval');
    Route::patch('/users/{userId}/sections', [AdminUserController::class, 'updateSections'])->name('users.sections');
    Route::post('/sections', [AdminSectionController::class, 'store'])->name('sections.store');
});
