<?php

// Business messages shared by the web portal, the API and the administration.
return [
    'invalid_transition' => 'This action is not possible: the file is “:from” and cannot become “:to”.',
    'invalid_code' => 'This code is invalid or has expired.',
    'too_many_codes' => 'Too many codes requested. Try again in one hour.',
    'shipper_only' => 'This space is reserved for shippers.',
    'staff_only' => 'This space is reserved for OIC staff.',
    'staff_two_factor_needed' => 'Enable your own two-factor authentication before resetting a staff member’s access.',
    'staff_two_factor_absent' => 'This staff member has no two-factor authentication to remove.',
    'staff_account_only' => 'This action only applies to OIC staff.',
    'staff_own_account' => 'You cannot reset your own access: ask another super administrator.',
    'organization_required' => 'Your account is not linked to any company. Please contact the OIC.',
    'account_disabled' => 'This account is disabled. Please contact the OIC.',
    'email_unverified' => 'Verify your e-mail address to continue.',
    'registration_closed' => 'Registration is not open yet. If you already have an account, please sign in.',
    'two_factor_required' => 'This account uses two-factor authentication: sign in on the web portal.',
    'password_reset_sent' => 'If an account matches this address, a code has just been sent by e-mail.',
    'password_reset_done' => 'Your password has been reset. Please sign in.',
    'verification_sent' => 'A new verification code has just been sent.',
    'email_already_verified' => 'Your e-mail address is already verified and can no longer be corrected here.',
    'email_unchanged' => 'This is already your account’s address. Request a new message instead.',
    'too_many_email_changes' => 'Too many address corrections. Please try again later.',
    'email_corrected' => 'Your e-mail address has been corrected. A new verification message has just been sent to it.',
];
