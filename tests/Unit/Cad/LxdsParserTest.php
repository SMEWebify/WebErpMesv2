<?php

namespace Tests\Unit\Cad;

use App\Services\Cad\CadParserFactory;
use App\Services\Cad\Lxds\LxdsNestPreviews;
use App\Services\Cad\Lxds\LxdsProject;
use App\Services\Cad\Parsers\LxdsParser;
use App\Services\Cad\Parsers\SvgParser;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class LxdsParserTest extends TestCase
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

    public function test_factory_resolves_the_lxds_extension(): void
    {
        $this->assertInstanceOf(LxdsParser::class, CadParserFactory::for('LXDS'));
        $this->assertContains('lxds', CadParserFactory::extensions());
    }

    public function test_lxds_gives_one_line_per_part(): void
    {
        $lines = (new LxdsParser())->parseParts($this->upload('NEST.lxds', LxdsFixture::archive()));

        $this->assertSame(['SLOT', 'PLATE'], array_column($lines, 'code'));

        [$slot, $plate] = $lines;

        // Asked quantity, not the copies placed on the nest.
        $this->assertSame(2, $slot['qty']);
        $this->assertSame(4, $plate['qty']);

        $this->assertSame('Stainless steel', $plate['material']);
        $this->assertSame(3.0, $plate['thickness']);
        $this->assertSame('PLATE - Stainless steel 3mm - 100x50mm', $plate['label']);
        $this->assertSame(100.0, $plate['x_size']);
        $this->assertSame(50.0, $plate['y_size']);

        // Stainless density on the net area: 5000 - π·10².
        $this->assertEqualsWithDelta((5000 - M_PI * 100) * 3 * 7.93e-6, $plate['weight'], 0.001);
        $this->assertContains(['label' => 'Contours intérieurs', 'value' => '1'], $plate['extra']);

        // Both sheets of the nest cut one copy each.
        $this->assertContains(['label' => 'Imbrication', 'value' => '2 sur 01'], $plate['extra']);
        $this->assertContains(['label' => 'Source', 'value' => 'CypCut .lxds NEST'], $plate['extra']);

        // Bulge 1 = half turn counter-clockwise: the ends bulge out by 10.
        $this->assertSame(120.0, $slot['x_size']);
        $this->assertSame(20.0, $slot['y_size']);
        $this->assertStringContainsString('<path d="M 10 20 L 110 20 A 10 10 0 0 0 110 0 L 10 0 A 10 10 0 0 0 10 20 Z"/>', $slot['derived_svg']);
    }

    public function test_lxds_part_drawing_reads_back_as_svg(): void
    {
        $plate = (new LxdsParser())->parseParts($this->upload('NEST.lxds', LxdsFixture::archive()))[1];

        // Hole drawn as two half turns.
        $this->assertStringContainsString('<path d="M 60 25 A 10 10 0 0 0 40 25 A 10 10 0 0 0 60 25 Z"/>', $plate['derived_svg']);

        $roundTrip = (new SvgParser())->parse($this->upload('PLATE.svg', $plate['derived_svg']));
        $this->assertSame(100.0, $roundTrip['x_size']);
        $this->assertSame(50.0, $roundTrip['y_size']);
    }

    public function test_lxds_nest_draws_the_placed_parts_on_the_sheet(): void
    {
        $project = LxdsProject::read($this->upload('NEST.lxds', LxdsFixture::archive())->getRealPath(), 'NEST');

        $this->assertCount(1, $project->nests);
        $nest = $project->nests[0];
        $this->assertSame('NEST-01', $nest['name']);
        $this->assertSame(2, $nest['multiplicity']);
        $this->assertSame(['x' => 0.0, 'y' => 0.0, 'width' => 1200.0, 'height' => 2400.0], $nest['sheet']);
        $this->assertNull($nest['material'], 'CypCut placeholder material is not a material');

        $svg = LxdsNestPreviews::svg($nest, $project->parts);

        $this->assertStringContainsString('viewBox="0 0 1200 2400"', $svg);

        // PLATE placed at (200, 100): its top edge y = 150, mirrored to 2250.
        $this->assertStringContainsString('M 200 2300 L 300 2300 L 300 2250 L 200 2250 L 200 2300 Z M 260 2275 A 10 10', $svg);
        $this->assertStringContainsString('>PLATE</text>', $svg);
        $this->assertStringContainsString('>SLOT</text>', $svg);
        $this->assertNotFalse(simplexml_load_string($svg));
    }

    public function test_a_shape_that_cannot_be_decoded_leaves_the_line_without_size(): void
    {
        $lines = (new LxdsParser())->parseParts($this->upload('NEST.lxds', LxdsFixture::archive(brokenGeometry: true)));

        $plate = $lines[1];
        $this->assertSame('PLATE', $plate['code']);
        $this->assertSame(4, $plate['qty']);
        $this->assertNull($plate['x_size']);
        $this->assertNull($plate['derived_svg']);
        $this->assertSame('PLATE - Stainless steel 3mm', $plate['label']);

        // The other part is untouched.
        $this->assertSame(120.0, $lines[0]['x_size']);
    }

    public function test_lxds_rejects_a_file_that_is_not_an_archive(): void
    {
        $this->expectExceptionMessage('Fichier CypCut illisible');

        (new LxdsParser())->parseParts($this->upload('broken.lxds', 'not a zip'));
    }

    /**
     * Write the content to a temporary file and wrap it as an upload.
     */
    private function upload(string $name, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'cad');
        file_put_contents($path, $content);

        $this->temporaryFiles[] = $path;

        return new UploadedFile($path, $name, null, null, true);
    }
}
