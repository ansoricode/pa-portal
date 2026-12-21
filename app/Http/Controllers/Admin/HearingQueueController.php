<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Services\HearingQueueService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class HearingQueueController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        $date = $data['date'] ?? CarbonImmutable::now('Asia/Jakarta')->toDateString();
        $queues = DB::table('hearing_queues')->where('hearing_date', $date)
            ->orderBy('courtroom')->orderByRaw('queue_number IS NULL')->orderBy('queue_number')->get();
        $schedules = DB::table('sipp_court_schedules')->whereIn('sipp_schedule_id', $queues->pluck('sipp_schedule_id'))
            ->get()->keyBy(fn ($schedule) => $schedule->sipp_schedule_id.':'.$schedule->sipp_case_id);
        $claims = DB::table('hearing_queue_registrations')->whereIn('hearing_queue_id', $queues->pluck('id'))
            ->selectRaw('hearing_queue_id, claimed_party, COUNT(*) as registered, SUM(CASE WHEN checked_in_at IS NOT NULL THEN 1 ELSE 0 END) as checked_in')
            ->groupBy('hearing_queue_id', 'claimed_party')->get()->groupBy('hearing_queue_id');
        $queues = $queues->map(function ($queue) use ($schedules, $claims) {
            $schedule = $schedules->get($queue->sipp_schedule_id.':'.$queue->sipp_case_id);
            $queue->changed = ! $schedule || $schedule->hearing_date !== $queue->hearing_date
                || $schedule->courtroom !== $queue->courtroom || $schedule->case_number !== $queue->case_number;
            $queue->latest_schedule = $schedule;
            $queue->claims = $claims->get($queue->id, collect());

            return $queue;
        })->groupBy('courtroom');

        return view('admin.hearing-queue.index', compact('date', 'queues'));
    }

    public function update(Request $request, int $id, HearingQueueService $service)
    {
        $data = $request->validate(['action' => ['required', Rule::in(['call', 'skip', 'finish', 'waiting', 'review', 'cancel'])]]);
        $queue = DB::transaction(function () use ($id, $data, $service) {
            $queue = DB::table('hearing_queues')->where('id', $id)->lockForUpdate()->first();
            abort_unless($queue, 404);
            $changed = $service->scheduleChanged($queue);
            if ($data['action'] === 'review') {
                if (in_array($queue->status, ['done', 'cancelled'], true)) {
                    throw ValidationException::withMessages(['db' => 'Antrean yang selesai atau dibatalkan tidak dapat diubah.']);
                }
                $schedule = DB::table('sipp_court_schedules')->where('sipp_schedule_id', $queue->sipp_schedule_id)
                    ->where('sipp_case_id', $queue->sipp_case_id)->first();
                if (! $changed || ! $schedule || blank($schedule->courtroom) || blank($schedule->case_number)) {
                    throw ValidationException::withMessages(['db' => 'Jadwal terbaru tidak tersedia untuk diterapkan.']);
                }
                DB::table('hearing_queues')->where('id', $id)->update([
                    'hearing_date' => $schedule->hearing_date,
                    'case_number' => $schedule->case_number,
                    'courtroom' => $schedule->courtroom,
                    'queue_number' => null,
                    'counter_id' => null,
                    'status' => 'registered',
                    'updated_at' => now(),
                ]);
                DB::table('hearing_queue_registrations')->where('hearing_queue_id', $id)->update(['checked_in_at' => null, 'updated_at' => now()]);

                return $queue;
            }
            if ($data['action'] === 'cancel') {
                if (in_array($queue->status, ['done', 'cancelled'], true)) {
                    throw ValidationException::withMessages(['db' => 'Antrean yang selesai atau dibatalkan tidak dapat diubah.']);
                }
                DB::table('hearing_queues')->where('id', $id)->update(['status' => 'cancelled', 'updated_at' => now()]);

                return $queue;
            }
            if ($changed || $queue->queue_number === null
                || $queue->hearing_date !== CarbonImmutable::now('Asia/Jakarta')->toDateString()
                || in_array($queue->status, ['cancelled', 'registered'], true)) {
                throw ValidationException::withMessages(['db' => 'Antrean belum dapat diproses atau jadwal telah berubah.']);
            }
            $allowed = [
                'call' => ['waiting', 'called', 'skipped'],
                'skip' => ['waiting', 'called'],
                'finish' => ['called'],
                'waiting' => ['skipped'],
            ];
            if (! in_array($queue->status, $allowed[$data['action']], true)) {
                throw ValidationException::withMessages(['db' => 'Perubahan status antrean tidak valid.']);
            }
            $status = ['call' => 'called', 'skip' => 'skipped', 'finish' => 'done', 'waiting' => 'waiting'][$data['action']];
            DB::table('hearing_queues')->where('id', $id)->update(['status' => $status, 'updated_at' => now()]);

            return $queue;
        });

        ActivityLog::record('hearing_queue_'.$data['action'], 'Memperbarui antrean persidangan #'.$id);
        $digits = ['nol', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan'];
        $number = implode(' ', array_map(fn ($digit) => $digits[(int) $digit], str_split(str_pad((string) $queue->queue_number, 3, '0', STR_PAD_LEFT))));
        $caseNumber = str_replace(['/', '.', '-'], [' garis miring ', ' titik ', ' strip '], $queue->case_number);
        $announcement = 'Perhatian. Nomor antrean R '.$queue->counter_id.' '.$number
            .'. Perkara nomor '.$caseNumber.'. Para pihak dipersilakan menuju '.$queue->courtroom.'. Terima kasih.';
        if ($request->expectsJson()) {
            return response()->json(['announcement' => $announcement]);
        }

        return back()->with('ok', $data['action'] === 'review'
            ? 'Jadwal terbaru diterapkan. Para pihak perlu check-in ulang.'
            : 'Status antrean diperbarui.');
    }
}
