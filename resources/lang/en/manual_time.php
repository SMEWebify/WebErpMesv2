<?php

return [
    'invalid_duration' => 'Invalid duration: between 1 and :max minutes.',
    'not_productive'   => 'Time can only be added to a production operation of an order.',
    'no_slot_open'     => 'Cannot place :duration: a time entry is still open on task :task since :since. Pause or finish it first.',
    'no_slot'          => 'Cannot place :duration within the last :hours hours without overlapping your other time entries.',
    'conflict'         => 'This time would overlap the end of the operation or another entry: it was not added. Ask the office for a correction.',
    'added'            => ':duration added, from :start to :end.',
    'added_on'         => ':duration added, on :date from :start to :end.',
];
