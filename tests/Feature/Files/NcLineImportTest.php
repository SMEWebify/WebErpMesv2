<?php

namespace Tests\Feature\Files;

use App\Models\Accounting\AccountingVat;
use App\Models\Methods\MethodsUnits;
use App\Models\User;
use App\Models\Workflow\QuoteLines;
use App\Models\Workflow\Quotes;
use App\Services\Files\FileRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\GrantsModulePermissions;
use Tests\TestCase;
use Tests\Unit\Cad\NcFixture;

class NcLineImportTest extends TestCase
{
    use GrantsModulePermissions;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
            \App\Http\Middleware\CheckTaskStatus::class,
        ]);

        config(['cad.line_import' => true]);
        Storage::fake(config('files.disk'));

        AccountingVat::factory()->create(['default' => 1]);
        MethodsUnits::factory()->create(['default' => 1]);

        $this->actingAs(User::factory()->create());
    }

    public function test_the_program_is_filed_once_on_every_line_in_the_cam_role(): void
    {
        $quote = Quotes::factory()->create(['statu' => 1]);

        $this->postJson(route('quotes.lines.json.import-cad', ['quoteId' => $quote->id]), [
            'files' => [UploadedFile::fake()->createWithContent('programme.lst', NcFixture::trumpf())],
        ])->assertSuccessful();

        $lines = QuoteLines::where('quotes_id', $quote->id)->orderBy('ordre')->get();
        $this->assertSame(['Bracket', 'Plate'], $lines->pluck('code')->all());
        $this->assertSame([4.0, 2.0], $lines->pluck('qty')->map(fn ($qty) => (float) $qty)->all());

        $programIds = [];

        foreach ($lines as $line) {
            $files = $line->files()->get()->keyBy(fn ($file) => $file->pivot->role);

            $program = $files[FileRole::CAM];
            $this->assertSame('programme.lst', $program->original_file_name);
            $this->assertTrue((bool) $program->pivot->is_primary);

            // The contour of the part stays the drawing of the line.
            $this->assertTrue((bool) $files[FileRole::VECTOR]->pivot->is_primary);

            $programIds[] = $program->id;
        }

        // One stored file, attached to both lines.
        $this->assertCount(1, array_unique($programIds));
    }
}
