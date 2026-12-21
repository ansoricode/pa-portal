<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\CourtSchedule;
use App\Models\Document;
use App\Models\FinancialReportCategory;
use App\Models\Jurisdiction;
use App\Models\Official;
use App\Models\Page;
use App\Models\PanggilanGhaib;
use App\Models\SakipCategory;
use App\Models\Setting;
use App\Models\SurveyIndex;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PageController extends Controller
{
    public function show(Request $request, string $section, ?string $slug = null)
    {
        $sections = config('portal.sections');
        abort_unless(isset($sections[$section]), 404);

        $pages = Page::where('section', $section)->where('is_active', true)
            ->orderBy('sort_order')->orderBy('id')->get();

        $page = $slug ? $pages->firstWhere('slug', $slug) : $pages->first();
        abort_unless($page, 404);

        $extraSlug = $section === 'profil' && $page->slug === 'pejabat-pegawai' ? 'pejabat' : $page->slug;

        return view('public.page', array_merge($this->extra($request, $section, $extraSlug), [
            'section' => $section,
            'sectionCfg' => $sections[$section],
            'pages' => $pages,
            'page' => $page,
            'extraSlug' => $extraSlug,
        ]));
    }

    public function procedure(int $id)
    {
        Page::where('section', 'layanan-hukum')->where('slug', 'prosedur')->where('is_active', true)->firstOrFail();
        $procedure = Document::category('prosedur')->findOrFail($id);

        return view('public.procedure', ['procedure' => $procedure]);
    }

    /** Data tambahan di bawah isi halaman, sesuai slug. Daftar yang bisa membesar dipaginasi + dapat dicari. */
    protected function extra(Request $request, string $section, string $slug): array
    {
        return match ("$section/$slug") {
            'profil/yurisdiksi' => ['jurisdictions' => Jurisdiction::orderBy('sort_order')->orderBy('id')->get()],
            'profil/pejabat' => $this->officials($request),
            'layanan-hukum/jadwal' => $this->schedules($request),
            'layanan-hukum/panjar' => $this->documents($request, 'panjar'),
            'layanan-hukum/prosedur' => $this->documents($request, 'prosedur', 12),
            'layanan-hukum/ghaib' => $this->summons($request),
            'layanan-hukum/statistik' => $this->documents($request, 'statistik'),
            'transparansi/sakip' => $this->transparencyDocuments($request, 'sakip'),
            'transparansi/keuangan' => $this->transparencyDocuments($request, 'keuangan'),
            'transparansi/pbj' => $this->transparencyDocuments($request, 'pbj'),
            'transparansi/lhkpn' => $this->lhkpn($request),
            'layanan-publik/ppid' => $this->documents($request, 'ppid'),
            'layanan-publik/pengaduan' => $this->documents($request, 'pengaduan'),
            'layanan-publik/survei' => ['indices' => SurveyIndex::orderBy('sort_order')->get()],
            default => [],
        };
    }

    /** Pola LIKE aman dari kata kunci ?q= (null jika kosong). */
    protected function like(Request $request): ?string
    {
        $q = trim((string) $request->query('q', ''));

        return $q === '' ? null : '%'.addcslashes($q, '%_\\').'%';
    }

    protected function documents(Request $request, string $category, int $perPage = 10): array
    {
        $like = $this->like($request);
        $year = (int) $request->query('tahun');

        $years = Document::where('category', $category)->where('is_active', true)
            ->whereNotNull('year')->distinct()->orderByDesc('year')->pluck('year');

        $documents = Document::category($category)
            ->when($like, fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('description', 'like', $like)))
            ->when($year > 0, fn ($q) => $q->where('year', $year))
            ->paginate($perPage)
            ->withQueryString();

        return ['documents' => $documents, 'years' => $years];
    }

    protected function transparencyDocuments(Request $request, string $category): array
    {
        if (in_array($category, ['keuangan', 'sakip'], true)) {
            return $this->categorizedTransparencyDocuments($request, $category);
        }

        $like = $this->like($request);
        $year = (int) $request->query('tahun');
        $years = Document::where('category', $category)->where('is_active', true)
            ->whereNotNull('year')->distinct()->orderByDesc('year')->pluck('year');

        $query = Document::where('category', $category)->where('is_active', true)
            ->when($like, fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', $like)
                ->orWhere('description', 'like', $like)->orWhere('period', 'like', $like)))
            ->when($year > 0, fn ($q) => $q->where('year', $year));

        $groups = (clone $query)
            ->selectRaw('LOWER(TRIM(title)) as group_key, MIN(sort_order) as group_order, MIN(id) as group_id')
            ->groupByRaw('LOWER(TRIM(title))')
            ->orderBy('group_order')->orderBy('group_id')
            ->paginate(10)
            ->withQueryString();

        $documents = (clone $query)
            ->whereIn(DB::raw('LOWER(TRIM(title))'), $groups->pluck('group_key'))
            ->selectRaw('documents.*, LOWER(TRIM(title)) as group_key')
            ->orderBy('sort_order')->orderBy('id')
            ->get()
            ->groupBy('group_key');

        $groups->through(function ($group) use ($documents) {
            $items = $documents->get($group->group_key);

            return [
                'title' => trim($items->first()->title),
                'documents' => $items->sortByDesc(function (Document $document) {
                    preg_match_all('/\d{4}/', (string) $document->period, $matches);

                    return $matches[0] ? max(array_map('intval', $matches[0])) : ($document->year ?? 0);
                })->values(),
            ];
        });

        return ['documentGroups' => $groups, 'years' => $years];
    }

    protected function categorizedTransparencyDocuments(Request $request, string $category): array
    {
        [$categoryModel, $categoryTable, $categoryColumn, $categoryRelation] = $category === 'sakip'
            ? [SakipCategory::class, 'sakip_categories', 'sakip_category_id', 'sakipCategory']
            : [FinancialReportCategory::class, 'financial_report_categories', 'financial_report_category_id', 'financialReportCategory'];
        $like = $this->like($request);
        $year = (int) $request->query('tahun');
        $categoryParameter = $request->query('kategori');
        abort_unless(
            $categoryParameter === null
            || $categoryParameter === ''
            || (is_string($categoryParameter)
                && ctype_digit($categoryParameter)
                && $categoryModel::whereKey($categoryParameter)->exists()),
            400,
            'Kategori laporan tidak valid.',
        );
        $categoryId = $categoryParameter === null || $categoryParameter === '' ? null : (int) $categoryParameter;

        $years = Document::where('category', $category)->where('is_active', true)
            ->when($categoryId, fn ($q) => $q->where($categoryColumn, $categoryId))
            ->whereNotNull('year')->distinct()->orderByDesc('year')->pluck('year');
        $categories = $categoryModel::orderBy('sort_order')->orderBy('name')->get(['id', 'name']);

        $query = Document::where('category', $category)->where('is_active', true)
            ->when($like, fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', $like)
                ->orWhere('description', 'like', $like)
                ->orWhere('period', 'like', $like)
                ->orWhereHas($categoryRelation, fn ($query) => $query->where('name', 'like', $like))))
            ->when($categoryId, fn ($q) => $q->where($categoryColumn, $categoryId))
            ->when($year > 0, fn ($q) => $q->where('year', $year));

        $groups = (clone $query)
            ->leftJoin($categoryTable, "documents.$categoryColumn", '=', "$categoryTable.id")
            ->selectRaw(
                "documents.$categoryColumn as group_key, COALESCE(MAX($categoryTable.name), ?) as group_title, MIN(COALESCE($categoryTable.sort_order, 2147483647)) as group_order, MIN(documents.id) as group_id",
                ['Belum dikategorikan'],
            )
            ->groupBy("documents.$categoryColumn")
            ->orderBy('group_order')->orderBy('group_title')->orderBy('group_id')
            ->paginate(10)
            ->withQueryString();

        $categoryIds = $groups->pluck('group_key')->filter(fn ($id) => $id !== null)->values();
        $includesUncategorized = $groups->contains(fn ($group) => $group->group_key === null);
        $documents = collect();

        if ($categoryIds->isNotEmpty() || $includesUncategorized) {
            $documents = (clone $query)
                ->where(function ($q) use ($categoryIds, $includesUncategorized, $categoryColumn): void {
                    if ($categoryIds->isNotEmpty()) {
                        $q->whereIn($categoryColumn, $categoryIds);
                    }

                    if ($includesUncategorized) {
                        $categoryIds->isNotEmpty()
                            ? $q->orWhereNull($categoryColumn)
                            : $q->whereNull($categoryColumn);
                    }
                })
                ->orderBy('sort_order')->orderBy('id')
                ->get()
                ->groupBy(fn (Document $document) => $document->$categoryColumn === null
                    ? 'uncategorized'
                    : (string) $document->$categoryColumn);
        }

        $groups->through(function ($group) use ($documents) {
            $key = $group->group_key === null ? 'uncategorized' : (string) $group->group_key;
            $items = $documents->get($key, collect());

            return [
                'title' => $group->group_title,
                'documents' => $items->sortByDesc(function (Document $document) {
                    preg_match_all('/\d{4}/', (string) $document->period, $matches);

                    return $matches[0] ? max(array_map('intval', $matches[0])) : ($document->year ?? 0);
                })->values(),
            ];
        });

        return [
            'documentGroups' => $groups,
            'years' => $years,
            'documentCategories' => $categories,
            'showCategoryFilter' => true,
        ];
    }

    protected function schedules(Request $request): array
    {
        $like = $this->like($request);
        $date = (string) $request->query('tanggal', '');
        $validDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && strtotime($date) !== false ? $date : null;

        $manualSchedules = DB::table('court_schedules')
            ->select('id', 'hearing_date', 'case_number', 'agenda', 'courtroom')
            ->selectRaw('0 as source_order');
        $sippSchedules = DB::table('sipp_court_schedules')
            ->select('id', 'hearing_date', 'case_number', 'agenda', 'courtroom')
            ->selectRaw('1 as source_order');

        $schedules = CourtSchedule::query()
            ->fromSub($manualSchedules->unionAll($sippSchedules), 'court_schedules')
            ->when($validDate,
                fn ($q) => $q->whereDate('hearing_date', $validDate),
                fn ($q) => $q->whereDate('hearing_date', '>=', today()))
            ->when($like, fn ($q) => $q->where(fn ($w) => $w->where('case_number', 'like', $like)
                ->orWhere('agenda', 'like', $like)->orWhere('courtroom', 'like', $like)))
            ->orderBy('hearing_date')->orderBy('source_order')->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        return [
            'schedules' => $schedules,
            'showDate' => true,
            'sippSyncedAt' => Setting::get('sipp_schedule_synced_at'),
            'sippSyncStatus' => Setting::get('sipp_schedule_sync_status'),
        ];
    }

    protected function summons(Request $request): array
    {
        $like = $this->like($request);

        $summons = PanggilanGhaib::query()
            ->when($like, fn ($q) => $q->where(fn ($w) => $w->where('party_name', 'like', $like)->orWhere('case_number', 'like', $like)))
            ->orderByDesc('hearing_date')->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return ['summons' => $summons];
    }

    protected function officials(Request $request): array
    {
        $like = $this->like($request);
        $category = $request->query('category');
        if ($category === '') {
            $category = null;
        }
        abort_unless($category === null || (is_string($category) && array_key_exists($category, config('portal.official_categories'))), 400, 'Kategori tidak valid.');

        $availableOfficialCategories = Official::where('is_active', true)->distinct()->pluck('category');

        $officials = Official::where('is_active', true)
            ->when($like, fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('position', 'like', $like)))
            ->when($category !== null, fn ($q) => $q->where('category', $category))
            ->orderByRaw("CASE category WHEN 'pejabat' THEN 1 WHEN 'pegawai' THEN 2 WHEN 'p3k' THEN 3 WHEN 'p3k_penuh_waktu' THEN 4 WHEN 'p3k_paruh_waktu' THEN 5 WHEN 'ppnpn' THEN 6 ELSE 7 END")
            ->orderBy('sort_order')->orderBy('id')
            ->paginate(12)
            ->withQueryString();

        return ['officials' => $officials, 'officialCategory' => $category, 'availableOfficialCategories' => $availableOfficialCategories];
    }

    protected function lhkpn(Request $request): array
    {
        $reportType = $request->query('jenis', 'lhkpn');
        abort_unless(is_string($reportType) && in_array($reportType, ['lhkpn', 'lhkasn'], true), 400, 'Jenis laporan tidak valid.');

        if ($reportType === 'lhkasn') {
            return ['reportType' => $reportType, 'officials' => null];
        }

        $like = $this->like($request);

        $officials = Official::where('is_lhkpn', true)->where('is_active', true)
            ->when($like, fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('position', 'like', $like)))
            ->with(['lhkpnReports' => fn ($q) => $q->orderByDesc('year')])
            ->orderBy('sort_order')->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        return ['reportType' => $reportType, 'officials' => $officials];
    }
}
