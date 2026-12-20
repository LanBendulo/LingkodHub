# LingkodHub

A home-services marketplace for Davao City. Residents find and book local service providers (plumbing,
electrical, cleaning and more), pay in cash, GCash or Maya, and leave reviews. Providers manage their requests,
jobs, prices and working hours. Admins approve providers, check payments, settle disputes and follow demand
across the city's barangays.

- **API:** Laravel 12 (PHP 8.2) with PostgreSQL, in this folder.
- **Website:** React + Vite, in `lingkodhub-frontend/`.

**New to the code?** Start with [docs/PROJECT_STRUCTURE.md](docs/PROJECT_STRUCTURE.md). It shows where
everything lives and which file shows which page. The database diagram is in [docs/erd/](docs/erd/).

## Getting started

1. Copy `.env.example` to `.env` and fill in the PostgreSQL connection.
2. Install and set up:
   ```
   composer install
   php artisan key:generate
   php artisan migrate --seed
   php artisan storage:link
   cd lingkodhub-frontend && npm install
   ```
   `storage:link` makes uploaded profile photos and business logos viewable. Git doesn't keep that link, so every
   new copy needs it once; without it those pictures show as broken images.
3. Start everything with `start-dev.bat`: the API, the booking scheduler and the website. If ports 8000/5173 are
   taken, run `start-dev.bat 8001 5174`.
4. Log in with a demo account (password `demo123`): `resident@demo.com`, `provider@demo.com` or `admin@demo.com`.

## After pulling updates

If you already had LingkodHub running and pulled newer code, run these once before starting it again:

```
composer install
php artisan migrate
php artisan db:seed --class=DemoProviderDocumentsSeeder
cd lingkodhub-frontend && npm install
```

- `migrate` adds the new database tables and columns. Until it runs, the app shows errors.
- `npm install` adds new website packages (for example the Inter font, which now ships with the app).
- The seeder gives the demo provider a sample ID and selfie (marked "SAMPLE – DEMO DATA") if your database was set
  up before they existed. It is safe to run again: nothing is added twice.
- If photos and logos show as broken images, also run `php artisan storage:link`.

## Demo data and starting over

**Fill the app for a demo.** This adds 4 more providers, 3 more residents and 17 bookings at every step, with
payments, chats, reviews and notifications. It also adds a provider application and a name-change request for an
admin to review:

```
php artisan db:seed --class=DemoDataSeeder
```

- Every account's password is `demo123`. The three usual demo accounts get the most to look at. `resident@demo.com`
  has a job to confirm, a job under way, a payment to send and a review to write.
- The new accounts:
  - residents: `ana.reyes@demo.com`, `carlo.mendoza@demo.com`, `liza.bautista@demo.com`
  - providers: `ramon.reyes@demo.com`, `paolo.garcia@demo.com`, `grace.villanueva@demo.com`, `jun.navarro@demo.com`
  - waiting for approval: `lito.ramos@demo.com`
- Booking dates are set around the day you run it, so add it shortly before a demo. Running it again does nothing.
- Every name, phone number, address and photo is made up. The work photos are stamped "SAMPLE WORK PHOTO – DEMO DATA".

**Start over with only the demo accounts** (this removes the demo data and anything else in the database):

```
php artisan migrate:fresh --seed
```

**Start for real, with no demo accounts.** This keeps the barangays and the service catalog and creates one admin
account: yours. Residents and providers then sign up through the app.

```
php artisan migrate:fresh --seeder=CleanStartSeeder
```

It asks for your name, email, mobile number and password. To run it without questions (for example on a server),
set `ADMIN_FIRST_NAME`, `ADMIN_LAST_NAME`, `ADMIN_EMAIL`, `ADMIN_PHONE` and `ADMIN_PASSWORD` for that one command.
Don't leave the password in `.env` afterwards.

> **`migrate:fresh` deletes everything:** every table and every uploaded file (IDs, selfies, photos, logos). It
> cannot be undone. If the database holds anything you want to keep, back it up first. Keep the backup **outside** the
> project folder, because it contains people's details and must never be committed:
>
> ```
> & "C:\Program Files\PostgreSQL\17\bin\pg_dump.exe" -h 127.0.0.1 -U postgres -F c -f C:\Backups\lingkodhub.dump lingkodhub
> ```
>
> - It asks for the database password. Don't type the password into the command.
> - The backup doesn't include uploaded files, so also copy the `storage\app` folder.
> - To restore later: `pg_restore -h 127.0.0.1 -U postgres --clean --if-exists -d lingkodhub C:\Backups\lingkodhub.dump`

## Sending emails

LingkodHub sends these emails, all with the LingkodHub logo and colors:

- **Confirm your email:** after signing up and after changing the email. The link works for 24 hours. Until it is
  opened, the person can look around but can't book, send messages or apply as a provider, and an admin can't approve
  their business. A yellow bar at the top of every page offers **Resend link**. Accounts made before this feature count
  as confirmed.
- **Reset your password:** from "Forgot password?". The link works once, for 60 minutes.
- **Important notifications:** a copy of the in-app notifications people must act on or must know about (a new
  request, accepted, declined or cancelled jobs, reminders, reschedule and price or quote requests, payments, refunds,
  problem reports, provider applications and requests, payouts). Chat messages and reviews are not emailed. Each person
  can turn these off under **Email notifications** (residents and providers on their profile page, admins in
  Settings > My emails). They only go to confirmed addresses. The demo accounts have them turned off, because their
  addresses aren't real (and loading the demo data sends no emails).

Notification emails wait in a queue and the scheduler sends them within about a minute (`start-dev.bat` starts the
scheduler). The confirmation and password emails go out straight away.

**While developing**, `MAIL_MAILER=log` (the default) sends nothing: every email is written to
`storage/logs/laravel.log`. To confirm an account without the email, run:

```
php artisan email:confirm someone@example.com
```

`FRONTEND_URL` in `.env` must be the website's address so the links in emails open the right page
(`http://localhost:5174` if you started with `start-dev.bat 8001 5174`).

**To send real emails**, put the settings of an email account in `.env`, then clear the settings cache and send a
test email:

```
php artisan config:clear
php artisan mail:test you@example.com
```

- **Gmail** (good for testing, about 500 emails a day): turn on 2-Step Verification for the Google account, then
  create an app password at https://myaccount.google.com/apppasswords.
  ```
  MAIL_MAILER=smtp
  MAIL_HOST=smtp.gmail.com
  MAIL_PORT=587
  MAIL_USERNAME=your.address@gmail.com
  MAIL_PASSWORD=your-16-character-app-password
  MAIL_FROM_ADDRESS=your.address@gmail.com
  MAIL_FROM_NAME=LingkodHub
  ```
- **Brevo** (free plan, about 300 emails a day, better for a live site): make an account at https://www.brevo.com,
  add and confirm the sender address, then copy the SMTP login and create an SMTP key under SMTP & API.
  ```
  MAIL_MAILER=smtp
  MAIL_HOST=smtp-relay.brevo.com
  MAIL_PORT=587
  MAIL_USERNAME=your-brevo-smtp-login
  MAIL_PASSWORD=your-brevo-smtp-key
  MAIL_FROM_ADDRESS=the-sender-you-confirmed@example.com
  MAIL_FROM_NAME=LingkodHub
  ```

The password or key is a secret: it belongs only in `.env`, which is never committed. On a server, keep the scheduler
running (a cron entry for `php artisan schedule:run` every minute), or run `php artisan queue:work` as a service.

## Automatic ID check

When someone applies as a provider, LingkodHub checks their ID photos within a minute and shows the result to the
admin in the application's review window. A badge on the Provider Management list shows it too. It only advises:
the admin still compares the ID with the selfie and decides.

- **Always on, on this server:** it looks for the same ID picture in another provider's application (even resized or
  re-saved), photo-editing apps named in the file (for example Photoshop or Canva), pictures saved again after they were
  taken, the front and back being the same picture, and pictures too small to check.
- **Optional AI check, only when an admin asks:** Claude Haiku 5.5 (by Anthropic) looks at the photos for signs of editing. For example, it checks for
  pasted-in text or photos, a wrong layout, a photo of a screen, an expired ID, or a name that doesn't match. It runs
  only for applicants who ticked the consent box on the sign-up form. Only the ID photos, the ID type and the
  applicant's name are sent. New applications get only the free checks above. The AI runs when an admin presses
  **Check with AI** (or **Check again**) in the review window, so you pay only for the IDs you actually look at.
  - To turn it on, create an API key in the [Claude Console](https://platform.claude.com/) and add it to `.env`:
    `ANTHROPIC_API_KEY=your-key`. Then restart the API. Each check costs well under one US cent (roughly 0.1 to 0.3
    cents; the exact amount depends on the photos).
  - For a sharper but about 40 times pricier check, add `ID_CHECK_MODEL=claude-opus-5-5` to `.env`.
  - Without a key, everything else still works and the admin sees "AI check is off".
- The free checks on new applications need the scheduler (`start-dev.bat` starts it). Admins can also press
  **Check again** in the review window at any time. Providers approved before this feature show **Run check**.

## Tests

- API: `php artisan test`
- Website: `npm run lint` and `npm run build` in `lingkodhub-frontend/`
