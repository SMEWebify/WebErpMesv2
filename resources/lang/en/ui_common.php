<?php

// Textes des briques React partagées (DataTable, Pagination, dépôt CAO), posés par le gabarit dans <meta name="ui-common"> (lib/i18n.js, commonText).
return [
    'show_column' => 'Show the column again',
    'hide_column' => 'Hide the column',
    'date_from' => 'From',
    'date_to' => 'To',
    'results' => 'results',
    'result' => 'result',
    'cad_no_file' => 'No recognised file (:formats).',
    'cad_import_error' => 'Error during import.',
    'cad_network_error' => 'Network error while uploading.',
    'cad_importing' => 'Importing…',
    'cad_drop' => 'Drop',
    'cad_help' => 'The dropped drawing is attached to the line in the document manager (except .sym, .drg, .bvc and .lxds, fully read on import). A .geo also produces an SVG usable for nesting. A RADAN nest (.drg) creates one line per part, quantity = parts per sheet × number of sheets. A BySoft job (.bvc) creates one line per part with its outline as SVG, quantity = job quantity. A CypCut project (.lxds) does the same, quantity = quantity asked in the project. A machine cutting program (TRUMPF .lst, Mazak, Amada or ISO plasma .nc / .cnc) creates one line per part of the sheet, the program filed on each line in the CAM role, quantity = parts on the sheet × program runs; Amada and ISO plasma programs name no part (numbered lines, two mirrored parts give a single line). A .pdf drawing is read by AI (Integrations → AI): check the title block on the created line.',
    'cad_drop_help' => 'files here to create the lines automatically  — or click to select',
];
