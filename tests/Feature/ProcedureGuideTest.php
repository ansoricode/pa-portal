<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Page;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProcedureGuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_procedure_list_links_to_guides_without_exposing_legacy_documents(): void
    {
        Page::create(['section' => 'layanan-hukum', 'slug' => 'prosedur', 'title' => 'Prosedur Berperkara', 'is_active' => true]);
        $procedure = Document::create([
            'category' => 'prosedur',
            'title' => 'Tingkat Pertama',
            'description' => 'Ringkasan prosedur.',
            'external_url' => 'https://example.test/panduan-lama.pdf',
            'guide_content' => '<h2>Persyaratan</h2><ol><li>Langkah pertama</li></ol><p><a href="https://example.test/layanan">Buka layanan</a></p>',
            'is_active' => true,
        ]);
        $empty = Document::create(['category' => 'prosedur', 'title' => 'Banding', 'is_active' => true]);
        Document::create(['category' => 'prosedur', 'title' => 'Tidak Aktif', 'is_active' => false]);

        $this->get(route('page.show', ['layanan-hukum', 'prosedur']))
            ->assertOk()
            ->assertSee(route('procedures.show', $procedure->id))
            ->assertSee(route('procedures.show', $empty->id))
            ->assertSee('Panduan sedang disiapkan.')
            ->assertDontSee('Tidak Aktif')
            ->assertDontSee('https://example.test/panduan-lama.pdf');

        $this->get(route('procedures.show', $procedure->id))
            ->assertOk()
            ->assertSee('Tingkat Pertama')
            ->assertSee('Ringkasan prosedur.')
            ->assertSee('<h2>Persyaratan</h2>', false)
            ->assertSee('<li>Langkah pertama</li>', false)
            ->assertSee('href="https://example.test/layanan"', false)
            ->assertDontSee('https://example.test/panduan-lama.pdf');

        $this->get(route('procedures.show', $empty->id))
            ->assertOk()
            ->assertSee('Panduan sedang disiapkan');
    }

    public function test_detail_rejects_inactive_unrelated_and_unpublished_procedures(): void
    {
        $page = Page::create(['section' => 'layanan-hukum', 'slug' => 'prosedur', 'title' => 'Prosedur Berperkara', 'is_active' => true]);
        $inactive = Document::create(['category' => 'prosedur', 'title' => 'Tidak Aktif', 'is_active' => false]);
        $other = Document::create(['category' => 'sakip', 'title' => 'Dokumen SAKIP Rahasia', 'is_active' => true]);
        $active = Document::create(['category' => 'prosedur', 'title' => 'Aktif', 'is_active' => true]);

        $this->get(route('procedures.show', $inactive->id))->assertNotFound();
        $this->get(route('procedures.show', $other->id))->assertNotFound();
        $page->update(['is_active' => false]);
        $this->get(route('procedures.show', $active->id))->assertNotFound();
    }

    public function test_operator_can_update_guide_and_preserve_legacy_document(): void
    {
        config(['portal.require_2fa' => false]);
        $operator = User::factory()->create(['role' => 'operator', 'is_active' => true, 'must_change_password' => false]);
        Page::create(['section' => 'layanan-hukum', 'slug' => 'prosedur', 'title' => 'Prosedur Berperkara', 'is_active' => true]);
        $procedure = Document::create([
            'category' => 'prosedur', 'title' => 'Tingkat Pertama', 'file_path' => 'uploads/documents/lama.pdf',
            'external_url' => 'https://example.test/lama.pdf', 'is_active' => true,
        ]);
        $other = Document::create(['category' => 'sakip', 'title' => 'Dokumen SAKIP Rahasia', 'is_active' => true]);

        $this->actingAs($operator)
            ->get(route('admin.resource.index', 'procedures'))
            ->assertOk()
            ->assertSee('Tingkat Pertama')
            ->assertDontSee('Dokumen SAKIP Rahasia');

        $this->actingAs($operator)
            ->put(route('admin.resource.update', ['resource' => 'procedures', 'id' => $procedure->id]), [
                'title' => 'Tingkat Pertama',
                'description' => 'Ringkasan',
                'guide_content' => '<h2>Persyaratan</h2><ol><li>Langkah pertama</li></ol><p><a href="https://example.test/layanan">Buka layanan</a></p><script>alert(1)</script>',
                'external_url' => 'https://example.test/lama.pdf',
                'category' => 'keuangan',
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.resource.index', 'procedures'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('documents', [
            'id' => $procedure->id,
            'category' => 'prosedur',
            'file_path' => 'uploads/documents/lama.pdf',
            'external_url' => 'https://example.test/lama.pdf',
        ]);

        $this->get(route('procedures.show', $procedure->id))
            ->assertSee('Langkah pertama')
            ->assertSee('href="https://example.test/layanan"', false)
            ->assertDontSee('<script>alert(1)</script>', false);

        $this->actingAs($operator)
            ->get(route('admin.resource.edit', ['resource' => 'procedures', 'id' => $other->id]))
            ->assertNotFound();
    }

    public function test_guide_editor_sanitizes_old_input_after_validation_failure(): void
    {
        config(['portal.require_2fa' => false]);
        $operator = User::factory()->create(['role' => 'operator', 'is_active' => true, 'must_change_password' => false]);
        $createUrl = route('admin.resource.create', 'procedures');

        $this->actingAs($operator)
            ->from($createUrl)
            ->post(route('admin.resource.store', 'procedures'), [
                'title' => '',
                'guide_content' => '<p>Panduan</p><script>alert(1)</script>',
            ])
            ->assertRedirect($createUrl)
            ->assertSessionHasErrors('title');

        $this->actingAs($operator)->get($createUrl)
            ->assertOk()
            ->assertSee('Panduan')
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_operator_can_create_a_guide_with_safe_action_links(): void
    {
        config(['portal.require_2fa' => false]);
        $operator = User::factory()->create(['role' => 'operator', 'is_active' => true, 'must_change_password' => false]);
        Page::create(['section' => 'layanan-hukum', 'slug' => 'prosedur', 'title' => 'Prosedur Berperkara', 'is_active' => true]);

        $this->actingAs($operator)
            ->post(route('admin.resource.store', 'procedures'), [
                'title' => 'Panduan Baru',
                'guide_content' => '<ol><li>Langkah satu <a href="https://example.test/layanan">Buka layanan</a></li></ol><a href="javascript:alert(1)">Tautan berbahaya</a>',
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.resource.index', 'procedures'))
            ->assertSessionHasNoErrors();

        $procedure = Document::where('title', 'Panduan Baru')->firstOrFail();
        $this->assertSame('prosedur', $procedure->category);

        $this->get(route('procedures.show', $procedure->id))
            ->assertOk()
            ->assertSee('href="https://example.test/layanan"', false)
            ->assertDontSee('javascript:alert(1)', false);
    }
}
