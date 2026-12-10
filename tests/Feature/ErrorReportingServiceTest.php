<?php

namespace Tests\Feature;

use App\Models\ErrorLog;
use App\Models\User;
use App\Services\ErrorReportingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class ErrorReportingServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_error_reporting_service_persists_exceptions_and_redacts_sensitive_context(): void
    {
        $service = app(ErrorReportingService::class);
        $exception = new RuntimeException('Kegagalan koneksi printer struk');

        $log = $service->report($exception, null, [
            'password' => 'secret123',
            'void_pin' => '999999',
            'invoice' => 'INV-20261210-0001',
        ], 'critical');

        $this->assertNotNull($log);
        $this->assertDatabaseHas('error_logs', [
            'id' => $log->id,
            'level' => 'critical',
            'exception_class' => RuntimeException::class,
            'message' => 'Kegagalan koneksi printer struk',
            'is_resolved' => false,
        ]);

        $this->assertEquals('[REDACTED]', $log->context['password']);
        $this->assertEquals('[REDACTED]', $log->context['void_pin']);
        $this->assertEquals('INV-20261210-0001', $log->context['invoice']);
    }

    public function test_unhandled_exception_is_captured_automatically_via_exception_handler(): void
    {
        Route::get('/_test-error-capture', function () {
            throw new RuntimeException('Simulasi exception tak tertangani');
        });

        $response = $this->get('/_test-error-capture');
        $response->assertStatus(500);

        $this->assertDatabaseHas('error_logs', [
            'exception_class' => RuntimeException::class,
            'message' => 'Simulasi exception tak tertangani',
            'method' => 'GET',
        ]);
    }

    public function test_admin_can_view_resolve_and_clear_error_reports_while_non_admin_is_blocked(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $kasir = User::factory()->create(['role' => 'kasir', 'is_active' => true]);

        $err = app(ErrorReportingService::class)->logMessage('warning', 'Stok sinkronisasi tertunda');

        $this->actingAs($kasir)->get('/system/error-reports')->assertStatus(403);

        $this->actingAs($admin)
            ->get('/system/error-reports')
            ->assertStatus(200)
            ->assertSee('Stok sinkronisasi tertunda');

        $this->actingAs($admin)
            ->post("/system/error-reports/{$err->id}/resolve")
            ->assertRedirect();

        $err->refresh();
        $this->assertTrue($err->is_resolved);
        $this->assertNotNull($err->resolved_at);

        $this->actingAs($admin)
            ->post('/system/error-reports/clear')
            ->assertRedirect(route('system.error-reports'));

        $this->assertEquals(0, ErrorLog::count());
    }

    public function test_role_denial_and_failed_login_are_logged_to_error_logs(): void
    {
        $kasir = User::factory()->create([
            'email' => 'kasir-log@sinarrodamas.com',
            'role' => 'kasir',
            'is_active' => true,
        ]);

        // 403 forbidden access should be logged with module and warning level
        $this->actingAs($kasir)->get('/settings')->assertStatus(403);
        $this->assertDatabaseHas('error_logs', [
            'user_id' => $kasir->id,
            'level' => 'warning',
            'module' => 'SYSTEM',
            'method' => 'GET',
        ]);

        // Failed login should be logged under AUTH module
        $this->post('/login', [
            'email' => 'kasir-log@sinarrodamas.com',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');

        $this->assertDatabaseHas('error_logs', [
            'level' => 'warning',
            'module' => 'AUTH',
            'method' => 'POST',
        ]);
    }
}
