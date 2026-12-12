<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\FileScanner;
use App\Models\AcademicYear;
use App\Models\Admission;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\AttendanceSession;
use App\Models\Batch;
use App\Models\CertificateRequest;
use App\Models\Course;
use App\Models\Department;
use App\Models\Division;
use App\Models\Exam;
use App\Models\FeeHead;
use App\Models\FeeStructure;
use App\Models\GradeScale;
use App\Models\HallTicket;
use App\Models\Holiday;
use App\Models\MarkSheet;
use App\Models\Notice;
use App\Models\Payment;
use App\Models\Period;
use App\Models\Receipt;
use App\Models\Result;
use App\Models\RevaluationRequest;
use App\Models\Room;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudentFee;
use App\Models\StudyMaterial;
use App\Models\Subject;
use App\Models\SubjectAllocation;
use App\Models\TimetableEntry;
use App\Models\User;
use App\Policies\AcademicPolicy;
use App\Policies\AdmissionPolicy;
use App\Policies\AssignmentPolicy;
use App\Policies\AssignmentSubmissionPolicy;
use App\Policies\AttendanceSessionPolicy;
use App\Policies\CertificatePolicy;
use App\Policies\ExamPolicy;
use App\Policies\FeePolicy;
use App\Policies\HallTicketPolicy;
use App\Policies\MarkSheetPolicy;
use App\Policies\NoticePolicy;
use App\Policies\ResultPolicy;
use App\Policies\RevaluationPolicy;
use App\Policies\RolePolicy;
use App\Policies\StudentPolicy;
use App\Policies\StudyMaterialPolicy;
use App\Policies\TimetablePolicy;
use App\Policies\UserPolicy;
use App\Services\Core\NullFileScanner;
use App\Services\Core\NumberSequenceService;
use App\Services\Core\SettingsService;
use App\Services\Fees\Gateways\PaymentGateway;
use App\Services\Fees\Gateways\RazorpayGateway;
use App\Support\AcademicContext;
use App\Support\ActiveRole;
use App\Support\Navigation;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Scoped = one instance per request (safe for queues/Octane, cached within a request).
        $this->app->scoped(SettingsService::class);
        $this->app->singleton(NumberSequenceService::class);
        $this->app->singleton(FileScanner::class, NullFileScanner::class);
        $this->app->singleton(Navigation::class);
        $this->app->singleton(PaymentGateway::class, fn (): RazorpayGateway => new RazorpayGateway(
            (string) config('services.razorpay.key'),
            (string) config('services.razorpay.secret'),
            (string) config('services.razorpay.webhook_secret'),
        ));

        $this->app->scoped(AcademicContext::class, fn ($app): AcademicContext => new AcademicContext(
            $app->make(SettingsService::class),
            $app->bound('session.store') ? $app->make(Session::class) : null,
        ));

        $this->app->scoped(ActiveRole::class, fn ($app): ActiveRole => new ActiveRole(
            $app->bound('session.store') ? $app->make(Session::class) : null,
        ));
    }

    public function boot(): void
    {
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        // Catch N+1 queries during development and tests (Section 0, rule 11).
        Model::preventLazyLoading(! $this->app->isProduction());

        RateLimiter::for('api', function (Request $request): Limit {
            $user = $request->user() ?? $request->user('sanctum');

            return Limit::perMinute(60)->by(
                $user !== null ? 'user:'.$user->getKey() : 'ip:'.($request->ip() ?? 'unknown'),
            );
        });

        // Roadmap 5.3-E: min 10 chars, mixed case, numbers and symbols.
        Password::defaults(fn (): Password => Password::min(10)->mixedCase()->numbers()->symbols());

        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(Admission::class, AdmissionPolicy::class);
        Gate::policy(Student::class, StudentPolicy::class);
        Gate::policy(TimetableEntry::class, TimetablePolicy::class);
        Gate::policy(AttendanceSession::class, AttendanceSessionPolicy::class);
        Gate::policy(Exam::class, ExamPolicy::class);
        Gate::policy(HallTicket::class, HallTicketPolicy::class);
        Gate::policy(MarkSheet::class, MarkSheetPolicy::class);
        Gate::policy(Result::class, ResultPolicy::class);
        Gate::policy(RevaluationRequest::class, RevaluationPolicy::class);
        Gate::policy(CertificateRequest::class, CertificatePolicy::class);
        Gate::policy(Notice::class, NoticePolicy::class);
        Gate::policy(Assignment::class, AssignmentPolicy::class);
        Gate::policy(AssignmentSubmission::class, AssignmentSubmissionPolicy::class);
        Gate::policy(StudyMaterial::class, StudyMaterialPolicy::class);

        foreach ([FeeHead::class, FeeStructure::class, StudentFee::class, Receipt::class, Payment::class] as $model) {
            Gate::policy($model, FeePolicy::class);
        }

        foreach ([AcademicYear::class, Department::class, Course::class, Semester::class, Subject::class, Division::class, Batch::class,
            SubjectAllocation::class, Period::class, Room::class, GradeScale::class, Holiday::class] as $model) {
            Gate::policy($model, AcademicPolicy::class);
        }
    }
}
