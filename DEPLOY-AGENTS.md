# Deployment procedure — for coding agents

Operational runbook for an AI coding agent (or a new developer) who has to ship this app.
The human-oriented setup guide is [DEPLOY.md](DEPLOY.md); this file is the *how to ship safely* part.

> **Ground rules**
> - Pushing, deploying, changing a secret, touching the production database or deleting anything
>   **requires explicit approval from the repo owner in the current conversation**. Approval for one
>   deploy does not carry over to the next.
> - The repository is **public**: never commit or print secrets, passwords, `.env` content or keys.
> - Reply to the owner in French; code, comments and commit messages in English.

## 1. Architecture at a glance

| Piece | Where |
|---|---|
| App | `web/` — Laravel 12 + Inertia v2 + React/TS, Tailwind v4 |
| Demo URL | `https://stel-rh.polandcentral.cloudapp.azure.com` (Azure VM, 4 GB RAM) |
| Containers (prod) | `web/compose.prod.yaml`: `app` (FrankenPHP/Caddy, automatic HTTPS), `queue` (2 workers, LibreOffice for Word screenshots), `pgsql`, `mailpit` (behind `/mailpit`, basic auth) |
| Image | `ghcr.io/<owner>/stelogy-rh:<git sha>`, built by CI |
| CI/CD | `.github/workflows/ci-deploy.yml` |
| Prod config | GitHub secret `PROD_ENV` (whole `.env`), repo variable `APP_URL` |

PDF export uses dompdf (no extra service). LLM calls go through OpenRouter (`OPENROUTER_*` in `PROD_ENV`).

## 2. Branches and what triggers what

| Push to | CI (tests, lint, build) | Image build | Deploy to prod |
|---|---|---|---|
| `feature/**`, `test`, `main` | yes | no | no |
| `release/**` (currently `release/v0.1`) | yes | yes | **yes** |

Deploying = making `release/v0.1` point at the commit you want live. Jobs `ci` and `image` run in
parallel, `deploy` waits for both, then a smoke test hits `/up`.

## 3. Ship a change (happy path)

```bash
# 0. From the repo root, on your feature branch, with Docker running.
make check                      # tests + lint + types; must be green
git push -u origin <branch>     # owner approval required

# 1. Deploy: release must fast-forward to your commit (never force-push it).
git fetch origin
git merge-base --is-ancestor origin/release/v0.1 HEAD && echo FF_OK
git push origin HEAD:release/v0.1   # owner approval required

# 2. Follow the run (≈ 4–6 min).
id=$(gh run list --branch release/v0.1 -L 1 --json databaseId --jq '.[0].databaseId')
gh run watch "$id" --exit-status --interval 20
gh run view "$id" --json conclusion,jobs --jq '.conclusion, (.jobs[]|"\(.name): \(.conclusion)")'

# 3. Smoke test.
curl -s -o /dev/null -w '%{http_code}\n' https://stel-rh.polandcentral.cloudapp.azure.com/up      # 200
curl -s -o /dev/null -w '%{http_code}\n' https://stel-rh.polandcentral.cloudapp.azure.com/login   # 200
```

If `FF_OK` is not printed, `release/v0.1` has commits your branch lacks: merge or rebase first, never `--force`.

Migrations run automatically when the `app` container starts (with `config:cache`); routes and
views are cached at image build time.

To also update `main`, fast-forward it the same way (`git push origin HEAD:main`) once the owner asks.

## 4. Verify in a real browser (recommended after user-facing changes)

Headless Playwright against prod with the HR demo account (`rh1@hackrh.local`; the password is
`DEMO_PASSWORD`, ask the owner — never hard-code it). Useful checks:

- import a Word form (the tutorial sample is at `/demo/exemple-demande-de-recrutement.docx`), wait for
  the analysis (~30–60 s), check the bell notification;
- publish, launch, fill, sign each step through the links in Mailpit (`/mailpit/api/v1/search?query=<ref>`),
  download the PDF (`%PDF-` header).

**Do not complete the HR welcome card** of demo accounts while testing (it is shown once, for the
live demo): hide it with CSS in the test instead of clicking through it.

## 5. Changing production configuration

`PROD_ENV` holds the whole production `.env`. GitHub never shows its value, so keep the owner's
local copy as the source of truth.

```bash
# Edit the owner's local copy (path given by the owner), never echo it.
sed -i '' 's|^OPENROUTER_MODEL=.*|OPENROUTER_MODEL=<model>|' <local prod.env>
gh secret set PROD_ENV < <local prod.env>
```

The new value only applies on the **next deploy** (the workflow writes it to the server each time).
Redeploy the current release with `gh run rerun <last release run id>` if no code changed.

## 6. Rollback

Images are tagged by commit SHA, so re-running an older successful release run redeploys that exact image:

```bash
gh run list --branch release/v0.1 --json databaseId,headSha,conclusion -L 10
gh run rerun <run id of the last good deploy>
```

Then fix forward on a branch. Moving `release/v0.1` backwards needs a force-push: ask the owner first.
Database migrations are not rolled back automatically; write a new forward migration instead.

## 7. Production data — hard rules

- **Never delete a dossier, step or audit event.** `audit_events` is a hash chain: each entry's hash
  covers its `dossier_id`, and deleting a dossier nulls that column (`nullOnDelete`), which breaks the
  chain and makes every PDF integrity check fail. Retire/archive templates through the UI instead.
- Check the chain after any manual intervention:
  `php artisan tinker --execute="var_dump(App\Audit\AuditLog::firstBrokenEntry());"` → `NULL`.
- Full reset of the demo (`migrate:fresh` + `demo:seed-if-empty`) wipes everything: owner approval only.
- Cancel test imports through the UI (« Annuler l'import »), which also removes their files.

## 8. Server access (only when the owner provides it)

```bash
ssh -i <key from the owner> <ssh-user>@<server>
cd ~/stelogy-rh
docker compose -f compose.prod.yaml ps
docker compose -f compose.prod.yaml logs --tail 100 app queue
docker compose -f compose.prod.yaml exec -T app php artisan tinker --execute="..."
```

The `.env` on the server is rewritten at every deploy: edit `PROD_ENV`, not the file.

## 9. Known pitfalls

| Symptom | Cause / fix |
|---|---|
| `app` restarts in a loop after a Caddyfile edit | Caddy rejects empty directives (e.g. `email {$VAR:}` with an empty value). Validate the Caddyfile before shipping. |
| Word screenshots missing when imports run in parallel | LibreOffice instances collide; `DocumentRenderer` serialises renders with a file lock and retries once. Keep it. |
| Raw JSON shown after a failed form submit | A polled GET became the session's "previous URL". Background `fetch` calls must send `X-Requested-With: XMLHttpRequest`. |
| Tests pass in CI but fail locally (or the reverse) | Tests must not depend on the developer's `.env`: pin such variables in `web/phpunit.xml`. |
| `git push` refused by the agent's permission layer | Ask the owner to run `! git push` themselves; do not work around it. |
| LLM import errors on Claude models | JSON schema must not use nullable enums (`ProposalSchema` uses `anyOf` with `null`). |

## 10. Checklist to report back to the owner

- Branch and commit deployed, CI result per job.
- Smoke test results (`/up`, `/login`, plus any browser test).
- Anything created or left in production (test data, mails), and what was cleaned up.
- What was *not* verified.
