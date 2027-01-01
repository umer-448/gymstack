# GymStack

Multi-gym desk. A platform owner opens gyms. Each gym runs members, packages, fees, visitors, trainers, and the door from one portal.

The full handoff for a new session or another AI tool is [AGENTS.md](AGENTS.md). Read that before changing code.

- API: Laravel, `api/`, http://127.0.0.1:8088
- Desk: Next.js, `web/`, http://127.0.0.1:3010
- Swagger: http://127.0.0.1:8088/swagger
- OpenAPI JSON: http://127.0.0.1:8088/docs/api.json
- Database: MySQL database `gymstack` on `127.0.0.1`. The password stays in `api/.env` only. Tests use sqlite memory. Every table is a migration.

No payment gateway, no paid SMS, and no paid WhatsApp API. Fee reminders are `wa.me` links. Members pay cash, bank, card, wallet, or by uploading transfer proof.

## Run

```bash
cd api
composer install
cp .env.example .env   # skip if .env already exists
php artisan key:generate
php artisan migrate --seed
php artisan storage:link
php artisan serve --host=127.0.0.1 --port=8088
```

`migrate:fresh` wipes the MySQL database. Use it only when a clean demo is intended.

The desk on port 3010 is a production build. Node 22 is required. Node 24 and 26 crash `next build`.

```bash
cd web
npm install
# .env.local: NEXT_PUBLIC_API_URL=http://127.0.0.1:8088
export NVM_DIR="$HOME/.nvm"; . "$NVM_DIR/nvm.sh"; nvm use 22
npx next build && npx next start -H 127.0.0.1 -p 3010
```

Tests:

```bash
cd api && php artisan test
```

## Local demo logins

These are seed accounts, not a live gym.

| Who | Email | Password |
| --- | --- | --- |
| Platform owner | owner@gymstack.test | GymStack@123 |
| Northside admin | admin@northside.test | Northside@123 |
| Desk operator | desk@northside.test | Northside@123 |
| Trainer | trainer@northside.test | Northside@123 |

The owner opens gyms at `/platform`. Gym staff use `/desk`.

## Attendance

Fingerprints stay on the ZKTeco terminal. GymStack stores the punch, not the template.

1. Register the device serial under Desk → Devices.
2. Point the terminal ADMS / cloud server at `http://YOUR-SERVER/iclock`.
3. The machine calls `/iclock/cdata`, `/iclock/getrequest`, and `/iclock/devicecmd` by itself.
4. An unknown serial is rejected. Register it before the first punch.
5. Staff can also mark a punch by hand, or import punches as JSON.

`tools/zk-bridge/bridge.py` posts ATTLOG lines when a terminal cannot reach the server directly. It does not need pyzk.

```text
PIN<TAB>YYYY-MM-DD HH:MM:SS<TAB>0
```

Status `0` is in. Status `1` is out.

```bash
python3 tools/zk-bridge/bridge.py --serial ZK-NORTHSIDE-01 --file punches.txt
```

If the branch locks defaulters, an active member whose due date has passed is queued as blocked on the device. A paid fee opens the door again after the device acknowledges the command.

## Import

Desk → Import accepts a TecGym-shaped JSON file (`packages`, `members`, `fees`, `visitors`, `enquiries`). Staff passwords from the old file are thrown away. New temporary passwords are returned once in that response and are not stored on the import batch.

The TecGym pull signs in, then only downloads lists. Use it when you are ready to copy. Do not add, edit, or delete records on the live TecGym site.

Export downloads this gym as JSON.

## GitHub

Password login to GitHub does not work. Push needs a personal access token or an SSH key on the GitHub account. Do not put that password in git, in `.env`, or in a command.

Passwords that were pasted into chat for the old gym and for GitHub should be rotated. This repo does not store them.

## Roman Urdu

Yeh multi-gym desk hai. Platform owner nayi gym kholta hai. Gym ka admin members, fees, visitors, trainers, aur door yahin se chalata hai.

Local chalane ke liye API port 8088 aur website port 3010 hai. Swagger `/swagger` par hai.

Attendance alag machine se aati hai. Machine ka serial pehle Devices mein save karo, phir machine ka server address is API ke `/iclock` par set karo. Fingerprint template machine par rehta hai. Yahan sirf punch ka time aata hai.

Purana data Import page se JSON file ke through aa sakta hai. Live TecGym par koi naya record mat daalo.

GitHub par password se push nahi hota. PAT ya SSH key lagani hogi. Chat mein jo passwords share hue hain unhein badal dena.
