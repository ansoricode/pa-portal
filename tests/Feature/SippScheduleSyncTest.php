<?php

namespace Tests\Feature;

use App\Models\CourtSchedule;
use App\Models\Page;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SippScheduleSyncTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_sync_fetches_all_pages_and_preserves_manual_schedules(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-21 09:00:00', 'Asia/Jakarta'));
        config(['services.sipp_schedule.url' => 'https://sipp.example.test/api/v1/jadwal-sidang', 'services.sipp_schedule.token' => 'test-token']);
        Page::create(['section' => 'layanan-hukum', 'slug' => 'jadwal', 'title' => 'Jadwal', 'is_active' => true]);
        CourtSchedule::create(['hearing_date' => '2026-12-21', 'case_number' => 'MANUAL-1', 'agenda' => 'Manual', 'courtroom' => 'Ruang A']);
        DB::table('sipp_court_schedules')->insert([
            'sipp_schedule_id' => '999', 'sipp_case_id' => '999', 'hearing_date' => '2026-12-21',
            'case_number' => 'OLD', 'sync_batch' => '00000000-0000-0000-0000-000000000001',
        ]);
        Http::preventStrayRequests();
        Http::fake(['https://sipp.example.test/api/v1/jadwal-sidang*' => function (Request $request) {
            $date = $request['tanggal'];
            $page = (int) $request['page'];
            $ids = $date === '2026-12-21' ? ($page === 1 ? range(1, 100) : [101]) : [];
            $rows = array_map(fn ($id) => [
                'jadwal_id' => $id,
                'perkara_id' => $id,
                'tanggal_sidang' => $date,
                'nomor_perkara' => "SIPP-$id",
                'agenda' => 'Pemeriksaan',
                'ruang_sidang' => 'Ruang B',
            ], $ids);

            return Http::response([
                'data' => $rows,
                'meta' => ['tanggal' => $date, 'jumlah' => count($rows), 'limit' => 100, 'page' => $page, 'has_more' => $date === '2026-12-21' && $page === 1],
            ]);
        }]);

        $this->artisan('sipp:sync-schedules')->assertSuccessful();

        Http::assertSentCount(32);
        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer test-token')
            && $request['tanggal'] === '2027-01-20');
        $this->assertDatabaseCount('sipp_court_schedules', 101);
        $this->assertDatabaseMissing('sipp_court_schedules', ['case_number' => 'OLD']);
        $this->assertDatabaseHas('court_schedules', ['case_number' => 'MANUAL-1']);
        $this->assertDatabaseHas('settings', ['key' => 'sipp_schedule_sync_status', 'value' => 'ok']);
        $this->get(route('page.show', ['layanan-hukum', 'jadwal', 'q' => 'SIPP-101']))
            ->assertOk()->assertSee('SIPP-101')->assertSee('Data SIPP terakhir diperbarui');
        $this->get(route('page.show', ['layanan-hukum', 'jadwal', 'q' => 'MANUAL-1']))
            ->assertOk()->assertSee('MANUAL-1');
    }

    public function test_failed_sync_keeps_existing_sipp_and_manual_data_and_displays_warning(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-21 09:00:00', 'Asia/Jakarta'));
        config(['services.sipp_schedule.url' => 'https://sipp.example.test/api/v1/jadwal-sidang', 'services.sipp_schedule.token' => 'test-token']);
        Page::create(['section' => 'layanan-hukum', 'slug' => 'jadwal', 'title' => 'Jadwal', 'is_active' => true]);
        CourtSchedule::create(['hearing_date' => '2026-12-21', 'case_number' => 'MANUAL-1', 'agenda' => 'Manual', 'courtroom' => 'Ruang A']);
        DB::table('sipp_court_schedules')->insert([
            'sipp_schedule_id' => '1', 'sipp_case_id' => '1', 'hearing_date' => '2026-12-21',
            'case_number' => 'SIPP-OLD', 'sync_batch' => '00000000-0000-0000-0000-000000000001',
        ]);
        Http::preventStrayRequests();
        Http::fake(['https://sipp.example.test/api/v1/jadwal-sidang*' => function (Request $request) {
            if ($request['tanggal'] !== '2026-12-21') {
                return Http::response(['error' => 'unavailable'], 503);
            }

            return Http::response([
                'data' => [[
                    'jadwal_id' => 2, 'perkara_id' => 2, 'tanggal_sidang' => '2026-12-21',
                    'nomor_perkara' => 'SIPP-NEW', 'agenda' => 'Sidang', 'ruang_sidang' => 'Ruang B',
                ]],
                'meta' => ['tanggal' => '2026-12-21', 'jumlah' => 1, 'limit' => 100, 'page' => 1, 'has_more' => false],
            ]);
        }]);

        $this->artisan('sipp:sync-schedules')->assertFailed();

        Http::assertSentCount(2);
        $this->assertDatabaseHas('sipp_court_schedules', ['case_number' => 'SIPP-OLD']);
        $this->assertDatabaseMissing('sipp_court_schedules', ['case_number' => 'SIPP-NEW']);
        $this->assertDatabaseHas('court_schedules', ['case_number' => 'MANUAL-1']);
        $this->get(route('page.show', ['layanan-hukum', 'jadwal']))
            ->assertOk()->assertSee('SIPP-OLD')->assertSee('MANUAL-1')
            ->assertSee('Sinkronisasi SIPP sedang bermasalah');
    }

    public function test_incomplete_api_response_does_not_replace_existing_data(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-21 09:00:00', 'Asia/Jakarta'));
        config(['services.sipp_schedule.url' => 'https://sipp.example.test/api/v1/jadwal-sidang', 'services.sipp_schedule.token' => 'test-token']);
        DB::table('sipp_court_schedules')->insert([
            'sipp_schedule_id' => '1', 'sipp_case_id' => '1', 'hearing_date' => '2026-12-21',
            'case_number' => 'SIPP-OLD', 'sync_batch' => '00000000-0000-0000-0000-000000000001',
        ]);
        Http::preventStrayRequests();
        Http::fake(['https://sipp.example.test/api/v1/jadwal-sidang*' => Http::response([
            'data' => [], 'meta' => ['tanggal' => '2026-12-21', 'jumlah' => 0, 'limit' => 100],
        ])]);

        $this->artisan('sipp:sync-schedules')->assertFailed();

        Http::assertSentCount(1);
        $this->assertDatabaseHas('sipp_court_schedules', ['case_number' => 'SIPP-OLD']);
        $this->assertDatabaseHas('settings', ['key' => 'sipp_schedule_sync_status', 'value' => 'failed']);
    }

    public function test_repeated_sync_updates_existing_sipp_rows_without_duplicates(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-21 09:00:00', 'Asia/Jakarta'));
        config(['services.sipp_schedule.url' => 'https://sipp.example.test/api/v1/jadwal-sidang', 'services.sipp_schedule.token' => 'test-token']);
        $agenda = 'Agenda awal';
        Http::preventStrayRequests();
        Http::fake(['https://sipp.example.test/api/v1/jadwal-sidang*' => function (Request $request) use (&$agenda) {
            $date = $request['tanggal'];
            $rows = $date === '2026-12-21' ? [[
                'jadwal_id' => 1, 'perkara_id' => 2, 'tanggal_sidang' => $date,
                'nomor_perkara' => 'SIPP-1', 'agenda' => $agenda, 'ruang_sidang' => 'Ruang A',
            ]] : [];

            return Http::response([
                'data' => $rows,
                'meta' => ['tanggal' => $date, 'jumlah' => count($rows), 'limit' => 100, 'page' => 1, 'has_more' => false],
            ]);
        }]);

        $this->artisan('sipp:sync-schedules')->assertSuccessful();
        $agenda = 'Agenda baru';
        $this->artisan('sipp:sync-schedules')->assertSuccessful();

        Http::assertSentCount(62);
        $this->assertDatabaseCount('sipp_court_schedules', 1);
        $this->assertDatabaseHas('sipp_court_schedules', ['case_number' => 'SIPP-1', 'agenda' => 'Agenda baru']);
    }
}
