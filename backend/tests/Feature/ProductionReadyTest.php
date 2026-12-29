<?php

namespace Tests\Feature;

use App\Mail\OtpMail;
use App\Models\AdminActionHistory;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Office;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\AccessPolicyService;
use App\Services\AuditLogger;
use App\Support\PasswordPolicy;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** One test for each problem found in the December 2026 audits, so none can quietly come back. */
class ProductionReadyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Cache::flush();
        $this->seed();
    }

    private function as(string $email, string $device = 'Tracely Mobile'): static
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $token = $this->postJson('/api/v1/auth/login', [
            'identifier' => $email, 'password' => DatabaseSeeder::DEV_DEFAULT_PASSWORD, 'device_name' => $device,
        ])->assertOk()->json('token');
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    private function portal(string $email = 'ict@tracely.app'): static
    {
        $this->post('/admin/login', ['identifier' => $email, 'password' => DatabaseSeeder::DEV_DEFAULT_PASSWORD])->assertRedirect('/admin');

        return $this;
    }

    private function folder(array $extra = []): array
    {
        return $this->as('budget@tracely.app')->postJson('/api/v1/documents/hard-copy', $extra + [
            'title' => 'Salary case', 'category_id' => 'cat-1', 'confidentiality_tier' => 'confidential',
        ])->assertCreated()->json('data');
    }

    private function receive(string $who, array $doc)
    {
        return $this->as($who)->postJson("/api/v1/documents/{$doc['id']}/acknowledge", ['verification_code' => $doc['receive_code']]);
    }

    public function test_sign_up_needs_the_emailed_code_and_five_wrong_tries_end_it(): void
    {
        Mail::fake();
        $form = [
            'full_name' => 'Ana Dizon', 'employee_id' => 'TRC-7001', 'email' => 'ana@example.ph', 'position' => 'Clerk',
            'office_code' => 'NEWUNIT', 'custom_office_name' => 'New Unit', 'password' => 'Str0ng!Pass2026',
        ];
        $offices = Office::query()->count();
        $code = $this->postJson('/api/v1/auth/register/code', ['email' => 'ana@example.ph'])->assertOk()->json('dev_code');
        Mail::assertSent(OtpMail::class, fn (OtpMail $m) => $m->hasTo('ana@example.ph') && $m->code === $code);
        $this->postJson('/api/v1/auth/register/code', ['email' => 'ANA@example.ph'])->assertStatus(429)->assertJsonPath('code', 'CODE_LIMIT');

        $wrong = $code === '000000' ? '111111' : '000000';
        $this->postJson('/api/v1/auth/register', $form)->assertStatus(422);
        $this->postJson('/api/v1/auth/register', $form + ['email_code' => $wrong])->assertStatus(422)->assertJsonPath('code', 'INVALID_CODE');
        $this->assertSame($offices, Office::query()->count(), 'A stranger must not be able to add offices.');
        foreach (range(1, 4) as $try) {
            $this->travel(1)->minutes(); // stay under the per-minute sign-up limit
            $this->postJson('/api/v1/auth/register', $form + ['email_code' => $wrong])->assertStatus(422);
        }
        $this->postJson('/api/v1/auth/register', $form + ['email_code' => $code])->assertStatus(422);
        $this->assertDatabaseMissing('users', ['email' => 'ana@example.ph']);
    }

    public function test_forgot_password_emails_a_code_that_works_once_and_expires(): void
    {
        Mail::fake();
        $this->as('budget@tracely.app');
        $this->flushHeaders();
        $code = $this->postJson('/api/v1/auth/forgot-password', ['identifier' => 'budget@tracely.app'])->assertOk()->json('dev_reset_code');
        Mail::assertSent(OtpMail::class, fn (OtpMail $m) => $m->hasTo('budget@tracely.app') && str_contains($m->render(), $code));
        $this->postJson('/api/v1/auth/forgot-password', ['identifier' => 'nobody@tracely.app'])->assertOk()->assertJsonMissing(['dev_reset_code']);

        $reset = ['identifier' => 'budget@tracely.app', 'reset_code' => $code, 'new_password' => 'Brand@New2026'];
        $this->postJson('/api/v1/auth/reset-password', $reset)->assertOk();
        $this->assertSame(0, User::find('usr-budget-1')->tokens()->count());
        $this->postJson('/api/v1/auth/reset-password', $reset)->assertStatus(422);

        RateLimiter::clear('');
        Cache::flush();
        $late = $this->postJson('/api/v1/auth/forgot-password', ['identifier' => 'budget@tracely.app'])->json('dev_reset_code');
        $this->travel(11)->minutes();
        $this->postJson('/api/v1/auth/reset-password', ['reset_code' => $late] + $reset)->assertStatus(422);
    }

    public function test_only_system_admins_manage_accounts(): void
    {
        $new = ['full_name' => 'X Admin', 'email' => 'x@x.ph', 'position' => 'IT', 'office_id' => 'off-ict', 'role' => 'ict_admin', 'password' => 'Temp@2026!x'];
        $this->as('records@tracely.app')->postJson('/api/v1/admin/users', $new)->assertStatus(403);
        $this->as('hr@tracely.app')->patchJson('/api/v1/admin/users/usr-hr-1', ['role' => 'ict_admin'])->assertStatus(403);
        $this->portal('records@tracely.app')->post('/admin/admins', $new)->assertSessionHas('admin_error');
        $this->get('/admin/system/backup.json')->assertRedirect('/admin');
        $this->assertDatabaseMissing('users', ['email' => 'x@x.ph']);
        $this->as('ict@tracely.app')->postJson('/api/v1/admin/users', $new)->assertCreated()->assertJsonPath('data.must_change_password', true);
    }

    public function test_temporary_passwords_are_enforced_and_a_reset_ends_open_sessions(): void
    {
        $this->portal('records@tracely.app');
        $recordsSession = session()->all();
        $this->portal()->post('/admin/users/usr-records-1/reset-password', ['new_password' => 'aaaaaaaa'])->assertSessionHas('admin_error');
        $this->post('/admin/users/usr-records-1/reset-password', ['new_password' => 'Temp@2026!x'])->assertSessionHas('admin_toast');
        $this->withSession($recordsSession)->get('/admin')->assertRedirect('/admin/login');

        $this->flushHeaders();
        $token = $this->postJson('/api/v1/auth/login', ['identifier' => 'records@tracely.app', 'password' => 'Temp@2026!x'])->json('token');
        $other = User::find('usr-records-1')->createToken('Old phone');
        $this->withToken($token)->getJson('/api/v1/documents')->assertStatus(403)->assertJsonPath('code', 'PASSWORD_CHANGE_REQUIRED');
        $this->postJson('/api/v1/auth/password', ['current_password' => 'Temp@2026!x', 'new_password' => 'Mine@2026!x'])->assertOk();
        $this->assertNull($other->accessToken->fresh());
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/documents')->assertOk();
        $this->assertNotNull(PasswordPolicy::problem('aaaaaaaa'));
    }

    public function test_only_the_holding_office_moves_a_document(): void
    {
        $doc = $this->folder(['recipient_user_id' => 'usr-sgod-1', 'confidentiality_tier' => 'standard_internal']);
        $this->receive('ops@tracely.app', $doc)->assertOk();
        $url = "/api/v1/documents/{$doc['id']}";
        $this->as('budget@tracely.app')->postJson("{$url}/forward", ['recipient_user_id' => 'usr-legal-1'])->assertStatus(403)->assertJsonPath('code', 'CUSTODY_REQUIRED');

        $this->as('ops@tracely.app')->postJson("{$url}/forward", ['recipient_user_id' => 'usr-legal-1'])->assertOk();
        $this->as('budget@tracely.app')->postJson("{$url}/return-revision", ['remarks' => 'mine'])->assertStatus(403);
        $this->receive('legal@tracely.app', $doc)->assertOk();
        $this->as('legal@tracely.app')->postJson("{$url}/complete", ['status' => 'archived'])->assertOk();
        $this->as('legal@tracely.app')->postJson("{$url}/return-revision", ['remarks' => 'reopen'])->assertJsonPath('code', 'DOCUMENT_ALREADY_FINALIZED');
    }

    public function test_the_receiver_cannot_rename_or_declassify(): void
    {
        $doc = $this->folder(['recipient_user_id' => 'usr-sgod-1']);
        $this->receive('ops@tracely.app', $doc)->assertOk();
        $this->as('ops@tracely.app')->patchJson("/api/v1/documents/{$doc['id']}", ['confidentiality_tier' => 'standard_internal'])->assertStatus(403);

        $own = $this->folder();
        $this->as('budget@tracely.app')->patchJson("/api/v1/documents/{$own['id']}", ['title' => str_repeat('a', 141)])->assertStatus(422);
        $this->patchJson("/api/v1/documents/{$own['id']}", ['title' => 'New name'])->assertOk();
        $this->assertStringContainsString('"Salary case" to "New name"', AuditLog::query()->where('action', 'document_updated')->value('summary'));
    }

    public function test_the_tracking_number_is_not_a_key(): void
    {
        $doc = $this->folder(['recipient_user_id' => 'usr-sgod-1']);
        $this->as('ops@tracely.app')->getJson("/api/v1/documents/{$doc['id']}")->assertJsonPath('data.receive_code', '')->assertJsonMissing([$doc['tracking_code']]);
        $this->getJson("/api/v1/documents/{$doc['id']}/audit-logs")->assertStatus(403);
        $this->assertStringNotContainsString($doc['tracking_code'], $this->getJson('/api/v1/audit-logs')->getContent());
        $this->postJson("/api/v1/documents/{$doc['id']}/acknowledge", ['verification_code' => $doc['tracking_code']])->assertStatus(422);

        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->getJson('/api/v1/qr/verify/'.$doc['tracking_code'])->assertStatus(404);
        $this->getJson('/api/v1/qr/verify/'.$doc['qr_token'])->assertOk();
        $this->receive('ops@tracely.app', $doc)->assertOk();
    }

    public function test_notifications_belong_to_one_person(): void
    {
        $this->as('records@tracely.app')->postJson('/api/v1/documents/hard-copy', [
            'title' => 'Private', 'category_id' => 'cat-1', 'confidentiality_tier' => 'confidential', 'recipient_user_id' => 'usr-budget-1',
        ])->assertCreated();
        $before = $this->as('budget@tracely.app')->getJson('/api/v1/notifications')->json('unread_count');
        $seen = $this->as('teresa.bautista@tracely.app')->getJson('/api/v1/notifications')->json('data');
        $this->assertSame([], array_filter($seen, fn ($n) => $n['target_user_id'] !== 'usr-budget-2'));
        $this->postJson('/api/v1/notifications/read-all')->assertOk();
        $this->assertSame($before, $this->as('budget@tracely.app')->getJson('/api/v1/notifications')->json('unread_count'));
    }

    public function test_a_named_receiver_can_receive_after_changing_office(): void
    {
        $moved = $this->folder(['recipient_user_id' => 'usr-legal-1']);
        $merged = $this->folder(['recipient_user_id' => 'usr-sgod-1']);
        $this->as('ict@tracely.app')->patchJson('/api/v1/admin/users/usr-legal-1', ['office_id' => 'off-cid'])->assertOk();
        $this->flushHeaders();
        $this->portal()->post('/admin/offices/merge', ['source_office_id' => 'off-sgod', 'target_office_id' => 'off-cid']);
        $this->receive('legal@tracely.app', $moved)->assertOk();
        $this->receive('ops@tracely.app', $merged)->assertOk();
    }

    public function test_leave_ends_on_its_date(): void
    {
        $user = User::find('usr-legal-1');
        $user->update(['availability' => 'on_leave', 'availability_until' => now()->addDay()]);
        $this->assertFalse($user->canReceiveDirectRouting());
        $user->update(['availability_until' => now()->subDay()]);
        $this->assertTrue($user->canReceiveDirectRouting());
    }

    public function test_phone_photos_reach_the_document_and_the_desktop(): void
    {
        $doc = $this->folder(['recipient_user_id' => 'usr-sgod-1', 'confidentiality_tier' => 'standard_internal']);
        $photo = fn () => ['target_type' => 'receipt_proof', 'target_id' => $doc['id'], 'exif_stripped' => '1', 'photo' => UploadedFile::fake()->image('slip.jpg')];
        $this->as('ops@tracely.app')->post('/api/v1/attachments/mobile-capture', $photo(), ['Accept' => 'application/json'])->assertStatus(422);
        $this->receive('ops@tracely.app', $doc)->assertOk();
        $this->post('/api/v1/attachments/mobile-capture', $photo(), ['Accept' => 'application/json'])->assertCreated();
        $this->getJson("/api/v1/documents/{$doc['id']}")->assertJsonPath('data.transactions.0.proof_photo.file_name', 'slip.jpg');

        $pair = $this->postJson('/api/v1/qr/desktop-pair', ['draft_label' => 'Draft'])->json('pair_token');
        $this->post('/api/v1/attachments/mobile-capture', ['target_type' => 'desktop_pair', 'target_id' => $pair, 'photo' => UploadedFile::fake()->image('page.jpg')], ['Accept' => 'application/json'])->assertCreated();
        $this->get("/api/v1/qr/desktop-pair/{$pair}/file")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->as('budget@tracely.app')->getJson("/api/v1/qr/desktop-pair/{$pair}/file")->assertStatus(404);
    }

    public function test_a_rejected_upload_cannot_replace_a_saved_file(): void
    {
        $doc = $this->folder(['confidentiality_tier' => 'standard_internal']);
        $upload = fn (string $body) => $this->as('budget@tracely.app')->post("/api/v1/documents/{$doc['id']}/revisions", ['file' => UploadedFile::fake()->createWithContent('a.pdf', "%PDF-1.4\n{$body}\n%%EOF")], ['Accept' => 'application/json'])->assertOk();
        $upload('one');
        $upload('two');
        $keys = Document::find($doc['id'])->versions->pluck('storage_key');
        $this->assertMatchesRegularExpression('#/v1-[a-z0-9]{12}\.pdf$#', $keys[0]);
        $this->assertCount(2, $keys->unique());
    }

    public function test_reports_count_late_work_as_late(): void
    {
        Document::query()->update(['lifecycle_status' => 'approved', 'sla_due_at' => now()->subDays(20), 'updated_at' => now()]);
        $this->as('ict@tracely.app')->getJson('/api/v1/analytics/turnaround')->assertJsonPath('data.summary.on_time_rate_percent', 0);
    }

    public function test_portal_actions_keep_the_custody_trail_honest(): void
    {
        $travelling = $this->folder(['recipient_user_id' => 'usr-sgod-1']);
        $held = $this->folder(['confidentiality_tier' => 'standard_internal']);
        $this->flushHeaders();
        $this->portal()->post("/admin/documents/{$travelling['id']}/complete", ['status' => 'approved'])->assertSessionHas('admin_error');
        $this->assertSame('in_transit', Document::find($travelling['id'])->lifecycle_status);

        $this->post('/admin/users/usr-budget-1/archive')->assertSessionHas('admin_toast');
        $doc = Document::find($held['id']);
        $this->assertSame($doc->current_holder_id, $doc->latestTransaction()->to_user_id);
        $this->assertTrue(UserNotification::query()->where('document_id', $doc->id)->where('target_user_id', $doc->current_holder_id)->exists());

        $this->travel(1)->minutes();
        $doc->update(['title' => 'Moved on']);
        $undo = AdminActionHistory::query()->where('action_type', 'user.archive')->first();
        $this->post("/admin/actions/{$undo->id}/recall")->assertSessionHas('admin_error');

        DB::table('documents')->where('id', $held['id'])->update(['title' => '=HYPERLINK("x")']);
        $this->assertStringContainsString("'=HYPERLINK", $this->get('/admin/export/documents.csv')->streamedContent());
    }

    public function test_portal_tools_do_what_they_say(): void
    {
        $doc = $this->folder();
        $this->flushHeaders();
        $this->portal();
        DB::table('push_delivery_logs')->insert(['id' => 'old', 'event_type' => 'x', 'status' => 'sent', 'occurred_at' => now()->subDays(40)]);
        $this->post('/admin/system/cleanup')->assertSessionHas('admin_toast');
        $this->assertDatabaseMissing('push_delivery_logs', ['id' => 'old']);

        $this->post('/admin/users/direct-notice', ['target_scope' => 'user', 'target_user_id' => 'usr-legal-1', 'title' => 'Meeting', 'message' => 'Hall, 2 PM']);
        $this->assertNull(UserNotification::query()->where('title', 'Meeting')->sole()->document_id);

        $backup = json_decode($this->get('/admin/system/backup.json')->streamedContent(), true);
        $this->assertContains($doc['id'], array_column($backup['documents'], 'id'));
        $this->assertArrayNotHasKey('password', $backup['users'][0]);

        $this->post('/admin/system/publish-apk', ['version' => '1.0.13', 'apk_url' => 'https://example.com/tracely.apk'])->assertSessionHas('admin_toast');
        $this->get('/download/tracely.apk')->assertRedirect('https://example.com/tracely.apk');
        $this->getJson('/api/v1/mobile-release/latest')->assertJsonPath('version', '1.0.13');

        SystemSetting::saveMany(['maintenance_mode' => true]);
        $this->as('budget@tracely.app')->getJson('/api/v1/documents')->assertOk();
        $this->postJson('/api/v1/categories', ['name' => 'Anything'])->assertStatus(503)->assertJsonPath('code', 'MAINTENANCE');
    }

    public function test_the_log_notices_edits_and_missing_entries(): void
    {
        $this->folder();
        $valid = fn () => app(AuditLogger::class)->verifyChain()['valid'];
        $this->assertTrue($valid());
        $last = AuditLog::query()->whereNotNull('entry_hash')->orderByDesc('id')->first();
        DB::table('audit_logs')->where('id', $last->id)->update(['actor_name' => 'Someone Else']);
        $this->assertFalse($valid());
        DB::table('audit_logs')->where('id', $last->id)->update(['actor_name' => $last->actor_name]);
        $this->assertTrue($valid());
        DB::table('audit_logs')->where('id', $last->id)->delete();
        $this->assertFalse($valid());
    }

    public function test_lists_follow_the_same_rules_as_opening_a_document(): void
    {
        foreach (['standard_internal', 'restricted', 'confidential'] as $tier) {
            $this->folder(['confidentiality_tier' => $tier]);
            $this->folder(['confidentiality_tier' => $tier, 'recipient_user_id' => 'usr-sgod-1']);
        }
        $policy = app(AccessPolicyService::class);
        foreach (User::query()->where('active', true)->get() as $user) {
            $expected = Document::query()->get()->filter(fn (Document $d) => $policy->authorizeFullCustody($user, $d)['allowed'])->pluck('id')->sort()->values()->all();
            $this->assertSame($expected, Document::query()->visibleTo($user)->pluck('id')->sort()->values()->all(), $user->email);
        }
    }

    public function test_updates_reach_only_the_people_involved(): void
    {
        $cursor = $this->as('legal@tracely.app')->getJson('/api/v1/events/pulse')->json('cursor');
        $this->folder(['recipient_user_id' => 'usr-sgod-1']);
        $this->as('legal@tracely.app')->getJson("/api/v1/events/pulse?since={$cursor}")->assertJsonPath('changed', false);
        $this->as('ops@tracely.app')->getJson('/api/v1/events/pulse?since=0')->assertJsonPath('changed', true);
    }

    public function test_a_signed_in_user_never_gets_the_office_blocked(): void
    {
        config(['app.enable_flood_shield_in_tests' => true]);
        $this->as('budget@tracely.app');
        RateLimiter::for('api-global', fn () => Limit::perMinute(1)->by('t'));
        foreach (range(1, 40) as $i) {
            $last = $this->getJson('/api/v1/categories');
        }
        $last->assertStatus(429)->assertJsonPath('code', 'RATE_LIMITED');
        $this->flushHeaders();
        $this->getJson('/api/v1/system/status')->assertOk();
    }

    public function test_files_can_live_in_the_database(): void
    {
        config(['filesystems.disks.db' => ['driver' => 'database', 'throw' => true]]);
        $disk = Storage::disk('db');
        $bytes = random_bytes(200_000);
        $disk->putFileAs('docs/a_b', UploadedFile::fake()->createWithContent('x.pdf', $bytes), 'v1.pdf');
        $this->assertTrue($disk->exists('docs/a_b/v1.pdf'));
        $this->assertFalse($disk->exists('docs/aXb/v1.pdf'));
        $this->assertSame($bytes, $disk->get('docs/a_b/v1.pdf'));
        $this->assertSame(200_000, $disk->size('docs/a_b/v1.pdf'));
        $this->assertSame($bytes, stream_get_contents($disk->readStream('docs/a_b/v1.pdf')));
        $disk->delete('docs/a_b/v1.pdf');
        $this->assertFalse($disk->exists('docs/a_b/v1.pdf'));
    }

    public function test_the_daily_job_needs_its_secret(): void
    {
        $this->getJson('/api/v1/cron')->assertStatus(401);
        config(['app.cron_secret' => 's3cret']);
        $this->getJson('/api/v1/cron', ['Authorization' => 'Bearer nope'])->assertStatus(401);
        $this->getJson('/api/v1/cron', ['Authorization' => 'Bearer s3cret'])->assertOk();
    }

    public function test_the_portal_shows_office_time(): void
    {
        $this->travelTo(Carbon::parse('2026-12-29 14:00', 'Asia/Manila'));
        $this->folder();
        $this->flushHeaders();
        $this->portal()->get('/admin')->assertSee('Dec 29, 2026 \u00b7 02:00 PM', false);
    }
}
