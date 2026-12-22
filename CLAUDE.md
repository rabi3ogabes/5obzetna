# Project guide

Laravel 13 (PHP 8.3) movie/series streaming site. Arabic RTL front end (`APP_LOCALE=ar`,
strings in `lang/ar.json`), English admin (`AdminLocale` middleware). See README.md for features and setup.

## Conventions
- No front-end build: plain CSS/JS in `public/css` and `public/js`. Do not add Vite/Tailwind.
- Strict CSP (`app/Http/Middleware/SecurityHeaders.php`): no inline styles or `style=""` attributes;
  inline `<script>` only with `nonce="{{ $cspNonce }}"`. Add CSS classes instead.
- Cache stores are not allowed to unserialize objects (`config/cache.php`): cache arrays/IDs only, then load models.
- All admin rich text goes through `App\Support\HtmlSanitizer::clean()`; remote fetches through `App\Support\SafeHttp`.
- Video URLs go through `App\Support\VideoSource` (whitelisted hosts only).
- Per-request SEO data: inject `App\Support\Seo` in controllers (`set()`, `breadcrumb()`, `schema()`, `noindex()`).
- After saving a movie/page/category, call `SeoAuditService::auditModel()` so the admin score stays fresh.
- AI calls live in `app/Services/Ai` (Claude through the official `anthropic-ai/sdk`, images through `Http`).
  Read keys only with `AiSettings::secret()`: they are encrypted `secret_*` settings and must never reach a view or the cache.
  Generated images are drafts (`ImageDrafts`) until a form save claims them via `HandlesImages::storeImage()`.
  Tests must fake every AI call (Guzzle `MockHandler` for the SDK, `Http::fake()` for the rest).
- SMTP settings saved in Admin → Email (`App\Support\MailSettings`) override `.env` when the mail manager resolves;
  the password is the encrypted `secret_mail_password` setting, read only through `MailSettings::password()`.
- New public strings: add the Arabic translation to `lang/ar.json`.

## Commands
- `php artisan test` — feature + unit tests (sqlite in memory)
- `php artisan site:seo-audit` — scan every public page and store scores
- `php artisan site:admin {email}` — create or reset an admin
- `php artisan db:seed --class=DemoSeeder` — demo content (local only)
