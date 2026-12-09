<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\FinancialReportCategory;
use App\Models\Page;
use App\Models\SakipCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SakipDocumentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_sakip_documents_are_grouped_by_category_and_ordered_by_period(): void
    {
        Page::create(['section' => 'transparansi', 'slug' => 'sakip', 'title' => 'Dokumen SAKIP', 'is_active' => true]);
        $category = SakipCategory::create(['name' => 'Program Kerja']);
        Document::create(['category' => 'sakip', 'sakip_category_id' => $category->id, 'title' => 'Program Kerja', 'period' => '2017', 'external_url' => 'https://example.test/2017', 'is_active' => true]);
        Document::create(['category' => 'sakip', 'sakip_category_id' => $category->id, 'title' => ' program kerja ', 'period' => '2022–2026', 'external_url' => 'https://example.test/2026', 'is_active' => true]);
        Document::create(['category' => 'sakip', 'sakip_category_id' => $category->id, 'title' => 'Program Kerja', 'period' => '2018', 'is_active' => true]);
        Document::create(['category' => 'sakip', 'title' => 'Rahasia', 'period' => '2025', 'is_active' => false]);

        $this->get(route('page.show', ['transparansi', 'sakip']))
            ->assertOk()
            ->assertSee('1 jenis dokumen')
            ->assertSeeInOrder(['2022–2026', '2018', '2017'])
            ->assertSee('https://example.test/2017')
            ->assertSee('https://example.test/2026')
            ->assertSee('Segera tersedia')
            ->assertDontSee('Rahasia');
    }

    public function test_search_filters_grouped_documents_by_title_and_period(): void
    {
        Page::create(['section' => 'transparansi', 'slug' => 'sakip', 'title' => 'Dokumen SAKIP', 'is_active' => true]);
        $program = SakipCategory::create(['name' => 'Program Kerja']);
        $laporan = SakipCategory::create(['name' => 'Laporan']);
        Document::create(['category' => 'sakip', 'sakip_category_id' => $program->id, 'title' => 'Program Kerja', 'period' => '2024', 'is_active' => true]);
        Document::create(['category' => 'sakip', 'sakip_category_id' => $program->id, 'title' => 'Program Kerja', 'period' => '2023', 'is_active' => true]);
        Document::create(['category' => 'sakip', 'sakip_category_id' => $laporan->id, 'title' => 'Laporan', 'period' => '2022', 'is_active' => true]);

        $this->get(route('page.show', ['transparansi', 'sakip', 'q' => '2024']))
            ->assertOk()
            ->assertSee('Program Kerja')
            ->assertSee('2024')
            ->assertDontSee('2023')
            ->assertDontSee('>Laporan</span>', false);

        $this->get(route('page.show', ['transparansi', 'sakip', 'q' => 'tidak ada']))
            ->assertOk()
            ->assertSee('Tidak ada dokumen yang cocok');
    }

    public function test_financial_documents_render_in_the_same_grouped_library_as_sakip(): void
    {
        Page::create(['section' => 'transparansi', 'slug' => 'keuangan', 'title' => 'Laporan Keuangan', 'is_active' => true]);
        $realisasi = FinancialReportCategory::create(['name' => 'Laporan Realisasi Anggaran']);
        $catatan = FinancialReportCategory::create(['name' => 'Catatan Atas Laporan Keuangan']);
        Document::create(['category' => 'keuangan', 'financial_report_category_id' => $realisasi->id, 'title' => 'Laporan Realisasi Anggaran', 'period' => '2024', 'is_active' => true]);
        Document::create(['category' => 'keuangan', 'financial_report_category_id' => $realisasi->id, 'title' => 'Laporan Realisasi Anggaran', 'period' => '2025', 'is_active' => true]);
        Document::create(['category' => 'keuangan', 'financial_report_category_id' => $catatan->id, 'title' => 'Catatan Atas Laporan Keuangan', 'period' => '2025', 'is_active' => true]);

        $this->get(route('page.show', ['transparansi', 'keuangan']))
            ->assertOk()
            ->assertSee('Jelajahi laporan keuangan')
            ->assertSee('2 jenis laporan')
            ->assertSee('2 dokumen')
            ->assertSeeInOrder(['2025', '2024']);
    }

    public function test_financial_search_matches_custom_category_names_and_keeps_results_grouped(): void
    {
        Page::create(['section' => 'transparansi', 'slug' => 'keuangan', 'title' => 'Laporan Keuangan', 'is_active' => true]);
        $realisasi = FinancialReportCategory::create(['name' => 'Laporan Realisasi Anggaran']);
        $neraca = FinancialReportCategory::create(['name' => 'Neraca']);
        Document::create(['category' => 'keuangan', 'financial_report_category_id' => $realisasi->id, 'title' => 'Semester I', 'period' => '2025', 'is_active' => true]);
        Document::create(['category' => 'keuangan', 'financial_report_category_id' => $realisasi->id, 'title' => 'Semester II', 'period' => '2024', 'is_active' => true]);
        Document::create(['category' => 'keuangan', 'financial_report_category_id' => $neraca->id, 'title' => 'Neraca 2025', 'period' => '2025', 'is_active' => true]);

        $this->get(route('page.show', ['transparansi', 'keuangan', 'q' => 'Realisasi']))
            ->assertOk()
            ->assertSee('1 jenis laporan')
            ->assertSee('Laporan Realisasi Anggaran')
            ->assertSeeInOrder(['Semester I', 'Semester II'])
            ->assertDontSee('Neraca 2025');
    }

    public function test_financial_category_filter_only_shows_the_selected_group(): void
    {
        Page::create(['section' => 'transparansi', 'slug' => 'keuangan', 'title' => 'Laporan Keuangan', 'is_active' => true]);
        $realisasi = FinancialReportCategory::create(['name' => 'Laporan Realisasi Anggaran']);
        $neraca = FinancialReportCategory::create(['name' => 'Neraca']);
        Document::create(['category' => 'keuangan', 'financial_report_category_id' => $realisasi->id, 'title' => 'Realisasi Semester I', 'period' => '2025', 'is_active' => true]);
        Document::create(['category' => 'keuangan', 'financial_report_category_id' => $neraca->id, 'title' => 'Neraca Tahunan', 'period' => '2025', 'is_active' => true]);

        $this->get(route('page.show', ['transparansi', 'keuangan', 'kategori' => $realisasi->id]))
            ->assertOk()
            ->assertSee('Laporan Realisasi Anggaran')
            ->assertSee('Realisasi Semester I')
            ->assertDontSee('Neraca Tahunan');
    }

    public function test_financial_category_names_are_escaped_on_the_public_page(): void
    {
        Page::create(['section' => 'transparansi', 'slug' => 'keuangan', 'title' => 'Laporan Keuangan', 'is_active' => true]);
        $category = FinancialReportCategory::create(['name' => 'Laporan <script>alert(1)</script>']);
        Document::create([
            'category' => 'keuangan',
            'financial_report_category_id' => $category->id,
            'title' => $category->name,
            'period' => '2025',
            'is_active' => true,
        ]);

        $this->get(route('page.show', ['transparansi', 'keuangan']))
            ->assertOk()
            ->assertSee('Laporan &lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_financial_pagination_preserves_search_and_year_filters(): void
    {
        Page::create(['section' => 'transparansi', 'slug' => 'keuangan', 'title' => 'Laporan Keuangan', 'is_active' => true]);
        foreach (range(1, 11) as $number) {
            $category = FinancialReportCategory::create([
                'name' => "Jenis Laporan Keuangan $number",
                'sort_order' => $number,
            ]);
            Document::create([
                'category' => 'keuangan',
                'financial_report_category_id' => $category->id,
                'title' => "Laporan Keuangan $number",
                'period' => '2025',
                'year' => 2025,
                'is_active' => true,
            ]);
        }

        $this->get(route('page.show', ['transparansi', 'keuangan', 'q' => 'Keuangan', 'tahun' => 2025]))
            ->assertOk()
            ->assertSee('11 jenis laporan')
            ->assertSee('tahun=2025&amp;page=2', false);
    }

    public function test_procurement_documents_render_in_the_shared_library_without_an_empty_period(): void
    {
        Page::create(['section' => 'transparansi', 'slug' => 'pbj', 'title' => 'Pengadaan Barang & Jasa', 'is_active' => true]);
        Document::create([
            'category' => 'pbj',
            'title' => 'Daftar Rencana Umum Pengadaan (RUP) Tahun 2026',
            'is_active' => true,
        ]);

        $this->get(route('page.show', ['transparansi', 'pbj']))
            ->assertOk()
            ->assertSee('Jelajahi dokumen pengadaan')
            ->assertSee('1 jenis dokumen')
            ->assertSee('Daftar Rencana Umum Pengadaan (RUP) Tahun 2026')
            ->assertDontSee('Tidak dicantumkan');
    }

    public function test_pagination_keeps_all_periods_of_a_title_together(): void
    {
        Page::create(['section' => 'transparansi', 'slug' => 'sakip', 'title' => 'Dokumen SAKIP', 'is_active' => true]);
        $program = SakipCategory::create(['name' => 'Program Kerja']);
        foreach (range(2010, 2021) as $year) {
            Document::create(['category' => 'sakip', 'sakip_category_id' => $program->id, 'title' => 'Program Kerja', 'period' => (string) $year, 'sort_order' => 0, 'is_active' => true]);
        }
        foreach (range(1, 10) as $number) {
            $category = SakipCategory::create(['name' => "Dokumen $number", 'sort_order' => $number]);
            Document::create(['category' => 'sakip', 'sakip_category_id' => $category->id, 'title' => "Dokumen $number", 'period' => '2025', 'sort_order' => $number, 'is_active' => true]);
        }

        $this->get(route('page.show', ['transparansi', 'sakip']))
            ->assertOk()
            ->assertSee('11 jenis dokumen')
            ->assertSee('2021')
            ->assertSee('2010')
            ->assertDontSee('>Dokumen 10</span>', false);

        $this->get(route('page.show', ['transparansi', 'sakip', 'page' => 2]))
            ->assertOk()
            ->assertSee('Dokumen 10')
            ->assertDontSee('>Program Kerja</span>', false);
    }

    public function test_sakip_category_search_and_filters_show_matching_documents(): void
    {
        Page::create(['section' => 'transparansi', 'slug' => 'sakip', 'title' => 'Dokumen SAKIP', 'is_active' => true]);
        $category = SakipCategory::create(['name' => 'Rencana Strategis']);
        $other = SakipCategory::create(['name' => 'Laporan Kinerja']);
        Document::create(['category' => 'sakip', 'sakip_category_id' => $category->id, 'title' => 'Rencana Baru', 'period' => '2025', 'year' => 2025, 'is_active' => true]);
        Document::create(['category' => 'sakip', 'sakip_category_id' => $category->id, 'title' => 'Rencana Lama', 'period' => '2024', 'year' => 2024, 'is_active' => true]);
        Document::create(['category' => 'sakip', 'sakip_category_id' => $other->id, 'title' => 'Hasil Evaluasi', 'period' => '2025', 'year' => 2025, 'is_active' => true]);

        $this->get(route('page.show', ['transparansi', 'sakip', 'q' => 'Strategis']))
            ->assertOk()->assertSee('Rencana Baru')->assertSee('Rencana Lama')->assertDontSee('Hasil Evaluasi');
        $this->get(route('page.show', ['transparansi', 'sakip', 'kategori' => $category->id, 'tahun' => 2025]))
            ->assertOk()->assertSee('Rencana Baru')->assertDontSee('Rencana Lama')->assertDontSee('Hasil Evaluasi');
        $this->get(route('page.show', ['transparansi', 'sakip', 'kategori' => 'invalid']))->assertBadRequest();
    }

    public function test_sakip_migration_groups_existing_documents_by_normalized_title(): void
    {
        $first = Document::create(['category' => 'sakip', 'title' => 'Program Kerja', 'sort_order' => 2]);
        $second = Document::create(['category' => 'sakip', 'title' => ' program kerja ']);
        $other = Document::create(['category' => 'pbj', 'title' => 'Program Kerja']);
        $migration = require database_path('migrations/2026_12_09_062047_create_sakip_categories_table.php');

        $migration->down();
        $migration->up();

        $first->refresh();
        $second->refresh();
        $other->refresh();
        $this->assertNotNull($first->sakip_category_id);
        $this->assertSame($first->sakip_category_id, $second->sakip_category_id);
        $this->assertNull($other->sakip_category_id);
        $this->assertDatabaseHas('sakip_categories', ['id' => $first->sakip_category_id, 'name' => 'Program Kerja', 'sort_order' => 2]);
    }
}
