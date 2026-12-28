<?php

// Labels written to the database by the seeders (Database\Seeders\Concerns\SeedLocale).
// Keys are codes, identical in every language. Written once: switching the interface
// language afterwards does not translate them.
return [
    'units' => [
        'KG'   => 'Kilogram',
        'MM'   => 'Millimetre',
        'UNIT' => 'Unit',
        'ML'   => 'Linear metre',
    ],

    // Work centres (MethodsServicesTableSeeder, QuoteTemplatesSeeder).
    'services' => [
        'MAT'   => 'Sheet metal material',
        'PROF'  => 'Sections / tubes material',
        'BLOC'  => 'Bar / block material',
        'PUR'   => 'Supplies / standard parts',
        'COMPO' => 'Components',
        'CAO'   => 'Design office / CAD-CAM',
        'LAS'   => 'Laser cutting',
        'BEND'  => 'Bending',
        'ROUL'  => 'Rolling',
        'SCIE'  => 'Sawing / cutting to length',
        'WELD'  => 'Welding',
        'EBAV'  => 'Deburring / finishing',
        'ASSY'  => 'Assembly / fitting',
        'TOUR'  => 'CNC turning',
        'FRAI'  => '3-axis CNC milling',
        'FR5X'  => '5-axis milling',
        'EDM'   => 'Sinker EDM',
        'EDMF'  => 'Wire EDM',
        'RECT'  => 'Grinding',
        'POLI'  => 'Polishing',
        'CTRL'  => 'Inspection / metrology',
        'POSE'  => 'On-site installation',
        'PAINT' => 'Powder coating / painting',
        'GALVA' => 'Hot-dip galvanising',
        'TTH'   => 'Heat treatment',
        'TSURF' => 'Surface treatment',
    ],

    'sections' => [
        'ADM'       => 'Administrative staff',
        'WELDWORK'  => 'Welding workshop',
        'BENDWORK'  => 'Bending workshop',
        'LASERWORK' => 'Laser workshop',
    ],

    'families' => [
        'VIS' => 'Screws',
        'TOL' => 'Sheet metal',
        'BAR' => 'Bar',
        'RAC' => 'Fitting',
        'TUB' => 'Tube',
        'PRO' => 'Profile',
        'PLA' => 'Plate',
        'CAB' => 'Cable',
        'ROU' => 'Bearing',
        'RES' => 'Spring',
    ],

    // [label, comment]
    'resources' => [
        'LASER_TRUMP'     => ['Laser Trumpf', 'Laser machine'],
        'CNC_MAZAK'       => ['CNC Mazak', 'CNC machining centre'],
        'IMPRESSION_3D'   => ['3D printing', '3D printer'],
        'MIG_WELDING'     => ['MIG welding station', 'MIG welding station'],
        'PRESS'           => ['Hydraulic press', 'Forming press'],
        'PLASMA_CUT'      => ['Plasma cutting', 'Plasma cutting'],
        'PAINT_BOOTH'     => ['Paint booth', 'Industrial paint booth'],
        'SAND_BLAST'      => ['Sandblasting', 'Sandblasting machine'],
        'WATER_JET'       => ['Water jet cutting', 'Water jet cutting'],
        'BENDING_MACHINE' => ['Press brake', 'Press brake'],
    ],

    'shift_patterns' => [
        'JOURNEE' => ['Day shift (08:00-18:00)', 'Historical hours: one continuous slot, Monday to Friday.'],
        '1X8'     => ['1 shift', 'One shift: 06:00-14:00.'],
        '2X8'     => ['2 shifts', 'Two shifts: 06:00-14:00 and 14:00-22:00.'],
        '3X8'     => ['3 shifts', 'Three shifts, the night shift crossing midnight: 22:00-06:00.'],
    ],
    'shift_slots' => [
        'day'       => 'Day',
        'morning'   => 'Morning',
        'afternoon' => 'Afternoon',
        'night'     => 'Night',
    ],

    'leave_types' => [
        'CP'   => 'Paid leave',
        'RTT'  => 'Reduced working time (RTT)',
        'REC'  => 'Time off in lieu',
        'MAL'  => 'Sick leave',
        'FAM'  => 'Family event',
        'FORM' => 'Training',
        'SS'   => 'Unpaid leave',
    ],

    'affair_categories' => [
        'DEBIT'   => 'Flow measurement',
        'PYRO'    => 'Pyrometry',
        'ACCESS'  => 'Accessory',
        'MECA'    => 'Mechanical',
        'SPECIAL' => 'Special project',
    ],

    // Accounting allocations (AllocationSeeder), by type then rate.
    'allocations' => [
        'sale_0'      => 'VAT-exempt sale',
        'purchase_0'  => 'VAT-exempt purchase',
        'sale_5'      => 'Reduced-rate sale (5%)',
        'purchase_5'  => 'Reduced-rate purchase (5%)',
        'sale_10'     => 'Intermediate-rate sale (10%)',
        'purchase_10' => 'Intermediate-rate purchase (10%)',
        'sale_20'     => 'Standard-rate sale (20%)',
        'purchase_20' => 'Standard-rate purchase (20%)',
        'purchase_stock_0'  => 'VAT-exempt purchase (stock)',
        'purchase_stock_5'  => 'Reduced-rate purchase (stock) (5%)',
        'purchase_stock_10' => 'Intermediate-rate purchase (stock) (10%)',
        'purchase_stock_20' => 'Standard-rate purchase (stock) (20%)',
        'sale_for'           => 'Sale — :vat',
        'purchase_for'       => 'Purchase — :vat',
        'purchase_stock_for' => 'Purchase (stock) — :vat',
    ],

    'vat_regimes' => [
        'FR'        => 'France (VAT registered)',
        'FRANCHISE' => 'Exemption certificate (art. 275 CGI)',
        'UE'        => 'European Union (B2B)',
        'EXPORT'    => 'Export outside the EU',
        'AUTOLIQ'   => 'Reverse charge',
    ],

    'vat_natures' => [
        'fabrication'    => 'Manufacturing (material + machining, goods)',
        'prestation'     => 'Service (work on customer material)',
        'port'           => 'Carriage / shipping costs',
        'acompte'        => 'Down payment',
        'matiere'        => 'Material',
        'marchandise'    => 'Goods for resale',
        'sous_traitance' => 'Subcontracting',
        'frais'          => 'Expenses / one-off service',
        'immobilisation' => 'Fixed asset',
    ],

    // VAT codes of the matrix (VatMatrixSeeder): [label, legal mention].
    'vat_codes' => [
        'TVA20'    => ['VAT 20%', null],
        'TVA0-UE'  => ['Intra-community supply (0%)', 'VAT exemption, article 262 ter I of the French General Tax Code'],
        'TVA0-EXP' => ['Export outside the EU (0%)', 'VAT exemption, article 262 I of the French General Tax Code'],
        'TVA0-AL'  => ['Reverse charge (0%)', 'Reverse charge'],
        'TVA0-275' => ['Exemption certificate, art. 275 (0%)', 'VAT-free purchases, article 275 of the French General Tax Code'],
    ],
];
