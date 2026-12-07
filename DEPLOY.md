# Déploiement de la démo (VPS)

Toute l'application tourne avec Docker sur un seul serveur : l'app (FrankenPHP, HTTPS automatique),
2 workers d'analyse (LibreOffice lancé à la demande pour les captures Word), Postgres et Mailpit (boîte mail commune de la démo). Les PDF sont générés en PHP (dompdf).

## 1. Le serveur

- 2 vCPU / 4 Go de RAM suffisent (démo actuelle : VM Azure, Debian 12). Ex. Hetzner CX22 (~5 €/mois) ou Oracle Cloud Always Free.
- Debian / Ubuntu, accès SSH par clé.
- Ports ouverts : **22, 80, 443** (pare-feu du fournisseur).

Adresse du site : un nom de domaine, un **nom DNS Azure** (`xxx.region.cloudapp.azure.com`, gratuit, réglé sur l'IP publique)
ou, à défaut, `sslip.io` avec l'IP du serveur (`203-0-113-10.sslip.io`). Les certificats HTTPS sont obtenus automatiquement.
La boîte mail de démo (Mailpit) est servie sur la même adresse, sous `/mailpit`.

## 2. Installation (une fois)

```bash
# Docker
curl -fsSL https://get.docker.com | sh

# Code
git clone https://github.com/Aissam-salman/hackathon_RH.git
cd hackathon_RH/web
git checkout feature/llm-import   # ou la branche à déployer

# Configuration
cp .env.production.example .env
nano .env    # remplir toutes les valeurs CHANGE_ME (voir ci-dessous)

# Clé de l'application (à coller dans APP_KEY du .env)
docker compose -f compose.prod.yaml build
docker compose -f compose.prod.yaml run --rm --no-deps --entrypoint php app artisan key:generate --show

# Démarrage (les migrations s'exécutent au lancement)
docker compose -f compose.prod.yaml up -d

# Comptes et modèles de démo (mot de passe = DEMO_PASSWORD)
docker compose -f compose.prod.yaml exec app php artisan db:seed --force
```

Valeurs à remplir dans `.env` :

| Variable | Exemple |
|---|---|
| `SERVER_NAME` | `stel-rh.polandcentral.cloudapp.azure.com` |
| `APP_URL` | `https://stel-rh.polandcentral.cloudapp.azure.com` |
| `DEMO_PASSWORD` | un mot de passe solide, communiqué aux participants |
| `DB_PASSWORD` | un mot de passe aléatoire |
| `MAILPIT_UI_AUTH` | `demo:un-autre-mot-de-passe` (accès à la boîte mail) |
| `OPENROUTER_API_KEY` | votre clé OpenRouter |

## Déploiement automatique (GitHub Actions)

Chaque push sur une branche `release/**` (ex. `release/v0.1`) : tests → image Docker poussée sur `ghcr.io` → déploiement SSH
sur le serveur → vérification que le site répond. Secrets du dépôt : `SSH_PRIVATE_KEY`, `SSH_USER`, `VPS_ADDRESS`,
`KNOWN_HOSTS` et `PROD_ENV` (le contenu complet du `.env` de production). Variable du dépôt : `APP_URL`.
Sur le serveur, il suffit que Docker soit installé et que l'utilisateur SSH fasse partie du groupe `docker`.

## 3. Pendant la démo

- Application : `https://<SERVER_NAME>`. Comptes : `rh1@hackrh.local` (RH), `salarie1@hackrh.local` (salarié), `validateur1@hackrh.local`, `admin1@hackrh.local` (mot de passe `DEMO_PASSWORD`).
- **Boîte mail commune** : `https://<SERVER_NAME>/mailpit` (identifiants de `MAILPIT_UI_AUTH`). Tous les e-mails
  (invitations à remplir, liens de signature, notifications) y arrivent ; aucun e-mail réel n'est envoyé.
- L'inscription libre est fermée (`ALLOW_REGISTRATION=false`).

## 4. Mettre à jour

```bash
cd hackathon_RH && git pull
cd web && docker compose -f compose.prod.yaml up -d --build
```

## 5. Utile

```bash
docker compose -f compose.prod.yaml ps                 # état des services
docker compose -f compose.prod.yaml logs -f app queue  # journaux
docker compose -f compose.prod.yaml exec app php artisan tinker
```

Les données (base, fichiers importés, certificats) sont dans des volumes Docker et survivent aux mises à jour.
Pour repartir de zéro : `docker compose -f compose.prod.yaml down -v` (supprime **toutes** les données).
