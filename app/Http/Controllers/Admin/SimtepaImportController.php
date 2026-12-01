<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Official;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SimtepaImportController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorizeOfficials($request);

        return view('admin.simtepa-import', [
            'preview' => $request->session()->get('simtepa_import'),
            'officials' => Official::orderBy('name')->get(['id', 'name', 'position']),
            'categories' => config('portal.official_categories'),
        ]);
    }

    public function preview(Request $request): RedirectResponse
    {
        $this->authorizeOfficials($request);
        $request->session()->forget('simtepa_import');

        $data = $request->validate([
            'url' => ['required', 'string', 'regex:~\Ahttps://simtepa\.mahkamahagung\.go\.id/share/profil_(ketua|wakil|hakim|kepaniteraan|kesekretariatan|pelaksana)/json/[a-f0-9]{32}\z~'],
        ], [
            'url.regex' => 'Gunakan tautan JSON profil resmi SIMTEPA Mahkamah Agung.',
        ]);

        try {
            $response = Http::connectTimeout(3)->timeout(10)->withoutRedirecting()->get($data['url']);
        } catch (ConnectionException) {
            return back()->withInput()->withErrors(['url' => 'SIMTEPA tidak dapat dihubungi. Coba lagi nanti.']);
        }

        if (! $response->successful()) {
            return back()->withInput()->withErrors(['url' => 'SIMTEPA tidak berhasil mengirimkan data profil.']);
        }

        $profiles = $response->json();
        if (! is_array($profiles) || ! array_is_list($profiles) || count($profiles) > 200) {
            return back()->withInput()->withErrors(['url' => 'Format atau jumlah data profil SIMTEPA tidak valid.']);
        }
        if ($profiles === []) {
            return back()->withInput()->withErrors(['url' => 'Tidak ada profil pada tautan SIMTEPA ini.']);
        }

        $rows = [];
        foreach ($profiles as $profile) {
            $rows[] = $this->mapProfile($profile);
        }
        $request->session()->put('simtepa_import', ['token' => Str::random(40), 'rows' => $rows]);

        return redirect()->route('admin.officials.simtepa.index');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeOfficials($request);
        $preview = $request->session()->get('simtepa_import');
        if (! is_array($preview) || ! is_string($request->input('token')) || ! hash_equals($preview['token'], $request->input('token'))) {
            return redirect()->route('admin.officials.simtepa.index')
                ->withErrors(['import' => 'Pratinjau telah kedaluwarsa. Ambil data SIMTEPA kembali.']);
        }

        $data = $request->validate([
            'rows' => ['required', 'array', 'max:200'],
            'rows.*.action' => ['required', 'string', 'regex:/\A(?:skip|new|[1-9][0-9]*)\z/'],
            'rows.*.category' => ['nullable', Rule::in(array_keys(config('portal.official_categories')))],
        ]);

        $selected = [];
        $usedIds = [];
        foreach ($data['rows'] as $index => $choice) {
            if (! ctype_digit((string) $index) || ! isset($preview['rows'][$index]) || ! isset($choice['action'])) {
                throw ValidationException::withMessages(['import' => 'Pilihan profil tidak valid. Ambil data kembali.']);
            }
            if ($choice['action'] === 'skip') {
                continue;
            }
            if ($preview['rows'][$index]['error'] !== null || empty($choice['category'])) {
                throw ValidationException::withMessages(['import' => 'Pilih kategori dan pastikan data profil valid untuk setiap profil yang diimpor.']);
            }
            if ($choice['action'] !== 'new') {
                if (in_array($choice['action'], $usedIds, true)) {
                    throw ValidationException::withMessages(['import' => 'Satu profil yang ada tidak dapat dipilih untuk beberapa data SIMTEPA.']);
                }
                $usedIds[] = $choice['action'];
            }
            $selected[] = ['fields' => $preview['rows'][$index]['fields'], 'action' => $choice['action'], 'category' => $choice['category']];
        }
        if ($selected === []) {
            throw ValidationException::withMessages(['import' => 'Pilih setidaknya satu profil untuk diimpor.']);
        }

        DB::transaction(function () use ($selected): void {
            foreach ($selected as $selection) {
                $fields = array_merge($selection['fields'], ['category' => $selection['category']]);
                if ($selection['action'] === 'new') {
                    $official = Official::create($fields);
                    ActivityLog::record('create', 'Menambah Pejabat & Pegawai dari SIMTEPA', $official);
                } else {
                    $official = Official::lockForUpdate()->find($selection['action']);
                    if (! $official) {
                        throw ValidationException::withMessages(['import' => 'Profil yang dipilih sudah tidak tersedia. Periksa kembali pilihan Anda.']);
                    }
                    $official->update($fields);
                    ActivityLog::record('update', 'Mengubah Pejabat & Pegawai dari SIMTEPA', $official);
                }
            }
        });

        $request->session()->forget('simtepa_import');

        return redirect()->route('admin.resource.index', 'officials')->with('ok', count($selected).' profil berhasil diimpor dari SIMTEPA.');
    }

    private function authorizeOfficials(Request $request): void
    {
        abort_unless($request->user()?->canManage('officials'), 403);
    }

    /** @return array{fields: array<string, string>, error: ?string} */
    private function mapProfile(mixed $profile): array
    {
        $invalid = ['fields' => [], 'error' => 'Data profil tidak lengkap atau tidak valid.'];
        if (! is_array($profile) || Validator::make($profile, [
            'nama_gelar' => 'required|string|max:200',
            'jabatan' => 'required|string|max:150',
            'pangkat_ruang' => 'nullable|string',
            'golongan' => 'nullable|string',
            'tmt_jabatan_terakhir' => 'nullable|date_format:Y-m-d',
            'riwayat_pendidikan' => 'nullable|string',
            'riwayat_pekerjaan' => 'nullable|string',
        ])->fails()) {
            return $invalid;
        }

        $fields = ['name' => trim($profile['nama_gelar']), 'position' => trim($profile['jabatan'])];
        $rank = trim((string) ($profile['pangkat_ruang'] ?? ''));
        $grade = trim((string) ($profile['golongan'] ?? ''));
        if ($rank !== '' || $grade !== '') {
            $fields['rank'] = $rank !== '' && $grade !== '' ? $rank.' ('.$grade.')' : ($rank ?: $grade);
        }
        if (! empty($profile['tmt_jabatan_terakhir'])) {
            $fields['tmt'] = $profile['tmt_jabatan_terakhir'];
        }
        foreach (['education' => 'riwayat_pendidikan', 'career' => 'riwayat_pekerjaan'] as $field => $sourceField) {
            if (! empty($profile[$sourceField])) {
                $text = preg_replace('~</li\s*>|<br\s*/?>~i', "\n", $profile[$sourceField]);
                $text = trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($text !== '') {
                    $fields[$field] = $text;
                }
            }
        }
        if (Validator::make($fields, [
            'name' => 'required|string|max:200',
            'position' => 'required|string|max:150',
            'rank' => 'sometimes|string|max:100',
            'education' => 'sometimes|string|max:2000',
            'career' => 'sometimes|string|max:2000',
        ])->fails()) {
            return $invalid;
        }

        return ['fields' => $fields, 'error' => null];
    }
}
