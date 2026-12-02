<?php

return [

    /*
    | How long an online order may stay unpaid. After that it is cancelled
    | automatically (orders:expire-unpaid) and its stock and workshop seats
    | are released. Decision log: 2026-11-26.
    */
    'payment_timeout_hours' => (int) env('ORDER_PAYMENT_TIMEOUT_HOURS', 24),

    /*
    | The interface shows the deadline more urgently when this many hours
    | or fewer are left.
    */
    'payment_reminder_hours' => (int) env('ORDER_PAYMENT_REMINDER_HOURS', 3),

];
