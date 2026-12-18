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
   cd lingkodhub-frontend && npm install
   ```
3. Start everything with `start-dev.bat`: the API, the booking scheduler and the website. If ports 8000/5173 are
   taken, run `start-dev.bat 8001 5174`.
4. Log in with a demo account (password `demo123`): `resident@demo.com`, `provider@demo.com` or `admin@demo.com`.

## Email (password reset)

"Forgot password?" emails a link to the website's `/reset-password` page. The link expires after 60 minutes and
works once.

- `FRONTEND_URL` in `.env` must be the website's address, so the link opens the right page
  (`http://localhost:5174` if you started with `start-dev.bat 8001 5174`).
- With `MAIL_MAILER=log` (the default) nothing is sent: the email is written to `storage/logs/laravel.log`.
  Search it for `reset-password?token` to find the link.
- To send real email, set the SMTP settings in `.env`, for example for Gmail with an app password:
  ```
  MAIL_MAILER=smtp
  MAIL_HOST=smtp.gmail.com
  MAIL_PORT=587
  MAIL_USERNAME=your.address@gmail.com
  MAIL_PASSWORD=your-16-character-app-password
  MAIL_FROM_ADDRESS=your.address@gmail.com
  ```

## Tests

- API: `php artisan test`
- Website: `npm run lint` and `npm run build` in `lingkodhub-frontend/`
