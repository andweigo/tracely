# Putting Tracely online (Vercel)

Three Vercel projects are made from this one repository:

| Project | Root Directory | What it is |
| --- | --- | --- |
| `tracely-api` | (repository root) | API and Admin portal, built from `Dockerfile.vercel` |
| `tracely-web` | `web` | Staff web app |
| `tracely-site` | `site` | Promo page (optional) |

The web app's address is `tracely-web-two.vercel.app`. **`tracely-web.vercel.app` belongs to someone else**, so never give it to staff.

## 1. Database

Create a free **TiDB Cloud** Starter instance (MySQL-compatible) in **Singapore**, where the API also runs. In its SQL Editor run `CREATE DATABASE tracely;`. Then open **Connect** and keep the host, user name and generated password.

## 2. Email that sends the codes

Any Gmail works; a new one just for Tracely is best.

1. Turn on **2-Step Verification** in the Google account's Security page.
2. Open <https://myaccount.google.com/apppasswords>, create an app password named `Tracely`, and copy the 16 letters.

## 3. `tracely-api` settings

Vercel → project → Settings → Environment Variables:

| Name | Value |
| --- | --- |
| `APP_KEY` | output of `php artisan key:generate --show` (run in `backend`) |
| `APP_URL` | `https://tracely-api.vercel.app` |
| `CORS_ALLOWED_ORIGINS` | `https://tracely-web-two.vercel.app` |
| `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | from step 1 |
| `MAIL_USERNAME` | the Gmail address |
| `MAIL_PASSWORD` | the 16-letter app password |
| `ADMIN_EMAIL` | your email; it becomes the first System Admin |
| `CRON_SECRET` | any long random text |

Everything else is already set in `Dockerfile.vercel`.

## 4. `tracely-web` and `tracely-site` settings

- `tracely-web`: `VITE_API_BASE_URL` = `https://tracely-api.vercel.app/api/v1`
- `tracely-site`: `VITE_WEB_APP_URL` = `https://tracely-web-two.vercel.app`, `VITE_API_URL` = `https://tracely-api.vercel.app`

These are already set. If an address ever changes, update it in steps 3 and 4 and in `mobile/src/config/ApiConfig.ts`.

## 5. First sign-in

Open the web app, tap **Forgot password**, enter `ADMIN_EMAIL`, and set your password with the emailed code. Then sign in at `https://tracely-api.vercel.app/admin`.

## Good to know

- Files can be up to 4 MB each (Vercel's request limit) and are kept in the database.
- Alerts for stalled documents run once a day at 5 AM, and whenever an admin opens the portal.
- After a quiet period the first page takes some seconds while the server starts. The very first start also creates every table, so it can take a minute or two.
- Changing a setting only takes effect after a redeploy.
