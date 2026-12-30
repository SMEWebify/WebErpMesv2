<?php

namespace Tests\Feature\Files;

use App\Models\User;
use App\Models\Workflow\QuoteLines;
use App\Models\Workflow\Quotes;
use App\Services\Files\FileKindResolver;
use App\Services\Files\FileRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use Tests\Unit\Cad\LxdsFixture;

class LxdsNestPreviewTest extends TestCase
{
    use \Tests\Support\GrantsModulePermissions;

    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
            \App\Http\Middleware\CheckTaskStatus::class,
        ]);

        Storage::fake(config('files.disk'));

        $this->actingAs(User::factory()->create());
    }

    public function test_an_lxds_dropped_on_a_quote_gets_one_svg_per_nest(): void
    {
        $quote = Quotes::factory()->create();

        $response = $this->postJson(route('files.json.store'), [
            'fileable_type' => 'quote',
            'fileable_id' => $quote->id,
            'files' => [UploadedFile::fake()->createWithContent('NEST.lxds', LxdsFixture::archive())],
        ]);

        $response->assertCreated();

        $files = $quote->files()->get()->keyBy('original_file_name');
        $this->assertEqualsCanonicalizing(['NEST.lxds', 'NEST-01.svg'], $files->keys()->all());

        $this->assertSame(FileKindResolver::KIND_OTHER, $files['NEST.lxds']->kind);

        $nest = $files['NEST-01.svg'];
        $this->assertSame(FileKindResolver::KIND_VECTOR, $nest->kind);
        $this->assertSame(FileRole::VECTOR, $nest->pivot->role);
        $this->assertContains('cypcut', $nest->hashtags);
        $this->assertSame(
            'Stainless steel 3mm — tôle 1200x2400 — × 2 tôles — 2 pièces — utilisation 0.3 % (depuis NEST.lxds)',
            $nest->comment,
        );
        $this->assertStringContainsString('>PLATE</text>', Storage::disk($nest->disk)->get($nest->path));

        $this->assertCount(2, $response->json('files'));
    }

    public function test_an_lxds_dropped_on_a_line_is_kept_without_nest_drawing(): void
    {
        $line = QuoteLines::factory()->create();

        $this->postJson(route('files.json.store'), [
            'fileable_type' => 'quote-line',
            'fileable_id' => $line->id,
            'files' => [UploadedFile::fake()->createWithContent('NEST.lxds', LxdsFixture::archive())],
        ])->assertCreated();

        // A nest SVG in the vector role would pass for the drawing of the part.
        $this->assertSame(['NEST.lxds'], $line->files()->pluck('original_file_name')->all());
    }

    public function test_an_unreadable_lxds_is_still_stored(): void
    {
        $quote = Quotes::factory()->create();

        $this->postJson(route('files.json.store'), [
            'fileable_type' => 'quote',
            'fileable_id' => $quote->id,
            'files' => [UploadedFile::fake()->createWithContent('NEST.lxds', 'not a zip')],
        ])->assertCreated();

        $this->assertSame(['NEST.lxds'], $quote->files()->pluck('original_file_name')->all());
    }
}
