<?php

return [
    'greeting' => 'Hello :name,',
    'salutation' => 'Office Ivoirien des Chargeurs',
    'open' => 'Open my space',
    'reason' => 'Reason: :reason',

    'verify_email' => [
        'subject' => 'Verify your e-mail address',
        'intro' => 'Confirm your e-mail address to access the Shippers’ Portal.',
        'action' => 'Verify my address',
        'code' => 'In the mobile app, enter the code **:code** (valid for :minutes minutes).',
        'ignore' => 'If you did not create an account, ignore this e-mail.',
    ],

    'password_reset' => [
        'subject' => 'Reset your password',
        'intro' => 'You asked to change the password of your account.',
        'action' => 'Choose a new password',
        'code' => 'Enter the code **:code** in the mobile app (valid for :minutes minutes).',
        'expires' => 'This link is valid for :minutes minutes.',
        'ignore' => 'If you did not make this request, ignore this e-mail.',
    ],

    'organization' => [
        'verified' => [
            'title' => 'Your company is verified',
            'body' => 'The OIC has verified your company. You can now submit your procedures online.',
        ],
        'rejected' => [
            'title' => 'Your company was not approved',
            'body' => 'Correct your company information, then send your request again.',
        ],
        'suspended' => [
            'title' => 'Your company is suspended',
            'body' => 'Your online procedures are suspended. Your files remain available for consultation.',
        ],
        'to_review' => [
            'title' => 'Company to review',
            'body' => ':name is waiting for its account to be verified.',
        ],
    ],
];
