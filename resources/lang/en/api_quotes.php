<?php

// Quote API (POST /api/quote, PUT /api/quote/{id}).
return [
    'empty_lines'       => 'An empty list of lines would delete every line of the quote: send replace_lines: true to confirm, or do not send lines.',
    'locked'            => 'Quote :code is :status: it can no longer be changed through the API. Handle it in the ERP (new revision or duplicate).',
    'template'          => 'A quote template cannot be changed through the API.',
    'external_conflict' => 'This quote already carries the reference :system / :external_id: it cannot be changed.',
    'external_taken'    => 'The reference :system / :external_id already points to another quote (:code).',
    'statuses'          => [3 => 'won', 4 => 'lost', 5 => 'closed', 6 => 'obsolete'],
    'idempotency_reused' => 'This Idempotency-Key was already used for another request: choose a new one.',
    'idempotency_busy'   => 'A request with this Idempotency-Key is already in progress: retry in a moment.',
    // Material article of a bill of materials line (never blocking: line kept without article).
    'component_code_unknown' => '":label": unknown article :code, line saved without article.',
    'product_code_unknown'   => '":label": unknown article :code, quote line saved without article.',
    'component_not_found'    => '":label": no :material sheet article, thickness :thickness, format :format; line saved without article.',
    'component_ambiguous'    => '":label": several :material sheet articles, thickness :thickness, format :format (:codes); line saved without article.',
    // Multi-level sub-assembly without identity: no catalog article (child_id / child_code),
    // no label, no own code. The row is skipped at import (otherwise it would be blank).
    'sub_assembly_without_identity' => 'Sub-assembly #:ordre skipped: no catalog article, no code, no label.',
];
