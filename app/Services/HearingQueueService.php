<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class HearingQueueService
{
    public function register(object $schedule, int $side, int $age): string
    {
        $today = CarbonImmutable::now('Asia/Jakarta')->startOfDay();
        $hearingDate = CarbonImmutable::parse($schedule->hearing_date, 'Asia/Jakarta')->startOfDay();
        if ($hearingDate->lt($today) || $hearingDate->gt($today->addDays(2))
            || blank($schedule->courtroom) || blank($schedule->case_number)) {
            throw ValidationException::withMessages(['schedule' => 'Jadwal tidak tersedia untuk pendaftaran.']);
        }

        $url = config('services.sipp_queue.url');
        $token = config('services.sipp_schedule.token');
        $parts = is_string($url) ? parse_url($url) : false;
        if (! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL) || ! is_array($parts)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || ! in_array($parts['scheme'] ?? '', ['https', 'http'], true)
            || (($parts['scheme'] ?? '') !== 'https'
                && (! app()->environment(['local', 'testing']) || ! in_array($parts['host'] ?? '', ['localhost', '127.0.0.1', '[::1]'], true)))
            || ! is_string($token) || trim($token) === '') {
            throw new RuntimeException('Konfigurasi API verifikasi antrean tidak valid.');
        }

        $response = Http::asForm()->acceptJson()->withToken($token)->withoutRedirecting()
            ->connectTimeout(3)->timeout(10)->post($url, [
                'jadwal_id' => $schedule->sipp_schedule_id,
                'perkara_id' => $schedule->sipp_case_id,
                'pihak_ke' => $side,
                'umur' => $age,
                'tanggal' => $hearingDate->toDateString(),
                'ruang' => $schedule->courtroom,
            ]);
        if ($response->failed()) {
            throw new RuntimeException('API verifikasi antrean gagal dengan HTTP '.$response->status().'.');
        }
        if (! $response->successful() || ! is_bool($response->json('matched'))) {
            throw new RuntimeException('Respons API verifikasi antrean tidak valid.');
        }
        if (! $response->json('matched')) {
            throw ValidationException::withMessages(['schedule' => 'Data tidak cocok atau jadwal telah berubah. Silakan periksa kembali atau hubungi petugas.']);
        }

        $receipt = Str::random(48);
        DB::transaction(function () use ($schedule, $side, $receipt): void {
            DB::table('hearing_queues')->insertOrIgnore([
                'sipp_schedule_id' => $schedule->sipp_schedule_id,
                'sipp_case_id' => $schedule->sipp_case_id,
                'hearing_date' => $schedule->hearing_date,
                'case_number' => $schedule->case_number,
                'courtroom' => $schedule->courtroom,
                'status' => 'registered',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $queue = DB::table('hearing_queues')->where('sipp_schedule_id', $schedule->sipp_schedule_id)
                ->where('sipp_case_id', $schedule->sipp_case_id)->lockForUpdate()->firstOrFail();
            if ($this->scheduleChanged($queue) || in_array($queue->status, ['done', 'cancelled'], true)) {
                throw ValidationException::withMessages(['schedule' => 'Jadwal berubah atau antrean telah selesai. Silakan hubungi petugas.']);
            }
            DB::table('hearing_queue_registrations')->insert([
                'hearing_queue_id' => $queue->id,
                'token_hash' => hash('sha256', $receipt),
                'claimed_party' => $side,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return $receipt;
    }

    public function receipt(string $token): ?object
    {
        return DB::table('hearing_queue_registrations as registrations')
            ->join('hearing_queues as queues', 'queues.id', '=', 'registrations.hearing_queue_id')
            ->where('registrations.token_hash', hash('sha256', $token))
            ->select('queues.*', 'registrations.checked_in_at', 'registrations.claimed_party')
            ->first();
    }

    public function checkIn(string $token): void
    {
        DB::transaction(function () use ($token): void {
            $registration = DB::table('hearing_queue_registrations')
                ->where('token_hash', hash('sha256', $token))->first();
            if (! $registration) {
                throw ValidationException::withMessages(['code' => 'Kode bukti tidak valid.']);
            }
            $queue = DB::table('hearing_queues')->where('id', $registration->hearing_queue_id)->lockForUpdate()->firstOrFail();
            $registration = DB::table('hearing_queue_registrations')->where('id', $registration->id)->lockForUpdate()->firstOrFail();
            if ($queue->hearing_date !== CarbonImmutable::now('Asia/Jakarta')->toDateString()
                || $this->scheduleChanged($queue) || in_array($queue->status, ['done', 'cancelled'], true)) {
                throw ValidationException::withMessages(['code' => 'Check-in belum tersedia atau jadwal berubah. Silakan hubungi petugas.']);
            }
            if ($registration->checked_in_at !== null) {
                return;
            }
            if ($queue->queue_number === null) {
                DB::table('hearing_queue_counters')->insertOrIgnore([
                    'hearing_date' => $queue->hearing_date,
                    'courtroom' => $queue->courtroom,
                    'last_number' => 0,
                ]);
                $counter = DB::table('hearing_queue_counters')->where('hearing_date', $queue->hearing_date)
                    ->where('courtroom', $queue->courtroom)->lockForUpdate()->firstOrFail();
                $number = $counter->last_number + 1;
                DB::table('hearing_queue_counters')->where('id', $counter->id)->update(['last_number' => $number]);
                DB::table('hearing_queues')->where('id', $queue->id)->update([
                    'counter_id' => $counter->id,
                    'queue_number' => $number,
                    'status' => 'waiting',
                    'updated_at' => now(),
                ]);
            }
            DB::table('hearing_queue_registrations')->where('id', $registration->id)
                ->update(['checked_in_at' => now(), 'updated_at' => now()]);
        });
    }

    public function scheduleChanged(object $queue): bool
    {
        $schedule = DB::table('sipp_court_schedules')->where('sipp_schedule_id', $queue->sipp_schedule_id)
            ->where('sipp_case_id', $queue->sipp_case_id)->first();

        return ! $schedule || $schedule->hearing_date !== $queue->hearing_date
            || $schedule->courtroom !== $queue->courtroom || $schedule->case_number !== $queue->case_number;
    }
}
