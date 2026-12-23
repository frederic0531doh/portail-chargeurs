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

    'staff_activation' => [
        'subject' => 'Your staff account on the Shippers’ Portal',
        'intro' => 'A super administrator has created your account for the Shippers’ Portal administration. Choose your password to activate it.',
        'action' => 'Choose my password',
        'expires' => 'This link works only once and is valid for :hours hours. Do not share it with anyone. If it has expired, ask a super administrator for a new one.',
        'next' => 'When you first sign in, you will enable two-factor authentication with an application on your phone: it is required.',
    ],

    'staff_roles_changed' => [
        'subject' => 'Your staff roles have changed',
        'intro' => 'A super administrator has changed your roles in the Shippers’ Portal administration.',
        'roles' => 'Your roles are now: :roles.',
    ],

    'staff_deactivated' => [
        'subject' => 'Your staff account is disabled',
        'intro' => 'A super administrator has disabled your account for the Shippers’ Portal administration. Your sessions have been closed and you can no longer sign in.',
    ],

    'organization' => [
        'several' => 'You are a member of several organisations. If your space shows another one, use “Change organisation” to choose “:organization”.',
        'verified' => [
            'title' => 'Your organisation is verified',
            'body' => 'The OIC has verified the organisation “:organization”. You can now submit its procedures online.',
        ],
        'reactivated' => [
            'title' => 'Your organisation is active again',
            'body' => 'The OIC has reactivated the organisation “:organization”. You can submit its procedures online again.',
        ],
        'rejected' => [
            'title' => 'Your organisation was not approved',
            'body' => 'The OIC has not approved the organisation “:organization”. Correct its information, then send your request again.',
        ],
        'suspended' => [
            'title' => 'Your organisation is suspended',
            'body' => 'The OIC has suspended the organisation “:organization”. Its online procedures are suspended; its files remain available for consultation.',
        ],
        'document_rejected' => [
            'title' => 'A document of your organisation was rejected',
            'body' => 'The OIC has rejected the document “:document” of the organisation “:organization”. Replace it in the information of this organisation.',
        ],
        'invitation' => [
            'subject' => 'Invitation to the Shippers’ Portal',
            'greeting' => 'Hello,',
            'intro' => 'The organisation “:organization” invites you to join its space on the Shippers’ Portal, as “:role”.',
            'account' => 'If you already have an account with this address, sign in to accept. Otherwise, you can create one.',
            'action' => 'View the invitation',
            'expires' => 'This link works only once and is valid until :date. Do not share it with anyone.',
            'ignore' => 'If you do not know this organisation, ignore this e-mail.',
        ],
        'member_removed' => [
            'title' => 'You are no longer a member of an organisation',
            'body' => 'An owner has removed you from the organisation “:organization”: you no longer have access to its files.',
            'contact' => 'If you think this is a mistake, contact an owner of this organisation.',
        ],
        'to_review' => [
            'title' => 'Organisation to review',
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

    'dut' => [
        'open' => 'Open the DUT',
        'issued' => ['title' => 'DUT issued', 'body' => 'DUT :reference has been issued. The document will be available in your space as soon as it is ready.'],
        'cancelled' => ['title' => 'DUT cancelled', 'body' => 'The OIC has cancelled DUT :reference. It is no longer valid on the road.'],
    ],

    'shipper_card' => [
        'open' => 'View my card',
        'renew' => 'Renew my card',
        'open_admin' => 'Open the administration',
        'issued' => ['title' => 'Shipper card issued', 'body' => 'Your shipper card :number has been issued. It is valid until :date.'],
        'renewed' => ['title' => 'Shipper card renewed', 'body' => 'Your shipper card :number has been renewed until :date.'],
        'suspended' => ['title' => 'Shipper card suspended', 'body' => 'The OIC has suspended your shipper card :number.'],
        'reactivated' => ['title' => 'Shipper card reactivated', 'body' => 'The OIC has lifted the suspension of your shipper card :number.'],
        'expired' => ['title' => 'Shipper card expired', 'body' => 'Your shipper card :number expired on :date. Request its renewal from your account.'],
        'refused' => ['title' => 'Shipper card request refused', 'body' => 'The OIC has refused your shipper card request. You can make a new request from your account.'],
        'renewal_closed' => ['title' => 'Renewal request closed', 'body' => 'The OIC has closed your renewal request for shipper card :number.'],
        'renewal_closed_by_suspension' => 'Your pending renewal request has been closed.',
        'reminder' => [
            'title' => 'Shipper card to renew',
            'body' => '{0} Your shipper card :number expires today. Request its renewal.|{1} Your shipper card :number expires tomorrow (:date). Request its renewal.|[2,*] Your shipper card :number expires in :count days (:date). Request its renewal.',
        ],
        'to_review' => ['title' => 'Shipper card to issue', 'body' => 'Organisation :name is waiting for its shipper card.'],
        'renewal_to_review' => ['title' => 'Shipper card to renew', 'body' => 'Organisation :name is waiting for the renewal of its shipper card.'],
    ],

    'convoy' => [
        'open' => 'Track the convoy',
        'departed' => ['title' => 'Convoy departed', 'body' => 'Convoy :reference is on its way.'],
        'checkpoint_passed' => ['title' => 'Checkpoint passed', 'body' => 'Convoy :reference has passed checkpoint :checkpoint.'],
        'long_stop' => ['title' => 'Long stop', 'body' => 'A vehicle of convoy :reference has been stopped for :minutes min.'],
        'long_stop_at' => ['title' => 'Long stop', 'body' => 'A vehicle of convoy :reference has been stopped for :minutes min (:checkpoint).'],
        'geofence_exit' => ['title' => 'Corridor exit', 'body' => 'A vehicle of convoy :reference has left the planned corridor.'],
        'arrived' => ['title' => 'Convoy arrived', 'body' => 'Convoy :reference has reached its destination.'],
    ],

    'field' => [
        'open' => 'View my request',
        'open_admin' => 'Open the administration',
        'amount' => 'Amount to pay: :amount.',
        'confirmed' => ['title' => 'Request confirmed', 'body' => 'The OIC has confirmed your request :reference (:service).'],
        'rejected' => ['title' => 'Request rejected', 'body' => 'The OIC has rejected your request :reference (:service).'],
        'to_review' => ['title' => 'Field request to review', 'body' => 'Request :reference (:service) is waiting to be taken in charge.'],
    ],

    'freight' => [
        'open' => 'Open the freight exchange',
        'proposal_received' => ['title' => 'New proposal', 'body' => 'A carrier has made a proposal on your offer :reference.'],
        'proposal_accepted' => ['title' => 'Proposal accepted', 'body' => 'Your proposal on offer :reference has been accepted.'],
        'proposal_rejected' => ['title' => 'Proposal not selected', 'body' => 'Your proposal on offer :reference was not selected.'],
        'offer_expired' => ['title' => 'Offer expired', 'body' => 'Your offer :reference reached its closing date without being awarded.'],
        'offer_moderated' => ['title' => 'Offer withdrawn', 'body' => 'OIC has withdrawn your offer :reference from the freight exchange.'],
        'capacity_moderated' => ['title' => 'Listing withdrawn', 'body' => 'OIC has withdrawn your available trucks listing (:route) from the freight exchange.'],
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

    'seminar' => [
        'open' => 'View my registrations',
        'registered' => ['title' => 'Registration recorded', 'body' => 'Registration :reference for “:title” (:city, :date) is recorded. The OIC will confirm it.', 'participant' => 'You are registered for “:title” (:city, :date). The OIC will confirm your registration.'],
        'confirmed' => ['title' => 'Registration confirmed', 'body' => 'Registration :reference for “:title” (:city, :date) is confirmed.', 'participant' => 'Your registration for “:title” (:city, :date) is confirmed.'],
        'cancelled' => ['title' => 'Registration cancelled', 'body' => 'Registration :reference for “:title” is cancelled.', 'participant' => 'Your registration for “:title” (:date) is cancelled.'],
        'refused' => ['title' => 'Registration declined', 'body' => 'The OIC declined registration :reference for “:title”.', 'participant' => 'The OIC declined your registration for “:title” (:date).'],
        'session_cancelled' => ['title' => 'Session cancelled', 'body' => 'The OIC cancelled the session “:title” on :date. Registration :reference is cancelled.', 'participant' => 'The OIC cancelled the session “:title” on :date.'],
        'reminder' => ['title' => 'Reminder: your training is coming up', 'body' => 'The session “:title” starts on :date (:city). Registration :reference.', 'participant' => 'Reminder: the session “:title” starts on :date (:city).'],
        'certificate_ready' => ['title' => 'Certificate available', 'body' => 'The attendance certificate for “:title” (registration :reference) is available in your account.', 'participant' => 'Your attendance certificate for “:title” is available: ask the organisation that registered you.'],
    ],

    'ticket' => [
        'open' => 'View the ticket',
        'open_admin' => 'Open the administration',
        'follow' => 'Follow my ticket',
        'link_validity' => 'This personal link is valid for :days days. Do not share it.',
        'answer_intro' => 'Support reply:',
        'opened' => ['title' => 'Ticket :reference received', 'body' => 'Your request “:subject” is recorded under reference :reference. OIC support will reply to you.'],
        'answered' => ['title' => 'Reply to your ticket :reference', 'body' => 'OIC support has replied to your request “:subject”.'],
        'in_progress' => ['title' => 'Ticket :reference in progress', 'body' => 'Your request “:subject” is being handled by OIC support.'],
        'resolved' => ['title' => 'Ticket :reference resolved', 'body' => 'OIC support considers your request “:subject” resolved. Reply if it is not: the ticket will be reopened.'],
        'auto_closed' => ['title' => 'Ticket :reference closed', 'body' => 'Without a reply from you, the ticket “:subject” is closed. Open a new ticket if needed.'],
        'staff_opened' => ['title' => 'New ticket :reference', 'body' => 'A ticket “:subject” has just been opened.'],
        'staff_replied' => ['title' => 'Requester reply, ticket :reference', 'body' => 'The requester replied on ticket “:subject”.'],
        'staff_assigned' => ['title' => 'Ticket :reference assigned', 'body' => 'The ticket “:subject” is assigned to you.'],
    ],

    'payment_refund' => [
        'title' => 'Payment refunded',
        'body' => 'The OIC has recorded the refund of :amount for file :reference.',
        'transfer' => 'Transfer reference: :transfer',
    ],
];
