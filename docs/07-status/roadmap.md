# Status and roadmap

State on **2026-12-01**. Update this file in every feature pull request.

## MVP status

Scope from [product-requirements.md §22](../01-product/product-requirements.md).

| Area | Status | Notes |
|---|---|---|
| E-mail / password auth, registration as buyer or maker | ✅ Done | |
| Google sign-in | ⏳ Not started | Socialite is installed; routes are commented out in `routes/api.php`; the button is inactive |
| Password reset, e-mail verification | ⏳ Not started | Mail is set up (notifications); these flows aren't built |
| Maker profiles and approval | ✅ Done | Draft → review → approved / changes requested / suspended |
| Physical and digital products, variants, stock, images, files | ✅ Done | Moderation like the other listings |
| Categories (2 levels, bilingual), tags | ✅ Done | Tags are not translated |
| Search and filters | ✅ Done | Products: text, category, maker, type, price, sort (incl. by rating). Courses: text, price. Workshops: text, format, city, price. Price ranges are per currency (no conversion) |
| Favorites | ✅ Done | Products, courses and workshops; tabs on the favorites page |
| Cart, multi-maker orders, delivery per maker | ✅ Done | Products, courses and workshop seats in one cart; one currency per cart; unpaid online orders expire after 24 h |
| Payment on delivery | ✅ Done | Rules in `PaymentPolicy` |
| Online payment (Stripe test mode) | ⏳ Not started | Deferred; a local-only test-payment button marks orders paid |
| Courses: curriculum, purchase, access, progress, certificates | ✅ Done | Video by YouTube/Vimeo link |
| Workshops: sessions, capacity, bookings | ✅ Done | Maker cancellation; no participant cancellation |
| Reviews and maker rating | ✅ Done | Products, courses, workshops; one editable review per target; maker replies; admin hiding |
| Community: posts, likes, comments, following | ✅ Done | Feed (all / following), post page, maker posts with photos and a product, admin hiding |
| Notifications (account + e-mail) | ✅ Done | Bell, inbox, preferences for optional types; e-mails need a queue worker; Mailpit in Docker |
| Administration and moderation | ✅ Done | Makers, products, courses, workshops, categories, users, all orders |
| Ukrainian and English | ✅ Done | Interface, API messages, maker content translations |
| EUR, USD, UAH | ✅ Done | Makers price in any of the three. Visitors can switch the display currency in the header: approximate prices at NBU rates (`rates:update`, twice a day). Checkout always charges the listing currency. The price filter still works per listing currency |

## Known gaps

Technical debt and risks, roughly by importance:

1. **No refunds.** Cancelled workshops and cancelled paid orders need a manual refund until Stripe arrives.
2. **E-mails are plain Laravel templates**, without the site's look, and nothing is sent to an administrator (new items in review queues aren't announced).
3. **No real-time updates.** The bell polls once a minute; there are no WebSockets.
4. **Module boundary leaks** — listed in [backend.md](../06-development/backend.md#known-boundary-exceptions).
5. **No OpenAPI spec.** [api-reference.md](../05-api/api-reference.md) is maintained by hand.
6. **Migrations are edited in place.** That's fine before the first deploy. After that, only add new migrations.
7. **No CI.** Tests, Pint, `vue-tsc` and `i18n:check` run locally only.
8. **No thumbnails.** Photos are capped at 2000 px, but cards still load the full image.
9. **Not ready for public launch:** footer pages (terms, privacy, delivery, about, contacts) are placeholders; no cookie consent, account deletion or data export (GDPR); no SEO meta tags, Open Graph or sitemap; no deployment, backups or error monitoring; frontend tests cover helpers, stores and key components but not pages; old notifications are never pruned.

## Test coverage of the key invariants

From [domain-rules.md §57](../02-architecture/domain-rules.md).

| Invariant | Covered |
|---|---|
| Maker cannot publish before approval | ✅ |
| Maker cannot change another maker's entity | ✅ products, courses, workshops, sales |
| Stock never negative / reserved at checkout | ✅ (guarded update + row lock on PostgreSQL) |
| Digital files only with a valid purchase | ✅ |
| Course access respects expiration | ✅ |
| Certificate only after completion | ✅ |
| Workshop capacity never exceeded | ✅ test suite; plus a manual race of 12 parallel bookings for 3 seats on PostgreSQL → exactly 3 |
| Several makers → several groups, each with its own delivery | ✅ |
| International orders can't use payment on delivery | ✅ |
| Historical order prices unchanged | ✅ snapshots |
| Unpaid orders release stock and seats on time | ✅ |
| Payment webhooks idempotent | ⏳ no webhooks yet |
| Review eligibility, rating, following, likes | ✅ |

## Next steps

| # | What | Size | Depends on |
|---|---|---|---|
| 1 | Stripe test mode: payment intents, webhooks, `payments` table, idempotency | L | — |
| 2 | Google sign-in, password reset, e-mail verification | S | — |
| 3 | Branded e-mail templates; notify administrators about review queues | S | — |
| 4 | Price filter in the visitor's display currency (convert the range to each listing currency) | S | — |
| 5 | CI pipeline on PostgreSQL (tests, Pint, type-check, i18n check); the Docker image can be reused | M | — |
