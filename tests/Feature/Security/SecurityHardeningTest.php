<?php

namespace Tests\Feature\Security;

use App\Domain\Assessment\Enums\AssessmentStatus;
use App\Domain\Assessment\Models\AssessmentPeriod;
use App\Domain\Assessment\Models\AssessmentTemplate;
use App\Domain\Assessment\Models\EmployeeAssessment;
use App\Domain\Employee\Models\Employee;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\RbacCatalog;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Position;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Support\WithMultiCompany;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase, WithMultiCompany;

    public function test_security_headers_are_attached_to_responses(): void
    {
        $response = $this->get(route('login'));

        $response->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
            ->assertHeader('X-XSS-Protection', '0');
    }

    public function test_env_example_disables_debug_for_production_safety(): void
    {
        $envExample = File::get(base_path('.env.example'));

        $this->assertStringContainsString('APP_ENV=production', $envExample);
        $this->assertStringContainsString('APP_DEBUG=false', $envExample);
        $this->assertStringContainsString('SESSION_ENCRYPT=true', $envExample);
        $this->assertStringContainsString('LOG_LEVEL=warning', $envExample);
    }

    public function test_all_post_put_patch_delete_blade_forms_include_csrf_directive(): void
    {
        $bladeFiles = File::allFiles(resource_path('views'));
        $missingCsrf = [];

        foreach ($bladeFiles as $file) {
            $content = File::get($file->getPathname());
            if (preg_match_all('/<form\b[^>]*method=["\']POST["\'][^>]*>(.*?)<\/form>/is', $content, $matches)) {
                foreach ($matches[0] as $formHtml) {
                    if (! str_contains($formHtml, '@csrf') && ! str_contains($formHtml, 'csrf_field()')) {
                        $missingCsrf[] = $file->getRelativePathname();
                    }
                }
            }
        }

        $this->assertSame([], $missingCsrf, 'Ditemukan form mutasi tanpa @csrf: '.implode(', ', $missingCsrf));
    }

    public function test_assessment_evidence_upload_rejects_disallowed_file_types_and_oversized_files(): void
    {
        Storage::fake('local');
        $this->setUpTwoCompanies(withRbac: true);

        $evaluator = User::factory()->create(['email' => 'spv-sec@nusantara.test']);
        $this->assignCompanyRole($evaluator, $this->companyA, RbacCatalog::ROLE_SUPERVISOR);

        $assessment = $this->inCompany($this->companyA, function (): EmployeeAssessment {
            $dept = Department::factory()->create();
            $pos = Position::factory()->create();
            $emp = Employee::factory()->create([
                'department_id' => $dept->id,
                'position_id' => $pos->id,
            ]);
            $tpl = AssessmentTemplate::factory()->create(['position_id' => $pos->id]);
            $period = AssessmentPeriod::factory()->create(['template_id' => $tpl->id]);

            return EmployeeAssessment::factory()->create([
                'employee_id' => $emp->id,
                'period_id' => $period->id,
                'status' => AssessmentStatus::InEvaluation,
            ]);
        });

        // Tolak file executable / .php
        $badFile = UploadedFile::fake()->create('exploit.php', 10, 'application/x-php');
        $this->actingInCompany($evaluator, $this->companyA)
            ->post(route('assessments.evidences.store', $assessment), [
                'file' => $badFile,
            ])
            ->assertSessionHasErrors('file');

        // Tolak file melebihi 10MB (10240 KB)
        $tooLarge = UploadedFile::fake()->create('huge.pdf', 12000, 'application/pdf');
        $this->actingInCompany($evaluator, $this->companyA)
            ->post(route('assessments.evidences.store', $assessment), [
                'file' => $tooLarge,
            ])
            ->assertSessionHasErrors('file');
    }

    public function test_password_defaults_enforce_minimum_length_with_letters_and_numbers(): void
    {
        $this->setUpTwoCompanies(withRbac: true);
        $admin = User::factory()->create(['email' => 'admin-sec@nusantara.test']);
        $this->assignCompanyRole($admin, $this->companyA, RbacCatalog::ROLE_COMPANY_ADMIN);

        // Password hanya angka (tanpa huruf) ditolak
        $this->actingInCompany($admin, $this->companyA)
            ->post(route('company.members.store'), [
                'mode' => 'new_account',
                'name' => 'Test Lemah',
                'email' => 'lemah@nusantara.test',
                'password' => '12345678',
                'password_confirmation' => '12345678',
                'status' => 'active',
            ])
            ->assertSessionHasErrors('password');
    }

    public function test_csrf_protection_middleware_is_registered_on_web_routes(): void
    {
        $webMiddleware = app(Kernel::class)->getMiddlewareGroups()['web'] ?? [];

        $hasCsrfMiddleware = collect($webMiddleware)->contains(
            static fn (string $mw): bool => is_a($mw, ValidateCsrfToken::class, true),
        );

        $this->assertTrue($hasCsrfMiddleware, 'Middleware grup web wajib menyertakan ValidateCsrfToken.');

        // Verifikasi middleware CSRF menolak request POST tanpa token saat mode bukan unit test bypass
        $middleware = new class(app(), app('encrypter')) extends ValidateCsrfToken
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        };

        $request = Request::create('/login', 'POST', [
            'email' => 'admin@workrate.test',
            'password' => 'password123',
        ]);
        $request->setLaravelSession(app('session')->driver());

        $this->expectException(TokenMismatchException::class);
        $middleware->handle($request, static fn ($r) => response('ok'));
    }
}
