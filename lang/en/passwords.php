<?php

return [
    // The same answer whether or not the account exists
    'sent' => 'If there is an account with this e-mail, we have sent it a link to reset the password.',
    'reset' => 'Password changed. Sign in with your new password.',
    // Also shown for an unknown e-mail
    'token' => 'This password reset link is invalid or has expired. Request a new one.',

    'mail' => [
        'subject' => 'Reset your Craft Woman password',
        'line' => 'We received a request to reset the password for your account. Use the button to choose a new one.',
        'action' => 'Choose a new password',
        'expires' => 'The link works for :minutes min and only once.',
        'ignore' => 'If you didn’t ask for this, ignore this e-mail: your password will stay the same.',
    ],
];
