# Synthèse du projet : Formulaires RH (Hackathon STELOGY)

## 1. Le projet en une phrase

Transformer les formulaires RH Word (`.docx`) en formulaires web grâce à un LLM, faire valider chaque formulaire soumis, puis recueillir les signatures **dans l'ordre**, chaque signataire recevant un lien unique par e-mail. Pas de DocuSign : la signature est gérée par l'application.

Spécification complète : [`CDC.docx`](CDC.docx). Documents de référence : [`hack_rh/`](hack_rh/) (RH1 recrutement, RH2 compte rendu d'entretien, RH8 modification de situation, RH10 formation + évaluation).

## 2. Parcours utilisateur

1. **Importer** : un administrateur dépose un fichier `.docx`.
2. **Analyser** : le LLM propose titres, sections, champs (type, obligatoire / facultatif / indéterminé), conditions, signataires et ordre, en marquant chaque élément « explicite », « déduit » ou « incertain ».
3. **Vérifier et publier** : l'administrateur corrige et confirme tout ce qui est incertain. Rien d'incertain n'est publié sans confirmation. Chaque publication crée une **nouvelle version** du modèle.
4. **Remplir et soumettre** : le demandeur complète le formulaire (brouillon possible) et joint les pièces.
5. **Valider** : le validateur est notifié par e-mail et approuve ou refuse. En cas de refus, le formulaire revient au demandeur avec le motif.
6. **Signer** : après validation, le contenu est **figé**. Chaque signataire est invité à son tour et clique « Signer » ou « Refuser ». Un refus arrête le circuit.
7. **Conserver** : historique horodaté, empreinte du document, export PDF final.

## 3. Rôles

| Rôle | Ce qu'il fait |
|---|---|
| Administrateur de modèles | Importe, corrige et publie les modèles et leurs circuits |
| Demandeur | Remplit, soumet et suit ses dossiers |
| Validateur | Approuve ou refuse le formulaire avant les signatures |
| Signataire | Signe ou refuse via son lien, sans rien modifier |
| Gestionnaire RH | Suit les dossiers et modifie les modèles (noms, e-mails prédéfinis…) |

## 4. États d'un dossier

brouillon → en attente de validation → (validation refusée | validé) → en attente de signature (étape N) → (signé / terminé | signature refusée). Un dossier peut aussi être annulé.

## 5. Règles importantes à ne pas oublier

- Un nom trouvé dans le Word n'est **pas** une adresse e-mail : aucune adresse ne doit être inventée.
- Ouvrir le lien ne doit **jamais** signer ni refuser (les antivirus de messagerie ouvrent les liens). Il faut un clic explicite.
- Lien de signature : jeton aléatoire long, propre à une étape, à usage unique, avec expiration. Jamais affiché dans les journaux.
- Pas de doublon : une double requête ne doit pas créer deux signatures ou deux invitations.
- Les dossiers existants gardent la version du modèle avec laquelle ils ont été créés.
- RGPD : envoyer au LLM de préférence des modèles vierges, jamais des données RH remplies sans nécessité.

## 6. Technologies choisies et pourquoi

| Techno | Rôle | Pourquoi ce choix |
|---|---|---|
| **Laravel 12** (PHP 8.2+) | Back-end : routes, base de données, e-mails, files d'attente | Framework complet « tout inclus » : authentification, envoi d'e-mails, jobs en arrière-plan et migrations sont fournis. Idéal pour aller vite en hackathon. |
| **Inertia.js 2** | Pont entre Laravel et React | Permet de faire une application React sans écrire d'API séparée : Laravel envoie directement les données aux pages React. Moins de code, moins de bugs. |
| **React 19 + TypeScript** | Interface utilisateur | React gère bien les formulaires dynamiques (champs conditionnels, tableaux). TypeScript détecte les erreurs de type avant l'exécution. |
| **shadcn/ui + Tailwind CSS 4** | Composants visuels et styles | Composants prêts à l'emploi (boutons, champs, dialogues) copiés dans le projet, donc modifiables. Tailwind permet de styliser directement dans le code. |
| **Vite 6** | Compilation du front | Très rapide, rechargement instantané pendant le développement. |
| **PostgreSQL** | Base de données | Fiable, et gère bien le JSON : pratique pour stocker la structure des formulaires générée par le LLM. |
| **spatie/laravel-permission** | Rôles et droits | Gère les rôles du cahier des charges (admin, demandeur, validateur, RH) sans les recoder. |
| **spatie/laravel-model-states** | États des dossiers | Encadre les transitions (brouillon → validation → signature…) et empêche les passages interdits. |
| **Mailpit** | Faux serveur e-mail en local | Capture tous les e-mails envoyés pour les voir sur http://localhost:8025, sans rien envoyer pour de vrai. |
| **Laravel Sail (Docker)** | Environnement de développement | Tout tourne dans des conteneurs : pas besoin d'installer PHP, Composer, Node ou Postgres sur sa machine. Tout le monde a le même environnement. |
| **Pest** | Tests automatiques | Syntaxe simple pour vérifier les critères d'acceptation (ordre des signatures, lien à usage unique…). |
| **Pint, ESLint, Prettier** | Qualité du code | Formatent et vérifient le code automatiquement (aussi dans GitHub Actions). |

**Pas encore choisi** (d'après le cahier des charges) : le fournisseur de LLM, l'hébergement, le service d'envoi d'e-mails en production et les durées de conservation.

## 7. Lancer le projet

Voir [`README.md`](README.md). En résumé, dans `web/` : `sail up -d`, puis `sail npm run dev`. Application sur http://localhost:8000.

## 8. Travailler à plusieurs avec Git

- Chacun travaille sur **sa propre branche** (ex. `emilie`), créée à partir de `test`.
- Pour publier : `git add .`, `git commit -m "message"`, `git push`.
- Puis sur GitHub, ouvrir une **pull request** de sa branche vers `test`. Personne n'écrase le travail des autres.
