<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ChatbotConversation;
use App\Models\ChatbotMessage;
use App\Models\User;
use App\Services\DatabaseBackupService;
use App\Services\SystemGovernanceService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use ReflectionMethod;
use Tests\TestCase;

final class BackendSecurityHardeningVerificationTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Security headers present on HTTP responses.
     */
    public function test_security_headers_present_on_http_responses(): void
    {
        $response = $this->get('/');

        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    /**
     * Registration gating: disabled in production environment.
     */
    public function test_registration_gating_disabled_in_production_environment(): void
    {
        $this->app['env'] = 'production';

        $response = $this->get('/register');

        $response->assertStatus(403);
    }

    /**
     * Registration gating: disabled when auth.registration_enabled config is false.
     */
    public function test_registration_gating_disabled_when_config_flag_is_false(): void
    {
        $this->app['env'] = 'testing';
        config(['auth.registration_enabled' => false]);

        $response = $this->get('/register');

        $response->assertStatus(403);
    }

    /**
     * Inactive account blocking: user with aktif === false cannot login via /internal/login.
     */
    public function test_inactive_account_blocked_from_internal_login(): void
    {
        $email = 'inactive.officer.'.Str::random(8).'@banyumaskab.go.id';
        $user = User::factory()->create([
            'email' => $email,
            'password' => bcrypt('password123'),
            'aktif' => false,
        ]);

        $response = $this->post('/internal/login', [
            'email' => $user->email,
            'password' => 'password123',
        ]);

        $response->assertSessionHasErrors([
            'email' => 'Akun Anda dinonaktifkan. Hubungi Super Admin.',
        ]);
        $this->assertGuest();
    }

    /**
     * POST-only logout: GET /internal/logout returns 405 Method Not Allowed.
     */
    public function test_logout_endpoint_returns_405_on_get_request(): void
    {
        $response = $this->get('/internal/logout');

        $response->assertStatus(405);
    }

    /**
     * POST-only logout: POST /internal/logout logs out and redirects to internal login.
     */
    public function test_logout_endpoint_terminates_session_on_post(): void
    {
        $user = User::factory()->create([
            'aktif' => true,
        ]);

        $response = $this->actingAs($user)->post('/internal/logout');

        $response->assertRedirect(route('internal.login'));
        $this->assertGuest();
    }

    /**
     * Protected /dashboard: unauthenticated access redirects to login.
     */
    public function test_dashboard_redirects_unauthenticated_access_to_login(): void
    {
        $response = $this->get('/dashboard');

        $response->assertRedirect(route('login'));
    }

    /**
     * Chatbot BOLA: accessing existing conversation stream with invalid session token returns 403.
     */
    public function test_chatbot_stream_returns_403_for_unauthorized_bola_access(): void
    {
        $convId = (string) Str::uuid();
        ChatbotConversation::create([
            'id' => $convId,
            'session_token' => 'valid_session_token_abc123',
            'title' => 'Percakapan Rahasia Kasus',
            'last_active_at' => now(),
        ]);

        $response = $this->postJson('/api/v1/chatbot/chat', [
            'conversation_id' => $convId,
            'session_token' => 'attacker_invalid_session_token',
            'message' => 'Upaya akses ilegal percakapan',
        ]);

        $response->assertStatus(403)
            ->assertJson([
                'status' => 'error',
                'message' => 'Akses ditolak ke percakapan ini.',
            ]);
    }

    /**
     * Chatbot BOLA: accessing feedback endpoint with invalid session token returns 403.
     */
    public function test_chatbot_feedback_returns_403_for_unauthorized_bola_access(): void
    {
        $convId = (string) Str::uuid();
        ChatbotConversation::create([
            'id' => $convId,
            'session_token' => 'owner_session_token_xyz',
            'title' => 'Umpan Balik Percakapan',
            'last_active_at' => now(),
        ]);

        $message = ChatbotMessage::create([
            'conversation_id' => $convId,
            'role' => 'assistant',
            'content' => 'Informasi kasus penyakit LSD di Wangon.',
            'created_at' => now(),
        ]);

        $response = $this->postJson('/api/v1/chatbot/feedback', [
            'message_id' => $message->id,
            'rating' => -1,
            'session_token' => 'attacker_session_token_bad',
        ]);

        $response->assertStatus(403)
            ->assertJson([
                'status' => 'error',
                'message' => 'Akses ditolak untuk memberikan umpan balik pada pesan ini.',
            ]);
    }

    /**
     * SQL quote escaping in DatabaseBackupService: verify escapeSqlValue("O'Reilly\0Test") escapes to 'O''ReillyTest'.
     */
    public function test_database_backup_service_escapes_sql_value_with_quote_doubling_and_stripped_nul(): void
    {
        $service = new DatabaseBackupService;
        $method = new ReflectionMethod(DatabaseBackupService::class, 'escapeSqlValue');

        $escapedSqlite = $method->invoke($service, "O'Reilly\0Test", 'sqlite');
        $this->assertSame("'O''ReillyTest'", $escapedSqlite);

        $escapedPgsql = $method->invoke($service, "O'Reilly\0Test", 'pgsql');
        $this->assertSame("'O''ReillyTest'", $escapedPgsql);
    }

    /**
     * Public zoning query efficiency: asserts count of queries does not exceed 3.
     */
    public function test_public_zonasi_query_efficiency_does_not_exceed_three_queries(): void
    {
        // Hangatkan cache governance/firewall terlebih dahulu agar middleware tetap berjalan penuh
        // sementara log kueri mengukur anggaran kueri domain /api/v1/public/zonasi secara ketat (<= 3 kueri).
        $governance = app(SystemGovernanceService::class);
        $governance->isIpAllowed('127.0.0.1');
        $governance->isMaintenanceActive();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->getJson('/api/v1/public/zonasi');

        $response->assertOk()
            ->assertJsonStructure([
                'type',
                'metadata',
                'features',
            ]);

        $count = count(DB::getQueryLog());
        $this->assertLessThanOrEqual(3, $count, "Public zonasi query count ({$count}) exceeded the budget of 3 queries.");
    }
}
