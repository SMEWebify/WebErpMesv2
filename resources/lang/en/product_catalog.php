<?php

return [
    'title' => 'Standard catalogues',
    'intro' => 'Sheets, tubes and fasteners from the standard catalogues (the same as Nest4Quote, with the same codes). The catalogue only proposes: tick what to create in the article base. An existing code is never changed.',

    'tabs' => ['sheet' => 'Sheets', 'tube' => 'Tubes and sections', 'article' => 'Fasteners'],

    'material'       => 'Material',
    'thicknesses'    => 'Thicknesses (mm)',
    'formats'        => 'Formats (mm)',
    'custom_format'  => 'Other format',
    'add'            => 'Add',
    'category'       => 'Category',
    'profiles'       => 'Sections',
    'articles'       => 'Articles',
    'bar_length'     => 'Bar length (mm)',
    'search'         => 'Search…',
    'all'            => 'All',
    'none'           => 'None',
    'preview'        => 'Show proposed articles',
    'loading'        => 'Loading…',

    'columns' => [
        'code' => 'Code', 'label' => 'Label', 'weight' => 'Weight (kg)',
        'price' => 'Indicative price', 'status' => 'Status',
    ],
    'status' => [
        'new'     => 'New',
        'exists'  => 'Already exists',
        'similar' => 'Similar: :code',
    ],
    'similar_hint' => 'An article with the same material and geometry exists under another code: unticked by default.',

    'family'          => 'Family',
    'family_hint'     => 'The work centre is the family\'s.',
    'family_none'     => 'No ":type" nesting family: create one in Methods → Families.',
    'unit'            => 'Unit',
    'with_prices'     => 'Use the catalogue\'s indicative purchase price',
    'with_prices_hint'=> 'Reference price, to adjust to your suppliers. Unticked: purchase price 0.',
    'create'          => 'Create :count article(s)',
    'nothing_checked' => 'No article ticked.',
    'open_products'   => 'Open the article list',

    'nest_types'       => ['sheet' => 'sheet', 'bar' => 'bar'],
    'family_nest_type' => 'Choose a ":type" nesting family: without it, nesting, offcuts and quotes do not find the article.',

    'labels' => [
        'sheet' => 'Sheet :material th. :thickness - :format',
        'tube'  => ':name :material - bar :length',
    ],
    'created' => ':created article(s) created, :skipped already existing.',
];
