<?php

namespace Tests\Feature;

use App\Models\LhkpnReport;
use App\Models\Official;
use App\Models\Page;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LhkpnTransparencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_lhkpn_tab_shows_report_status_and_styled_pagination(): void
    {
        Page::create(['section' => 'transparansi', 'slug' => 'lhkpn', 'title' => 'LHKPN / LHKASN', 'is_active' => true]);
        $official = Official::create([
            'name' => 'Pejabat Tanpa Ikhtisar',
            'position' => 'Hakim',
            'is_lhkpn' => true,
            'is_active' => true,
        ]);
        LhkpnReport::create(['official_id' => $official->id, 'year' => 2025]);

        $officialWithLink = Official::create([
            'name' => 'Pejabat Dengan Ikhtisar',
            'position' => 'Panitera',
            'is_lhkpn' => true,
            'is_active' => true,
        ]);
        LhkpnReport::create([
            'official_id' => $officialWithLink->id,
            'year' => 2024,
            'external_url' => 'https://example.test/ikhtisar-2024.pdf',
        ]);

        foreach (range(3, 16) as $number) {
            Official::create([
                'name' => "Wajib Lapor $number",
                'position' => 'Pegawai',
                'is_lhkpn' => true,
                'is_active' => true,
            ]);
        }

        $this->get(route('page.show', ['transparansi', 'lhkpn', 'jenis' => 'lhkpn']))
            ->assertOk()
            ->assertSee('Pejabat Tanpa Ikhtisar')
            ->assertSee('Belum tersedia')
            ->assertSee('Dokumen 2025 belum tersedia')
            ->assertSee('Ikhtisar 2024 (PDF)')
            ->assertSee('official-pagination')
            ->assertSee('Menampilkan 1&ndash;15 dari 16 data', false)
            ->assertSee('name="jenis" value="lhkpn"', false)
            ->assertSee('jenis=lhkpn&amp;page=2', false);
    }

    public function test_lhkasn_tab_shows_an_empty_state_without_lhkpn_rows(): void
    {
        Page::create(['section' => 'transparansi', 'slug' => 'lhkpn', 'title' => 'LHKPN / LHKASN', 'is_active' => true]);
        Official::create([
            'name' => 'Data LHKPN',
            'position' => 'Hakim',
            'is_lhkpn' => true,
            'is_active' => true,
        ]);

        $this->get(route('page.show', ['transparansi', 'lhkpn', 'jenis' => 'lhkasn']))
            ->assertOk()
            ->assertSee('Data LHKASN belum tersedia')
            ->assertSee('Informasi LHKASN akan ditampilkan setelah datanya tersedia.')
            ->assertDontSee('Data LHKPN')
            ->assertDontSee('lhkpn-table-wrap', false)
            ->assertSee('jenis=lhkpn', false);
    }

    public function test_unknown_report_type_returns_bad_request(): void
    {
        Page::create(['section' => 'transparansi', 'slug' => 'lhkpn', 'title' => 'LHKPN / LHKASN', 'is_active' => true]);

        $this->get(route('page.show', ['transparansi', 'lhkpn', 'jenis' => 'unknown']))
            ->assertBadRequest();
    }
}
