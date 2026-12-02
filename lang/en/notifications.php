<?php

// E-mail texts. The account shows the same messages from resources/js/i18n (notifications.types.*).
return [
    'greeting' => 'Hello, :name!',
    'salutation' => 'Craft Woman',
    'open' => 'Open',
    'note' => 'Reason: :note',
    'footer_mandatory' => 'This is a service e-mail about your purchases, sales or listings on Craft Woman.',
    'footer_optional' => 'You can turn these e-mails off in your account settings, under “Notifications”.',

    'kinds' => [
        'maker' => 'maker profile',
        'product' => 'product',
        'course' => 'course',
        'workshop' => 'workshop',
    ],

    'types' => [
        'order_placed' => [
            'subject' => 'Order :number placed',
            'line' => 'Thank you! We have received order :number.',
            'line_due_at' => 'Please pay by :due_at, otherwise the order will be cancelled automatically.',
        ],
        'order_paid' => [
            'subject' => 'Order :number paid',
            'line' => 'We have received payment for order :number. Courses are open, workshop seats are confirmed and the makers are preparing your items.',
        ],
        'payment_reminder' => [
            'subject' => 'Pay for order :number by :due_at',
            'line' => 'Order :number has not been paid yet. If it is not paid by :due_at, it will be cancelled and the items and seats will go back on sale.',
        ],
        'order_expired' => [
            'subject' => 'Order :number cancelled',
            'line' => 'Order :number was not paid by :due_at, so it was cancelled automatically. If you still want these items, please place a new order.',
        ],
        'order_shipped' => [
            'subject' => 'Order :number shipped',
            'line' => ':maker has shipped their part of order :number.',
            'line_tracking' => 'Tracking number: :tracking',
        ],
        'order_delivered' => [
            'subject' => 'Order :number delivered',
            'line' => 'The part of order :number from :maker has been delivered. Share how you like it: a review helps other buyers.',
        ],
        'order_cancelled' => [
            'subject' => 'A maker cancelled part of order :number',
            'line' => ':maker cancelled their part of order :number.',
        ],
        'sale_new' => [
            'subject' => 'New order :number',
            'line' => 'You have a new order, :number. Details and shipping are under “Sales”.',
        ],
        'sale_cancelled' => [
            'subject' => 'The customer cancelled order :number',
            'line' => 'The customer cancelled order :number. The items are back in stock.',
        ],
        'workshop_cancelled' => [
            'subject' => 'Workshop “:workshop” cancelled',
            'line' => 'Unfortunately, the maker has cancelled the workshop “:workshop”. Your seat has been released.',
        ],
        'workshop_rescheduled' => [
            'subject' => 'Workshop “:workshop” rescheduled',
            'line' => 'The maker changed the time of the workshop “:workshop”. It now starts :starts_at.',
        ],
        'workshop_reminder' => [
            'subject' => 'Coming up: “:workshop”',
            'line' => 'A reminder: the workshop “:workshop” starts :starts_at. The link or address is on the workshop page.',
        ],
        'moderation_approved' => [
            'subject' => 'Published: :title',
            'line' => 'Your :kind “:title” has been approved and is now visible to buyers.',
        ],
        'moderation_rejected' => [
            'subject' => 'Changes needed: :title',
            'line' => 'Your :kind “:title” has not been published yet: the administrator asks for some changes.',
        ],
        'maker_suspended' => [
            'subject' => 'Maker profile suspended',
            'line' => 'Your profile “:title” has been suspended: your products, courses and workshops are hidden from buyers for now.',
        ],
        'review_new' => [
            'subject' => 'New review: :rating ★',
            'line' => ':author rates your :kind “:title” :rating out of 5.',
        ],
        'review_reply' => [
            'subject' => 'The maker replied to your review',
            'line' => ':maker replied to your review of “:title”.',
        ],
        'follower_new' => [
            'subject' => 'New follower',
            'line' => ':follower now follows your posts.',
        ],
        'post_comment' => [
            'subject' => 'New comment',
            'line' => ':author commented on your post: “:excerpt”',
        ],
        'post_new' => [
            'subject' => ':maker shared a new post',
            'line' => ':maker: “:excerpt”',
        ],
    ],
];
