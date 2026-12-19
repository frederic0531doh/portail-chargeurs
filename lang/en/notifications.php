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

    'staff_password_reset' => [
        'subject' => 'Choose a new password',
        'intro' => 'A super administrator asks you to choose a new password for the Shippers’ Portal administration. Your sessions have been closed.',
        'ignore' => 'If you were not expecting this e-mail, contact a super administrator.',
    ],

    'staff_two_factor_reset' => [
        'subject' => 'Your two-factor authentication has been removed',
        'intro' => 'A super administrator has removed two-factor authentication from your account. Your sessions have been closed.',
        'next' => 'Sign in as soon as possible to enable it again: it is required to access the administration.',
        'action' => 'Sign in',
        'ignore' => 'If you were not expecting this e-mail, contact a super administrator immediately.',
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

    'bsc' => [
        'open' => 'Open the file',
        'amount' => 'Amount to pay: :amount',
        'to_review' => ['title' => 'BSC to process', 'body' => 'File :reference has been submitted and is waiting for your review.'],
        'incomplete' => ['title' => 'BSC to complete', 'body' => 'The OIC needs more information on file :reference.'],
        'awaiting_payment' => ['title' => 'BSC to pay', 'body' => 'File :reference has been checked. It will be approved after your payment.'],
        'validated' => ['title' => 'BSC approved', 'body' => 'File :reference is approved. The document will be available in your space as soon as it is ready.'],
        'rejected' => ['title' => 'BSC rejected', 'body' => 'The OIC has rejected file :reference.'],
    ],
];
