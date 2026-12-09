<?php

return [
    // Print layouts (App\Services\Documents\PdfLayoutRegistry)
    'short'     => 'Short',
    'long'      => 'Detailed',
    'technical' => 'Technical (no prices)',

    // Print menu
    'menu_layout'   => 'Print layout',
    'menu_language' => 'Document language',
    'menu_print'    => 'PDF',

    // Layout content
    'technical_subtitle'          => 'Technical document',
    'designation'                 => 'Designation',
    'requirements'                => 'Requirements',
    'line_amount'                 => 'Amount excl. VAT',
    'estimate_options'            => 'Options and variants',
    'estimate_insurance'          => 'Insurance and liability',
    'estimate_revision_clause'    => 'Price revision clause',
    'estimate_warranty_clause'    => 'Warranty clause',
    'estimate_presentation'       => 'Presentation',
    'estimate_cost_not_included'  => 'not included in the total',

    // Purchase orders: delivery to us (default) or directly to the customer
    'purchase_delivery_factory'  => 'Delivery to us',
    'purchase_direct_delivery'   => 'Direct delivery to customer',
    'delivery_address'           => 'Delivery address',
    'direct_delivery_title'      => 'Direct delivery to our customer',
    'direct_delivery_orders'     => 'Customer order',
    'direct_delivery_ambiguous'  => 'Several customer addresses on this order: address to be confirmed',
    'direct_delivery_missing'    => 'No customer order linked: address to be confirmed',
];
