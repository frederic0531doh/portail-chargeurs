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
        'document_rejected' => [
            'title' => 'A company document was rejected',
            'body' => 'The OIC has rejected the document “:document”. Replace it in your company information.',
        ],
        'invitation' => [
            'subject' => 'Invitation to the Shippers’ Portal',
            'greeting' => 'Hello,',
            'intro' => 'The company “:organization” invites you to join its space on the Shippers’ Portal, as “:role”.',
            'account' => 'If you already have an account with this address, sign in to accept. Otherwise, you can create one.',
            'action' => 'View the invitation',
            'expires' => 'This link works only once and is valid until :date. Do not share it with anyone.',
            'ignore' => 'If you do not know this company, ignore this e-mail.',
        ],
        'member_removed' => [
            'title' => 'You are no longer a member of a company',
            'body' => 'An owner has removed you from the company “:organization”: you no longer have access to its files.',
            'contact' => 'If you think this is a mistake, contact an owner of this company.',
        ],
        'to_review' => [
            'title' => 'Company to review',
            'body' => ':name is waiting for its account to be verified.',
        ],
    ],

    'bsc' => [
        'open' => 'Open the file',
        'amount' => 'Amount to pay: :amount',
        'no_fee' => 'No fee is due for this file.',
        'to_review' => ['title' => 'BSC to process', 'body' => 'File :reference has been submitted and is waiting for your review.'],
        'incomplete' => ['title' => 'BSC to complete', 'body' => 'The OIC needs more information on file :reference.'],
        'awaiting_payment' => ['title' => 'BSC to pay', 'body' => 'File :reference has been checked. It will be approved after your payment.'],
        'amount_corrected' => [
            'title' => 'BSC amount corrected',
            'body' => 'The amount to pay for file :reference has been corrected: :amount.',
            'old_page' => 'This amount replaces the previous one. If a payment page is already open, close it and resume the payment from the file.',
        ],
        'validated' => ['title' => 'BSC approved', 'body' => 'File :reference is approved. The document will be available in your space as soon as it is ready.'],
        'rejected' => ['title' => 'BSC rejected', 'body' => 'The OIC has rejected file :reference.'],
    ],

    'payment' => [
        'to_regularize' => [
            'title' => 'Payment to settle',
            'body' => 'The provider reports :amount received for file :reference, but this payment could not be applied to the file.',
            'identifier' => 'Payment identifier: :uuid',
            'next' => 'Check this payment with the provider, then settle it with the shipper.',
            'open' => 'Open the administration',
        ],
    ],
];
