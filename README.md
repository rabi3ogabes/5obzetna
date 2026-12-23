# Cinema — movie & series streaming website (Laravel)

An Arabic-first (RTL) website for watching movies and series, with a complete admin panel:
visitor analytics, SEO checklist and score for every page, contact/suggestion forms,
email/phone subscriber collection with newsletters, and a URL importer.

> **Content rights.** The site plays videos from YouTube, Vimeo, Dailymotion, direct files
> or embed hosts **you** whitelist. Only publish videos you have the right to distribute.
> The importer takes only the *facts* of a page (title, year, type, genres, director, cast, running
> time) into unpublished drafts. The source's text, images and video streams are never copied: new text
> is written by you or by Claude, posters are drawn new by the AI image provider, and videos must be
> ones you have the rights to use (for example the channel's official YouTube upload). The source
> site's `robots.txt` is respected.

## Features

**Visitors**
- Home page with hero slider, "recently added", featured, most-watched and one row per category
- Category pages (sorting, pagination), movie / series pages with episodes list and player
- Live search with suggestions, contact form, suggestion form, "report a problem" form
- Subscribe popup + footer form (email and/or phone/WhatsApp, explicit consent, one-click unsubscribe)
- Policy pages: privacy, terms, DMCA, cookies, disclaimer, about (editable in the admin)
- Cookie consent bar, fully responsive, dark theme, self-hosted Arabic font (Tajawal)

**Admin** (`/admin` by default — change it with `ADMIN_PATH`)
- Dashboard: online now, visitors today / 30 days, page views, chart, top pages, latest messages
- Analytics: daily chart, top pages, referrers, countries, devices, browsers (today → 365 days)
- Movies & series (with episodes), categories, pages — each with a live Google preview and SEO fields
- **SEO checklist**: ~18 on-page checks for every page (title, description, H1, canonical,
  Open Graph, JSON-LD, alt texts, word count, internal links, focus keyword…) giving a
  0–100 score per page, a technical site checklist (HTTPS, sitemap, robots, Search Console…)
  and a **website score**. Re-scan one page or the whole site; a full scan also runs nightly.
- Messages inbox (contact / suggestion / report)
- Subscribers: search, filter, enable/disable, **CSV export** (for SMS/WhatsApp tools)
- Send updates: write a newsletter, send a test, send to all email subscribers (queued, with unsubscribe link and `List-Unsubscribe` header)
- Import from URL: paste page links or a listing page, pick links, import as drafts
- Website crawl: type a site's address and the crawler follows its sitemap, links, sub-links and
  sub-sub-links (depth and page limit you choose, one page a second, robots.txt obeyed), recognises film
  and series pages (schema.org / Open Graph / address) and saves each as a draft (bilingual titles split,
  films and series filed into a category each), optionally with original
  Arabic text by Claude and a new AI poster; live progress, stop and resume (queue worker required)
- **AI content** (✨ AI assistant on movie, page and category forms): Claude writes the
  description / page content, short summary, meta title, meta description and focus keyword
  in Arabic; Nano Banana (Google Gemini API) or Higgsfield generates posters and backdrops.
  Everything lands in the form for review; nothing is published until you click Save.
  Keys, models, effort, house style and image style are edited in **Admin → AI content**,
  with a usage log (requests, tokens, errors).
- Settings: name, logo, description, social links, Google Analytics / Search Console / Bing verification, allowed video embed hosts

**SEO built in**: clean Arabic (Unicode) URLs, unique titles/descriptions, canonical URLs,
Open Graph + Twitter cards, JSON-LD (WebSite + SearchAction, Organization, Movie,
TVSeries, TVEpisode, BreadcrumbList, CollectionPage), XML sitemap index with image sitemap,
`robots.txt`, RSS feed, `noindex` on search/filters/admin, fast server-rendered pages,
lazy images, no render-blocking third-party assets.

**Security**: strict Content-Security-Policy with nonces, HSTS (on HTTPS), X-Frame-Options,
CSRF everywhere, rate-limited forms and login (lockout after 5 failures), honeypot + timing
spam guard (no captcha needed), HTML sanitizer for all rich text, SSRF-safe importer (public
IPs only, DNS pinning, size limits), video embeds restricted to a whitelist and sandboxed,
encrypted sessions, hashed IPs in analytics (no raw IPs stored), CSV formula-injection guard,
admin pages `no-store` + `noindex`, AI API keys encrypted at rest and write-only in the admin.

## Requirements

PHP 8.3+ with `pdo_sqlite` or `pdo_mysql`, `mbstring`, `dom`, `curl`, `fileinfo`, `gd` not required.
Composer 2. MySQL 8 / MariaDB 10.6+ recommended in production (SQLite works for small sites).

## Install

```bash
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
```

Edit `.env`: `APP_URL` (with `https://`), database settings, `ADMIN_PATH`, `ADMIN_EMAIL`,
`ADMIN_PASSWORD`, mail settings (`MAIL_*`) and, in production, `APP_ENV=production` and
`APP_DEBUG=false`.

For the live site on **5obzetna.atharqatar.net**, the important `.env` lines are:

```dotenv
APP_NAME="5obzetna"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://5obzetna.atharqatar.net
SESSION_SECURE_COOKIE=true
MAIL_FROM_ADDRESS="no-reply@atharqatar.net"
# Catalogue import jobs with AI can take several minutes each
DB_QUEUE_RETRY_AFTER=900
```

`APP_URL` must be exactly this (https, no trailing slash): canonical links, the sitemap,
Open Graph tags, `robots.txt` and unsubscribe links are all built from it. Point the domain's
web root at the `public/` folder, not the project root. If the site sits behind Cloudflare,
also set `TRUSTED_PROXIES` (see below).

```bash
php artisan migrate --seed        # tables, categories, policy pages, first admin from .env
php artisan storage:link          # public URLs for uploaded posters
php artisan site:admin you@example.com   # (optional) create/reset another admin
```

Optional demo content for local testing: `php artisan db:seed --class=DemoSeeder`.

Tidy imported drafts (split "Latin name Arabic name" titles, file uncategorised films and series):

```bash
php artisan site:tidy-imports --movie-category="أفلام عربية" --series-category="مسلسلات تونسية" --dry-run
```

### Background jobs and scheduler (production)

```bash
# cron (every minute)
* * * * * cd /path/to/site && php artisan schedule:run >> /dev/null 2>&1
```

```bash
# queue worker (supervisor/systemd) – needed to send newsletters
php artisan queue:work --tries=1 --max-time=3600
```

The scheduler runs the nightly SEO scan, prunes visits older than 400 days and old failed jobs.

### Go-live checklist for Google

1. Serve the site over HTTPS only and set `APP_URL=https://5obzetna.atharqatar.net`, `APP_ENV=production`.
2. Admin → Settings: site name, description, logo, default share image, contact email.
3. Add the site to Google Search Console, paste the verification code in Settings, then submit `https://5obzetna.atharqatar.net/sitemap.xml`.
4. Admin → SEO checklist → *Scan whole site*, fix the red/orange items first.
5. For every title: poster (2:3), backdrop, a unique description (150+ words), focus keyword.

Outside `APP_ENV=production` the site sends `Disallow: /` in `robots.txt` so staging copies are never indexed.

### Email (SMTP)

Open **Admin → Email**, fill in the mail server, tick **Use these settings**, save, then press
**Send test email**. These settings override the `MAIL_*` lines in `.env`; the password is stored
encrypted with `APP_KEY` and never shown again. For BillionMail on the Athar Design server use
`mail.atharqatar.net`, SSL/TLS, port 465, and the mailbox's full address and password.
Contact-form notifications go to the **Contact email** set in Admin → Settings.

### AI content (optional)

Open **Admin → AI content** and paste your keys; they are stored encrypted with `APP_KEY` and
never shown again (re-enter them if you change `APP_KEY`). Alternatively set them in `.env`:

| Provider | What it does | Key | `.env` fallback |
|---|---|---|---|
| Claude API | Text and SEO fields | [Claude Console](https://platform.claude.com/settings/keys) | `ANTHROPIC_API_KEY` |
| Nano Banana (Gemini API) | Posters and backdrops | [Google AI Studio](https://aistudio.google.com/apikey) (billing enabled) | `GEMINI_API_KEY` |
| Higgsfield API | Posters and backdrops | [Higgsfield Cloud](https://cloud.higgsfield.ai/) key + secret | `HF_API_KEY`, `HF_API_SECRET` |

- Default Claude model: Claude Opus 5.6 (Sonnet 5.6 and Haiku 5.5 can be chosen). Opus 5.6
  needs an API organization with standard 30-day data retention; under zero data retention
  choose another model.
- The Nano Banana model ID and the Higgsfield model path are editable, so a new model version
  only needs its ID pasted in the settings.
- The server must reach `api.anthropic.com`, `generativelanguage.googleapis.com` and
  `api.higgsfield.ai` over HTTPS. Generation runs inside the web request (up to ~2–3 minutes
  for images), so allow at least 240 s in PHP-FPM / your proxy (`request_terminate_timeout`,
  `proxy_read_timeout`).
- Each admin is limited to 10 AI requests per minute and 300 per day. Unused generated images
  are deleted by the scheduler after two days.

### Behind Cloudflare or a load balancer

Set `TRUSTED_PROXIES=*` (or the proxy IPs) only when the server accepts traffic exclusively
from that proxy; otherwise leave it empty so visitors cannot spoof their IP.

## Development

```bash
php artisan serve
php artisan test
```

There is no front-end build step: CSS and JS live in `public/css` and `public/js`.
