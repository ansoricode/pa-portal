<?php

namespace App\Console\Commands;

use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class SyncSippSchedules extends Command
{
    protected $signature = 'sipp:sync-schedules';

    protected $description = 'Sinkronkan jadwal SIPP untuk hari ini hingga 30 hari ke depan';

    public function handle(): int
    {
        $lock = Cache::lock('sipp-schedule-sync', 10800);

        if (! $lock->get()) {
            $this->error('Sinkronisasi SIPP masih berjalan.');

            return self::FAILURE;
        }

        try {
            $url = config('services.sipp_schedule.url');
            $token = config('services.sipp_schedule.token');
            $parts = is_string($url) ? parse_url($url) : false;

            if (! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL)
                || ! is_array($parts) || isset($parts['user']) || isset($parts['pass'])
                || isset($parts['query']) || isset($parts['fragment'])
                || ! in_array($parts['scheme'] ?? '', ['https', 'http'], true)
                || (($parts['scheme'] ?? '') !== 'https'
                    && (! app()->environment(['local', 'testing'])
                        || ! in_array($parts['host'] ?? '', ['localhost', '127.0.0.1', '[::1]'], true)))
                || ! is_string($token) || trim($token) === '') {
                throw new RuntimeException('Konfigurasi URL atau token API SIPP tidak valid.');
            }

            $start = CarbonImmutable::now('Asia/Jakarta')->startOfDay();
            $end = $start->addDays(30);
            $batch = (string) Str::uuid();
            $records = [];
            $seen = [];

            for ($date = $start; $date->lte($end); $date = $date->addDay()) {
                for ($page = 1; $page <= 20; $page++) {
                    $response = Http::acceptJson()
                        ->withToken($token)
                        ->withoutRedirecting()
                        ->connectTimeout(3)
                        ->timeout(10)
                        ->get($url, ['tanggal' => $date->toDateString(), 'limit' => 100, 'page' => $page]);

                    $response->throw();

                    if (! $response->successful()) {
                        throw new RuntimeException('API SIPP mengembalikan respons yang tidak diharapkan.');
                    }

                    $payload = $response->json();
                    $validated = Validator::make(is_array($payload) ? $payload : [], [
                        'data' => ['present', 'array', 'list', 'max:100'],
                        'data.*.jadwal_id' => ['required', 'regex:/^\d{1,20}$/'],
                        'data.*.perkara_id' => ['required', 'regex:/^\d{1,20}$/'],
                        'data.*.tanggal_sidang' => ['required', 'date_format:Y-m-d'],
                        'data.*.nomor_perkara' => ['present', 'nullable', 'string', 'max:250'],
                        'data.*.agenda' => ['present', 'nullable', 'string', 'max:1500'],
                        'data.*.ruang_sidang' => ['present', 'nullable', 'string', 'max:150'],
                        'meta.tanggal' => ['required', 'date_format:Y-m-d'],
                        'meta.jumlah' => ['required', 'integer', 'min:0', 'max:100'],
                        'meta.limit' => ['required', 'integer', 'in:100'],
                        'meta.page' => ['required', 'integer', 'in:'.$page],
                        'meta.has_more' => ['required', 'boolean'],
                    ])->validate();

                    $rows = $validated['data'];
                    $meta = $validated['meta'];

                    if (! is_bool($meta['has_more'])
                        || $meta['tanggal'] !== $date->toDateString()
                        || (int) $meta['jumlah'] !== count($rows)
                        || ($meta['has_more'] && count($rows) !== 100)) {
                        throw new RuntimeException('Metadata halaman API SIPP tidak sesuai.');
                    }

                    foreach ($rows as $row) {
                        $key = $row['jadwal_id'].':'.$row['perkara_id'];

                        if ($row['tanggal_sidang'] !== $date->toDateString() || isset($seen[$key])) {
                            throw new RuntimeException('Data jadwal SIPP memiliki tanggal atau identitas yang tidak sesuai.');
                        }

                        $seen[$key] = true;
                        $records[] = [
                            'sipp_schedule_id' => (string) $row['jadwal_id'],
                            'sipp_case_id' => (string) $row['perkara_id'],
                            'hearing_date' => $row['tanggal_sidang'],
                            'case_number' => $row['nomor_perkara'],
                            'agenda' => $row['agenda'],
                            'courtroom' => $row['ruang_sidang'],
                            'sync_batch' => $batch,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ];
                    }

                    if (! $meta['has_more']) {
                        break;
                    }

                    if ($page === 20) {
                        throw new RuntimeException('Jumlah halaman jadwal SIPP melebihi batas sinkronisasi.');
                    }
                }
            }

            DB::transaction(function () use ($records, $batch, $start, $end) {
                foreach (array_chunk($records, 400) as $chunk) {
                    DB::table('sipp_court_schedules')->upsert(
                        $chunk,
                        ['sipp_schedule_id', 'sipp_case_id'],
                        ['hearing_date', 'case_number', 'agenda', 'courtroom', 'sync_batch', 'updated_at']
                    );
                }

                DB::table('sipp_court_schedules')
                    ->whereBetween('hearing_date', [$start->toDateString(), $end->toDateString()])
                    ->where('sync_batch', '!=', $batch)
                    ->delete();

                Setting::put('sipp_schedule_synced_at', now()->toIso8601String());
                Setting::put('sipp_schedule_sync_status', 'ok');
            });

            $this->info('Sinkronisasi SIPP berhasil: '.count($records).' jadwal.');

            return self::SUCCESS;
        } catch (Throwable $exception) {
            report($exception);
            Setting::put('sipp_schedule_sync_status', 'failed');
            $this->error('Sinkronisasi SIPP gagal. Periksa log aplikasi.');

            return self::FAILURE;
        } finally {
            $lock->release();
        }
    }
}
