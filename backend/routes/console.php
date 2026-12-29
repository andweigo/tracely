<?php

use App\Models\DesktopPairing;
use App\Models\DocumentUnlockChallenge;
use App\Models\MobileCapture;
use App\Models\Office;
use App\Models\User;
use App\Services\StalledDocumentAlertService;
use Database\Seeders\DirectorySeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

$approveHandler = function (string $identifier): int {
    $clean = trim($identifier);
    $user = User::query()
        ->whereRaw('UPPER(employee_id) = ?', [strtoupper($clean)])
        ->orWhereRaw('LOWER(email) = ?', [strtolower($clean)])
        ->first();

    if (! $user) {
        $this->error("User '{$clean}' not found.");

        return self::FAILURE;
    }

    $user->update([
        'active' => true,
        'approval_status' => 'approved',
    ]);

    $this->info("Approved account {$user->employee_id} ({$user->email}).");

    return self::SUCCESS;
};

Artisan::command('tracely:approve {identifier}', $approveHandler)
    ->purpose('Approve a self-registered Tracely user account');
Artisan::command('doctrack:approve {identifier}', $approveHandler)
    ->purpose('Legacy alias for tracely:approve');

$stalledHandler = function (StalledDocumentAlertService $alerts): int {
    $rawHours = $this->option('hours');
    $hours = is_numeric($rawHours) && (int) $rawHours > 0 ? (int) $rawHours : null;
    $result = $alerts->sweepAndNotify($hours);
    $this->info(
        "Checked {$result['checked']} active document(s): {$result['stalled_count']} stalled, {$result['alerts_sent']} office alert(s), {$result['escalations_sent']} SLA escalation(s) dispatched."
    );

    return self::SUCCESS;
};

Artisan::command('tracely:alert-stalled-documents {--hours=}', $stalledHandler)
    ->purpose('Automatically alert offices and escalate stalled documents per SLA policy');
Artisan::command('doctrack:alert-stalled-documents {--hours=}', $stalledHandler)
    ->purpose('Legacy alias for tracely:alert-stalled-documents');

Artisan::command('tracely:prune-ephemeral', function (): int {
    $cutoff = now()->subDay();

    $deletedChallenges = DocumentUnlockChallenge::query()
        ->where('expires_at', '<', $cutoff)
        ->orWhere(function ($q) use ($cutoff): void {
            $q->whereNotNull('consumed_at')->where('consumed_at', '<', $cutoff);
        })
        ->delete();

    $oldPairings = DesktopPairing::query()->where('expires_at', '<', $cutoff);
    $photos = $oldPairings->pluck('attached_storage_key')->filter()->all();
    Storage::disk('local')->delete($photos);
    MobileCapture::query()->whereIn('storage_key', $photos)->delete();
    $deletedPairings = $oldPairings->delete();

    $this->callSilently('sanctum:prune-expired', ['--hours' => 24]);
    if (config('cache.default') === 'database') {
        DB::table('cache')->where('expiration', '<', time())->delete();
    }

    $this->info(
        "Pruned {$deletedChallenges} unlock challenge(s) and {$deletedPairings} desktop pairing(s)."
    );

    return self::SUCCESS;
})->purpose('Clear expired unlock codes, desktop pairings and their photos, sign-ins and cache');

Artisan::command('tracely:ensure-admin', function (): int {
    $email = strtolower(trim((string) config('app.admin_email')));
    if ($email === '' || User::query()->where('role', 'ict_admin')->where('active', true)->exists()) {
        return self::SUCCESS;
    }
    // Nobody can manage the system any more. Give it back to the owner of ADMIN_EMAIL.
    if ($known = User::query()->whereRaw('LOWER(email) = ?', [$email])->first()) {
        $known->update(['role' => 'ict_admin', 'active' => true, 'approval_status' => 'approved']);
        $this->info("There was no active System Admin, so {$email} is one again.");

        return self::SUCCESS;
    }
    if (! Office::query()->exists()) {
        $this->call('db:seed', ['--class' => DirectorySeeder::class, '--force' => true]);
    }

    User::query()->create([
        'id' => 'usr-'.Str::uuid(),
        'employee_id' => User::query()->where('employee_id', 'ADMIN-0001')->exists() ? 'ADMIN-'.strtoupper(Str::random(6)) : 'ADMIN-0001',
        'full_name' => 'System Admin',
        'email' => $email,
        'position' => 'System Administrator',
        'office_id' => Office::query()->where('code', 'ICT')->value('id') ?? Office::query()->value('id'),
        'role' => 'ict_admin',
        'availability' => 'available',
        'active' => true,
        'approval_status' => 'approved',
        'email_verified_at' => now(),
        'password' => Str::random(40),
    ]);
    $this->info("Created the first admin, {$email}. Use Forgot password to set its password.");

    return self::SUCCESS;
})->purpose('Create the first System Admin from ADMIN_EMAIL when there is none');

Artisan::command('tracely:setup', function (): int {
    // Several servers can start together: one does the work, the others wait here and find nothing left to do.
    if (DB::getDriverName() === 'mysql' && ! DB::scalar("SELECT GET_LOCK('tracely-setup', 240)")) {
        $this->error('Another server is still preparing the database.');

        return self::FAILURE;
    }

    return $this->call('migrate', ['--force' => true]) ?: $this->call('tracely:ensure-admin');
})->purpose('Update the tables and create the first admin when a server starts');

Schedule::command('tracely:alert-stalled-documents')->hourly();
Schedule::command('tracely:prune-ephemeral')->daily();
