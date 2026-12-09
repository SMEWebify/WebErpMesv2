<?php

// Quote templates (QuoteTemplatesSeeder), in English. Same structure and same figures
// in every language: database/seeders/data/quote-templates.{locale}.php
//
// Article line: code, label, qty, unit ('ML' optional), details (quote_line_details),
// bom = [[work centre, label, cost per part]], ops = [[work centre, label, setup h, unit time h]]
// or [[work centre, label, cost per part]] (subcontracting). Layout line: type + label.
return [
    // Laser subcontracting
    [
        'label'   => 'Laser subcontracting – S235 steel cutting',
        'comment' => "Ex-works price, material supplied by us.\nCutting tolerances to ISO 9013 class 2. DXF or STEP files to be provided.",
        'lines'   => [
            ['type' => 'section', 'label' => 'Laser cutting, S235JR steel'],
            [
                'code' => 'LAS-PLAT-10', 'label' => 'Base plate 200 × 200 thk. 10 – 4 holes Ø18', 'qty' => 50,
                'details' => ['material' => 'S235JR', 'thickness' => 10, 'x_size' => 200, 'y_size' => 200, 'weight' => 3.1, 'finishing' => 'As cut, deburred'],
                'bom' => [['MAT', 'S235JR sheet thk. 10 (≈ 3.4 kg per part, scrap included)', 4.10]],
                'ops' => [['LAS', 'Laser cutting', 0.25, 0.03], ['EBAV', 'Deburring', 0, 0.02]],
            ],
            [
                'code' => 'LAS-GOUS-8', 'label' => 'Triangular gusset 150 × 150 thk. 8', 'qty' => 100,
                'details' => ['material' => 'S235JR', 'thickness' => 8, 'x_size' => 150, 'y_size' => 150, 'weight' => 0.7, 'finishing' => 'As cut, deburred'],
                'bom' => [['MAT', 'S235JR sheet thk. 8 (≈ 0.9 kg per part)', 1.30]],
                'ops' => [['LAS', 'Laser cutting', 0.15, 0.012], ['EBAV', 'Deburring', 0, 0.01]],
            ],
            [
                'code' => 'LAS-FLAS-3', 'label' => 'Perforated flange Ø300 thk. 3', 'qty' => 30,
                'details' => ['material' => 'S235JR', 'thickness' => 3, 'diameter' => 300, 'weight' => 1.2, 'finishing' => 'As cut, deburred'],
                'bom' => [['MAT', 'S235JR sheet thk. 3 (≈ 2.2 kg per part)', 2.20]],
                'ops' => [['LAS', 'Laser cutting', 0.2, 0.05], ['EBAV', 'Deburring', 0, 0.02]],
            ],
            ['type' => 'subtotal', 'label' => 'Cutting subtotal'],
            ['type' => 'text', 'label' => 'Lead time: 5 working days after receipt of the order and the files.'],
        ],
    ],
    [
        'label'   => 'Laser subcontracting – 304L stainless cutting and bending',
        'comment' => "Stainless steel delivered with protective film on the visible face.\nBending radii according to standard tooling; dimensioned drawings to be provided.",
        'lines'   => [
            [
                'code' => 'LP-CAPOT-15', 'label' => '304L stainless cover thk. 1.5 – 4 bends', 'qty' => 20,
                'details' => ['material' => '304L', 'thickness' => 1.5, 'x_size' => 600, 'y_size' => 400, 'bend_count' => 4, 'weight' => 3.4, 'finishing' => 'Grain 240 brushed on visible face'],
                'bom' => [['MAT', '304L stainless sheet thk. 1.5 (≈ 3.8 kg per part)', 9.50]],
                'ops' => [['LAS', 'Laser cutting', 0.25, 0.06], ['BEND', 'Bending, 4 bends', 0.5, 0.08], ['EBAV', 'Deburring and brushing', 0, 0.10]],
            ],
            [
                'code' => 'LP-EQUE-3', 'label' => 'Stainless mounting bracket thk. 3 – 1 bend', 'qty' => 200,
                'details' => ['material' => '304L', 'thickness' => 3, 'x_size' => 80, 'y_size' => 60, 'bend_count' => 1, 'weight' => 0.2, 'finishing' => 'Deburred'],
                'bom' => [['MAT', '304L stainless sheet thk. 3', 0.85]],
                'ops' => [['LAS', 'Laser cutting', 0.15, 0.01], ['BEND', 'Bending, 1 bend', 0.3, 0.008], ['EBAV', 'Deburring', 0, 0.005]],
            ],
            [
                'code' => 'LP-TABL-2', 'label' => 'Bent stainless shelf thk. 2 – 3 bends', 'qty' => 10,
                'details' => ['material' => '304L', 'thickness' => 2, 'x_size' => 1200, 'y_size' => 400, 'bend_count' => 3, 'weight' => 8.5, 'finishing' => 'Grain 240 brushed on visible face'],
                'bom' => [['MAT', '304L stainless sheet thk. 2 (≈ 9 kg per part)', 18.00]],
                'ops' => [['LAS', 'Laser cutting', 0.2, 0.08], ['BEND', 'Bending, 3 bends', 0.4, 0.12], ['EBAV', 'Deburring and brushing', 0, 0.15]],
            ],
            ['type' => 'text', 'label' => 'Bending tolerances ± 0.5 mm, angles ± 1°.'],
        ],
    ],
    [
        'label'   => 'Laser subcontracting – powder-coated aluminium sheet metal kit',
        'comment' => "Polyester powder coating subcontracted, RAL colour of your choice, satin finish.\nAllow 5 additional working days for powder coating.",
        'lines'   => [
            ['type' => 'section', 'label' => 'Powder-coated 5754 aluminium parts'],
            [
                'code' => 'ALU-PANN-2', 'label' => '5754 aluminium front panel thk. 2 – 2 bends', 'qty' => 50,
                'details' => ['material' => 'AlMg3 5754', 'thickness' => 2, 'x_size' => 500, 'y_size' => 300, 'bend_count' => 2, 'weight' => 0.9, 'finishing' => 'Powder coated RAL 7016'],
                'bom' => [['MAT', '5754 aluminium sheet thk. 2', 6.80]],
                'ops' => [['LAS', 'Laser cutting', 0.25, 0.05], ['BEND', 'Bending, 2 bends', 0.4, 0.04], ['EBAV', 'Deburring', 0, 0.03], ['PAINT', 'Powder coating RAL 7016 (subcontracted)', 4.50]],
            ],
            [
                'code' => 'ALU-SUPP-3', 'label' => 'Aluminium support thk. 3 – 2 bends', 'qty' => 50,
                'details' => ['material' => 'AlMg3 5754', 'thickness' => 3, 'x_size' => 150, 'y_size' => 100, 'bend_count' => 2, 'weight' => 0.15, 'finishing' => 'Powder coated RAL 7016'],
                'bom' => [['MAT', '5754 aluminium sheet thk. 3', 1.90]],
                'ops' => [['LAS', 'Laser cutting', 0.15, 0.02], ['BEND', 'Bending, 2 bends', 0.3, 0.02], ['PAINT', 'Powder coating RAL 7016 (subcontracted)', 1.80]],
            ],
            [
                'code' => 'ALU-COUV-15', 'label' => 'Aluminium lid thk. 1.5 – 4 bends', 'qty' => 50,
                'details' => ['material' => 'AlMg3 5754', 'thickness' => 1.5, 'x_size' => 400, 'y_size' => 300, 'bend_count' => 4, 'weight' => 0.5, 'finishing' => 'Powder coated RAL 7016'],
                'bom' => [['MAT', '5754 aluminium sheet thk. 1.5', 3.20]],
                'ops' => [['LAS', 'Laser cutting', 0.2, 0.03], ['BEND', 'Bending, 4 bends', 0.4, 0.06], ['PAINT', 'Powder coating RAL 7016 (subcontracted)', 3.20]],
            ],
            ['type' => 'subtotal', 'label' => 'Kit subtotal'],
        ],
    ],

    // Boilermaking
    [
        'label'   => 'Boilermaking – 1,000 L 304L stainless tank',
        'comment' => "Tank not subject to the PED (atmospheric pressure).\nDesign calculation and CE marking not included.",
        'lines'   => [
            ['type' => 'section', 'label' => 'Tank fabrication'],
            [
                'code' => 'CUV-1000-304L', 'label' => 'Vertical 304L stainless tank 1,000 L – Ø1,000 × H1,400, torispherical head, DN50 / DN80 nozzles', 'qty' => 1,
                'details' => ['material' => '304L', 'thickness' => 3, 'diameter' => 1000, 'z_size' => 1400, 'weight' => 185, 'finishing' => 'Pickled and passivated, brushed welds',
                    'internal_comment' => 'Adapt nozzles and legs to the customer specification.'],
                'bom' => [
                    ['MAT', '304L stainless sheets thk. 3 (shell, roof)', 980],
                    ['PUR', 'Torispherical heads Ø1,000 thk. 3', 620],
                    ['PUR', 'Nozzles, DN50 / DN80 flanges, adjustable legs', 380],
                ],
                'ops' => [
                    ['CAO', 'Fabrication drawing and flat patterns', 3, 0],
                    ['LAS', 'Cutting of flat patterns', 0.5, 1.5],
                    ['ROUL', 'Shell rolling', 0.5, 2],
                    ['WELD', 'TIG welding of shell and heads', 1, 14],
                    ['WELD', 'Fitting and welding of nozzles', 0, 5],
                    ['CTRL', 'Hydrostatic test and dye penetrant inspection', 1, 3],
                    ['TSURF', 'Pickling and passivation (subcontracted)', 450],
                ],
            ],
            ['type' => 'text', 'label' => 'Delivered with hydrostatic test report and 3.1 material certificates.'],
        ],
    ],
    [
        'label'   => 'Boilermaking – S235 steel hopper with frame',
        'comment' => 'Hot-dip galvanised assembly. Transport and on-site lifting not included.',
        'lines'   => [
            [
                'code' => 'TREM-1500', 'label' => 'Pyramid hopper S235 thk. 5 – 1,500 × 1,500, outlet 300 × 300', 'qty' => 1,
                'details' => ['material' => 'S235JR', 'thickness' => 5, 'x_size' => 1500, 'y_size' => 1500, 'z_size' => 1200, 'weight' => 260, 'finishing' => 'Hot-dip galvanised'],
                'bom' => [['MAT', 'S235JR sheet thk. 5 (≈ 300 kg)', 420]],
                'ops' => [
                    ['CAO', 'Drawing and flat patterns', 2, 0],
                    ['LAS', 'Panel cutting', 0.5, 1],
                    ['BEND', 'Bending of panels and flanges', 0.5, 1.5],
                    ['WELD', 'Assembly and MAG welding', 1, 10],
                    ['EBAV', 'Grinding and finishing', 0, 2],
                ],
            ],
            [
                'code' => 'TREM-CHAS', 'label' => 'Support frame in HEA 120 sections', 'qty' => 1,
                'details' => ['material' => 'S235JR', 'weight' => 140, 'finishing' => 'Hot-dip galvanised'],
                'bom' => [['PROF', 'HEA 120 sections and angles', 290]],
                'ops' => [['SCIE', 'Cutting sections to length', 0.5, 1.5], ['WELD', 'MAG welding', 0.5, 8]],
            ],
            [
                'code' => 'TREM-GALVA', 'label' => 'Hot-dip galvanising of the assembly (≈ 400 kg)', 'qty' => 1,
                'ops' => [['GALVA', 'Hot-dip galvanising (subcontracted)', 380]],
            ],
        ],
    ],
    [
        'label'   => 'Boilermaking – machined S355 welded frame',
        'comment' => 'Frame stress-relieved before machining. Dimensional inspection report supplied.',
        'lines'   => [
            [
                'code' => 'BATI-2000', 'label' => 'S355 welded frame – 2,000 × 800 × 900, machined bearing faces', 'qty' => 1,
                'details' => ['material' => 'S355J2', 'x_size' => 2000, 'y_size' => 800, 'z_size' => 900, 'weight' => 420, 'finishing' => 'Primer + RAL 7035 topcoat'],
                'bom' => [
                    ['PROF', 'S355 square tubes and sections', 450],
                    ['MAT', 'S355 sheets thk. 15 / 20 (plates)', 310],
                ],
                'ops' => [
                    ['CAO', 'Welding and machining drawings', 4, 0],
                    ['SCIE', 'Cutting sections to length', 0.5, 2],
                    ['LAS', 'Plate cutting', 0.5, 1],
                    ['WELD', 'Assembly and MAG welding', 1, 16],
                    ['TTH', 'Stress relieving (subcontracted)', 350],
                    ['FRAI', 'Machining of bearing faces and tapping', 2, 6],
                    ['CTRL', 'Dimensional inspection', 0.5, 1.5],
                    ['PAINT', 'Primer and topcoat painting (subcontracted)', 280],
                ],
            ],
            ['type' => 'text', 'label' => 'General tolerances ISO 13920 class B / F.'],
        ],
    ],

    // Metalwork
    [
        'label'   => 'Metalwork – powder-coated steel guardrail',
        'comment' => "Guardrail compliant with NF P01-012.\nOn-site survey, site access and concrete support by the customer.",
        'lines'   => [
            ['type' => 'section', 'label' => 'Fabrication'],
            [
                'code' => 'GC-BARR', 'label' => 'Steel baluster guardrail H1,000 – 40 × 40 tube handrail, 20 × 20 balusters', 'qty' => 25, 'unit' => 'ML',
                'details' => ['material' => 'S235JR', 'z_size' => 1000, 'weight' => 12, 'finishing' => 'Powder coated, RAL of your choice'],
                'bom' => [['PROF', '40 × 40 and 20 × 20 tubes (per linear metre)', 28]],
                'ops' => [
                    ['SCIE', 'Cutting to length', 0.3, 0.25],
                    ['WELD', 'Assembly and welding', 0.5, 1.2],
                    ['EBAV', 'Weld grinding', 0, 0.3],
                    ['PAINT', 'Powder coating (subcontracted)', 18],
                ],
            ],
            [
                'code' => 'GC-PLAT', 'label' => 'Drilled mounting plate 150 × 100 thk. 10', 'qty' => 20,
                'details' => ['material' => 'S235JR', 'thickness' => 10, 'x_size' => 150, 'y_size' => 100, 'weight' => 1.2],
                'bom' => [['MAT', 'S235JR sheet thk. 10', 2.50]],
                'ops' => [['LAS', 'Laser cutting', 0.2, 0.03]],
            ],
            ['type' => 'subtotal', 'label' => 'Fabrication subtotal'],
            ['type' => 'section', 'label' => 'Installation'],
            [
                'code' => 'GC-POSE', 'label' => 'On-site installation – chemical anchoring', 'qty' => 25, 'unit' => 'ML',
                'bom' => [['PUR', 'Chemical anchor, stainless threaded rods (per linear metre)', 6]],
                'ops' => [['POSE', 'Installation (2 fitters)', 2, 0.6]],
            ],
            ['type' => 'subtotal', 'label' => 'Installation subtotal'],
        ],
    ],
    [
        'label'   => 'Metalwork – straight steel stringer staircase',
        'comment' => 'Hot-dip galvanised staircase. On-site survey included; civil works not included.',
        'lines'   => [
            [
                'code' => 'ESC-14M', 'label' => 'Straight staircase, 14 steps – UPN 200 stringers, chequer plate steps thk. 5', 'qty' => 1,
                'details' => ['material' => 'S235JR', 'x_size' => 3200, 'y_size' => 1000, 'z_size' => 2600, 'weight' => 380, 'finishing' => 'Hot-dip galvanised'],
                'bom' => [
                    ['PROF', 'UPN 200 and step angles', 520],
                    ['MAT', 'Chequer plate thk. 5 / 7 (steps)', 380],
                ],
                'ops' => [
                    ['CAO', 'Survey and shop drawing', 4, 0],
                    ['SCIE', 'Cutting stringers to length', 0.5, 2],
                    ['LAS', 'Step cutting', 0.5, 1.5],
                    ['BEND', 'Step bending', 0.5, 2],
                    ['WELD', 'Assembly and welding', 1, 14],
                    ['EBAV', 'Grinding and finishing', 0, 3],
                    ['GALVA', 'Hot-dip galvanising (subcontracted)', 420],
                ],
            ],
            [
                'code' => 'ESC-GC', 'label' => 'Raking guardrail', 'qty' => 4, 'unit' => 'ML',
                'details' => ['material' => 'S235JR', 'finishing' => 'Hot-dip galvanised'],
                'bom' => [['PROF', 'Handrail tubes and balusters (per linear metre)', 30]],
                'ops' => [['SCIE', 'Cutting to length', 0.3, 0.3], ['WELD', 'Welding', 0.5, 1.5], ['GALVA', 'Galvanising (subcontracted)', 25]],
            ],
            [
                'code' => 'ESC-POSE', 'label' => 'Installation and fixing', 'qty' => 1,
                'bom' => [['PUR', 'Anchors and fixings', 60]],
                'ops' => [['POSE', 'Installation (2 fitters)', 1, 12]],
            ],
        ],
    ],
    [
        'label'   => 'Metalwork – sliding gate and pedestrian gate',
        'comment' => "Civil works (ground beam, footings, ducts) not included.\nMotorisation as an option.",
        'lines'   => [
            [
                'code' => 'PORT-COUL', 'label' => 'Cantilever sliding gate 4,000 × 1,600 – 80 × 40 tube frame, baluster infill', 'qty' => 1,
                'details' => ['material' => 'S235JR', 'x_size' => 4000, 'z_size' => 1600, 'weight' => 210, 'finishing' => 'Galvanised + powder coated, RAL of your choice'],
                'bom' => [
                    ['PROF', '80 × 40 and 40 × 40 tubes, balusters', 640],
                    ['PUR', 'Cantilever rail kit, rollers, end stops', 780],
                ],
                'ops' => [
                    ['SCIE', 'Cutting to length', 0.5, 3],
                    ['WELD', 'Assembly and welding', 1, 16],
                    ['EBAV', 'Grinding and preparation', 0, 3],
                    ['PAINT', 'Powder coating (subcontracted)', 380],
                ],
            ],
            [
                'code' => 'PORT-PIET', 'label' => 'Pedestrian gate 1,000 × 1,600 with lock', 'qty' => 1,
                'details' => ['material' => 'S235JR', 'x_size' => 1000, 'z_size' => 1600, 'weight' => 45, 'finishing' => 'Galvanised + powder coated, RAL of your choice'],
                'bom' => [
                    ['PROF', 'Tubes and balusters', 140],
                    ['PUR', 'Lock, keep, hinges, door closer', 210],
                ],
                'ops' => [
                    ['SCIE', 'Cutting to length', 0.3, 1],
                    ['WELD', 'Assembly and welding', 0.5, 4],
                    ['EBAV', 'Grinding and preparation', 0, 1],
                    ['PAINT', 'Powder coating (subcontracted)', 110],
                ],
            ],
            ['type' => 'section', 'label' => 'Options'],
            [
                'code' => 'PORT-MOT', 'label' => '24 V motorisation with photocells, warning light and 2 remote controls', 'qty' => 1,
                'bom' => [['PUR', '24 V motor, photocells, flashing light, remote controls', 690]],
                'ops' => [['ASSY', 'Wiring and commissioning', 0, 4]],
            ],
            [
                'code' => 'PORT-POSE', 'label' => 'Installation of the gate and pedestrian gate', 'qty' => 1,
                'bom' => [['PUR', 'Fixings and anchors', 80]],
                'ops' => [['POSE', 'Installation (2 fitters)', 1, 10]],
            ],
        ],
    ],

    // Machining
    [
        'label'   => 'Machining – CNC turning series (42CrMo4)',
        'comment' => "General tolerances ISO 2768-mK.\n3.1 material certificate on request.",
        'lines'   => [
            [
                'code' => 'TOUR-AXE-40', 'label' => 'Shaft Ø40 × 180 – heat-treated 42CrMo4, shoulders and circlip groove', 'qty' => 100,
                'details' => ['material' => '42CrMo4', 'diameter' => 40, 'x_size' => 180, 'weight' => 1.8, 'finishing' => 'Quenched and tempered 30-35 HRC, Ra 1.6 on bearing surfaces'],
                'bom' => [['BLOC', '42CrMo4 bar Ø45 (cut length 185 mm)', 3.40]],
                'ops' => [
                    ['SCIE', 'Cutting to length', 0.25, 0.02],
                    ['TOUR', 'CNC turning', 1.5, 0.12],
                    ['TTH', 'Quenching and tempering 30-35 HRC (subcontracted)', 2.10],
                    ['CTRL', 'Inspection', 0.5, 0.01],
                ],
            ],
            [
                'code' => 'TOUR-BAG-60', 'label' => 'Ring Ø60 / Ø40 × 30 – 42CrMo4', 'qty' => 200,
                'details' => ['material' => '42CrMo4', 'diameter' => 60, 'x_size' => 30, 'weight' => 0.4],
                'bom' => [['BLOC', '42CrMo4 bar Ø65 (cut length 34 mm)', 1.20]],
                'ops' => [['SCIE', 'Cutting to length', 0.25, 0.01], ['TOUR', 'CNC turning', 1.5, 0.06], ['CTRL', 'Inspection', 0.25, 0.005]],
            ],
            [
                'code' => 'TOUR-ENT-30', 'label' => 'Spacer Ø30 × 15 – 316L stainless', 'qty' => 500,
                'details' => ['material' => '316L', 'diameter' => 30, 'x_size' => 15, 'weight' => 0.08],
                'bom' => [['BLOC', '316L stainless bar Ø32', 0.55]],
                'ops' => [['TOUR', 'CNC turning (bar feeder)', 1, 0.02]],
            ],
        ],
    ],
    [
        'label'   => 'Machining – anodised aluminium prismatic parts',
        'comment' => "General tolerances ISO 2768-mK. Edges broken 0.2 × 45°.\nAnodising subcontracted.",
        'lines'   => [
            [
                'code' => 'FRAI-SUPP-7075', 'label' => 'Bracket 120 × 80 × 40 – 7075 aluminium, pockets and M6 tapped holes', 'qty' => 25,
                'details' => ['material' => '7075 T651', 'x_size' => 120, 'y_size' => 80, 'z_size' => 40, 'weight' => 0.6, 'finishing' => 'Black anodised 15 µm'],
                'bom' => [['BLOC', '7075 block (cut size 125 × 85 × 45)', 11]],
                'ops' => [
                    ['SCIE', 'Cutting to length', 0.25, 0.03],
                    ['FRAI', '3-axis milling – 2 set-ups', 2, 0.45],
                    ['EBAV', 'Deburring', 0, 0.08],
                    ['TSURF', 'Black anodising 15 µm (subcontracted)', 3.80],
                    ['CTRL', 'Inspection', 0.5, 0.05],
                ],
            ],
            [
                'code' => 'FRAI-PLAQ-5083', 'label' => 'Clamping plate 200 × 150 × 20 – 5083 aluminium', 'qty' => 10,
                'details' => ['material' => '5083', 'x_size' => 200, 'y_size' => 150, 'z_size' => 20, 'weight' => 1.4, 'finishing' => 'As machined'],
                'bom' => [['BLOC', '5083 plate thk. 25', 14]],
                'ops' => [['SCIE', 'Cutting to length', 0.25, 0.05], ['FRAI', 'Facing and drilling', 1.5, 0.6], ['EBAV', 'Deburring', 0, 0.1]],
            ],
            ['type' => 'text', 'label' => 'CAM programming and tooling included.'],
        ],
    ],
    [
        'label'   => 'Machining – 5-axis prototype with inspection report',
        'comment' => 'Prototype made from a STEP 3D model. First article inspection report (AS9102) on request.',
        'lines'   => [
            ['type' => 'section', 'label' => 'Prototype'],
            [
                'code' => 'PROTO-FAO', 'label' => '5-axis CAM programming and preparation', 'qty' => 1,
                'ops' => [['CAO', 'CAM programming and simulation', 6, 0]],
            ],
            [
                'code' => 'PROTO-PIECE', 'label' => 'Prototype part – 17-4PH stainless, 5-axis machining', 'qty' => 3,
                'details' => ['material' => '17-4PH', 'x_size' => 150, 'y_size' => 90, 'z_size' => 60, 'weight' => 1.1, 'finishing' => 'H1025, Ra 0.8 on bearing surfaces'],
                'bom' => [['BLOC', '17-4PH block (cut size 160 × 100 × 70)', 65]],
                'ops' => [
                    ['SCIE', 'Cutting to length', 0.3, 0.1],
                    ['FR5X', '5-axis machining', 3, 2.5],
                    ['EBAV', 'Deburring', 0, 0.4],
                    ['TTH', 'H1025 heat treatment (subcontracted)', 40],
                    ['CTRL', 'Inspection', 1, 0.5],
                ],
            ],
            [
                'code' => 'PROTO-MMT', 'label' => 'Dimensional inspection report (CMM)', 'qty' => 1,
                'ops' => [['CTRL', 'CMM measurement and report', 0, 3]],
            ],
            ['type' => 'subtotal', 'label' => 'Prototype subtotal'],
        ],
    ],

    // Moulds
    [
        'label'   => 'Mould – single-cavity plastic injection',
        'comment' => "Plastic material for trials supplied by the customer.\nChanges requested after T0 trials invoiced separately.\nThe mould becomes the customer's property once paid in full.",
        'lines'   => [
            ['type' => 'section', 'label' => 'Single-cavity mould'],
            [
                'code' => 'MOU1-CAO', 'label' => 'Mould design and CAD (layout drawing, 3D)', 'qty' => 1,
                'ops' => [['CAO', 'Mould design', 0, 40]],
            ],
            [
                'code' => 'MOU1-CARC', 'label' => 'Standard 1.1730 mould base and standard components (ejectors, pillars, bushes)', 'qty' => 1,
                'details' => ['material' => '1.1730', 'x_size' => 296, 'y_size' => 346],
                'bom' => [
                    ['PUR', 'Standard mould base 296 × 346', 1450],
                    ['PUR', 'Standard components', 480],
                ],
                'ops' => [['FRAI', 'Mould base rework', 2, 8]],
            ],
            [
                'code' => 'MOU1-EMPR', 'label' => 'Cavity and core in hardened 1.2343 steel 48-52 HRC', 'qty' => 1,
                'details' => ['material' => '1.2343', 'finishing' => 'SPI A2 polish on visible faces'],
                'bom' => [['BLOC', '1.2343 blocks', 420]],
                'ops' => [
                    ['FR5X', 'Roughing', 2, 16],
                    ['TTH', 'Vacuum hardening 48-52 HRC (subcontracted)', 280],
                    ['FRAI', 'HSM finishing', 2, 12],
                    ['EDM', 'EDM of ribs', 2, 14],
                    ['EDMF', 'Wire cutting of inserts', 1, 4],
                    ['RECT', 'Grinding of parting surfaces', 2, 4],
                    ['POLI', 'Polishing', 0, 10],
                ],
            ],
            [
                'code' => 'MOU1-AJUS', 'label' => 'Fitting, assembly and cooling circuits', 'qty' => 1,
                'ops' => [['ASSY', 'Fitting and assembly', 0, 24]],
            ],
            [
                'code' => 'MOU1-T0', 'label' => 'T0 press trials, samples and report', 'qty' => 1,
                'ops' => [['CTRL', 'Trials and report', 0, 8]],
            ],
            ['type' => 'subtotal', 'label' => 'Mould total'],
            ['type' => 'text', 'label' => 'Warranty: 100,000 cycles excluding wear parts, subject to proper maintenance.'],
        ],
    ],
    [
        'label'   => 'Mould – 2 cavities with slides and hot runners',
        'comment' => "Lump-sum price: the detail stays internal, only the section amount is printed.\nPlastic material for trials supplied by the customer.",
        'lines'   => [
            ['type' => 'section', 'label' => '2-cavity mould with slides, hot runners', 'package' => 1],
            [
                'code' => 'MOU2-CAO', 'label' => 'Mould design and CAD', 'qty' => 1,
                'ops' => [['CAO', 'Mould design', 0, 70]],
            ],
            [
                'code' => 'MOU2-CARC', 'label' => 'Standard mould base and standard components, 2 slides', 'qty' => 1,
                'bom' => [
                    ['PUR', 'Standard mould base 396 × 446', 2600],
                    ['PUR', 'Standard components and slide guides', 1100],
                ],
                'ops' => [['FRAI', 'Mould base rework', 3, 14]],
            ],
            [
                'code' => 'MOU2-BCC', 'label' => '2-nozzle hot runner system and controller', 'qty' => 1,
                'bom' => [['PUR', '2-nozzle hot manifold and control cabinet', 3200]],
                'ops' => [['ASSY', 'Hot runner system integration', 0, 8]],
            ],
            [
                'code' => 'MOU2-EMPR', 'label' => 'Cavities and cores ×2 in hardened 1.2343 steel', 'qty' => 1,
                'details' => ['material' => '1.2343'],
                'bom' => [['BLOC', '1.2343 blocks', 780]],
                'ops' => [
                    ['FR5X', 'Roughing', 3, 30],
                    ['TTH', 'Vacuum hardening (subcontracted)', 450],
                    ['FRAI', 'HSM finishing', 3, 22],
                    ['EDM', 'EDM', 3, 28],
                    ['EDMF', 'Wire cutting', 1, 8],
                    ['RECT', 'Grinding', 2, 8],
                    ['POLI', 'Polishing', 0, 18],
                ],
            ],
            [
                'code' => 'MOU2-TIR', 'label' => 'Slides and sliders', 'qty' => 1,
                'bom' => [['BLOC', '1.2343 blocks for slides', 260]],
                'ops' => [['FRAI', 'Slide machining', 2, 16], ['RECT', 'Grinding', 1, 4]],
            ],
            [
                'code' => 'MOU2-AJUS', 'label' => 'Fitting and assembly', 'qty' => 1,
                'ops' => [['ASSY', 'Fitting and assembly', 0, 40]],
            ],
            [
                'code' => 'MOU2-ESSAI', 'label' => 'T0 and T1 trials, samples and report', 'qty' => 1,
                'ops' => [['CTRL', 'Trials and report', 0, 14]],
            ],
            ['type' => 'subtotal', 'label' => 'Mould total'],
        ],
    ],
    [
        'label'   => 'Mould – refurbishment and modification',
        'comment' => "Estimate made before dismantling: to be confirmed after assessment.\nCollection and return of the mould by the customer.",
        'lines'   => [
            [
                'code' => 'REP-EXP', 'label' => 'Mould assessment and dismantling', 'qty' => 1,
                'ops' => [['ASSY', 'Dismantling and cleaning', 0, 6], ['CTRL', 'Assessment and wear survey', 0, 2]],
            ],
            [
                'code' => 'REP-EMPR', 'label' => 'Cavity build-up welding and rework', 'qty' => 1,
                'ops' => [
                    ['TSURF', 'Laser build-up welding (subcontracted)', 350],
                    ['EDM', 'EDM rework', 2, 6],
                    ['POLI', 'Polishing', 0, 6],
                ],
            ],
            [
                'code' => 'REP-USURE', 'label' => 'Replacement of wear parts (ejectors, seals, springs)', 'qty' => 1,
                'bom' => [['PUR', 'Ejectors, O-rings, springs', 280]],
                'ops' => [['ASSY', 'Replacement', 0, 4]],
            ],
            [
                'code' => 'REP-ESSAI', 'label' => 'Reassembly, trial and validation', 'qty' => 1,
                'ops' => [['ASSY', 'Reassembly', 0, 6], ['CTRL', 'Trial and validation', 0, 4]],
            ],
        ],
    ],
];
