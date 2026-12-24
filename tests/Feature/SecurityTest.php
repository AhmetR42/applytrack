<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Models\JobApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_send_security_headers(): void
    {
        $response = $this->get('/');

        $response->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("script-src 'self'", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringNotContainsString("'unsafe-eval'", $csp);
    }

    public function test_hsts_is_sent_over_https_only(): void
    {
        $this->get('/')->assertHeaderMissing('Strict-Transport-Security');
        $this->get('https://localhost/')->assertHeader('Strict-Transport-Security');
    }

    public function test_job_links_must_be_web_addresses(): void
    {
        $user = User::factory()->create();

        foreach (['javascript:alert(1)', 'data://text/html,hi', 'file:///etc/passwd'] as $url) {
            $this->actingAs($user)->post('/applications', [
                'company' => 'Acme',
                'position' => 'Intern',
                'status' => ApplicationStatus::Applied->value,
                'url' => $url,
            ])->assertSessionHasErrors('url');
        }
    }

    public function test_csv_export_cannot_carry_spreadsheet_formulas(): void
    {
        $user = User::factory()->create();
        JobApplication::factory()->for($user)->create([
            'company' => '=HYPERLINK("http://evil.test","click")',
            'notes' => '@SUM(1+1)',
        ]);

        $csv = $this->actingAs($user)->get('/applications/export')->streamedContent();

        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString("'@SUM", $csv);
    }

    public function test_odd_query_values_do_not_break_the_list(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/applications?q[]=x&status[]=applied&sort[]=company&direction[]=asc')
            ->assertOk();
    }

    public function test_weak_passwords_are_rejected(): void
    {
        $this->post('/register', [
            'name' => 'Test',
            'email' => 'weak@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertSessionHasErrors('password');
    }

    public function test_registration_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/register', ['name' => 'x']);
        }

        $this->post('/register', ['name' => 'x'])->assertStatus(429);
    }
}
