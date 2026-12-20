# LingkodHub project structure

LingkodHub has two parts that run side by side:

- **The API** (Laravel 12, PHP) in the project root. It owns the database (PostgreSQL), the rules and the data.
- **The website** (React + Vite) in `lingkodhub-frontend/`. It shows the pages and calls the API at `/api/...`.

`start-dev.bat` starts both, plus the booking scheduler. See "Running it" at the end.

There are three kinds of users, and both parts are organized around them:

| Role | Can do | Website pages | API controllers |
|---|---|---|---|
| Resident | find providers, book, pay, review | `pages/resident/` | `app/Http/Controllers/Api/` (top level) |
| Provider | answer requests, do jobs, manage services and hours | `pages/provider/` | `app/Http/Controllers/Api/Provider/` |
| Admin | approve providers, check payments, settle disputes, reports | `pages/admin/` | `app/Http/Controllers/Api/Admin/` |

---

## Where do I find...?

| I want to change... | Look in |
|---|---|
| A page's layout or text | `lingkodhub-frontend/src/pages/<role>/...` (the table further down maps routes to files) |
| Which URL shows which page | `lingkodhub-frontend/src/App.jsx` |
| The sidebar or top bar | `lingkodhub-frontend/src/layouts/` |
| An API address (what URL does what) | `routes/api.php` |
| What an API call does | the controller named in `routes/api.php`, in `app/Http/Controllers/Api/` |
| A booking rule (statuses, cancelling, rescheduling, completion) | `app/Models/Booking.php` and `app/Services/` |
| Money (payments, refunds, payouts, fees) | `app/Services/PaymentService.php`, `app/Services/ProviderBalance.php` |
| What the API sends back for a booking | `app/Http/Resources/BookingResource.php` |
| Notifications (texts and who gets them) | `app/Notifications/` |
| The scheduled job (expiry, reminders, no-shows, auto-confirm) | `routes/console.php` and `app/Services/BookingSweeper.php` |
| Admin settings (fee, wallets, booking rules) | `app/Models/Setting.php`, Settings page in `pages/admin/system/` |
| Dashboard, analytics and report figures | `app/Services/PlatformStats.php` |
| Database tables | `database/migrations/` (diagram in `docs/erd/`) |
| How a service is priced (per job, or per unit such as per aircon, and the most per booking) | `price_unit` and `max_quantity` in `database/seeders/data/service_catalog.json` (no unit = per job); the booking keeps `quantity`, `unit_price` and `price_unit` |
| The "prices cover the work only" texts | `PRICE_NOTE` and `PROVIDER_PRICE_NOTE` in `lingkodhub-frontend/src/utils/providers.js` |
| Where the service price ranges come from (Davao and Philippine rates, December 2026) | `docs/PRICE_SOURCES.md`; numbers in `service_catalog.json`; providers' prices outside a changed range are flagged (`outOfRange` in `Provider/ServicesController`) |
| Labour and parts on a price change or quote | `labor_price` and `parts` on `price_adjustments` (`PriceAdjustment::partLines()`); sent as `labor` + `parts` to `POST /provider/bookings/{id}/price-change`; shown by `PriceBreakdown` in `components/bookings/PriceChange.jsx` and on the receipt |
| Editing reviews and provider replies | `edited_at`, `reply`, `replied_at`, `reply_edited_at` on `reviews` (`Review::EDIT_DAYS` = 30, `replyData()`); `PUT /reviews/{id}` (resident), `PUT`/`DELETE /provider/reviews/{id}/reply`; `components/reviews/ReviewModal.jsx` (write or edit), `ReviewReply.jsx` (reply + Edited label), `ReplyEditor.jsx` (provider), styles in `Reviews.css` (rv-) |
| Problem reports (photos, provider answer, reports after completion) | `BookingCompletion::report()/answer()/resolveLate()`; `booking_disputes.after_completion/response/responded_at`, `bookings.completed_at`, photo stages `problem`/`answer` in `booking_images` (`BookingImage::signedPath()`); `POST /bookings/{id}/report-problem` and `POST /provider/bookings/{id}/report-answer` take `images[]`; frontend `components/bookings/JobConfirmation.jsx` + `ReportPhotos.jsx` (dp-), admin `pages/admin/operations/AdminDisputes.jsx` |
| Provider requests (business name change, new catalogue service) | `ProviderRequest` model + `App\Services\ProviderRequests`; `provider_requests` table, `provider_profiles.previous_business_name/business_name_changed_at`, `bookings.provider_name` (the name a booking was made under: `Booking::providerName()`); `GET/POST /provider/requests...`, `GET /admin/requests`, `POST /admin/requests/{id}/approve|decline`; frontend `components/provider/ProviderRequests.jsx` (pq-), `hooks/useProviderRequests.js`, admin `pages/admin/operations/AdminRequests.jsx` (aq-). Services added this way live only in the database, not in `service_catalog.json` |
| Logins, badges, demo data | Logins last 30 days (`config/sanctum.php`), expired ones pruned daily (`routes/console.php`); `api/client.js` sends a portal page with an ended login to `/login?session=expired&next=...` and fires `DATA_CHANGED` after every save, which `hooks/useRefreshSignal.js` (plus a 1-minute timer) uses to reload sidebar badges; default avatars are drawn locally (`utils/avatar.js`); `DemoProviderDocumentsSeeder` gives the demo provider a sample ID and selfie stamped "SAMPLE – DEMO DATA" (`database/seeders/data/demo/`) |
| Chat photos and admin chat reading | `MessageImage` model (private disk `message-images/`, signed links stable for 30-minute windows), `Message::MAX_PHOTOS` = 3, body optional; `App\Services\ChatTranscript` (read only, logs `chat.viewed` in the activity log); `GET /admin/bookings/{id}/messages`, `GET /admin/disputes/{id}/messages`; frontend `components/messages/BookingChat.jsx`, `MessagePhotos.jsx`, `ChatTranscript.jsx` (ct-) used by Booking Monitoring and Disputes |
| Real job times (time taken, provider's usual time, admin comparison) | `App\Services\JobTimes` (allowed times, typical real time, suggestions); `bookings.started_at/actual_minutes` (set in `Booking::changeStatus`), `provider_services.duration_minutes` (`ProviderService::minutes()/jobMinutes()`: what new bookings block); `PATCH /provider/services/{id}` with `duration_minutes`, `GET /admin/job-times`, `PATCH /admin/services/{id}/estimate`; frontend `ServiceTime` in `pages/provider/business/ServicesManagement.jsx`, `pages/admin/analytics/JobTimesCard.jsx` on Reports, `styles/job-times.css` (jt-). Changed estimates live only in the database, not in `service_catalog.json` |
| Partial refunds (price lowered after paying; a reported problem settled with an amount off) | `refunds` table and `app/Models/Refund.php`; created by `PaymentService::settleOverpayment()` when a job is completed (and when a payment is checked after that); dispute outcome in `BookingCompletion::resolve()`; charged to the provider in `ProviderBalance`; admin list on the Payments page, Refunds due tab |
| Days off (holidays, leave): what adding them does to bookings | `app/Services/DaysOff.php` (declines unanswered requests, refuses over accepted jobs); `provider_days_off` table; checked in `BookingSchedule::dayOff()`; page card `pages/provider/business/DaysOffCard.jsx` |
| How long a job blocks the provider, and the travel gap between jobs | `duration_minutes` in `service_catalog.json` (the longer end of `estimated_duration`, per unit for per-unit services); `bookings.duration_minutes` is the saved length; `BookingSchedule::GAP_MINUTES` |
| One account with two sides (resident and provider) | A side is a profile: `User::hasSide()`, `sides()`, `hasBothSides()`; `role` stays the sign-up role. `role:` middleware checks sides (`EnsureUserHasRole`). Adding a side: `POST /account/provider-side` (`BecomeProviderRequest`, same checks as a provider sign-up through `App\Services\ProviderApplications`) and `POST /account/resident-side` (`AccountSidesController`). Each side's chats and notifications: `GET /conversations?as=`, `GET /notifications?side=` (by the link's `/resident` or `/provider` prefix) with `meta.unreadBySide`; bookings by side: `Booking::scopeOnSide()`. You can't book your own service (`BookingController::store`), your own business is left out of your search and marked `isMine`. Frontend: `utils/sides.js` (last side used, remembered per account on the device), `hooks/useSideSwitch.js` (the switch button and its dot), pages `resident/account/BecomeProvider.jsx` (reuses `RegisterProvider.jsx` with `upgrade`) and `provider/account/AddResidentSide.jsx` |
| Which services are booked as an inspection, then quoted on site (and the inspection fee range) | `inspection_min_price` / `inspection_max_price` in `service_catalog.json` (null = a normal price); `Service::isQuoteBased()`, `bookings.quote_based`; quotes are `price_adjustments` with `kind` = `quote` (see `PriceChanges`); frontend helpers `isQuote`, `priceRange`, `QUOTE_NOTE` in `utils/providers.js` |
| Demo accounts, barangays, service catalogue, demo data, clean start | `database/seeders/` |
| Automatic ID check (reused, edited or fake IDs) | `app/Services/IdChecks.php` (checks on our server, the result), `app/Services/IdCheckAi.php` (optional Claude Haiku 5.5 check, needs `ANTHROPIC_API_KEY` and the applicant's consent), `ids:check` in `routes/console.php` (every minute, free checks only), `POST /admin/providers/{id}/id-check` (the only place the AI runs); shown by `components/admin/IdCheck.jsx` (`idc-`) in `ProviderReviewModal` and on Provider Management |
| Emails (look, confirmation, notification emails, the email switch) | One look for every email: `app/Mail/BrandedMail.php` + `resources/views/emails/branded*.blade.php` (logo `resources/email/logo-mark.png`). Confirmation: `VerifyEmailNotification` (link to the website's `/verify-email`, signed for 24 h), `App\Services\EmailVerification` (never fails the request), `EmailVerificationController` (`POST /email/verify/{id}/{hash}`, `POST /email/verification-notification`), `email-confirmed` middleware (`EnsureEmailIsConfirmed`) on booking, messages and becoming a provider; approval refused until confirmed. Notification emails: `AppNotification::emailed()` per class, `Channels/QueuedMailChannel` + `app/Jobs/SendNotificationEmail.php` (sent by the scheduler's `queue:work`), `users.email_notifications` (`PUT /account/email-notifications`). Commands `mail:test`, `email:confirm` in `routes/console.php`. Frontend: `components/account/EmailBanner.jsx` (in `MarketplaceLayout` and `PortalLayout`), `EmailSettings.jsx`, `Email.css` (em-), page `pages/public/VerifyEmail.jsx` |
| Tests | `tests/Feature/` (one file per feature, e.g. `PaymentTest.php`) |

---

## The API (Laravel)

The standard Laravel layout. Only the folders you will touch are listed here.

```
app/
  Http/
    Controllers/Api/        one controller per area, called from routes/api.php
      Admin/                admin-only endpoints (dashboard, users, payments, disputes, reports, settings, ...)
      Provider/             provider-only endpoints (bookings, earnings, insights, schedule, services, reviews)
      Concerns/             code shared by several controllers (listing bookings and reviews)
      *.php                 resident and shared endpoints (auth, bookings, messages, notifications, ...)
    Middleware/             EnsureUserHasRole: the role: check on routes
    Requests/               validation for the big forms (registration, new booking)
    Resources/              how models are turned into JSON (camelCase) for the website
  Models/                   one class per table, with relations and small helpers
  Services/                 the business rules, kept out of the controllers:
    AccountStatus           suspend / reactivate / archive / restore accounts
    BookingCompletion       resident confirms or reports a problem; admins resolve or cancel
    BookingSchedule         working hours, free time slots, job overlaps (length + travel gap), service areas
    BookingSweeper          the scheduled job (expire, no-show, remind, auto-confirm)
    PaymentService          every payment change (paid, refunded, price changes)
    PlatformStats           figures for the admin dashboard, Demand Analytics and Reports
    PriceChanges            provider proposes a new price (or quotes an inspected repair), resident approves
    ProviderBalance         what LingkodHub owes a provider, or the provider owes in fees
    Rescheduling            asking for and answering a new date/time
  Notifications/            in-app notifications (booking, payment, review, message, ...)
routes/
  api.php                   every API URL, grouped by role
  console.php               the bookings:sweep command and its schedule (every 5 minutes)
database/
  migrations/               the tables, in date order
  seeders/                  demo users, barangays (the official 182, seeders/data/davao_city_barangays.json), service catalogue;
                            DemoDataSeeder (optional full demo), CleanStartSeeder (catalogue + your admin only),
                            Concerns/ClearsUploads.php (empties the upload folders when the database starts over)
tests/Feature/              API tests (run: php artisan test)
docs/                       this guide and the database diagram (docs/erd)
```

How a request flows: **`routes/api.php`** (URL + role check) → **controller** (reads the request, checks it) →
**service / model** (does the work) → **resource** (shapes the JSON) → the website.

Uploaded government IDs, selfies and job photos are stored privately (`storage/app/private`). Only logos and
profile photos are public (`storage/app/public`).

---

## The website (React)

Everything lives in `lingkodhub-frontend/src/`:

```
main.jsx, App.jsx    start-up and the list of routes (URL -> page)
index.css            global styles (Bootstrap, icons, fonts)
api/client.js        the one place that talks to the API (adds the login token)
context/             app-wide state: who is logged in (AuthProvider), notifications (NotificationsProvider);
                     the *ContextObject.js files hold the bare contexts, so each .jsx file exports only components
hooks/               useAuth and useNotifications (read that state), and data loaders used by pages: useBooking,
                     useBookingList, usePlatform, useHighlights, ...
utils/               small helpers: dates, money (peso), status labels, report periods, focusFirstError (forms), ...
data/                fixed values: Davao City name/province/postal code, ID types (barangays come from GET /api/barangays)
layouts/             page frames: PublicLayout (header, mobile menu, footer, and the pl- buttons and colours the
                     landing and login pages use), MarketplaceLayout (resident), and PortalLayout, the admin and
                     provider frame (sidebar that collapses on desktop and is a drawer on phones, top bar with
                     search). AdminLayout and ProviderLayout only pass it their menu, search targets and shortcuts.
components/          pieces used by more than one page, grouped by topic:
  bookings/          time slot picker, reschedule, price change and repair quote, work photos, job confirmation, to-do list
  payments/          payment card and status badge
  messages/          booking chat (with photos), conversation list, admin read-only ChatTranscript
  notifications/     bell, list, item
  reviews/           star rating, write/edit review modal, provider replies
  marketplace/       provider card, avatar, filter panel
  admin/             payment settings, booking rules, provider review dialog
  provider/          job list, selfie capture (camera or upload, provider sign-up), name change and service suggestions
  register/          RegisterShell (the two-panel sign-up frame with the step list), RegisterResult
                     (the finished/closed card) and Register.css, used by both registration pages
  charts/            ColumnChart (the bar chart used by the dashboards)
  portal/            CommandPalette: the "Search or jump to" box in the portal top bar (Ctrl/Cmd K). A search
                     opens a list page with ?q=, and BookingMonitoring, ProviderManagement, UserManagement and
                     BookingRequests start their search box from it.
  common/            route guard (ProtectedRoute), loading spinner, sign-out button, Logo (the LingkodHub logo
                     used in every header, sidebar, footer and printout; the same mark is public/favicon.svg)
styles/              stylesheets shared by several pages (see "Styles" below)
pages/               one file per screen, by role, then by topic (table below)
```

### Pages and their URLs

**Public:** `pages/public/`

| URL | File |
|---|---|
| `/` | `LandingPage.jsx` (styles in `LandingPage.css`, lp-; real figures and latest reviews from `GET /api/highlights`) |
| `/login`, `/forgot-password`, `/reset-password` | `LoginPage.jsx` (styles in `LoginPage.css`, lgn-), `ForgotPassword.jsx`, `ResetPassword.jsx` (both reuse the login card; their own styles in `PasswordReset.css`, pw-) |
| `/register/resident`, `/register/provider` | `RegisterResident.jsx`, `RegisterProvider.jsx` |

**Resident:** `pages/resident/`

| URL | File |
|---|---|
| `/resident/dashboard` | `ResidentHome.jsx` (its bookings, shortcuts and "book again" come from `GET /resident/overview`, which also feeds the top bar's My Bookings and Messages counts) |
| `/resident/find-services` | `providers/FindServices.jsx` (search, categories, filters; the old `/resident/providers` directory forwards here) |
| `/resident/provider/:id` | `providers/ProviderProfile.jsx` (a provider's public page) |
| `/resident/book-service` | `bookings/BookService.jsx` |
| `/resident/bookings`, `/resident/bookings/:id` | `bookings/MyBookings.jsx`, `bookings/BookingDetails.jsx` (the "what happens next" banner text is in `bookings/nextStep.js`; the progress stepper is `components/bookings/BookingProgress.jsx`) |
| `/resident/profile`, `/resident/reviews` | `account/ResidentProfile.jsx`, `account/ResidentReviews.jsx` |
| `/resident/become-provider` | `account/BecomeProvider.jsx` (add a business to this account) |
| `/resident/messages`, `/resident/notifications` | `inbox/ResidentMessages.jsx`, `inbox/ResidentNotifications.jsx` |

**Provider:** `pages/provider/`

| URL | File |
|---|---|
| `/provider/dashboard` | `ProviderDashboard.jsx` |
| `/provider/requests`, `/provider/booking/:id` | `jobs/BookingRequests.jsx`, `jobs/JobDetails.jsx` |
| `/provider/todays-schedule` | `jobs/TodaysSchedule.jsx` |
| `/provider/service-in-progress/:id` | `jobs/ServiceInProgress.jsx` (old link, redirects to the job page) |
| `/provider/services`, `/provider/schedule`, `/provider/profile` | `business/ServicesManagement.jsx`, `business/WorkingHours.jsx`, `business/BusinessProfile.jsx` |
| `/provider/earnings`, `/provider/analytics`, `/provider/reviews` | `insights/ProviderEarnings.jsx`, `insights/ProviderAnalytics.jsx`, `insights/ProviderReviews.jsx` |
| `/provider/messages`, `/provider/notifications` | `inbox/ProviderMessages.jsx`, `inbox/ProviderNotifications.jsx` |
| `/provider/book-services` | `account/AddResidentSide.jsx` (add a home address to book services) |

**Admin:** `pages/admin/`, grouped like the admin sidebar

| URL | File |
|---|---|
| `/admin/dashboard` | `AdminDashboard.jsx` |
| `/admin/bookings`, `/admin/payments`, `/admin/disputes` | `operations/BookingMonitoring.jsx`, `operations/AdminPayments.jsx`, `operations/AdminDisputes.jsx` |
| `/admin/providers`, `/admin/users` | `operations/ProviderManagement.jsx`, `operations/UserManagement.jsx` |
| `/admin/analytics`, `/admin/reports`, `/admin/reports/print` | `analytics/DemandAnalytics.jsx`, `analytics/Reports.jsx`, `analytics/ReportPrint.jsx` |
| `/admin/settings`, `/admin/notifications` | `system/Settings.jsx`, `system/AdminNotifications.jsx` |

**Shared:** `pages/common/PaymentReceipt.jsx`, the printable receipt at `/resident/bookings/:id/receipt` and
`/provider/booking/:id/receipt`.

### Styles

- **All CSS is global.** Every stylesheet ends up in one bundle, so a class defined anywhere applies everywhere.
  Newer styles use a short prefix to avoid clashes: `pv-` (cards and charts), `ra-` (resident account),
  `rr-` (resident lists), `pc-` (payments), `wp-` (work photos), `ts-` (time slots), `rs-` (reschedule), `pa-` (price change), `bk-` (quantity picker on the booking page),
  `mp-` (the resident frame: top bar, account menu, phone tab bar, footer), `rx-` (shared resident page pieces in `styles/resident-ui.css`), `rh-` (resident home), `rf-` (Find Services), `rb-` (My Bookings), `bd-` (resident booking details), `bp-` (booking progress stepper), `lkh-` (the logo), `shl-` (the admin/provider frame), `rg-` (the registration pages; their older form classes are restyled
  under `.rg-main`), `sd-` (account sides: your own business seen from the booking side).
- Older stylesheets share plain names such as `.user-name`, `.provider-name`, `.provider-rating`, `.price-value`
  and `.section-title`, and those rules leak between pages. A component that uses such names scopes its rules
  under its own root class (see `ProviderCard.css`, the "Scoped fixes" at the end of `ProviderProfile.css`,
  and `.sidebar-footer .user-name` in `AdminLayout.css`). If a page looks wrong, check whether another
  stylesheet uses the same class name.
- A stylesheet next to a page (e.g. `bookings/MyBookings.css`) belongs to that page.
- A stylesheet at the root of a role folder is shared by that role's pages: `pages/provider/ProviderPages.css`,
  `pages/resident/ResidentLists.css`.
- `src/styles/` holds the stylesheets shared across roles:
  - `page-base.css`: page header and breadcrumbs, KPI cards
- The Inter font ships with the app (`@fontsource/inter`, weights 400-800, imported in `main.jsx`), so no page asks
  Google Fonts for it and pages look the same offline.
  - `data-tables.css`: tables, filter bars, status badges, action buttons, settings cards
  - `cards-and-charts.css`: the `pv-` cards, stat tiles, tables, column charts, modals and alerts
  - `resident-account.css`: the resident account page and "needs your action" lists
  - `resident-ui.css`: the `rx-` building blocks of the resident pages (page title, cards, buttons, tabs, search box, empty states), loaded by `MarketplaceLayout`
  - `job-times.css`: the `jt-` usual-time box on Services & Prices and the Job times table on admin Reports
  - `legacy-shared.css`: old classes that a few pages still rely on (see the note at the top of the file)

### Conventions

- Pages load data with `api` from `api/client.js`, usually through a hook in `hooks/`, and show errors with
  `getErrorMessage`.
- Dates in Davao City time; money with `peso()` from `utils/providers.js`.
- The website checks the role on every route (`ProtectedRoute`), and the API checks it again on every endpoint.

---

## Running it

1. Double-click `start-dev.bat`, or run `start-dev.bat 8001 5174` if ports 8000/5173 are in use. It opens three
   windows: the API, the scheduler and the website.
2. Demo logins (password `demo123`): `resident@demo.com`, `provider@demo.com`, `admin@demo.com`. For a fuller demo,
   `php artisan db:seed --class=DemoDataSeeder`; to start over, `php artisan migrate:fresh --seed`; for a real start
   with only your admin account, `php artisan migrate:fresh --seeder=CleanStartSeeder` (see the README).
3. After pulling new code: `composer install`, `php artisan migrate`, and `npm install` in `lingkodhub-frontend/`.
4. Tests: `php artisan test` (API) and `npm run lint` / `npm run build` in `lingkodhub-frontend/` (website).
