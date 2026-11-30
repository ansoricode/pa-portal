<?php

namespace Tests\Feature;

use App\Support\Html;
use Tests\TestCase;

class HtmlSanitizerTest extends TestCase
{
    public function test_it_keeps_alignment_and_image_position_classes(): void
    {
        $clean = Html::clean('<p class="ql-align-center">Teks</p><p><img src="/storage/a.jpg" class="img-right img-w-50" alt="a"></p>');

        $this->assertStringContainsString('class="ql-align-center"', $clean);
        $this->assertStringContainsString('img-right', $clean);
        $this->assertStringContainsString('img-w-50', $clean);
    }

    public function test_it_only_allows_google_drive_preview_iframes(): void
    {
        $allowed = Html::clean('<iframe class="ql-drive-embed" src="https://drive.google.com/file/d/abc_-1/preview" frameborder="0"></iframe>');
        $this->assertStringContainsString('<iframe', $allowed);
        $this->assertStringContainsString('https://drive.google.com/file/d/abc_-1/preview', $allowed);

        $folder = Html::clean('<iframe src="https://drive.google.com/embeddedfolderview?id=FOLD1"></iframe>');
        $this->assertStringContainsString('embeddedfolderview?id=FOLD1', $folder);

        $this->assertStringNotContainsString('evil', (string) Html::clean('<p>x</p><iframe src="https://evil.example.com/x"></iframe>'));
        $this->assertStringNotContainsString('evil', (string) Html::clean('<p>x</p><iframe src="https://drive.google.com.evil.com/file/d/a/preview"></iframe>'));
    }

    public function test_it_drops_unknown_classes_and_inline_styles(): void
    {
        $clean = Html::clean('<p class="evil ql-align-right" style="color:red">Teks</p><img src="/storage/a.jpg" class="img-selected" onclick="x()">');

        $this->assertStringNotContainsString('evil', $clean);
        $this->assertStringNotContainsString('style=', $clean);
        $this->assertStringNotContainsString('img-selected', $clean);
        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringContainsString('ql-align-right', $clean);
    }
}
