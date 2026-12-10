<?php

return [
    'invalid_duration' => 'Durée invalide : entre 1 et :max minutes.',
    'not_productive'   => 'Du temps ne s\'ajoute que sur une opération de production d\'une commande.',
    'no_slot_open'     => 'Impossible de placer :duration : un pointage est resté ouvert sur la tâche :task depuis le :since. Mettez-le en pause ou terminez-le d\'abord.',
    'no_slot'          => 'Impossible de placer :duration dans les :hours dernières heures sans chevaucher vos autres pointages.',
    'conflict'         => 'Ce temps chevaucherait la fin de l\'opération ou un autre pointage : il n\'a pas été ajouté. Demandez une correction au bureau.',
    'added'            => 'Temps ajouté : :duration, de :start à :end.',
    'added_on'         => 'Temps ajouté : :duration, le :date de :start à :end.',
];
