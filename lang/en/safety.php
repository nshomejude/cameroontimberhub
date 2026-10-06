<?php

return [
    'reasons' => [
        'spam' => 'Spam or unwanted promotion',
        'harassment' => 'Harassment or abuse',
        'fraud' => 'Fraud or a scam',
        'illegal' => 'Illegal timber or illegal content',
        'inappropriate' => 'Inappropriate or offensive content',
        'other' => 'Something else',
    ],
    'errors' => [
        'report_target_not_found' => 'We could not find what you are trying to report.',
        'cannot_report_self' => 'You cannot report yourself or your own content.',
        'note_too_long' => 'The note may not be longer than 1000 characters.',
    ],
    'report_staff' => [
        'subject' => 'New content report: :kind (:reason)',
        'title' => 'Content reported',
        'heading' => 'A user reported :kind',
        'reason' => 'Reason',
        'kind' => 'Reported item',
        'note' => 'Note from the reporter',
        'action' => 'Review the report',
        'why' => 'You are receiving this because you can review reports on the platform.',
    ],
];
