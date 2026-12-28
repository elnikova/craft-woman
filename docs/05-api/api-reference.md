# API reference

All endpoints live under `/api/v1` and return JSON. The SPA is the only client today.

Run `php artisan route:list --path=api` for the live list. This document groups the endpoints and explains the conventions.

## Conventions

| Topic | Rule |
|---|---|
| Auth | Sanctum session cookie (same-domain SPA). Call `GET /sanctum/csrf-cookie` once, then send `X-XSRF-TOKEN`. No bearer tokens |
| Language | `Accept-Language: uk` or `en`. Without the header the API uses `APP_LOCALE` (`uk`). Errors, statuses and maker content come back in that language |
| Guest cart | The server returns a cart UUID. The SPA keeps it in localStorage and sends it as `X-Cart-Token`. After login, `POST /cart/claim` merges it into the user's cart |
| IDs | UUIDs. Public pages use slugs (products, makers, courses, workshops); certificates use their number `CWC-YYYY-XXXXXX` |
| Money | `{ "amount_minor": 4500, "currency": "EUR" }`. Inputs send `price_amount_minor` + `currency` |
| Dates | ISO 8601. Workshop sessions also have `starts_local` / `ends_local` (wall-clock `YYYY-MM-DDTHH:mm` in the workshop's `timezone`) |
| Single item | `{ "data": { … } }` |
| Lists | `{ "data": [ … ], "meta": { "current_page", "last_page", "per_page", "total" } }`; `?page=`, `?per_page=` (max 48) |
| Translatable content | Public responses: text in the reader's language + `content_locale`. Edit responses (`/me/…`, `/admin/…`): source text + `translations: { "en": { … } }` |

### Errors

| Code | When | Body |
|---|---|---|
| 401 | not signed in | `{ "message" }` |
| 403 | signed in but the role is missing, or the account is blocked | `{ "message" }` |
| 404 | not found **or not yours** (other makers' records look absent) | `{ "message" }` |
| 409 | a business rule stops the action (status change not allowed, no seats left, cart changed) | `{ "message": "<translated>" }` |
| 422 | validation | `{ "message", "errors": { "field": ["…"] } }` |

## Access legend

| Mark | Who |
|---|---|
| — | anyone |
| user | any signed-in user |
| maker | signed-in user with an approved maker profile (others get 403 or a 409 rule message) |
| owner | the maker who owns the record (otherwise 404) |
| admin | gate `manage-catalog` / `manage-users` / maker `review` policy |

## Auth and account

| Method | Path | Access | Purpose |
|---|---|---|---|
| POST | `/register` | — | create an account (`role`: `buyer` default or `master`) |
| POST | `/login` | — | sign in |
| POST | `/forgot-password` | — | e-mail a password reset link (`email`); the answer is always the same 200, whether or not the account exists |
| POST | `/reset-password` | — | set a new password (`token`, `email`, `password`, `password_confirmation`) and sign out everywhere |
| POST | `/verify-email` | — | confirm an e-mail address (`user`, `expires`, `signature` from the link) |
| POST | `/logout` | user | sign out |
| GET | `/me` | user | current user |
| PATCH | `/me/account` | user | name, e-mail, interface language |
| POST | `/me/email-verification` | user | send the confirmation link again; returns the current user |
| PUT | `/me/password` | user | change password |

**E-mail case.** Letter case in `email` doesn't matter in any of these endpoints: addresses are stored, compared and returned in lower case, so an address already taken in another case is a 422 with `errors.email`.

**Password reset.** The e-mail links to `{APP_URL}/reset-password?token=…&email=…` (`/en/reset-password` for English users); the link works once and for 60 minutes. A password change in the account settings cancels it. A bad, used or expired token and an unknown e-mail give the same 422 with `errors.token`; password problems come as `errors.password`. A successful reset deletes all sessions and API tokens of the user and doesn't sign them in. Limits (429): `/forgot-password` 5 per 15 minutes for one e-mail and IP and 20 an hour per IP; `/reset-password` 10 a minute per IP. The e-mail is queued, so a queue worker must be running.

**E-mail verification.** Registration and a changed address send a link to `{APP_URL}/verify-email?user=…&expires=…&signature=…` (`/en/verify-email` for English users). It works for 24 hours, without signing in, and only while the account still has that address; opening it again is fine. A bad or expired link is a 422. An unconfirmed address (`email_verified: false`) doesn't limit signing in or buying, but `/me/maker-profile/submit` answers 409. Limits (429): 5 e-mails an hour per account, counting address changes; `/verify-email` 20 a minute per IP. The e-mail is queued.

## Makers

| Method | Path | Access | Purpose |
|---|---|---|---|
| GET | `/makers` | — | approved makers: `q` (name, bio, story, city, translations, tags and categories of published products), `country`, `city`, `craft` (category slug), `sort=newest\|rating\|name`; `meta.filters` lists countries, cities and crafts of all public makers with counts |
| GET | `/makers/{slug}` | — | maker page |
| GET | `/me/maker-profile` | user | own studio profile |
| PUT | `/me/maker-profile` | user | create or update it (delivery fees, COD, translations) |
| POST | `/me/maker-profile/submit` | user | send for review (needs a confirmed e-mail) |
| GET | `/admin/makers` | admin | review queue (`?status=`) |
| POST | `/admin/makers/{uuid}/approve` · `reject` · `suspend` · `reinstate` | admin | review decisions (`note` required for reject/suspend) |

## Catalog

| Method | Path | Access | Purpose |
|---|---|---|---|
| GET | `/categories` | — | category tree |
| GET | `/tags` | — | tags |
| GET | `/exchange-rates` | — | NBU rates against UAH for approximate prices: `{base, rates, date, source}`, `null` until loaded. Display only, never used for payments |
| GET | `/products` | — | `?q=&category=&maker=&type=physical\|digital&sort=newest\|price_asc\|price_desc\|rating` + price filter |
| GET | `/products/{slug}` | — | product page |
| GET | `/me/products` | maker | own products (`?status=`) |
| POST | `/me/products` | maker | create a draft |
| GET · PUT · DELETE | `/me/products/{uuid}` | owner | read, update, delete a draft |
| POST | `/me/products/{uuid}/images` · `files` | owner | upload images / downloadable files |
| PUT | `/me/products/{uuid}/images/order` | owner | reorder images |
| DELETE | `/me/products/{uuid}/images/{image}` · `files/{file}` | owner | remove |
| POST | `/me/products/{uuid}/submit` · `archive` · `relist` | owner | lifecycle |
| GET | `/admin/products` | admin | review queue (`?status=`) |
| POST | `/admin/products/{uuid}/approve` · `reject` · `archive` | admin | review decisions |
| GET · POST · PUT · DELETE | `/admin/categories[/{uuid}]` | admin | manage categories |

## Favorites

| Method | Path | Access | Purpose |
|---|---|---|---|
| GET | `/me/favorites` | user | saved products |
| GET | `/me/favorites/ids` | user | UUIDs only, to mark hearts |
| PUT · DELETE | `/me/favorites/{product}` | user | add / remove |
| GET | `/me/favorites/courses` · `/me/favorites/workshops` | user | saved courses / workshops (published, maker approved), newest saved first |
| GET | `/me/favorites/courses/ids` · `/me/favorites/workshops/ids` | user | UUIDs only |
| PUT · DELETE | `/me/favorites/courses/{course}` · `/me/favorites/workshops/{workshop}` | user | add (idempotent, 404 for drafts) / remove |

### Price filter

`/products`, `/courses` and `/workshops` accept `currency=EUR|USD|UAH&price_min=&price_max=` (whole units of `currency`, both bounds inclusive). `currency` is required with a bound and keeps only listings in that currency. Add `convert=1` to read the range approximately in `currency` instead: the bounds are converted into each listing currency at the NBU rates and listings in every currency are kept (without loaded rates it behaves as without `convert`). Every catalog response carries `meta.price_ranges`: `[{currency, count, min_amount_minor, max_amount_minor}]` for the listings matching the other filters, most common currency first. The SPA uses them for the default currency and the placeholders. The base price is compared (the one the catalog sorts by), not variant prices. Shared code: `App\Support\PriceFilter`.

Bound limits (`App\Support\PriceFilter::LIMITS`, mirrored by the SPA): each of `price_min` and `price_max` must be a plain number with at most two decimals and `.` as the point (no sign, no exponent: `10.55` is fine, `10.555` and `1e3` are not) and within the range of `currency`:

| Currency | Allowed bound |
|---|---|
| EUR | 1 – 1000 |
| USD | 1 – 1000 |
| UAH | 1 – 50000 |

A bad format or an out-of-range value returns 422 with the error on the field (`errors.price_min` / `errors.price_max`): `validation.price_format` for the format, `validation.price_range` for the range (e.g. "The price must be between 1 and 1000 EUR."; Ukrainian with `Accept-Language: uk`). `price_max` below `price_min` is a 422 on `price_max`. With `convert=1`, a converted bound is never sent to the database above the price column's maximum (2,147,483,647 minor units): a larger upper bound is dropped for that listing currency, and a larger lower bound means no listing in that currency matches.

## Cart and checkout

| Method | Path | Access | Purpose |
|---|---|---|---|
| GET | `/cart` | — | cart grouped by maker; each item has `kind` (`product` \| `course` \| `workshop`), `issue` when it can't be bought |
| POST | `/cart/items` | — | add one of: `{product_uuid, variant_uuid?, quantity}` · `{course_uuid}` · `{workshop_uuid, quantity}` (quantity = seats) |
| PATCH · DELETE | `/cart/items/{item}` | — | change quantity / remove |
| POST | `/cart/claim` | user | merge the guest cart after login |
| POST | `/checkout/quote` | user | groups, delivery fees, totals, which payment methods are available and why not, `payment_timeout_hours` |
| POST | `/checkout` | user | place the order: `payment_method`, `delivery` (only when something ships), `expected_total_minor` (409 if prices changed) |

## Orders and sales

| Method | Path | Access | Purpose |
|---|---|---|---|
| GET | `/me/orders` | user | own orders |
| GET | `/me/orders/{number}` | user | order with groups, items, deliveries, download links; `payment_due_at` (unpaid online orders are cancelled then) and `expired_at` |
| POST | `/me/orders/{number}/cancel` | user | cancel while unpaid (online) or not shipped (COD) — releases stock and workshop seats |
| POST | `/me/orders/{number}/test-payment` | user | **local/testing only**: mark as paid; 409 after `payment_due_at` (the order is cancelled) |
| GET | `/me/orders/{number}/items/{item}/files/{file}` | user | download a paid digital file |
| GET | `/me/sales` | maker | own order groups |
| POST | `/me/sales/{group}/ship` · `deliver` · `cancel` | owner | fulfilment (`tracking_number`, cancel `reason`) |
| GET | `/admin/orders` | admin | all orders |

## Courses

| Method | Path | Access | Purpose |
|---|---|---|---|
| GET | `/courses` | — | published courses (`?q=&category=&maker=&sort=` + price filter) |
| GET | `/courses/{slug}` | — | course with outline; `enrollment` for students |
| GET | `/courses/{slug}/lessons/{lesson}` | preview lessons: anyone; others: student, owner, admin | lesson with materials, previous / next |
| GET | `/courses/{slug}/lessons/{lesson}/materials/{material}/file` | same as above | download a lesson file |
| POST · DELETE | `/courses/{slug}/lessons/{lesson}/complete` | student | mark / unmark a lesson done; returns progress |
| POST | `/courses/{slug}/certificate` | student | issue the certificate once all required lessons are done |
| GET | `/certificates/{number}` | — | public verification |
| GET | `/me/learning` | user | bought courses with progress |
| GET · POST | `/me/courses` | maker | list / create |
| GET · PUT · DELETE | `/me/courses/{uuid}` | owner | editor data (incl. `missing` requirements) |
| POST | `/me/courses/{uuid}/cover` · `submit` · `archive` · `relist` | owner | cover and lifecycle |
| POST | `/me/courses/{uuid}/modules` · `modules/reorder` | owner | curriculum: modules |
| PATCH · DELETE | `/me/course-modules/{module}` | owner | |
| POST | `/me/course-modules/{module}/lessons` · `lessons/reorder` | owner | curriculum: lessons |
| PATCH · DELETE | `/me/lessons/{lesson}` | owner | title, `is_required`, `is_preview` |
| POST | `/me/lessons/{lesson}/materials` | owner | `type`: `text` \| `video` (YouTube/Vimeo link) \| `file` \| `link` |
| PATCH · DELETE | `/me/lesson-materials/{material}` | owner | |
| GET | `/admin/courses` | admin | review queue |
| POST | `/admin/courses/{uuid}/approve` · `reject` · `archive` | admin | |

## Workshops

| Method | Path | Access | Purpose |
|---|---|---|---|
| GET | `/workshops` | — | upcoming, soonest first (`?q=&format=online\|offline&city=&category=&maker=` + price filter) |
| GET | `/workshops/{slug}` | — | page; `private` (meeting link, address, note) only for participants, owner, admin; `my_seats` |
| GET | `/me/bookings` | user | confirmed and cancelled bookings with everything needed to attend |
| GET · POST | `/me/workshops` | maker | list / create |
| GET · PUT · DELETE | `/me/workshops/{uuid}` | owner | editor data (`missing`, `seats_booked`) |
| POST | `/me/workshops/{uuid}/cover` · `submit` · `archive` · `relist` | owner | cover and lifecycle |
| POST | `/me/workshops/{uuid}/cancel` | owner | cancel for everyone (`reason`, 5+ characters) |
| GET | `/me/workshops/{uuid}/participants` | owner | confirmed participants, seats confirmed and pending |
| POST | `/me/workshops/{uuid}/sessions` | owner | `{starts_at, ends_at}` as local `YYYY-MM-DDTHH:mm` |
| PUT · DELETE | `/me/workshop-sessions/{session}` | owner | |
| GET | `/admin/workshops` | admin | review queue |
| POST | `/admin/workshops/{uuid}/approve` · `reject` · `archive` | admin | |

## Reviews

| Method | Path | Access | Purpose |
|---|---|---|---|
| GET | `/reviews?type=product\|course\|workshop&uuid=` | — | published reviews, newest first; `meta.summary` (average, count, distribution), `meta.mine`, `meta.can_review` |
| POST | `/reviews` | user | `{type, uuid, rating 1–5, body?}`: creates (201) or replaces (200) the user's single review; 409 when not eligible |
| DELETE | `/reviews/{uuid}` | author | |
| GET | `/me/maker-reviews` | maker | reviews of the maker's listings (`?unanswered=1`), each with `target` |
| PUT · DELETE | `/me/maker-reviews/{uuid}/reply` | owner | `{reply}`; the author is notified the first time |
| GET | `/admin/reviews` | admin | `?status=published\|hidden` |
| POST | `/admin/reviews/{uuid}/hide` · `restore` | admin | hide with `{reason}`; hidden reviews don't count in ratings |

Products, courses, workshops and maker profiles carry `rating: {average, count}`. `GET /products?sort=rating` sorts by it.

## Community

| Method | Path | Access | Purpose |
|---|---|---|---|
| GET | `/posts` | — | visible posts, newest first (`?feed=following` signed in, `?maker=slug`) |
| GET | `/posts/{uuid}` | — | one post (hidden ones: author and admins only) |
| GET · POST | `/posts/{uuid}/comments` | — · user | oldest first / `{body}` |
| DELETE | `/comments/{uuid}` | author, post owner | |
| PUT · DELETE | `/posts/{uuid}/like` | user | idempotent; returns `{liked, likes_count}` |
| GET | `/makers/{slug}/follow` | — | `{followers_count, is_following, follow_enabled, is_own}` |
| PUT · DELETE | `/makers/{slug}/follow` | user | follow (409 when the maker turned following off) / unfollow |
| GET | `/me/following` | user | makers the user follows |
| GET · POST | `/me/posts` | maker | own posts with `meta.followers_count` / create (multipart: `body`, `link_url?`, `product_uuid?`, `images[]` up to 6) |
| PUT · DELETE | `/me/posts/{uuid}` | owner | |
| POST · DELETE | `/me/posts/{uuid}/images` · `/images/{image}` | owner | add or remove one photo |
| GET | `/admin/community/posts` · `/comments` | admin | `?status=visible\|hidden` |
| POST | `/admin/community/posts/{uuid}/hide` · `restore`, `/admin/community/comments/{uuid}/hide` · `restore` | admin | hide with `{reason}` |

## Notifications

| Method | Path | Access | Purpose |
|---|---|---|---|
| GET | `/me/notifications` | user | newest first (`?unread=1`); each `{id, type, params, path, read_at, created_at}`, `meta.unread` |
| GET | `/me/notifications/unread-count` | user | for the bell |
| POST | `/me/notifications/{id}/read` · `/me/notifications/read-all` | user | |
| GET · PUT | `/me/notification-preferences` | user | every type with `mandatory` and `channels {in_app, mail}`; PUT `{preferences: {type: {channel: bool}}}` changes optional types only |

## Administration

| Method | Path | Access | Purpose |
|---|---|---|---|
| GET | `/admin/users` | admin | users (`?q=&role=&status=`) |
| PATCH | `/admin/users/{uuid}/role` | admin | change role |
| POST | `/admin/users/{uuid}/block` · `unblock` | admin | block with a reason / unblock |

## Not yet

Stripe webhooks have no endpoints yet.

## OpenAPI

The OpenAPI 3.1 spec (product-requirements §18) is generated by [Scramble](https://scramble.dedoc.co) from routes, form requests and resources: browse it at `/docs/api` in the local environment, or export it with `php artisan scramble:export` (written to `docs/05-api/openapi.json`, not committed; CI keeps it as a build artifact). This page stays the readable overview.
