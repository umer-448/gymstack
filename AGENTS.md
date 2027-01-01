# GymStack handoff

Read this file before changing anything. It is the product context for the next session or another AI tool. `api/AGENTS.md` is only Laravel Boost's stub. Ignore it for product decisions.

The owner writes in Roman Urdu. Reply in easy Roman Urdu. Do the work. Do not ask for permission again. Approvals such as "yes", "proceed", "/always-approve", and "/always allow" already mean continue.

## What this is

GymStack replaces the owner's TecFolk TecGym subscription. It is a multi-gym SaaS: one platform owner adds gyms, and each gym's staff run the desk.

One portal. Login decides the menu. A platform user (`is_platform`) sees Gyms, Payment plans, and Profile. Gym staff see the desk. There is no second website.

Live TecGym is https://tecgym.app. The old share link https://share.google/dYSPxPaQMzAP1BG9J resolves there. That site is read-only. Never POST, PUT, or DELETE to it. Never log into it to change data. Their branch export flag was `isExportEnabled: false`. They will export old data later and import it here. Staff passwords from TecGym are discarded. Do not store or repeat TecGym, GitHub, or sudo passwords.

Repo: https://github.com/umer-448/gymstack (public). SSH remote: `git@github.com:umer-448/gymstack.git`.

Do not touch `/home/umer/Documents/ingenewit_next` or any ingenewit database. This session was once opened from that folder by mistake. All GymStack code lives in `/home/umer/Documents/gymstack`.

## Stack

- API: Laravel 13, PHP 8.5, Sanctum, Scramble. Code in `api/`. Prefix `/api/v1`.
- Desk: Next.js 15.5, React 19. Code in `web/`.
- REST plus Swagger is mandatory. Swagger: http://127.0.0.1:8088/swagger. OpenAPI: http://127.0.0.1:8088/docs/api.json.
- Every table comes from a migration. Do not create tables by hand.
- Open source only. No paid SMS, no paid WhatsApp API, no payment gateway.
- WhatsApp is a `wa.me` link (`api/app/Support/WhatsApp.php`).
- Member payments are cash, bank, card, wallet, or an uploaded transfer proof. The plan price is the SaaS license, separate from member fees.
- Timezone `Asia/Karachi` (`api/config/app.php`). Currency PKR.
- One git root. There is no nested `api/.git` or `web/.git`.

## Run

API: http://127.0.0.1:8088. Desk: http://127.0.0.1:3010.

```bash
cd /home/umer/Documents/gymstack/api
php artisan serve --host=127.0.0.1 --port=8088
```

PHP reloads on the next request. Restart artisan only if that process is dead.

The desk production server ignores source edits until a rebuild:

```bash
export NVM_DIR="$HOME/.nvm"
. "$NVM_DIR/nvm.sh"
nvm use 22
cd /home/umer/Documents/gymstack/web
npx next build
npx next start -H 127.0.0.1 -p 3010
```

Use Node 22.23.5 in the same shell as `next build` and `next start`. Node 24 and 26 crash `next build` with SIGSEGV or SIGTRAP. Node 22 can also segfault once during "Collecting build traces" or lint. Retry once. Do not treat one segfault as a code failure. `npm run dev` is fine for local editing, but the running desk on port 3010 has been `next start`. Do not leave two Next processes on 3010.

`web/.env.local` is gitignored and sets `NEXT_PUBLIC_API_URL=http://127.0.0.1:8088`. The client falls back to that URL. `api()` in `web/src/lib/api.ts` skips `Content-Type` for `FormData`.

Tests stay on sqlite `:memory:` via `api/phpunit.xml`. Run `cd api && php artisan test`. `vendor/bin/pint` works on the files you pass. `pint --dirty` fails because `api/` is not its own git root.

Browser check after a UI change. Headless Chrome on this machine: `google-chrome --headless=new --ozone-platform=x11 --disable-gpu --disable-dev-shm-usage`. The login form is uncontrolled. Wait about one second after the inputs exist, then set values and submit, or hydration wipes the submit. No Playwright package is installed. A Python or Node CDP client is enough.

## Database

MySQL database name `gymstack`, host `127.0.0.1`, port `3306`, user `root`. The password is only in `api/.env`, which is gitignored. `api/.env.example` has an empty `DB_PASSWORD`. Do not print the password, do not commit `.env`, and do not point this app at `ingenewit_v4`.

`APP_URL=http://127.0.0.1:8088` so logo and photo URLs work. `storage:link` exists: `api/public/storage` -> `api/storage/app/public`. `FILESYSTEM_DISK=local`, but logos and member photos are stored on the `public` disk on purpose.

Do not run `migrate:fresh` unless the owner asks. It wipes the gymstack database. The demo seeder returns early once `admin@northside.test` exists, so a second seed will not rebuild Northside.

`README.md` used to say SQLite. That line is stale. Local data is MySQL.

## Portal behavior

Shell is `web/src/components/Shell.tsx`. Layouts for `/platform`, `/desk`, and `/account` all wrap it. Confirm dialogs (`ConfirmHost`) render after the page, same overlay layer as modals. `askConfirm` returns false when that host is not mounted.

Sidebar groups collapse. The group button is full width. The chevron is a 16px SVG at the right, rotated closed. Do not put a tiny border-box arrow against the label text.

Desk groups: Dashboard. Members (Members, Visitors, Enquiries, Requests). Money (Packages, Fees, Petty cash, Banks, Reports). Training (Services, Sessions). Door (Attendance, Devices). Settings (Branch, Staff, Roles, Import, Activity, Profile).

Platform group: Gyms `/platform` (exact match, so it does not stay active on child routes), Payment plans `/platform/plans`, Profile `/account`.

Login sends a platform owner to `/platform` and staff to `/desk`. Session keys: `gymstack_token`, `gymstack_user`, `gymstack_nav`. Saving the profile dispatches `window` event `gymstack-user`. The gym logo in the sidebar is `user.gym.logo_url`.

Mobile sidebar is a drawer under 900px. Hide menu closes it.

### Tables

Actionable tables have a header named `Action`. The cell is a vertical three-dot button (`web/src/components/RowMenu.tsx`). The menu is `position: fixed` from `getBoundingClientRect`, `z-index` 50, and flips upward near the bottom of the viewport. `.table-wrap { overflow: auto }` would clip an absolute menu. The menu closes on outside mousedown, resize, and capture-phase scroll.

Lists that have no row actions do not get a fake menu: reports, activity, import history, and branch settings.

Server-side pagination (`web/src/components/Pager.tsx` and `Controller::pagePayload`). Response shape is `data` plus `meta` (`current_page`, `last_page`, `per_page`, `total`, `from`, `to`). Default 15, cap 100. Table requests send `page` and `per_page=15`. Select boxes (members, users, services, roles, packages) request `per_page=100` so they are not cut to the first page. Reports that are aggregates stay unpaginated. Platform overview keeps finance totals for every gym, then pages the rows with `Collection::forPage`. The test path `data.rows.0.name` is still page 1. Roles keep a top-level `catalog` plus paginated `data`.

### Platform gyms

`/platform` is gyms and the four finance cards (gym count, active, fees this month, still due). Those cards use the full totals, not the current page.

Add gym is a page button. The create modal asks for one first branch name, because a gym needs a branch. The edit modal has no branch list. Branches are not managed at the bottom of the gym form.

Each gym row menu: Edit, Add branch, Activate or Deactivate, Delete. Add branch opens its own modal: list, add, edit, delete. Delete asks "Yes, delete" through `askConfirm`.

Inactive or expired gyms cannot sign in. Message: "This gym license is expired or the gym is inactive." `Gym::licenseExpired()` is true when `is_active` is false or `license_ends_at` is past the end of that day. A null end date does not expire. The platform owner is exempt. `EnsureGymLicense` blocks the desk API the same way.

Logo upload is multipart. PHP does not fill `$_FILES` on PATCH, so gym update and member update are `Route::match(['post', 'patch'], ...)`. The UI posts `FormData`. An empty `admin_password` must be removed or `min:8` fails. An empty license date and an empty logo file are removed too. `is_active` and `mark_paid` are sent as `"1"` or `"0"`. Use `$request->boolean()` and `$request->exists()`. The string `"0"` is truthy in PHP if you cast it with `(bool)`.

`GymProvisioner` always sets `is_active` true. Apply the requested active flag after provision. `storeGym` must not let a raw `mark_paid` field override `$request->boolean('mark_paid')`. A `GymSubscription` is written when the license date changes, or `mark_paid` is true, or an amount is filled. `saveAdmin` returns early unless an admin exists and `admin_name` is non-empty.

Plan delete returns 422 if any gym uses that plan. Last branch delete returns 422: "A gym needs at least one branch." A new branch returns 422 "This plan has no room for another branch." when the count is already `plan.max_branches`. Gym delete cascades.

### Desk

Section pages live at `web/src/app/desk/go/[name]/page.tsx`. When the section name changes, reset the page to 1 during render (`trackedName !== name`) so the effect does not fetch the old page first.

Staff save sends `card_no`, `salary`, `gym_share_percent`, `trainer_share_percent`, and `is_active`. Password is sent only when filled. The form has Card/RFID, Salary, Gym share %, Trainer share %, and Active.

Member edit (`/desk/members/[id]`) posts `FormData` to `POST /members/{id}` with name, phone, gender, notes, `card_no`, `due_date` when set, `package_id` when set, and a photo file when chosen. If `package_id` is sent, `MemberController::update` sets `monthly_fee` from that package. Photos go to `store('members', 'public')`. `Member::toApi` includes `photo_url` the same way gyms include `logo_url`.

Fee delete does not rewind the member due date. The confirm text says so. Petty delete reverses the staff balance. System roles cannot be deleted. A user cannot delete their own login.

Route bindings: `destroySession` uses `TrainingSession $trainingSession`. `destroyUser` uses `User $staff`.

## Door and attendance

Fingerprints stay on the ZKTeco device. GymStack stores the punch, not the template.

`MemberAccess`: allowed when status is active, and not (overdue and the branch locks defaulters). Frozen or inactive is locked. A freeze whose end date has passed becomes active again. Overdue means `due_date` is before the end of today. Default `lock_defaulters` is true. A blocked or allowed result is queued to the device.

Register the serial before the first punch. Unknown serials are rejected. Demo device: `ZK-NORTHSIDE-01`. The terminal ADMS host is this API's `/iclock` (`/iclock/cdata`, `/iclock/getrequest`, `/iclock/devicecmd`). Staff can mark a punch by hand. `tools/zk-bridge/bridge.py` posts ATTLOG lines and does not need pyzk. Line shape: `PIN<TAB>YYYY-MM-DD HH:MM:SS<TAB>0`. Status `0` is in, `1` is out.

## Money

`fees_this_month` is the sum of `net_amount` on paid fees whose `paid_at` is on or after the start of the month. Outstanding is the sum of `monthly_fee` for active members whose `due_date` is before today. Visitor fees on the platform cards are this month. Northside's seed, before anyone edits it, has Rs 8,000 still due (Bilal, one defaulter), Rs 500 visitor fees, and Rs 0 fees collected this month.

## Import and public pages

Desk import accepts TecGym-shaped JSON: packages, members, fees, visitors, enquiries. Old staff passwords are thrown away. Temporary passwords are returned once and are not stored on the import batch. `POST /imports/tecgym` can pull lists. It refuses local and private base URLs. Use it only when the owner is ready to copy, and only as a download.

Public join: `/join/{code}`. Public pay proof: `/pay/{token}`. Branch codes are a name prefix plus three random digits. Do not hardcode Northside's live code.

## Seed logins

These are local demo accounts, already printed in `README.md`.

| Who | Email | Password |
| --- | --- | --- |
| Platform owner | owner@gymstack.test | GymStack@123 |
| Northside admin | admin@northside.test | Northside@123 |
| Desk | desk@northside.test | Northside@123 |
| Trainer | trainer@northside.test | Northside@123 |

Demo gym: Northside Fitness, city Islamabad, branch Gulberg, plan Desk. Desk plan allows 2 branches and the Multi gym plan allows 10. Members Sara Khan (due in the future, fingerprint flag on) and Bilal Ahmed (due 3 days ago, defaulter). Packages Monthly Rs 8,000 and Quarterly Rs 21,000. Visitor Walk-in Ali, Rs 500. Trainer share on Hassan is gym 40 / trainer 60. That share is stored. There is no trainer payout calculator yet.

## TecGym comparison

Studied from public TecFolk pages, FAQ, and video titles, plus read-only use of the live site earlier. GymStack is a replacement, not a copy of their console app.

Already in the product: members, packages, fees, visitors, enquiries, join requests, services, sessions, staff, roles, petty cash, banks, reports, attendance, devices, activity, import, branch settings, profile, logos, licenses, plans, and per-gym finance.

Filled in the desk UI after that comparison: staff card, salary, gym share, trainer share. Member card, next due date, package change, and photo.

Do not add, unless the owner asks for a new product: paid SMS, a payment gateway, diet plans, inventory, or a POS. Do not invent a module that was not confirmed.

## API traps already fixed

- Guest JSON calls must not redirect to a named `login` route. `bootstrap/app.php` uses `redirectGuestsTo(fn () => null)`. A guest GET returns 401. Tests assert that.
- Sanctum's token guard caches the user in PHPUnit. Switching Bearer tokens needs `$this->app['auth']->forgetGuards()` in `GymStackFlowTest::token()`.
- Boolean fields from FormData need `$request->boolean()`.

## Git

Last pushed commit on `main` when this file was added: `41f4703` "Separate payment plans and add row actions with server pages." Parent: `03732ef`.

Commit with a local identity only. Do not change global git config. Global identity on this machine is a different email.

```bash
git -c user.email=umer.atta448@gmail.com -c user.name="Umer Atta" commit
```

Do not force-push. Do not commit `.env`, live member exports, TecGym passwords, or the database password. `gh` is not installed. Push with `git push origin main` over SSH.

## What the owner still expects

Keep one portal. Keep the Action menu and server pagination on new tables. Keep payment plans on their own page. Keep branches out of the gym modal. When a TecGym behavior is missing and it fits this open-source desk, add it here instead of cloning their paid add-ons.
