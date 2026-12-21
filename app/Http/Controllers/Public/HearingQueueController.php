<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Services\HearingQueueService;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class HearingQueueController extends Controller
{
    public function index()
    {
        return response()->view('public.hearing-queue.index')->header('Cache-Control', 'no-store, private');
    }

    public function register(Request $request, HearingQueueService $service)
    {
        $validator = Validator::make($request->all(), [
            'case_number' => ['required', 'string', 'max:250'],
            'hearing_date' => ['required', 'date_format:Y-m-d'],
            'party' => ['required', 'integer', 'between:1,4'],
            'age' => ['required', 'integer', 'between:1,120'],
        ], [
            'required' => ':attribute wajib diisi.',
            'integer' => ':attribute harus berupa angka.',
            'between' => ':attribute tidak berada dalam rentang yang diizinkan.',
            'date_format' => ':attribute tidak valid.',
            'max' => ':attribute terlalu panjang.',
        ], [
            'case_number' => 'Nomor perkara',
            'hearing_date' => 'Tanggal sidang',
            'party' => 'Kedudukan pihak',
            'age' => 'Umur',
        ]);
        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput($request->except('age'));
        }
        $data = $validator->validated();
        $schedules = DB::table('sipp_court_schedules')
            ->where('case_number', trim($data['case_number']))
            ->where('hearing_date', $data['hearing_date'])->limit(2)->get();
        if ($schedules->count() !== 1) {
            return back()->withErrors(['schedule' => 'Data tidak cocok atau jadwal tidak tersedia. Silakan periksa kembali atau hubungi petugas.'])
                ->withInput($request->except('age'));
        }
        try {
            $token = $service->register($schedules->first(), (int) $data['party'], (int) $data['age']);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors())->withInput($request->except('age'));
        } catch (ConnectionException|RuntimeException $exception) {
            report($exception);

            return back()->withErrors(['schedule' => 'Layanan verifikasi sedang bermasalah. Silakan coba lagi atau hubungi petugas.'])
                ->withInput($request->except('age'));
        }
        $request->session()->put('hearing_queue_receipt', $token);

        return redirect()->route('hearing-queue.receipt');
    }

    public function lookup(Request $request, HearingQueueService $service)
    {
        $data = $request->validate(['code' => ['required', 'string', 'size:48', 'alpha_num']]);
        if (! $service->receipt($data['code'])) {
            return back()->withErrors(['code' => 'Kode bukti tidak valid.']);
        }
        $request->session()->put('hearing_queue_receipt', $data['code']);

        return redirect()->route('hearing-queue.receipt');
    }

    public function receipt(Request $request, HearingQueueService $service)
    {
        $token = $request->session()->get('hearing_queue_receipt');
        $receipt = is_string($token) ? $service->receipt($token) : null;
        if (! $receipt) {
            return redirect()->route('hearing-queue.index')->withErrors(['code' => 'Masukkan kode bukti untuk melihat pendaftaran.']);
        }
        $writer = new Writer(new ImageRenderer(new RendererStyle(240), new SvgImageBackEnd));
        $qr = base64_encode($writer->writeString(route('hearing-queue.index').'#'.$token));
        $changed = $service->scheduleChanged($receipt);
        $localHost = in_array($request->getHost(), ['localhost', '127.0.0.1', '::1'], true);

        return response()->view('public.hearing-queue.receipt', compact('receipt', 'token', 'qr', 'changed', 'localHost'))
            ->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    public function checkIn(Request $request, HearingQueueService $service)
    {
        $data = $request->validate(['code' => ['required', 'string', 'size:48', 'alpha_num']]);
        try {
            $service->checkIn($data['code']);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }
        $request->session()->put('hearing_queue_receipt', $data['code']);

        return redirect()->route('hearing-queue.receipt')->with('ok', 'Check-in berhasil. Nomor antrean untuk perkara ini tertera di bawah.');
    }
}
