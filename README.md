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
cd hackathon_RH
make install     # dependencies, containers, database, demo data, frontend build (a few minutes the first time)
make dev         # starts everything + the frontend with hot reload
```

Open http://localhost:8000 (log in with a [demo account](#demo-accounts)). E-mails: http://localhost:8025.

## Daily use

Run `make` from the repository root to list every command.

| Command | What it does |
|---|---|
| `make dev` | Start containers + Vite with hot reload (Ctrl+C stops Vite only) |
| `make start` / `make stop` | Start / stop the containers |
| `make restart` | Restart the app and the queue workers — needed after changing PHP code or `.env` |
| `make logs` | Follow app and worker logs |
| `make test` | Run the test suite |
| `make check` | Lint + type check + tests, like the CI |
| `make fresh` | Reset the local database with demo data (**erases local data**) |
| `make tinker` / `make shell` | PHP console / shell in the app container |
| `make artisan c="route:list"` | Any artisan command |

Word analysis and e-mails run in the background `queue` container (2 workers). Word screenshots use LibreOffice inside it, started on demand.

<details>
<summary>Without make</summary>

Everything goes through Docker Compose in `web/`: `docker compose up -d`, `docker compose exec laravel.test php artisan …`,
and `npm run dev` on your machine. `./vendor/bin/sail` is a wrapper around the same commands.
</details>

## LLM (Word import)

Importing a Word template calls an LLM through [OpenRouter](https://openrouter.ai). Set in `web/.env`:

```
OPENROUTER_API_KEY=sk-or-...
OPENROUTER_MODEL=deepseek/deepseek-v4.1-flash   # any vision model with structured outputs (json_schema)
OPENROUTER_REASONING=low                       # none | low | medium | high: hidden reasoning, costs tokens
WORD_SCREENSHOTS=true                          # send page images of the Word file to the LLM
```

Only blank templates are sent to the LLM, never filled-in HR data. Without a key, imports fail with a clear message and can be retried later from the import page.

## Demo accounts

All passwords: `password` (locally; `DEMO_PASSWORD` in production).

| Email | Role |
|---|---|
| rh1@hackrh.local | HR — imports Word templates, launches and validates processes, manages the directory |
| salarie1@hackrh.local | Employee — fills forms opened to employees or assigned by HR |
| validateur1@hackrh.local | Validator — approves submitted forms |
| admin1@hackrh.local | Admin — everything |

Signers (director, DRH, DAF… from the **Annuaire**) have no account: they sign through a personal link received by e-mail, visible in Mailpit.

## Emails

All outgoing emails are caught by Mailpit: http://localhost:8025

## Troubleshooting

- **Port already in use**: change `APP_PORT`, `FORWARD_DB_PORT`, `FORWARD_MAILPIT_DASHBOARD_PORT` or `VITE_PORT` in `web/.env`, then `make start`.
- **Port 80 refused** (rootless Docker): keep `APP_PORT=8000`.
- **Frontend changes not showing**: run `npm run dev` on your machine, or rebuild with `make build`. Don't run Vite inside the container: file watching across the macOS bind mount is slow and CPU-hungry.
- **Slow pages**: PHP runs with OPcache and 4 parallel workers (`docker/php/dev.ini`, `compose.yaml`). After editing `.env`: `make restart`.
