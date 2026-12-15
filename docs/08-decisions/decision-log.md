# Decision log

Product and technical decisions, newest first. Each entry says what was decided, why, and where it lives in code.
Design documents link here instead of repeating the reasoning.

Add an entry whenever a pull request settles an open question or departs from a design document.

---

## 2026-12-01 — Audit fixes

| Question | Decision |
|---|---|
| Brute force on sign-in | `throttle:login`: 5 tries a minute per e-mail and address, 20 per address; registration 10 an hour per address |
| Spam in the community | `throttle:social` (20 a minute per user) on posts, comments, reviews and follows; `throttle:reactions` (60) on likes |
| Photo metadata | Every uploaded photo is re-encoded with GD (EXIF dropped, orientation applied, longest side ≤ 2000 px). No image library added. Separate thumbnails are not made yet |
| Template leftovers | Removed the `subscriptions` table, `users.subscription_uuid`, the `Subscription` model, factory, seeder, controller, requests and resource, and the unused `app/Policies`. Subscriptions are out of scope (PRD §23). The users migration was edited in place, so a fresh database is needed |
| Route props | Routes pass only the params a page declares, not the `locale` segment |

## 2026-11-30 — Favorites for courses and workshops; price filter

| Question | Decision |
|---|---|
| Where are saved courses and workshops stored? | In their own modules: `course_favorites` (Education), `workshop_favorites` (Workshops), like Marketplace's `favorites` for products. No cross-module table |
| What can be saved | Published listings of approved makers. Records stay when a listing is unpublished or the maker suspended, and the item comes back to the list when it returns. Saved workshops that already took place stay in the list |
| How does a price filter work with three currencies? | **One currency per range**: `currency` + `price_min` / `price_max` in whole units, inclusive. Prices aren't converted, so other currencies are hidden while a range is set. The default currency in the UI is the one most matching listings use; placeholders show the real min and max (`meta.price_ranges`) |
| Which price is compared | The base price, the same one the catalog sorts by. Variant prices are not considered |

## 2026-11-30 — Notifications, reviews and community (decisions 56.5, 56.6, 56.8, 56.9)

| Question | Decision |
|---|---|
| 56.9 Which notifications are mandatory? | **Transactional ones**: orders (placed, paid, payment reminder, expired, shipped, delivered, cancelled by the maker), sales (new, cancelled by the customer), workshops (rescheduled, reminder a day before, cancelled), moderation results. They always arrive in the account and by e-mail. **Optional**: new review, reply to my review, new follower, comment on my post, new post from a maker I follow; switched off per channel in Settings (`notification_preferences` stores only choices that differ from the default). New-follower and new-post e-mails are off by default |
| Channels | Account (`notifications` table, written at once) and e-mail (queued). One `PlatformNotification` class; texts by type in `lang/*/notifications.php` and the SPA messages |
| 56.5 Review multiplicity | **One review per customer per target** (product, course, workshop). Posting again edits it (`edited_at`); a later purchase doesn't add a second one. The author may delete it. The maker may answer once and edit or delete the answer |
| Who may review | Product: a delivered (physical) or completed (digital) order line. Course: an enrollment. Workshop: a confirmed seat once the first session has started. Makers can't review their own listings |
| 56.6 Maker rating | **Plain average of all published reviews** of the maker's products, courses and workshops, every review weighing the same; rounded half up to one decimal. Recalculated from the `reviews` table on every change and stored as `rating_avg` / `rating_count` on products, courses, workshops and maker profiles (shared-kernel `RatingChanged`). Hidden reviews don't count |
| Moderation | Administrators hide reviews, posts and comments with a reason (5+ characters) the author sees, and can restore them. Posts are published at once, without review |
| 56.8 Existing followers when following is turned off | **They stay**: no new followers, existing ones keep getting posts and can unfollow |
| Community posts | Approved makers only; text up to 5000 characters, up to 6 photos, an optional link and one of the maker's own products. Likes and follows are idempotent; counters are recounted from rows |

## 2026-11-26 — Unpaid orders expire after 24 hours

| Question | Decision |
|---|---|
| How long may an online order stay unpaid? | **24 hours** (`ORDER_PAYMENT_TIMEOUT_HOURS`, config `orders.payment_timeout_hours`) |
| When is the deadline set? | At checkout, stored in `orders.payment_due_at`. Changing the setting later doesn't move existing deadlines |
| What happens after it? | `orders:expire-unpaid` (every 5 minutes) cancels the order, returns stock, releases workshop seats and sets `expired_at`. Group reason: «Не оплачено протягом 24 годин» |
| Paying too late | Refused with 409 (`order.payment_expired`); the order is cancelled on the spot if the job hasn't run yet |
| Cash on delivery | Never expires (no online payment involved) |
| How is the buyer warned? | Checkout states the window. The order page shows the deadline and time left; with 3 hours or less (`orders.payment_reminder_hours`) it turns red. The orders list and the account overview list unpaid orders with their deadlines. Expired orders explain what happened. A payment reminder e-mail goes out when 3 hours are left (since 2026-11-30) |

## 2026-11-25 — PostgreSQL for development and tests

| Decision | Why |
|---|---|
| Development and the test suite run on PostgreSQL (databases `craft_woman` and `craft_woman_test`) | The design targets it. Row locks and case-insensitive search only behave correctly there |
| `phpunit.sqlite.xml` stays as a fast fallback without a database server | Quick runs on any machine; one PostgreSQL-only test is skipped |
| Search uses `whereLike()`, which becomes `ILIKE` on PostgreSQL | `LIKE` is case-sensitive there; searching "плед" must find "Плед" |
| Translations are stored as readable JSON (`JSON_UNESCAPED_UNICODE`) | Ukrainian translations of English-source listings can be found by search |
| No data migration from SQLite | Only demo data so far; `migrate:fresh --seed` rebuilds it |

Verified: the full suite passes on PostgreSQL 16 (cloud workspace) and 19 (Windows dev machine). 12 parallel bookings for a 3-seat workshop produced exactly 3 bookings.

## 2026-11-25 — Workshops

| Question | Decision | Why |
|---|---|---|
| Online / in person: per session or per workshop? | **Per workshop.** One address or one meeting link for all sessions | Simpler for makers and buyers; mixed formats are rare |
| Capacity | **One number for the whole workshop**, not per session (differs from postgresql-schema §6.2) | A booking covers every session, so per-session capacity would always equal the smallest one |
| When are seats taken? | **Held when the order is placed** (`pending` booking), **confirmed on payment**, released when the order is cancelled | The last seat can't be sold to two people; the check runs under a row lock |
| Several seats per purchase | Allowed: cart quantity = seats | People book for a friend or a child |
| Who sees the meeting link / exact address? | **Only confirmed participants**, the owner and admins. The public page shows the city only | Privacy of the maker's place; links aren't shared around |
| Meeting link required for review? | No, it can be added later | Makers often create the meeting close to the date |
| Booking window | Closes when the first session starts | Joining halfway through a multi-session workshop makes little sense |
| Cancellation by a participant | **Not in the MVP** | Refunds need Stripe; manual for now |
| Cancellation by the maker | The whole workshop, with a reason all participants see; bookings become `cancelled` | Partial cancellation adds edge cases without clear demand |
| Time zone | Each workshop has an IANA time zone. Times are entered and shown in it; online workshops also show the visitor's own time | Avoids "is that my time or hers?" |
| Completed bookings | Derived from the last session's end, not stored | One less status to keep in sync |

Code: `modules/Workshops`, `Orders\Application\Purchasables`, `BookingService::reserve()`.

## 2026-11-25 — Courses

| Question | Decision |
|---|---|
| Video | **YouTube or Vimeo links** only, embedded via `youtube-nocookie.com` / Vimeo player (`VideoUrl`). No hosting |
| Lesson materials | text, video link, file (private disk, up to 100 MB), external link; a lesson can have several |
| Course completion (domain-rules §56.7) | **All required lessons** are marked done. Makers mark lessons optional or as free previews |
| Certificate | A printable page and **public verification by number** (`CWC-YYYY-XXXXXX`). It records holder, course and maker names at issue time. Makers can switch certificates off per course |
| Moderation | Same flow as products: draft → review → published / changes requested → off sale |
| Access | Lifetime or N days from purchase. Buying a limited course again extends access from the later of today and the current end. A lifetime course can't be bought twice |
| Expired access | Progress is kept; lessons other than previews are locked |

Code: `modules/Education`.

## 2026-11-25 — Bug: cancelling an unpaid order granted course access

`OrderService::cancelByCustomer` dispatched `OrderPaid`. Fixed in the workshops PR, with a regression test (`cancelling an unpaid order does not grant course access`).

## 2026-11-25 — Languages

Ukrainian is the default with no URL prefix; English is under `/en`. Maker content has one source language plus optional translations in a JSON column. The full table is in [domain-rules.md §42](../02-architecture/domain-rules.md). API default locale: `APP_LOCALE=uk`.

## 2026-11-25 — Users and roles

| Decision | Why |
|---|---|
| A single `users.role` column (`buyer`, `master`, `admin`) instead of `roles` + `user_roles` | Every user has exactly one role in the MVP; the pivot can come later |
| `name` instead of first/last name | Enough for orders, certificates and participants lists |
| Admins can block users with a reason; blocked users are signed out on the next request (`EnsureAccountIsActive`) | Moderation needs a stop button |

## 2026-11-24 — Orders and payment

| Question (domain-rules) | Decision |
|---|---|
| §56.1 Name of one maker's part of an order | **`OrderGroup`** |
| §56.2 Mixed currencies in one cart | **Not allowed.** The cart takes the currency of its first item; adding an item in another currency fails with a message (`order.currency_mismatch`) |
| §56.3 Cash on delivery with several makers | Only if **every** maker allows it, nothing ships abroad and there are no digital items, courses or workshop seats (`PaymentPolicy`). Checkout explains why a method is unavailable |
| §56.4 Delivery currency | The maker's delivery currency must equal the cart currency, otherwise checkout fails (`order.delivery_currency`). No conversion |
| Delivery fee | Flat per maker: domestic and international amounts in the studio profile; `null` international = doesn't ship abroad |
| Stock | Reserved when the order is placed and returned when it is cancelled |
| Stripe | **Deferred.** A test-payment endpoint marks orders paid in `local` / `testing` |
| Guest carts | Allowed; the cart UUID is the guest token, merged after login |

## 2026-11-24 — Moderation (domain-rules §56.10)

Returning something for changes, suspending a maker or taking a listing off sale needs a **free-text note of at least 5 characters**, shown to the maker. There are no predefined reasons yet.

## 2026-12-07 — Display currency

Visitors pick a currency in the header; prices show as **"≈ amount"** with the listed price underneath. Rates come from the **National Bank of Ukraine** (it publishes EUR and USD against UAH; the ECB has no hryvnia), stored in `exchange_rates` and refreshed by `rates:update` at 08:00 and 17:00 Kyiv time. Conversions are **display only**: carts, orders and payments keep the listing currency, and cart and checkout show the charged amount first. Without rates the switcher is hidden and prices stay as listed.

## Still open

| # | Question | Where |
|---|---|---|
| — | Refund model (product, course, workshop) | comes with Stripe |
