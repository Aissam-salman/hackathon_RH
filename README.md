# hackathon_RH

Transform HR Word documents into web forms (LLM-assisted), validate submitted forms, then collect signatures sequentially through unique email links — no DocuSign.

- Functional spec: [`CDC.docx`](CDC.docx)
- Reference HR documents: [`hack_rh/`](hack_rh/)
- Application: [`web/`](web/) — Laravel + Inertia + React (shadcn/ui), Postgres, Mailpit, all running in Docker via Laravel Sail

Shared HR docs:

- https://fshare.e-dune.info/shares/cool-queen-raspy-waterfall-sbtn8
- https://fshare.e-dune.info/shares/icy-bush-tight-block-4g9jx

## Deployment (demo)

See [`DEPLOY.md`](DEPLOY.md): one VPS, Docker Compose, automatic HTTPS, shared Mailpit mailbox.

## Requirements

- **Docker** (Docker Desktop, OrbStack, Colima, Podman…) with Compose — give the VM at least 4 GB of memory
- **Node.js 20+** on your machine (the frontend dev server runs natively: much faster than in a container on macOS)
- **Git**

PHP, Composer, Postgres, Mailpit and the queue worker (with LibreOffice, started on demand for Word screenshots) run in containers. No local PHP install needed.

Ports used: `8000` (app), `5173` (Vite), `5432` (Postgres), `8025` (Mailpit UI), `1025` (SMTP).

## First setup

```bash
git clone https://github.com/Aissam-salman/hackathon_RH.git
cd hackathon_RH/web

# 1. Install PHP dependencies (one-off container, since PHP isn't installed locally)
docker run --rm -u "$(id -u):$(id -g)" -v "$(pwd)":/opt -w /opt \
  -e COMPOSER_HOME=/tmp/composer \
  laravelsail/php84-composer:latest composer install --ignore-platform-reqs

# 2. Environment
cp .env.example .env

# 3. Start containers (first run builds the image, takes a few minutes)
./vendor/bin/sail up -d

# 4. App key, database, demo data, frontend
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate --seed

# 5. Frontend, on your machine (not in Docker)
npm ci
npm run build
```

Open http://localhost:8000.

## Daily use

```bash
cd web
alias sail='./vendor/bin/sail'   # add to your shell rc

sail up -d                  # start containers (app, queue worker, Postgres, Mailpit)
npm run dev                 # Vite with hot reload — on your machine, keep it running in a terminal
sail down                   # stop containers
```

Word analysis and emails run in the background `queue` container. After changing PHP code, restart it so it picks up the new code: `docker compose restart queue`.

Other useful commands:

```bash
sail artisan migrate:fresh --seed   # reset the database with demo data
sail artisan test                   # run the test suite
sail artisan tinker                 # REPL
sail composer require <package>
npm install <package>               # on your machine
```

## LLM (Word import)

Importing a Word template calls an LLM through [OpenRouter](https://openrouter.ai). Set in `web/.env`:

```
OPENROUTER_API_KEY=sk-or-...
OPENROUTER_MODEL=anthropic/claude-opus-5.5   # default; any model with structured outputs (json_schema) works
```

Only blank templates are sent to the LLM, never filled-in HR data. Without a key, imports fail with a clear message and can be retried later from the import page.

## Demo accounts

All passwords: `password`

| Email | Role |
|---|---|
| admin1@hackrh.local | `admin` — imports, reviews and publishes templates |
| rh1@hackrh.local | `rh` — HR manager, edits templates and follows files |
| validateur1@hackrh.local | `validator` — approves submitted forms before signing |
| salarie1@hackrh.local | `requester` — fills and submits forms |
| paul.martin@, sophie.bernard@, salarie4@hackrh.local | `requester` — demo employees |

Signers have no account: they act through a personal tokenized link received by email.

## Emails

All outgoing emails are caught by Mailpit: http://localhost:8025

## Troubleshooting

- **Port already in use**: change `APP_PORT`, `FORWARD_DB_PORT`, `FORWARD_MAILPIT_DASHBOARD_PORT` or `VITE_PORT` in `web/.env`, then `sail up -d`.
- **Port 80 refused** (rootless Docker): keep `APP_PORT=8000`.
- **Frontend changes not showing**: run `npm run dev` on your machine, or rebuild with `npm run build`. Don't run Vite inside the container: file watching across the macOS bind mount is slow and CPU-hungry.
- **Slow pages**: PHP runs with OPcache and 4 parallel workers (`docker/php/dev.ini`, `compose.yaml`). After editing `.env`, restart the app container: `docker compose restart laravel.test`.
