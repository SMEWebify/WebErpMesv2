<?php

/*
 * Soudage : modes opératoires (DMOS / QMOS) et qualifications des soudeurs
 * (EN ISO 9606). App\Services\Welding\WelderQualifications.
 */
return [
    // Confirmation par l'employeur que le soudeur a soudé dans le domaine de sa
    // qualification (EN ISO 9606-1 § 9.2) : tous les 6 mois.
    'confirmation_months' => (int) env('WELDING_CONFIRMATION_MONTHS', 6),

    // Une échéance (fin de validité ou confirmation) plus proche que ce nombre
    // de jours est signalée.
    'warning_days' => (int) env('WELDING_WARNING_DAYS', 30),

    // Listes proposées dans les formulaires ; une autre valeur reste admise.
    'processes' => ['111', '114', '121', '131', '135', '136', '138', '141', '15', '311'],
    'joint_types' => ['BW', 'FW'],
    'product_forms' => ['P', 'T'],
    'positions' => ['PA', 'PB', 'PC', 'PD', 'PE', 'PF', 'PG', 'PH', 'PJ', 'H-L045', 'J-L045'],
];
