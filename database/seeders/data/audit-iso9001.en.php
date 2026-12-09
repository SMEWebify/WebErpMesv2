<?php

// ISO 9001 audit checklist and default processes (AuditIso9001Seeder), in English.
// Same structure in every language: database/seeders/data/audit-iso9001.{locale}.php
return [
    'checklists' => [
        [
            'title'      => 'Context of the organization',
            'iso_clause' => '4',
            'items' => [
                ['question' => 'Has the organization determined the internal and external issues relevant to its strategic direction and its QMS?', 'iso_clause' => '4.1'],
                ['question' => 'Are the relevant interested parties identified? Are their requirements determined and monitored?', 'iso_clause' => '4.2'],
                ['question' => 'Is the scope of the QMS documented and available?', 'iso_clause' => '4.3'],
                ['question' => 'Are the processes needed for the QMS determined, with their interactions and sequence established?', 'iso_clause' => '4.4'],
                ['question' => 'Are process performance indicators defined and measured?', 'iso_clause' => '4.4'],
            ],
        ],
        [
            'title'      => 'Leadership and commitment',
            'iso_clause' => '5',
            'items' => [
                ['question' => 'Does top management demonstrate leadership and commitment to the QMS (reviews, resources, policy)?', 'iso_clause' => '5.1'],
                ['question' => 'Is the quality policy documented, communicated and understood by staff?', 'iso_clause' => '5.2'],
                ['question' => 'Are roles, responsibilities and authorities defined, assigned and communicated within the organization?', 'iso_clause' => '5.3'],
                ['question' => 'Does top management promote customer focus (satisfaction, risks, conformity)?', 'iso_clause' => '5.1.2'],
            ],
        ],
        [
            'title'      => 'Planning',
            'iso_clause' => '6',
            'items' => [
                ['question' => 'Have risks and opportunities been determined and actions planned to address them?', 'iso_clause' => '6.1'],
                ['question' => 'Are measurable quality objectives established and deployed at relevant functions and levels?', 'iso_clause' => '6.2'],
                ['question' => 'Are the action plans to achieve the quality objectives documented (who, what, when, how, resources)?', 'iso_clause' => '6.2.2'],
                ['question' => 'Is the planning of changes to the QMS controlled (consequences, integrity, resources)?', 'iso_clause' => '6.3'],
            ],
        ],
        [
            'title'      => 'Support and resources',
            'iso_clause' => '7',
            'items' => [
                ['question' => 'Are the people needed for the QMS available and competent?', 'iso_clause' => '7.1.2'],
                ['question' => 'Is the infrastructure needed to deliver the products/services maintained?', 'iso_clause' => '7.1.3'],
                ['question' => 'Is the work environment controlled (human and physical factors)?', 'iso_clause' => '7.1.4'],
                ['question' => 'Are monitoring and measuring resources suitable? Is calibration/verification carried out?', 'iso_clause' => '7.1.5'],
                ['question' => 'Are the competences required for positions affecting quality defined and verified?', 'iso_clause' => '7.2'],
                ['question' => 'Are staff aware of the quality policy, the objectives and their contribution to the QMS?', 'iso_clause' => '7.3'],
                ['question' => 'Is internal and external communication relevant to the QMS controlled?', 'iso_clause' => '7.4'],
                ['question' => 'Is the documented information required by the standard and deemed necessary created, up to date and controlled?', 'iso_clause' => '7.5'],
                ['question' => 'Is documented information of external origin controlled (identification, distribution)?', 'iso_clause' => '7.5.3'],
            ],
        ],
        [
            'title'      => 'Operation',
            'iso_clause' => '8',
            'items' => [
                ['question' => 'Are operational planning and control defined for the products/services (criteria, resources, control)?', 'iso_clause' => '8.1'],
                ['question' => 'Are the requirements for products and services determined (statutory, customer, implied)?', 'iso_clause' => '8.2.2'],
                ['question' => 'Is the review of the requirements for products/services carried out before commitment (offer, contract)?', 'iso_clause' => '8.2.3'],
                ['question' => 'Is customer communication controlled (information, quotations, complaints, returns)?', 'iso_clause' => '8.2.1'],
                ['question' => 'Is design and development planned and controlled (if applicable)?', 'iso_clause' => '8.3'],
                ['question' => 'Are external providers evaluated, selected and their performance monitored?', 'iso_clause' => '8.4'],
                ['question' => 'Is production/service provision carried out under controlled conditions (procedures, equipment, monitoring)?', 'iso_clause' => '8.5.1'],
                ['question' => 'Are product identification and traceability ensured throughout production?', 'iso_clause' => '8.5.2'],
                ['question' => 'Is property belonging to customers/external providers identified, protected and safeguarded?', 'iso_clause' => '8.5.3'],
                ['question' => 'Is the preservation of outputs ensured (handling, storage, packaging, transport)?', 'iso_clause' => '8.5.4'],
                ['question' => 'Are post-delivery activities controlled (warranty, maintenance, recycling)?', 'iso_clause' => '8.5.5'],
                ['question' => 'Are unplanned changes controlled and documented?', 'iso_clause' => '8.5.6'],
                ['question' => 'Is the release of products/services carried out according to planned arrangements (inspections, approvals)?', 'iso_clause' => '8.6'],
                ['question' => 'Are nonconforming outputs identified, controlled and dealt with?', 'iso_clause' => '8.7'],
            ],
        ],
        [
            'title'      => 'Performance evaluation',
            'iso_clause' => '9',
            'items' => [
                ['question' => 'Are monitoring, measurement, analysis and evaluation of processes and products planned and carried out?', 'iso_clause' => '9.1.1'],
                ['question' => 'Is customer satisfaction monitored, with defined methods for collecting it?', 'iso_clause' => '9.1.2'],
                ['question' => 'Are QMS data analysed and evaluated (conformity, satisfaction, suppliers, risks)?', 'iso_clause' => '9.1.3'],
                ['question' => 'Are internal audits planned and carried out at planned intervals?', 'iso_clause' => '9.2'],
                ['question' => 'Are internal auditors independent of the activities audited?', 'iso_clause' => '9.2.2'],
                ['question' => 'Are internal audit results reported to the relevant management?', 'iso_clause' => '9.2.2'],
                ['question' => 'Is the management review carried out at planned intervals with all the required inputs?', 'iso_clause' => '9.3'],
                ['question' => 'Do the management review outputs include decisions and actions on objectives and resources?', 'iso_clause' => '9.3.3'],
            ],
        ],
        [
            'title'      => 'Improvement',
            'iso_clause' => '10',
            'items' => [
                ['question' => 'Are continual improvement actions determined and implemented?', 'iso_clause' => '10.1'],
                ['question' => 'Are nonconformities dealt with (correction, root cause analysis, corrective actions)?', 'iso_clause' => '10.2'],
                ['question' => 'Is the effectiveness of corrective actions evaluated?', 'iso_clause' => '10.2.1'],
                ['question' => 'Are corrective actions documented and the documented information updated?', 'iso_clause' => '10.2.2'],
                ['question' => 'Is continual improvement of the suitability, adequacy and effectiveness of the QMS demonstrated?', 'iso_clause' => '10.3'],
            ],
        ],
    ],

    'processes' => [
        ['name' => 'Top management', 'description' => 'Strategic steering, management review, quality policy'],
        ['name' => 'Sales / Quotations', 'description' => 'Offer management, review of customer requirements, contracts'],
        ['name' => 'Purchasing / Procurement', 'description' => 'Supplier selection, orders, receipt, evaluation'],
        ['name' => 'Production / Operations', 'description' => 'Manufacturing, in-process inspection, product release'],
        ['name' => 'Quality / Inspection', 'description' => 'Inspections, nonconformities, corrective actions, audits'],
        ['name' => 'Logistics / Shipping', 'description' => 'Picking, shipping, delivery, after-sales service'],
        ['name' => 'Human resources', 'description' => 'Competence, training, staff awareness'],
        ['name' => 'Engineering / Design office', 'description' => 'Design, routings, bills of materials, technical documentation'],
        ['name' => 'Maintenance / Infrastructure', 'description' => 'Equipment upkeep, calibration, CMMS'],
    ],
];
