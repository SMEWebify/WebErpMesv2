<?php

return [
    'invalid_duration' => 'Ungültige Dauer: zwischen 1 und :max Minuten.',
    'not_productive'   => 'Zeit kann nur zu einem Fertigungsvorgang eines Auftrags hinzugefügt werden.',
    'no_slot_open'     => ':duration kann nicht eingetragen werden: auf Aufgabe :task ist seit :since noch eine Buchung offen. Bitte zuerst pausieren oder beenden.',
    'no_slot'          => ':duration kann in den letzten :hours Stunden nicht ohne Überschneidung mit Ihren anderen Buchungen eingetragen werden.',
    'conflict'         => 'Diese Zeit würde sich mit dem Ende des Vorgangs oder einer anderen Buchung überschneiden: sie wurde nicht hinzugefügt. Bitte im Büro korrigieren lassen.',
    'added'            => ':duration hinzugefügt, von :start bis :end.',
    'added_on'         => ':duration hinzugefügt, am :date von :start bis :end.',
];
