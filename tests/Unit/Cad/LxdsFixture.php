<?php

namespace Tests\Unit\Cad;

/**
 * Smallest CypCut .lxds the import reads, as the bytes of the archive, with
 * its geometry written in the binary layout CypCut uses (LxdsGeometry).
 */
class LxdsFixture
{
    /**
     * Two parts on one nest, cut on two identical sheets of 1200 × 2400:
     *   SLOT   a polyline: 100 × 20 with half-round ends (bulge 1), so 120 × 20,
     *          asked 2 times
     *   PLATE  a block: 100 × 50 outline and one hole of radius 10, asked 4 times
     *
     * The nest places one copy of each, PLATE at (200, 100).
     */
    public static function archive(bool $brokenGeometry = false): string
    {
        $geometry = '';
        $offsets = [];

        $add = function (int $handle, string $record) use (&$geometry, &$offsets) {
            $offsets[$handle] = strlen($geometry);
            $geometry .= $record;
        };

        $slot = [[0, 0, 0], [100, 0, 1], [100, 20, 0], [0, 20, 1]];
        $add(10, self::polyline($slot));
        $add(21, self::polyline([[0, 0, 0], [100, 0, 0], [100, 50, 0], [0, 50, 0]]));
        $add(22, self::circle(50, 25, 10));
        $add(30, self::polyline([[0, 0, 0], [1200, 0, 0], [1200, 2400, 0], [0, 2400, 0]]));
        $add(41, self::polyline(array_map(fn (array $p) => [$p[0] + 10, $p[1] + 10, $p[2]], $slot)));
        $add(51, self::polyline([[200, 100, 0], [300, 100, 0], [300, 150, 0], [200, 150, 0]]));
        $add(52, self::circle(250, 125, 10));

        if ($brokenGeometry) {
            $offsets[21] += 3;
        }

        $path = tempnam(sys_get_temp_dir(), 'lxds');

        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::OVERWRITE);
        $zip->addFromString('info.xml', '<?xml version="1.0" encoding="utf-8"?><PackData><Application AppName="CypCut" AppVer="6.3"/></PackData>');
        $zip->addFromString('Technical/content.xml', self::technical());
        $zip->addFromString('Blocks/content.xml', self::blocks());
        $zip->addFromString('Shapes2D/content.xml', self::shapes($offsets));
        $zip->addFromString('Geometry2D/data.bin', $geometry);
        $zip->addFromString('Nest2D/content.xml', '<?xml version="1.0" encoding="utf-8"?><NestInfo><Parts Count="2"/><Plates Count="1"/><Results Count="1"/></NestInfo>');
        $zip->addFromString('Nest2D/Parts/content.xml', self::parts());
        $zip->addFromString('Nest2D/Plates/content.xml', self::plates());
        $zip->addFromString('Nest2D/Results/content.xml', '<?xml version="1.0" encoding="utf-8"?><NestResults><NestResult Index="1" Name="Nest result" PartCount="2" Utilization="0.3" PlanCount="2" SizeX="1200" SizeY="2400"/></NestResults>');
        $zip->addFromString('Nest2D/Results/1/content.xml', self::result());
        $zip->close();

        try {
            return (string) file_get_contents($path);
        } finally {
            unlink($path);
        }
    }

    private static function technical(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<Technical Handle="2" MaterialName="Stainless steel">
	<Channels>
		<Channel ParamFlag="256"/>
		<Channel ChannelPort="1"><MaterialParams MaterialName="Stainless steel" NozzleSpec="Default" Thickness="3"/></Channel>
	</Channels>
</Technical>
XML;
    }

    private static function blocks(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<Blocks>
	<Block Handle="20" Name="PLATE" OutlineID="21" Flags="512">
		<BasePoint/>
		<Shapes Handle="23"><Shape Class="Circle" Handle="22"/><Shape Class="LwPolyline" Handle="21"/></Shapes>
	</Block>
	<Block Handle="40" Name="{SLOT-PLACED}" OutlineID="41">
		<BasePoint/>
		<Shapes Handle="42"><Shape Class="LwPolyline" Handle="41"/></Shapes>
	</Block>
	<Block Handle="50" Name="{PLATE-PLACED}" OutlineID="51">
		<BasePoint/>
		<Shapes Handle="53"><Shape Class="Circle" Handle="52"/><Shape Class="LwPolyline" Handle="51"/></Shapes>
	</Block>
</Blocks>
XML;
    }

    /**
     * @param  array<int, int>  $offsets
     */
    private static function shapes(array $offsets): string
    {
        $classes = [10 => 'LwPolyline', 21 => 'LwPolyline', 22 => 'Circle', 30 => 'LwPolyline', 41 => 'LwPolyline', 51 => 'LwPolyline', 52 => 'Circle'];
        $xml = '<?xml version="1.0" encoding="utf-8"?><Shapes2D>';

        foreach ($offsets as $handle => $offset) {
            $xml .= sprintf('<%s Handle="%d" LayerName="0" DataAddr="0" GeoAddr="%d"/>', $classes[$handle], $handle, $offset);
        }

        return $xml . '</Shapes2D>';
    }

    private static function parts(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<Parts>
	<NestPart Handle="1" Name="SLOT" Amount="2" AmountUsed="1" ShapeCls="LwPolyline">
		<LwPolyline Handle="10" PointCount="4" PolyFlag="1">
			<Point/><Point X="100" Bulge="1"/><Point X="100" Y="20"/><Point Y="20" Bulge="1"/>
		</LwPolyline>
		<Shape Class="LwPolyline" Handle="10"/>
	</NestPart>
	<NestPart Handle="2" Name="PLATE" Amount="4" AmountUsed="1" ShapeCls="Insert">
		<Insert Handle="3"><BlockName>PLATE</BlockName><XScale>1</XScale><YScale>1</YScale></Insert>
		<Shape Class="Insert" Handle="3"><BlockName>PLATE</BlockName><XScale>1</XScale><YScale>1</YScale></Shape>
	</NestPart>
</Parts>
XML;
    }

    private static function plates(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<Plates>
	<NestPlate Handle="5" Name="Rectangle" Amount="2" ShapeCls="LwPolyline"><Shape Class="LwPolyline" Handle="6" NestPlate="5"/></NestPlate>
</Plates>
XML;
    }

    private static function result(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<NestResult Handle="60" Name="Nest result" PlateAmount="2" Utilization="0.3" MaterialName="Material Name">
	<Shapes>
		<Shape Class="LwPolyline" Handle="30" NestPlate="5"/>
		<Shape Class="Insert" Handle="61" NestPart="1"><BlockName>{SLOT-PLACED}</BlockName><XScale>1</XScale><YScale>1</YScale></Shape>
		<Shape Class="Insert" Handle="62" NestPart="2"><BlockName>{PLATE-PLACED}</BlockName><XScale>1</XScale><YScale>1</YScale></Shape>
	</Shapes>
</NestResult>
XML;
    }

    /**
     * @param  array<int, array{0: float, 1: float, 2: float}>  $vertices  x, y, bulge
     */
    private static function polyline(array $vertices): string
    {
        $body = pack('VVVV', 0, 0, 1, count($vertices));

        foreach ($vertices as $index => [$x, $y, $bulge]) {
            $body .= pack('V', $index + 1) . pack('eee', $x, $y, $bulge) . pack('V', 0);
        }

        return self::record('LwPolyline', $body);
    }

    private static function circle(float $x, float $y, float $radius): string
    {
        return self::record('Circle', pack('V', 0) . self::point($x, $y) . pack('e', $radius) . pack('V', 0) . pack('ee', M_PI_4, 0));
    }

    private static function point(float $x, float $y): string
    {
        return pack('V', 0x00020010) . pack('ee', $x, $y);
    }

    /**
     * Outer TGks record around the inner one, as CypCut writes them.
     */
    private static function record(string $class, string $body): string
    {
        $inner = self::header("\xC1\xC1\xC1\xC1", 1, $class, $body);

        return self::header("\xD1\xD1\xD1\xD1", 0, 'TGks' . $class, $inner) . "\xC0\xC0\xC0\xC0\xD0\xD0\xD0\xD0";
    }

    private static function header(string $magic, int $version, string $name, string $body): string
    {
        $named = pack('vv', 0x53, strlen($name)) . $name;
        $named .= str_repeat("\0", (4 - (16 + strlen($named)) % 4) % 4);
        $content = $named . $body;

        // Like CypCut, the length counts the 16 bytes of this header.
        return $magic . pack('V', $version) . pack('P', 16 + strlen($content)) . $content;
    }
}
