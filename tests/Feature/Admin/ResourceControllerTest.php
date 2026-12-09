<?php

namespace Tests\Feature\Admin;

use App\Models\Document;
use App\Models\FinancialReportCategory;
use App\Models\Page;
use App\Models\SakipCategory;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class ResourceControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_operator_can_manage_categories_and_assign_financial_reports(): void
    {
        config(['portal.require_2fa' => false]);
        $operator = User::factory()->create([
            'role' => 'operator',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        Page::create([
            'section' => 'transparansi',
            'slug' => 'keuangan',
            'title' => 'Laporan Keuangan',
            'is_active' => true,
        ]);

        $this->actingAs($operator)
            ->get(route('admin.resource.index', 'financial_report_categories'))
            ->assertOk()
            ->assertSee('Kategori Laporan Keuangan');

        $this->get(route('admin.resource.index', 'documents'))
            ->assertOk()
            ->assertSee('Kelola Kategori Keuangan');

        $this->post(route('admin.resource.store', 'financial_report_categories'), [
            'name' => 'Laporan Realisasi Anggaran',
            'sort_order' => 0,
        ])->assertRedirect(route('admin.resource.index', 'financial_report_categories'))
            ->assertSessionHasNoErrors();

        $category = FinancialReportCategory::query()->firstOrFail();

        $this->post(route('admin.resource.store', 'financial_report_categories'), [
            'name' => 'Laporan Realisasi Anggaran',
            'sort_order' => 1,
        ])->assertSessionHasErrors('name');
        $this->assertDatabaseCount('financial_report_categories', 1);

        $this->from(route('admin.resource.create', 'documents'))
            ->post(route('admin.resource.store', 'documents'), [
                'category' => 'keuangan',
                'title' => 'Semester I',
                'period' => '2025',
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.resource.create', 'documents'))
            ->assertSessionHasErrors('financial_report_category_id');
        $this->assertDatabaseCount('documents', 0);

        $this->post(route('admin.resource.store', 'documents'), [
            'category' => 'keuangan',
            'financial_report_category_id' => $category->id,
            'title' => 'Semester I',
            'period' => '2025',
            'is_active' => 1,
        ])->assertRedirect(route('admin.resource.index', 'documents'))
            ->assertSessionHasNoErrors();

        $this->get(route('page.show', ['transparansi', 'keuangan']))
            ->assertOk()
            ->assertSee('Laporan Realisasi Anggaran')
            ->assertSee('Semester I');

        $this->put(route('admin.resource.update', ['financial_report_categories', $category->id]), [
            'name' => 'Laporan Realisasi Anggaran',
            'sort_order' => 1,
        ])->assertRedirect(route('admin.resource.index', 'financial_report_categories'))
            ->assertSessionHasNoErrors();

        $this->put(route('admin.resource.update', ['financial_report_categories', $category->id]), [
            'name' => 'Laporan Realisasi Anggaran Tahunan',
            'sort_order' => 1,
        ])->assertRedirect(route('admin.resource.index', 'financial_report_categories'))
            ->assertSessionHasNoErrors();

        $this->get(route('page.show', ['transparansi', 'keuangan']))
            ->assertOk()
            ->assertSee('Laporan Realisasi Anggaran Tahunan')
            ->assertDontSee('Laporan Realisasi Anggaran</span>');
        $this->assertDatabaseHas('documents', [
            'category' => 'keuangan',
            'financial_report_category_id' => $category->id,
            'title' => 'Semester I',
        ]);

        $this->delete(route('admin.resource.destroy', ['financial_report_categories', $category->id]))
            ->assertRedirect(route('admin.resource.index', 'financial_report_categories'));

        $this->assertDatabaseHas('documents', [
            'category' => 'keuangan',
            'financial_report_category_id' => null,
            'title' => 'Semester I',
        ]);

        $this->get(route('page.show', ['transparansi', 'keuangan']))
            ->assertOk()
            ->assertSee('Belum dikategorikan')
            ->assertSee('Semester I');
    }

    public function test_editor_cannot_manage_financial_report_categories(): void
    {
        config(['portal.require_2fa' => false]);
        $editor = User::factory()->create([
            'role' => 'editor',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->actingAs($editor)
            ->get(route('admin.resource.index', 'financial_report_categories'))
            ->assertForbidden();
    }

    public function test_nonfinancial_documents_cannot_keep_a_financial_report_category(): void
    {
        config(['portal.require_2fa' => false]);
        $operator = User::factory()->create([
            'role' => 'operator',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $category = FinancialReportCategory::create(['name' => 'Neraca']);
        $sakipCategory = SakipCategory::create(['name' => 'Rencana']);
        $document = Document::create([
            'category' => 'keuangan',
            'financial_report_category_id' => $category->id,
            'title' => 'Laporan Keuangan',
            'is_active' => true,
        ]);

        $this->actingAs($operator)
            ->put(route('admin.resource.update', ['documents', $document->id]), [
                'category' => 'sakip',
                'sakip_category_id' => $sakipCategory->id,
                'financial_report_category_id' => $category->id,
                'title' => 'Laporan Keuangan',
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.resource.index', 'documents'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('documents', [
            'id' => $document->id,
            'category' => 'sakip',
            'financial_report_category_id' => null,
        ]);
    }

    public function test_uploaded_sakip_document_is_published_on_the_public_page(): void
    {
        config(['portal.require_2fa' => false]);
        Storage::fake('public');
        $operator = User::factory()->create([
            'role' => 'operator',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        Page::create([
            'section' => 'transparansi',
            'slug' => 'sakip',
            'title' => 'Dokumen SAKIP',
            'is_active' => true,
        ]);
        $category = SakipCategory::create(['name' => 'Program Kerja']);
        $document = Document::create([
            'category' => 'sakip',
            'sakip_category_id' => $category->id,
            'title' => 'Program Kerja',
            'period' => '2017',
            'is_active' => true,
        ]);
        $file = UploadedFile::fake()->create('program-kerja.pdf', 100, 'application/pdf');

        $this->actingAs($operator)
            ->put(route('admin.resource.update', ['resource' => 'sakip_documents', 'id' => $document->id]), [
                'sakip_category_id' => $category->id,
                'title' => 'Program Kerja',
                'period' => '2017',
                'file_path' => $file,
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.resource.index', 'sakip_documents'))
            ->assertSessionHasNoErrors();

        $document->refresh();
        Storage::disk('public')->assertExists($document->file_path);
        $this->assertDatabaseHas('documents', [
            'id' => $document->id,
            'file_path' => $document->file_path,
        ]);

        $this->get(route('page.show', ['transparansi', 'sakip']))
            ->assertOk()
            ->assertSee('Program Kerja')
            ->assertSee('href="'.asset('storage/'.$document->file_path).'"', false)
            ->assertDontSee('Segera tersedia');
    }

    public function test_failed_upload_shows_error_without_saving_document_update(): void
    {
        config(['portal.require_2fa' => false]);
        $operator = User::factory()->create([
            'role' => 'operator',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $category = SakipCategory::create(['name' => 'Program Kerja']);
        $document = Document::create([
            'category' => 'sakip',
            'sakip_category_id' => $category->id,
            'title' => 'Program Kerja',
            'period' => '2017',
            'is_active' => true,
        ]);
        $editUrl = route('admin.resource.edit', ['resource' => 'sakip_documents', 'id' => $document->id]);
        $disk = Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('putFileAs')->once()->andReturn(false);
        $filesystemFactory = Mockery::mock(FilesystemFactory::class);
        $filesystemFactory->shouldReceive('disk')->once()->with('public')->andReturn($disk);
        $this->app->instance(FilesystemFactory::class, $filesystemFactory);

        $this->actingAs($operator)
            ->from($editUrl)
            ->put(route('admin.resource.update', ['resource' => 'sakip_documents', 'id' => $document->id]), [
                'sakip_category_id' => $category->id,
                'title' => 'Program Kerja',
                'period' => '2017',
                'file_path' => UploadedFile::fake()->create('program-kerja.pdf', 100, 'application/pdf'),
                'is_active' => 1,
            ])
            ->assertRedirect($editUrl)
            ->assertSessionHasErrors([
                'file_path' => 'Unggahan gagal disimpan. Periksa izin folder penyimpanan di server.',
            ]);

        $this->assertDatabaseHas('documents', [
            'id' => $document->id,
            'file_path' => null,
        ]);
    }

    public function test_editor_can_manage_sakip_categories_and_documents(): void
    {
        config(['portal.require_2fa' => false]);
        $editor = User::factory()->create(['role' => 'editor', 'is_active' => true, 'must_change_password' => false]);
        Page::create(['section' => 'transparansi', 'slug' => 'sakip', 'title' => 'Dokumen SAKIP', 'is_active' => true]);

        $this->actingAs($editor)->get(route('admin.resource.index', 'sakip_documents'))
            ->assertOk()->assertSee('Kelola Kategori SAKIP');
        $this->post(route('admin.resource.store', 'sakip_categories'), ['name' => 'Rencana Strategis', 'sort_order' => 0])
            ->assertSessionHasNoErrors();
        $category = SakipCategory::firstOrFail();
        $this->post(route('admin.resource.store', 'sakip_categories'), ['name' => 'Rencana Strategis'])
            ->assertSessionHasErrors('name');
        $this->post(route('admin.resource.store', 'sakip_documents'), [
            'sakip_category_id' => 99999, 'title' => 'Rencana', 'period' => '2025', 'is_active' => 1,
        ])->assertSessionHasErrors('sakip_category_id');
        $this->post(route('admin.resource.store', 'sakip_documents'), [
            'sakip_category_id' => $category->id, 'title' => 'Rencana', 'period' => '2025', 'year' => 2025, 'is_active' => 1,
        ])->assertSessionHasNoErrors();

        $this->put(route('admin.resource.update', ['sakip_categories', $category->id]), ['name' => 'Rencana Kinerja', 'sort_order' => 0])
            ->assertSessionHasNoErrors();
        $this->get(route('page.show', ['transparansi', 'sakip']))
            ->assertOk()->assertSee('Rencana Kinerja')->assertSee('Rencana');

        $this->delete(route('admin.resource.destroy', ['sakip_categories', $category->id]))
            ->assertRedirect(route('admin.resource.index', 'sakip_categories'));
        $this->assertDatabaseHas('documents', ['category' => 'sakip', 'sakip_category_id' => null, 'title' => 'Rencana']);
        $this->get(route('page.show', ['transparansi', 'sakip']))->assertOk()->assertSee('Belum dikategorikan')->assertSee('Rencana');
    }

    public function test_operator_can_assign_sakip_category_through_general_documents_and_clear_it_when_type_changes(): void
    {
        config(['portal.require_2fa' => false]);
        $operator = User::factory()->create(['role' => 'operator', 'is_active' => true, 'must_change_password' => false]);
        $sakip = SakipCategory::create(['name' => 'Rencana']);
        $financial = FinancialReportCategory::create(['name' => 'Neraca']);
        $this->actingAs($operator)->get(route('admin.resource.index', 'documents'))->assertOk()->assertSee('Kelola Kategori SAKIP');
        $this->post(route('admin.resource.store', 'documents'), ['category' => 'sakip', 'title' => 'Dokumen', 'is_active' => 1])
            ->assertSessionHasErrors('sakip_category_id');
        $this->post(route('admin.resource.store', 'documents'), [
            'category' => 'sakip', 'sakip_category_id' => $sakip->id, 'title' => 'Dokumen', 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $document = Document::where('title', 'Dokumen')->firstOrFail();
        $this->assertSame($sakip->id, $document->sakip_category_id);

        $this->put(route('admin.resource.update', ['documents', $document->id]), [
            'category' => 'keuangan', 'financial_report_category_id' => $financial->id,
            'sakip_category_id' => $sakip->id, 'title' => 'Dokumen', 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('documents', [
            'id' => $document->id, 'financial_report_category_id' => $financial->id, 'sakip_category_id' => null,
        ]);
    }

    public function test_general_document_admin_only_shows_the_category_field_for_the_selected_document_type(): void
    {
        config(['portal.require_2fa' => false]);
        $operator = User::factory()->create(['role' => 'operator', 'is_active' => true, 'must_change_password' => false]);
        $sakip = SakipCategory::create(['name' => 'Rencana Strategis']);
        $financial = FinancialReportCategory::create(['name' => 'Neraca']);
        $sakipDocument = Document::create([
            'category' => 'sakip', 'sakip_category_id' => $sakip->id, 'title' => 'Rencana', 'is_active' => true,
        ]);
        $financialDocument = Document::create([
            'category' => 'keuangan', 'financial_report_category_id' => $financial->id, 'title' => 'Laporan', 'is_active' => true,
        ]);

        $financialEdit = $this->actingAs($operator)
            ->get(route('admin.resource.edit', ['documents', $financialDocument->id]))
            ->assertOk()
            ->assertSee('Jenis Laporan Keuangan');
        $this->assertMatchesRegularExpression('/data-field-value="sakip"[^>]*\shidden(?:\s|>)/', $financialEdit->getContent());
        $this->assertDoesNotMatchRegularExpression('/data-field-value="keuangan"[^>]*\shidden(?:\s|>)/', $financialEdit->getContent());

        $sakipEdit = $this->get(route('admin.resource.edit', ['documents', $sakipDocument->id]))
            ->assertOk()
            ->assertSee('Kategori SAKIP');
        $this->assertDoesNotMatchRegularExpression('/data-field-value="sakip"[^>]*\shidden(?:\s|>)/', $sakipEdit->getContent());
        $this->assertMatchesRegularExpression('/data-field-value="keuangan"[^>]*\shidden(?:\s|>)/', $sakipEdit->getContent());

        $this->get(route('admin.resource.index', 'documents'))
            ->assertOk()
            ->assertSee('Jenis Dokumen')
            ->assertSee('Rencana Strategis')
            ->assertSee('Neraca')
            ->assertDontSee('Kategori SAKIP</th>', false)
            ->assertDontSee('Jenis Laporan Keuangan</th>', false);
    }

    public function test_new_general_document_requires_choosing_its_type_before_showing_a_subcategory(): void
    {
        config(['portal.require_2fa' => false]);
        $operator = User::factory()->create(['role' => 'operator', 'is_active' => true, 'must_change_password' => false]);

        $response = $this->actingAs($operator)
            ->get(route('admin.resource.create', 'documents'))
            ->assertOk()
            ->assertSee('-- Pilih jenis dokumen --');

        $this->assertMatchesRegularExpression('/data-field-value="sakip"[^>]*\shidden(?:\s|>)/', $response->getContent());
        $this->assertMatchesRegularExpression('/data-field-value="keuangan"[^>]*\shidden(?:\s|>)/', $response->getContent());
    }
}
