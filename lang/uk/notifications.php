<?php

// E-mail texts. The account shows the same messages from resources/js/i18n (notifications.types.*).
return [
    'greeting' => 'Вітаємо, :name!',
    'salutation' => 'Craft Woman',
    'open' => 'Відкрити',
    'note' => 'Причина: :note',
    'footer_mandatory' => 'Це службовий лист про ваші покупки, продажі чи публікації на Craft Woman.',
    'footer_optional' => 'Такі листи можна вимкнути в налаштуваннях кабінету: розділ «Сповіщення».',

    'kinds' => [
        'maker' => 'профіль майстрині',
        'product' => 'товар',
        'course' => 'курс',
        'workshop' => 'майстер-клас',
    ],

    'types' => [
        'order_placed' => [
            'subject' => 'Замовлення :number оформлено',
            'line' => 'Дякуємо! Ми прийняли замовлення :number.',
            'line_due_at' => 'Оплатіть його до :due_at, інакше замовлення скасується автоматично.',
        ],
        'order_paid' => [
            'subject' => 'Замовлення :number оплачено',
            'line' => 'Оплата за замовлення :number надійшла. Курси вже відкриті, місця на майстер-класах підтверджені, а товари майстрині готують до відправки.',
        ],
        'payment_reminder' => [
            'subject' => 'Оплатіть замовлення :number до :due_at',
            'line' => 'Замовлення :number ще не оплачене. Якщо не оплатити до :due_at, воно скасується, а товари й місця повернуться у продаж.',
        ],
        'order_expired' => [
            'subject' => 'Замовлення :number скасовано',
            'line' => 'Замовлення :number не оплатили до :due_at, тому воно скасувалося автоматично. Якщо ще хочете ці речі, оформіть нове замовлення.',
        ],
        'order_shipped' => [
            'subject' => 'Замовлення :number відправлено',
            'line' => 'Майстриня :maker відправила вашу частину замовлення :number.',
            'line_tracking' => 'Номер для відстеження: :tracking',
        ],
        'order_delivered' => [
            'subject' => 'Замовлення :number доставлено',
            'line' => 'Частина замовлення :number від майстрині :maker доставлена. Поділіться враженнями: відгук допоможе іншим покупцям.',
        ],
        'order_cancelled' => [
            'subject' => 'Майстриня скасувала частину замовлення :number',
            'line' => 'Майстриня :maker скасувала свою частину замовлення :number.',
        ],
        'sale_new' => [
            'subject' => 'Нове замовлення :number',
            'line' => 'У вас нове замовлення :number. Подробиці й відправка — у розділі «Продажі».',
        ],
        'sale_cancelled' => [
            'subject' => 'Покупець скасував замовлення :number',
            'line' => 'Покупець скасував замовлення :number. Товари повернулися на склад.',
        ],
        'workshop_cancelled' => [
            'subject' => 'Майстер-клас «:workshop» скасовано',
            'line' => 'На жаль, майстриня скасувала майстер-клас «:workshop». Ваше місце звільнено.',
        ],
        'workshop_rescheduled' => [
            'subject' => 'Майстер-клас «:workshop» переносять',
            'line' => 'Майстриня змінила час майстер-класу «:workshop». Новий початок: :starts_at.',
        ],
        'workshop_reminder' => [
            'subject' => 'Уже скоро: «:workshop»',
            'line' => 'Нагадуємо: майстер-клас «:workshop» починається :starts_at. Посилання чи адреса — на сторінці майстер-класу.',
        ],
        'moderation_approved' => [
            'subject' => 'Опубліковано: :title',
            'line' => 'Ваш :kind «:title» пройшов перевірку й тепер видимий покупцям.',
        ],
        'moderation_rejected' => [
            'subject' => 'Потрібні зміни: :title',
            'line' => 'Ваш :kind «:title» поки не опубліковано: адміністраторка просить дещо змінити.',
        ],
        'maker_suspended' => [
            'subject' => 'Профіль майстрині призупинено',
            'line' => 'Ваш профіль «:title» призупинено: товари, курси й майстер-класи тимчасово не видно покупцям.',
        ],
        'review_new' => [
            'subject' => 'Новий відгук: :rating ★',
            'line' => ':author оцінює ваш :kind «:title» на :rating з 5.',
        ],
        'review_reply' => [
            'subject' => 'Майстриня відповіла на ваш відгук',
            'line' => ':maker відповіла на ваш відгук про «:title».',
        ],
        'follower_new' => [
            'subject' => 'Нова підписка на ваш профіль',
            'line' => ':follower тепер стежить за вашими публікаціями.',
        ],
        'post_comment' => [
            'subject' => 'Новий коментар',
            'line' => ':author коментує ваш допис: «:excerpt»',
        ],
        'post_new' => [
            'subject' => ':maker ділиться новим дописом',
            'line' => ':maker: «:excerpt»',
        ],
    ],
];
