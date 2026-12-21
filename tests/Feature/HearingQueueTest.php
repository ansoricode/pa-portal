<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HearingQueueTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-21 09:00:00', 'Asia/Jakarta'));
        config([
            'services.sipp_queue.enabled' => true,
            'services.sipp_queue.url' => 'https://sipp.example.test/api/v1/verifikasi-antrian',
            'services.sipp_schedule.token' => 'test-token',
            'portal.require_2fa' => false,
        ]);
    }

    private function schedule(string $id, string $case, string $room, string $date = '2026-12-21'): void
    {
        DB::table('sipp_court_schedules')->insert([
            'sipp_schedule_id' => $id,
            'sipp_case_id' => $id,
            'hearing_date' => $date,
            'case_number' => $case,
            'courtroom' => $room,
            'sync_batch' => '00000000-0000-0000-0000-000000000001',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function register(string $case, int $side, string $date = '2026-12-21'): string
    {
        $response = $this->post(route('hearing-queue.register'), [
            'case_number' => $case, 'hearing_date' => $date, 'party' => $side, 'age' => 35,
        ]);
        $response->assertRedirect(route('hearing-queue.receipt'));

        return session('hearing_queue_receipt');
    }

    public function test_both_parties_share_a_number_and_rooms_have_separate_counters(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://sipp.example.test/api/v1/verifikasi-antrian' => Http::response(['matched' => true])]);
        $this->schedule('1', 'A/2026', 'Ruang A');
        $this->schedule('2', 'B/2026', 'Ruang A');
        $this->schedule('3', 'C/2026', 'Ruang B');

        $first = $this->register('A/2026', 1);
        $opponent = $this->register('A/2026', 2);
        $second = $this->register('B/2026', 1);
        $otherRoom = $this->register('C/2026', 1);
        foreach ([$first, $opponent, $second, $otherRoom] as $token) {
            $this->post(route('hearing-queue.check-in'), ['code' => $token])->assertRedirect(route('hearing-queue.receipt'));
        }

        $a = DB::table('hearing_queues')->where('case_number', 'A/2026')->first();
        $b = DB::table('hearing_queues')->where('case_number', 'B/2026')->first();
        $c = DB::table('hearing_queues')->where('case_number', 'C/2026')->first();
        $this->assertSame(1, $a->queue_number);
        $this->assertSame($a->counter_id, $b->counter_id);
        $this->assertSame(2, $b->queue_number);
        $this->assertNotSame($a->counter_id, $c->counter_id);
        $this->assertSame(1, $c->queue_number);
        $this->assertSame(2, DB::table('hearing_queue_registrations')->where('hearing_queue_id', $a->id)->whereNotNull('checked_in_at')->count());
        $this->get(route('hearing-queue.receipt'))->assertOk()->assertSee('Bukti Pendaftaran')->assertSee('C/2026');
        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer test-token') && (int) $request['pihak_ke'] === 2);
    }

    public function test_registration_is_limited_to_two_days_before_and_mismatches_are_not_registered(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://sipp.example.test/api/v1/verifikasi-antrian' => Http::response(['matched' => false])]);
        $this->schedule('1', 'A/2026', 'Ruang A', '2026-12-23');
        $this->schedule('2', 'B/2026', 'Ruang A', '2026-12-24');
        $this->from(route('hearing-queue.index'))->post(route('hearing-queue.register'), [
            'case_number' => 'A/2026', 'hearing_date' => '2026-12-23', 'party' => 1, 'age' => 35,
        ])->assertSessionHasErrors('schedule');
        $this->assertNull(session('_old_input.age'));
        $this->from(route('hearing-queue.index'))->post(route('hearing-queue.register'), [
            'case_number' => 'B/2026', 'hearing_date' => '2026-12-24', 'party' => 1, 'age' => 35,
        ])->assertSessionHasErrors('schedule');
        $this->assertDatabaseCount('hearing_queue_registrations', 0);
        Http::assertSentCount(1);
    }

    public function test_api_failure_does_not_create_a_registration(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://sipp.example.test/api/v1/verifikasi-antrian' => Http::response([], 503)]);
        $this->schedule('1', 'A/2026', 'Ruang A');
        $this->from(route('hearing-queue.index'))->post(route('hearing-queue.register'), [
            'case_number' => 'A/2026', 'hearing_date' => '2026-12-21', 'party' => 1, 'age' => 35,
        ])->assertSessionHasErrors('schedule');
        $this->assertDatabaseCount('hearing_queues', 0);
    }

    public function test_changed_schedule_requires_manual_review_before_checkin(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://sipp.example.test/api/v1/verifikasi-antrian' => Http::response(['matched' => true])]);
        $this->schedule('1', 'A/2026', 'Ruang A');
        $token = $this->register('A/2026', 1);
        DB::table('sipp_court_schedules')->where('sipp_schedule_id', '1')->update(['courtroom' => 'Ruang B']);
        $this->from(route('hearing-queue.index'))->post(route('hearing-queue.check-in'), ['code' => $token])->assertSessionHasErrors('code');
        $this->assertNull(DB::table('hearing_queues')->value('queue_number'));

        $clerk = User::factory()->create(['role' => 'panitera_pengganti', 'is_active' => true]);
        $id = DB::table('hearing_queues')->value('id');
        $this->actingAs($clerk)->get(route('admin.hearing-queue.index'))->assertOk()
            ->assertSee('Jadwal berubah / tidak tersedia')->assertSee('Ruang B');
        $this->actingAs($clerk)->post(route('admin.hearing-queue.update', $id), ['action' => 'review'])->assertSessionHasNoErrors();
        $this->post(route('hearing-queue.check-in'), ['code' => $token])->assertRedirect(route('hearing-queue.receipt'));
        $this->assertDatabaseHas('hearing_queues', ['id' => $id, 'courtroom' => 'Ruang B', 'queue_number' => 1]);
    }

    public function test_clerk_can_manage_queue_but_cannot_access_other_admin_resources(): void
    {
        $clerk = User::factory()->create(['role' => 'panitera_pengganti', 'is_active' => true]);
        $this->actingAs($clerk)->get(route('admin.hearing-queue.index'))->assertOk();
        $this->get(route('admin.compliance.index'))->assertForbidden();
        $editor = User::factory()->create(['role' => 'editor', 'is_active' => true]);
        $this->actingAs($editor)->get(route('admin.hearing-queue.index'))->assertForbidden();
        config(['services.sipp_queue.enabled' => false]);
        $this->get(route('hearing-queue.index'))->assertNotFound();
    }

    public function test_camera_is_allowed_only_on_the_queue_registration_page(): void
    {
        $this->get(route('hearing-queue.index'))->assertOk()
            ->assertHeader('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(), payment=()')
            ->assertSee('Scan QR dengan kamera');

        $this->get(route('home'))->assertOk()
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
    }

    public function test_checkin_is_idempotent_and_unavailable_before_the_hearing_date(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://sipp.example.test/api/v1/verifikasi-antrian' => Http::response(['matched' => true])]);
        $this->schedule('1', 'A/2026', 'Ruang A', '2026-12-23');
        $token = $this->register('A/2026', 1, '2026-12-23');
        $this->from(route('hearing-queue.index'))->post(route('hearing-queue.check-in'), ['code' => $token])->assertSessionHasErrors('code');
        $this->travelTo(CarbonImmutable::parse('2026-12-23 09:00:00', 'Asia/Jakarta'));
        $this->post(route('hearing-queue.check-in'), ['code' => $token])->assertRedirect(route('hearing-queue.receipt'));
        $this->post(route('hearing-queue.check-in'), ['code' => $token])->assertRedirect(route('hearing-queue.receipt'));
        $this->assertSame(1, DB::table('hearing_queue_counters')->value('last_number'));
    }

    public function test_clerk_calls_checked_in_queue_with_actual_case_and_room(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://sipp.example.test/api/v1/verifikasi-antrian' => Http::response(['matched' => true])]);
        $this->schedule('1', '123/Pdt.G/2026', 'Ruang A');
        $token = $this->register('123/Pdt.G/2026', 1);
        $this->post(route('hearing-queue.check-in'), ['code' => $token])->assertRedirect();
        $id = DB::table('hearing_queues')->value('id');
        $clerk = User::factory()->create(['role' => 'panitera_pengganti', 'is_active' => true]);
        $this->actingAs($clerk)->postJson(route('admin.hearing-queue.update', $id), ['action' => 'call'])
            ->assertOk()->assertJsonPath('announcement', 'Perhatian. Nomor antrean R 1 nol nol satu. Perkara nomor 123 garis miring Pdt titik G garis miring 2026. Para pihak dipersilakan menuju Ruang A. Terima kasih.');
        $this->assertDatabaseHas('hearing_queues', ['id' => $id, 'status' => 'called']);
        $this->post(route('admin.hearing-queue.update', $id), ['action' => 'finish'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('hearing_queues', ['id' => $id, 'status' => 'done']);
    }
}
