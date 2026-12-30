<?php

namespace Tests\Feature\Files;

use App\Models\User;
use App\Models\Workflow\Orders;
use App\Models\Workflow\QuoteLines;
use App\Models\Workflow\Quotes;
use App\Services\Files\FileKindResolver;
use App\Services\Files\FileRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use Tests\Unit\Cad\NcFixture;

class NcNestPreviewTest extends TestCase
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

    public function test_a_trumpf_program_dropped_on_a_quote_gets_its_sheet_drawn(): void
    {
        $quote = Quotes::factory()->create();

        $response = $this->postJson(route('files.json.store'), [
            'fileable_type' => 'quote',
            'fileable_id' => $quote->id,
            'files' => [UploadedFile::fake()->createWithContent('programme.lst', NcFixture::trumpf())],
        ]);

        $response->assertCreated();
        $this->assertCount(2, $response->json('files'));

        $files = $quote->files()->get()->keyBy('original_file_name');
        $this->assertEqualsCanonicalizing(['programme.lst', 'programme.svg'], $files->keys()->all());

        // The G-code viewer does not follow the tables and subprograms of a .lst.
        $this->assertSame(FileKindResolver::KIND_OTHER, $files['programme.lst']->kind);

        $sheet = $files['programme.svg'];
        $this->assertSame(FileKindResolver::KIND_VECTOR, $sheet->kind);
        $this->assertSame(FileRole::VECTOR, $sheet->pivot->role);
        $this->assertContains('imbrication', $sheet->hashtags);
        $this->assertSame(
            'TRUMPF L76 — S235 2mm — tôle 1000x500 — × 2 tôles — 3 pièces — chute 97.9 % — temps machine 5 min (depuis programme.lst)',
            $sheet->comment,
        );
        $this->assertStringContainsString('>Bracket</text>', Storage::disk($sheet->disk)->get($sheet->path));
    }

    public function test_a_mazak_program_dropped_on_an_order_gets_its_sheet_drawn(): void
    {
        $order = Orders::factory()->create();

        $this->postJson(route('files.json.store'), [
            'fileable_type' => 'order',
            'fileable_id' => $order->id,
            'files' => [UploadedFile::fake()->createWithContent('mazak.nc', NcFixture::mazak())],
        ])->assertCreated();

        $files = $order->files()->get()->keyBy('original_file_name');
        $this->assertEqualsCanonicalizing(['mazak.nc', 'mazak.svg'], $files->keys()->all());
        $this->assertSame(FileKindResolver::KIND_NC, $files['mazak.nc']->kind);
    }

    public function test_a_milling_program_is_kept_without_drawing(): void
    {
        $quote = Quotes::factory()->create();

        $this->postJson(route('files.json.store'), [
            'fileable_type' => 'quote',
            'fileable_id' => $quote->id,
            'files' => [UploadedFile::fake()->createWithContent('usinage.nc', NcFixture::milling())],
        ])->assertCreated();

        $this->assertSame(['usinage.nc'], $quote->files()->pluck('original_file_name')->all());
    }

    public function test_a_program_dropped_on_a_line_is_kept_without_drawing(): void
    {
        $line = QuoteLines::factory()->create();

        $this->postJson(route('files.json.store'), [
            'fileable_type' => 'quote-line',
            'fileable_id' => $line->id,
            'files' => [UploadedFile::fake()->createWithContent('programme.lst', NcFixture::trumpf())],
        ])->assertCreated();

        // A sheet SVG in the vector role would pass for the drawing of the part.
        $this->assertSame(['programme.lst'], $line->files()->pluck('original_file_name')->all());
    }
}
