<?php

namespace Tests\Unit\Cad;

/**
 * Small cutting programs of each dialect read by NcProgram, all cutting the
 * same sheet: a bracket 100x50 with a hole of radius 10, twice (the second
 * copy turned a quarter), and a plate 30x30.
 *
 * Sheet 1000x500, S235, 2 mm.
 */
class NcFixture
{
    public static function amada(): string
    {
        return self::crlf(<<<'NC'
(MC/FOL-3015AJ)
(WK/    2.00T 1000.00X 500.00)
(PR/DEMO)
(MA/S2352.00 )
M102 (C-SPC2.0-L2)
G92X1070.Y550.
G121L2A4X1000.Y500.I300.J2700.Q750.D50.W0Z50.S1
G90
GOTO1
N1G98X10.Y10.I0.J0.P0K0
U1
N1
E4
G00G41X-2.Y0.
M103
G01X0.
G01X100.
G01Y50.
G01X0.
G01Y0.
M104
G00G40
G00G41X40.Y25.
M103
G03X40.Y25.I10.J0.
M104
G00G40
V1
W1
N2G98X0.Y0.I0.J0.P0K0
N3G98X250.Y10.I0.J0.P0K0
U2
N2
E4
G00G41X0.Y-2.
M103
G01Y0.
G01Y100.
G01X-50.
G01Y0.
G01X0.
M104
G00G40
G00G41X-25.Y40.
M103
G03X-25.Y40.I0.J10.
M104
G00G40
V2
W2
N4G98X0.Y0.I0.J0.P0K0
N5G98X400.Y10.I0.J0.P0K0
U3
N3
E4
G00G41X-2.Y0.
M103
G01X0.
G01X30.
G01Y30.
G01X0.
G01Y0.
M104
G00G40
V3
W3
M101
G50
NC);
    }

    public static function mazak(): string
    {
        return self::crlf(<<<'NC'
%
O0001
(DEMO)
(Material : S235)
(Thickness : 2)
(Sheet Size : 1000X500)
(Quantity : 3)
M622J1.(FE37-N2)
G90G54
G53Z0.
//M98P9911
M98P99992
GOTO#101
N1G52X10.Y10.
M98P0101
#101=#101+1
G52X0.Y0.
N2G52X200.Y10.
M98P0101
#101=#101+1
G52X0.Y0.
N3G52X400.Y10.
M98P0102
#101=#101+1
G52X0.Y0.
N4G00X0.Y480.
G604S1
G601
G602
G01X1000.
G605E0.R1.
M30
O0101
(DEMO,2)
(Partname: Bracket)
GOTO#102
N1
M98P58
G00X-2.Y0.
G600S4
G601
G41D64
G09G01X0.
G602
G01X100.
G01Y50.
G01X0.
G01Y0.
G605E0.R1.
#102=#102+1
N2G00X40.Y25.
G601
G602
G03I10.J0.
G605E1.R0.
#102=1
M99
O0102
(DEMO,3)
(Partname: Plate)
G00X-2.Y0.
G601
G09G01X0.
G602
G01X30.
G01Y30.
G01X0.
G01Y0.
G605E0.R1.
M99
%
NC);
    }

    public static function trumpf(): string
    {
        return self::crlf(<<<'LST'
BD
SET_METRIC
C
BEGIN_EINRICHTEPLAN_INFO
C
ZA,MM,5
MM,AT,1,  10, 1,1,,'Machine'                             ,,'',T
MM,AT,1,  90, 1,1,,'Job name'                            ,,'',T
MM,AT,1, 100, 1,1,,'Number of program runs'              ,,'',Z
MM,AT,1, 130, 1,1,,'Material-ID'                         ,,'',T
MM,AT,1, 150, 1,1,,'Machine time'                     ,,'min',Z
C
ZA,DA,1
DA,'L76','DEMO',2,
* 'S235-2',4.5
C
ENDE_EINRICHTEPLAN_INFO
C
BEGIN_SHEET_TECH
C
ZA,MM,5
MM,AT,1,  10, 1,1,,'Table identifier'                    ,,'',T
MM,AT,1,  20, 1,1,,'Sheet dimension X'                 ,,'mm',Z
MM,AT,1,  30, 1,1,,'Sheet dimension Y'                 ,,'mm',Z
MM,AT,1,  40, 1,1,,'Sheet dimension Z'                 ,,'mm',Z
MM,AT,1, 240, 1,1,,'Material Identification'             ,,'',T
C
ZA,DA,1
DA,'SHT-1',1000.00,500.00,2.00,'S235-2'
C
ENDE_SHEET_TECH
C
BEGIN_PARTS_IN_PROGRAM
C
ZA,MM,4
MM,AT,1,  10,1,1,,'Main program name'                    ,,'',T
MM,AT,1,  30,1,1,,'Part ID number'                       ,,'',T
MM,AT,1, 130,1,1,,'Dimension X'                        ,,'mm',Z
MM,AT,1, 140,1,1,,'Dimension Y'                        ,,'mm',Z
C
ZA,DA,3
DA,'DEMO','Bracket',100.00,50.00
DA,'DEMO','Plate',30.00,30.00
DA,'DEMO','@GRID_1',1000.00,500.00
C
ENDE_PARTS_IN_PROGRAM
C
BEGIN_PARTS_IN_PROGRAM_POS
C
ZA,MM,3
MM,AT,1,  10,1,1,,'Serial number, machined part'         ,,'',Z
MM,AT,1,  20,1,1,,'Main program name'                    ,,'',T
MM,AT,1,  30,1,1,,'Part ID number'                       ,,'',T
C
ZA,DA,3
DA,1,'DEMO','Bracket'
DA,2,'DEMO','Bracket'
DA,3,'DEMO','Plate'
C
ENDE_PARTS_IN_PROGRAM_POS
C
BEGIN_PROGRAMM
C
ZA,MM,4
MM,AT,1,  10, 1,1,,'Program number'                      ,,'',T
MM,AT,1,  20, 1,1,,'Program type'                        ,,'',T
MM,AT,1,  30, 1,1,,'Comment'                             ,,'',T
MM,AT,1,  40, 1,1,,'Processing time'                  ,,'min',Z
C
ZA,DA,4
DA,'SP1_DEMO','UP',,
START_TEXT
N10MSG("SUBROUTINE NUMBER, SP1_DEMO")
N20G91
N30G01X-2.
N40TC_LASER_ON(1,"ST020",10,100)
N50G01X2.
N60G01X100.
N70G01Y50.
N80G01X-100.
N90G01Y-50.
N100TC_LASER_OFF(4)
N110G01X40.Y25.
N120TC_LASER_ON(1,"ST020",10,100)
N130G03I10.J0.
N140TC_LASER_OFF(1)
N150G01
N160G90
N170M17
STOP_TEXT
DA,'SP2_DEMO','UP',,
START_TEXT
N10G91
N20TC_LASER_ON(1,"ST020",10,100)
N30G01Y100.
N40G01X-50.
N50G01Y-100.
N60G01X50.
N70TC_LASER_OFF(4)
N80G01X-25.Y40.
N90TC_LASER_ON(1,"ST020",10,100)
N100G03I0.J10.
N110TC_LASER_OFF(1)
N120G90
N130M17
STOP_TEXT
DA,'SP3_DEMO','UP',,
START_TEXT
N10G91
N20TC_LASER_ON(1,"ST020",10,100)
N30G01X30.
N40G01Y30.
N50G01X-30.
N60G01Y-30.
N70TC_LASER_OFF(1)
N80G90
N90M17
STOP_TEXT
DA,'DEMO','HP','',
START_TEXT
N10MSG("MAIN PROGRAM NUMBER,DEMO" )
N20G71
N30TC_SHEET_TECH("SHT-1")
N40;(PART NUMBER: BRACKET, CONSECUTIVE NUMBER: 1)
N50G00X12.Y10.
N60SP1_DEMO
N70TC_PART_END(1)
N80;(PART NUMBER: BRACKET, CONSECUTIVE NUMBER: 2)
N90G00X250.Y10.
N100SP2_DEMO
N110TC_PART_END(2)
N120;(PART NUMBER: PLATE, CONSECUTIVE NUMBER: 1)
N130G00X400.Y10.
N140SP3_DEMO
N150TC_PART_END(3)
N160M30
STOP_TEXT
ENDE_PROGRAMM
ED
LST);
    }

    public static function iso(): string
    {
        return self::crlf(<<<'NC'
G21
G91
F1220
G40
G0X10.Y10.
G41
M07
G1X100.
G1Y50.
G1X-100.
G1Y-50.
M08
G40
G0X30.Y15.
G41
M07
G3X0.Y0.I10.J0.
M08
G40
G0X210.Y-15.
G41
M07
G1Y100.
G1X-50.
G1Y-100.
G1X50.
M08
G40
G0X-25.Y40.
G41
M07
G3X0.Y0.I0.J10.
M08
G40
G0X175.Y-40.
M07
G1X30.
G1Y30.
G1X-30.
G1Y-30.
M08
G90
G21
G0X1000.Y500.
M2
NC);
    }

    /** A milling program: spindle, tool change, depth. Not a sheet cut. */
    public static function milling(): string
    {
        return self::crlf(<<<'NC'
%
O1000
T1M06
S3000M03
G90G54G00X0.Y0.
G43H1Z5.
M08
G01Z-2.F200
G01X50.
G01Y50.
M09
M30
%
NC);
    }

    private static function crlf(string $text): string
    {
        return str_replace("\n", "\r\n", $text) . "\r\n";
    }
}
