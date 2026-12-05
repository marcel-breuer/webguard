<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Monitoring;
use App\Models\Package;
use App\Models\StatusPage;
use App\Models\StatusPageSubscription;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StatusPageSubscriberMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const string COLLIDING_ID = '01JGF000000000000000000009';

    public function test_legacy_subscribers_are_copied_idempotently_without_touching_the_legacy_table(): void
    {
        $migration = $this->migration();
        $migration->down();

        [$firstMonitoring, $secondMonitoring, $statusPage] = $this->resources();
        $pendingHash = StatusPageSubscription::hashToken('pending-confirmation-token');
        DB::table('status_page_subscriptions')->insert([
            'id' => self::COLLIDING_ID,
            'status_page_id' => $statusPage->id,
            'email' => 'page-reader@example.test',
            'confirmation_token_hash' => null,
            'unsubscribe_token' => 'status-page-unsubscribe-token',
            'verified_at' => '2026-12-01 10:00:00',
            'created_at' => '2026-12-01 10:00:00',
            'updated_at' => '2026-12-01 10:00:00',
        ]);
        DB::table('status_page_subscribers')->insert([
            $this->legacyRow('01JGF000000000000000000001', $firstMonitoring, 'shared@example.test', null, 'verified-unsubscribe-token', '2026-11-30 08:00:00'),
            $this->legacyRow('01JGF000000000000000000002', $secondMonitoring, 'shared@example.test', $pendingHash, 'pending-unsubscribe-token', null),
            $this->legacyRow(self::COLLIDING_ID, $firstMonitoring, 'colliding@example.test', null, 'colliding-unsubscribe-token', '2026-11-30 09:00:00'),
        ]);

        $migration->up();
        $migration->up();

        $this->assertDatabaseCount('status_page_subscribers', 3);
        $this->assertDatabaseCount('status_page_subscriptions', 4);
        $this->assertDatabaseHas('status_page_subscriptions', [
            'id' => '01JGF000000000000000000001',
            'status_page_id' => null,
            'monitoring_id' => $firstMonitoring->id,
            'email' => 'shared@example.test',
            'confirmation_token_hash' => null,
            'unsubscribe_token' => 'verified-unsubscribe-token',
            'verified_at' => '2026-11-30 08:00:00',
            'created_at' => '2026-11-01 12:00:00',
        ]);
        $this->assertDatabaseHas('status_page_subscriptions', [
            'id' => '01JGF000000000000000000002',
            'status_page_id' => null,
            'monitoring_id' => $secondMonitoring->id,
            'email' => 'shared@example.test',
            'confirmation_token_hash' => $pendingHash,
            'unsubscribe_token' => 'pending-unsubscribe-token',
            'verified_at' => null,
        ]);
        $this->assertDatabaseHas('status_page_subscriptions', [
            'id' => self::COLLIDING_ID,
            'status_page_id' => $statusPage->id,
            'monitoring_id' => null,
            'email' => 'page-reader@example.test',
            'unsubscribe_token' => 'status-page-unsubscribe-token',
        ]);

        $collidingCopy = StatusPageSubscription::query()->where('unsubscribe_token', 'colliding-unsubscribe-token')->sole();
        $this->assertNotSame(self::COLLIDING_ID, $collidingCopy->id);
        $this->assertSame($firstMonitoring->id, $collidingCopy->monitoring_id);
        $this->assertNull($collidingCopy->status_page_id);
        $this->assertTrue($collidingCopy->isVerified());
    }

    public function test_links_from_legacy_emails_keep_working_after_the_migration_and_rollback_keeps_current_state(): void
    {
        $migration = $this->migration();
        $migration->down();

        [$firstMonitoring, $secondMonitoring, $statusPage] = $this->resources();
        $statusPageSubscription = $statusPage->subscriptions()->create([
            'email' => 'page-reader@example.test',
            'unsubscribe_token' => 'status-page-unsubscribe-token',
            'verified_at' => now(),
        ]);
        DB::table('status_page_subscribers')->insert([
            $this->legacyRow('01JGF000000000000000000001', $firstMonitoring, 'leaving@example.test', null, 'verified-unsubscribe-token', '2026-11-30 08:00:00'),
            $this->legacyRow('01JGF000000000000000000002', $secondMonitoring, 'pending@example.test', StatusPageSubscription::hashToken('pending-confirmation-token'), 'pending-unsubscribe-token', null),
        ]);

        $migration->up();

        $this->get('/status/' . $secondMonitoring->id . '/subscribers/confirm/pending-confirmation-token')
            ->assertRedirect(route('public-status-pages.show', ['statusPage' => $secondMonitoring, 'subscription' => 'confirmed']));
        $this->get('/status/' . $firstMonitoring->id . '/subscribers/unsubscribe/verified-unsubscribe-token')
            ->assertRedirect(config('app.url') . '/status/' . $firstMonitoring->id . '/subscribers/unsubscribe/verified-unsubscribe-token');
        $this->delete('/status/' . $firstMonitoring->id . '/subscribers/unsubscribe/verified-unsubscribe-token', ['email' => 'leaving@example.test'])
            ->assertRedirect(route('public-status-pages.show', ['statusPage' => $firstMonitoring, 'subscription' => 'unsubscribed']));

        $this->assertTrue(StatusPageSubscription::query()->findOrFail('01JGF000000000000000000002')->isVerified());
        $this->assertDatabaseMissing('status_page_subscriptions', ['id' => '01JGF000000000000000000001']);

        StatusPageSubscription::query()->create([
            'monitoring_id' => $firstMonitoring->id,
            'email' => 'new@example.test',
            'unsubscribe_token' => 'new-unsubscribe-token',
        ]);

        $migration->down();

        $this->assertFalse(Schema::hasColumn('status_page_subscriptions', 'monitoring_id'));
        $this->assertDatabaseCount('status_page_subscriptions', 1);
        $this->assertDatabaseHas('status_page_subscriptions', ['id' => $statusPageSubscription->id]);
        $this->assertDatabaseCount('status_page_subscribers', 2);
        $this->assertDatabaseMissing('status_page_subscribers', ['email' => 'leaving@example.test']);
        $this->assertDatabaseHas('status_page_subscribers', [
            'id' => '01JGF000000000000000000002',
            'monitoring_id' => $secondMonitoring->id,
            'confirmation_token_hash' => null,
            'unsubscribe_token' => 'pending-unsubscribe-token',
        ]);
        $this->assertNotNull(DB::table('status_page_subscribers')->where('id', '01JGF000000000000000000002')->value('verified_at'));
        $this->assertDatabaseHas('status_page_subscribers', [
            'monitoring_id' => $firstMonitoring->id,
            'email' => 'new@example.test',
            'unsubscribe_token' => 'new-unsubscribe-token',
        ]);

        $migration->up();

        $this->assertDatabaseCount('status_page_subscriptions', 3);
        $this->assertDatabaseCount('status_page_subscribers', 2);
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_05_130000_consolidate_status_page_subscribers.php');
    }

    /**
     * @return array{Monitoring, Monitoring, StatusPage}
     */
    private function resources(): array
    {
        $user = User::factory()->create(['package_id' => Package::factory()->create()->id]);

        return [
            Monitoring::factory()->for($user)->create(['public_label_enabled' => true]),
            Monitoring::factory()->for($user)->create(['public_label_enabled' => true]),
            StatusPage::query()->create([
                'user_id' => $user->id,
                'name' => 'Acme Status',
                'slug' => 'acme-status',
                'is_public' => true,
            ]),
        ];
    }

    /**
     * @return array<string, string|null>
     */
    private function legacyRow(string $id, Monitoring $monitoring, string $email, ?string $confirmationTokenHash, string $unsubscribeToken, ?string $verifiedAt): array
    {
        return [
            'id' => $id,
            'monitoring_id' => $monitoring->id,
            'email' => $email,
            'confirmation_token_hash' => $confirmationTokenHash,
            'unsubscribe_token' => $unsubscribeToken,
            'verified_at' => $verifiedAt,
            'created_at' => '2026-11-01 12:00:00',
            'updated_at' => '2026-11-01 12:00:00',
        ];
    }
}
