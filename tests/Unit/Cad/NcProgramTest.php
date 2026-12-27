<?php

namespace Tests\Unit\Cad;

use App\Services\Cad\CadImportService;
use App\Services\Cad\CadParserFactory;
use App\Services\Cad\Nc\NcProgram;
use App\Services\Cad\Parsers\NcProgramParser;
use App\Services\Stock\CutDeclaration;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class NcProgramTest extends TestCase
{
    /** @var array<int, string> */
    private array $temporaryFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        parent::tearDown();
    }

    public function test_factory_resolves_the_machine_program_extensions(): void
    {
        foreach (['nc', 'NC', 'cnc', 'lst'] as $extension) {
            $this->assertInstanceOf(NcProgramParser::class, CadParserFactory::for($extension));
        }

        $this->assertStringContainsString('.lst', CadParserFactory::accept());
    }

    public function test_the_dialect_is_recognised_by_the_content(): void
    {
        $this->assertSame('trumpf', NcProgram::dialect(NcFixture::trumpf()));
        $this->assertSame('mazak', NcProgram::dialect(NcFixture::mazak()));
        $this->assertSame('amada', NcProgram::dialect(NcFixture::amada()));
        $this->assertSame('iso', NcProgram::dialect(NcFixture::iso()));
        $this->assertNull(NcProgram::dialect(NcFixture::milling()));
    }

    public function test_a_milling_program_is_refused(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('non reconnu');

        NcProgram::read($this->file(NcFixture::milling()), 'MILL');
    }

    public function test_trumpf_parts_come_from_the_table_and_the_runs_multiply(): void
    {
        $program = NcProgram::read($this->file(NcFixture::trumpf()), 'programme');

        $this->assertSame('DEMO', $program->job['name']);
        $this->assertSame('TRUMPF L76', $program->job['machine']);
        // "S235-2" at 2 mm: RADAN numbers the material by thickness.
        $this->assertSame('S235', $program->job['material']);
        $this->assertSame(2.0, $program->job['thickness']);

        $nest = $program->nests[0];
        $this->assertSame(['width' => 1000.0, 'height' => 500.0], $nest['sheet']);
        $this->assertFalse($nest['sheet_estimated']);
        $this->assertSame(2, $nest['multiplicity']);
        $this->assertSame(270.0, $nest['cutting_time']);
        $this->assertCount(3, $nest['placements']);

        $parts = $this->byReference($program);
        $this->assertSame(['Bracket', 'Plate'], array_keys($parts));
        $this->assertSame(2, $parts['Bracket']['quantity']);
        $this->assertSame(1, $parts['Plate']['quantity']);
        $this->assertSame(100.0, $parts['Bracket']['width']);
        $this->assertSame(50.0, $parts['Bracket']['height']);
        $this->assertEqualsWithDelta(5000 - M_PI * 100, $parts['Bracket']['area'], 1);
        $this->assertSame(1, $parts['Bracket']['interior_count']);
        $this->assertSame([['nest' => 'DEMO', 'quantity' => 4]], $parts['Bracket']['nests']);
    }

    public function test_mazak_parts_are_named_by_their_subprogram(): void
    {
        $program = NcProgram::read($this->file(NcFixture::mazak()), 'mazak');

        $this->assertSame('DEMO', $program->job['name']);
        $this->assertSame('S235', $program->job['material']);
        $this->assertSame(2.0, $program->job['thickness']);
        $this->assertSame(3, $program->nests[0]['multiplicity']);

        $parts = $this->byReference($program);
        $this->assertSame(2, $parts['Bracket']['quantity']);
        $this->assertSame(1, $parts['Plate']['quantity']);
        $this->assertEqualsWithDelta(100.0, $parts['Bracket']['width'], 0.01);
        $this->assertEqualsWithDelta(50.0, $parts['Bracket']['height'], 0.01);
        $this->assertEqualsWithDelta(5000 - M_PI * 100, $parts['Bracket']['area'], 1);

        // The separation cut of the main program is no part.
        $this->assertCount(1, $program->nests[0]['residual_cuts']);
    }

    public function test_amada_copies_are_matched_whatever_their_rotation(): void
    {
        $program = NcProgram::read($this->file(NcFixture::amada()), 'Amada');

        $this->assertSame('DEMO', $program->job['name']);
        $this->assertSame('Amada FOL-3015AJ', $program->job['machine']);
        // "S2352.00": only the thickness glued to the grade goes.
        $this->assertSame('S235', $program->job['material']);
        $this->assertSame(['width' => 1000.0, 'height' => 500.0], $program->nests[0]['sheet']);

        $parts = $this->byReference($program);
        $this->assertSame(['DEMO-01', 'DEMO-02'], array_keys($parts));
        $this->assertSame(2, $parts['DEMO-01']['quantity']);
        $this->assertEqualsWithDelta(100.0, max($parts['DEMO-01']['width'], $parts['DEMO-01']['height']), 2.1);
        $this->assertEqualsWithDelta(5000 - M_PI * 100, $parts['DEMO-01']['area'], 1);
        $this->assertSame(1, $parts['DEMO-02']['quantity']);
    }

    public function test_a_flat_iso_program_gives_the_holes_to_the_part_around_them(): void
    {
        $program = NcProgram::read($this->file(NcFixture::iso()), 'plasma');

        $this->assertNull($program->job['material']);
        $this->assertTrue($program->nests[0]['sheet_estimated']);

        $parts = $this->byReference($program);
        $this->assertSame(['plasma-01', 'plasma-02'], array_keys($parts));
        $this->assertSame(2, $parts['plasma-01']['quantity']);
        $this->assertSame(1, $parts['plasma-01']['interior_count']);
        $this->assertEqualsWithDelta(5000 - M_PI * 100, $parts['plasma-01']['area'], 1);
        $this->assertSame(1, $parts['plasma-02']['quantity']);
        $this->assertSame(0, $parts['plasma-02']['interior_count']);
    }

    public function test_the_sheet_is_drawn(): void
    {
        $svg = NcProgram::read($this->file(NcFixture::mazak()), 'mazak')->nestSvg();

        $this->assertNotNull($svg);
        $this->assertStringContainsString('viewBox="0 0 1000 500"', $svg);
        $this->assertSame(3, substr_count($svg, 'class="part"'));
        $this->assertStringContainsString('>Bracket</text>', $svg);
    }

    public function test_each_part_becomes_a_line_with_the_quantity_of_every_sheet(): void
    {
        $lines = app(CadImportService::class)->parse($this->upload('programme.lst', NcFixture::trumpf()));

        $this->assertCount(2, $lines);
        $line = collect($lines)->firstWhere('code', 'Bracket');

        $this->assertSame('Bracket - S235 2mm - 100x50mm', $line['label']);
        // Two copies on the sheet, cut twice.
        $this->assertSame(4, $line['qty']);
        $this->assertSame(100.0, $line['x_size']);
        $this->assertSame(2.0, $line['thickness']);
        $this->assertSame('cam', $line['ged_role']);
        $this->assertStringContainsString('<svg', (string) $line['derived_svg']);
        $this->assertContains(['label' => 'Imbrication', 'value' => '2 sur DEMO × 2 tôles'], $line['extra']);
        $this->assertContains(['label' => 'Machine', 'value' => 'TRUMPF L76'], $line['extra']);
    }

    public function test_the_cut_declaration_reads_a_machine_program(): void
    {
        $nests = app(CutDeclaration::class)->readPath($this->file(NcFixture::mazak()), 'NC', 'mazak');

        $this->assertCount(1, $nests);
        $this->assertSame('DEMO', $nests[0]['name']);
        $this->assertSame('S235', $nests[0]['material']);
        $this->assertSame(1000.0, $nests[0]['sheet_x']);
        $this->assertSame(3.0, $nests[0]['sheet_qty']);
        $this->assertEqualsCanonicalizing(
            [['reference' => 'Bracket', 'qty' => 6.0], ['reference' => 'Plate', 'qty' => 3.0]],
            $nests[0]['parts'],
        );
        $this->assertNotNull($nests[0]['svg']);
    }

    public function test_an_estimated_sheet_is_not_given_to_the_cut_declaration(): void
    {
        $nests = app(CutDeclaration::class)->readPath($this->file(NcFixture::iso()), 'cnc', 'plasma');

        $this->assertNull($nests[0]['sheet_x']);
        $this->assertNull($nests[0]['sheet_y']);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function byReference(NcProgram $program): array
    {
        $parts = [];

        foreach ($program->parts as $part) {
            $parts[$part['reference']] = $part;
        }

        return $parts;
    }

    private function file(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'nc');
        file_put_contents($path, $content);
        $this->temporaryFiles[] = $path;

        return $path;
    }

    private function upload(string $name, string $content): UploadedFile
    {
        return new UploadedFile($this->file($content), $name, 'text/plain', null, true);
    }
}
