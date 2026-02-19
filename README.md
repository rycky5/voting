# Voting System — Drupal 10 Module

A custom Drupal 10 module that provides a complete voting platform: admin question management, a card-based public voting UI, and a JSON REST API for external clients.

---

## Table of Contents

1. [Overview](#overview)
2. [Architecture](#architecture)
3. [Local Setup](#local-setup)
4. [Admin Usage](#admin-usage)
5. [REST API](#rest-api)
6. [Permissions](#permissions)
7. [Configuration Reference](#configuration-reference)
8. [Postman Collection](#postman-collection)

---

## Overview

| | |
|---|---|
| Drupal | 10.6.3 |
| PHP | 8.2 |
| Database | MariaDB 10.6 |
| Environment | Lando (Docker) |
| Module path | `web/modules/custom/voting_system` |

**Features:**

- Admins create questions with multiple answer options (title, description, optional image).
- Authenticated users vote via an interactive card UI (one vote per user per question).
- Results show animated percentage bars after voting.
- JSON REST API for external frontends or mobile clients.
- Concurrency-safe: authenticated votes use `WHERE NOT EXISTS`; anonymous votes use `INSERT IGNORE` backed by a `UNIQUE KEY (voter_token, question_id)`.
- Optional API key authentication (`X-API-Key` or `Authorization: Bearer`).

---

## Architecture

```
web/modules/custom/voting_system/
├── src/
│   ├── Controller/
│   │   ├── AdminQuestionController.php   # Admin list page
│   │   ├── VotingController.php          # Public vote + results pages
│   │   └── VotingApiController.php       # REST JSON API
│   ├── Form/
│   │   ├── QuestionForm.php              # Create/edit question (AJAX option rows)
│   │   ├── QuestionDeleteForm.php        # Delete confirmation
│   │   ├── VoteForm.php                  # Cast a vote
│   │   └── VotingSettingsForm.php        # Global settings + API key
│   ├── Repository/
│   │   ├── QuestionRepository.php        # Questions + options CRUD with cache
│   │   └── VoteRepository.php            # Vote recording + results queries
│   ├── Service/
│   │   ├── VotingService.php             # Business logic, orchestrates repos
│   │   └── ApiResponseService.php        # JSON response factory
│   └── Access/
│       └── ApiAccessCheck.php            # API key access check
├── templates/
│   ├── voting-question.html.twig         # Card-based voting UI
│   └── voting-results.html.twig          # Results with progress bars
├── css/voting_system.css
├── js/voting_system.js
├── config/install/voting_system.settings.yml
├── voting_system.install                 # DB schema via hook_schema()
├── voting_system.routing.yml
├── voting_system.services.yml
├── voting_system.permissions.yml
├── voting_system.links.menu.yml
└── voting_system.libraries.yml
```

**No contrib modules required** — only Drupal core services.

**Caching:** `QuestionRepository` caches to `cache.data` under the `voting_system_questions` tag, invalidated on every write.

---

## Local Setup

### Prerequisites

- [Docker Desktop](https://www.docker.com/products/docker-desktop/)
- [Lando](https://lando.dev/) v3.x

### 1. Start containers

```bash
git clone <repo-url>
cd drupal_project
lando start
```

This starts three containers: `appserver` (PHP 8.2), `database` (MariaDB 10.6), `mailhog`.

### 2. Install Drupal

Find the appserver container name with `docker ps`, then:

```bash
docker exec <appserver> php /app/vendor/bin/drush site:install standard \
  --db-url=mysql://drupal:drupal@database/drupal \
  --site-name="Voting System" \
  --account-name=admin \
  --account-pass=admin123 \
  --yes \
  --root=/app/web
```

### 3. Enable the module

```bash
docker exec <appserver> php /app/vendor/bin/drush pm:enable voting_system --yes --root=/app/web
```

### 4. Grant permissions

```bash
docker exec <appserver> php /app/vendor/bin/drush php:script /app/grant-permissions.php --root=/app/web
```

### 5. Rebuild cache after code changes

```bash
docker exec <appserver> php /app/vendor/bin/drush cache:rebuild --root=/app/web
```

### Access the site

| Resource | URL |
|---|---|
| Site | http://voting-system.lndo.site |
| Admin | http://voting-system.lndo.site/user/login |
| Mailhog | http://mail.voting-system.lndo.site |

### Import existing database dump

```bash
docker exec -i <database_container> mysql -u drupal -pdrupal drupal < database/voting_system.sql
```

---

## Admin Usage

### Question management

Go to **Admin → Voting System** (`/admin/voting-system/questions`).

| Action | URL |
|---|---|
| List all questions | `/admin/voting-system/questions` |
| Add question | `/admin/voting-system/questions/add` |
| Edit question | `/admin/voting-system/questions/{id}/edit` |
| Delete question | `/admin/voting-system/questions/{id}/delete` |

**Creating a question:**

1. Enter title and optional description.
2. Set toggles: *Published*, *Enable voting*, *Show results after voting*.
3. Add at least 2 answer options. Each supports a title, description, and image upload.
4. Click **Save Question**.

Options rows are added/removed dynamically via AJAX.

### Global settings

`/admin/config/voting-system`

- **Enable voting globally** — master switch that disables all voting (CMS + API).
- **Require API key** — protects all API endpoints.
- **Generate new API key** — creates a random 64-char hex key.

---

## REST API

Base: `http://voting-system.lndo.site/api/v1/voting`

All responses use this envelope:

```json
{ "status": "success", "data": { ... }, "meta": { ... } }
{ "status": "error",   "message": "...", "code": "ERROR_CODE" }
```

### Endpoints

#### `GET /questions`

Returns all published, voting-enabled questions.

```bash
curl http://voting-system.lndo.site/api/v1/voting/questions
```

---

#### `GET /questions/{id}`

Returns a single question with its answer options.

```bash
curl http://voting-system.lndo.site/api/v1/voting/questions/1
```

---

#### `POST /questions/{id}/vote`

Casts a vote.

```bash
curl -X POST http://voting-system.lndo.site/api/v1/voting/questions/1/vote \
  -H "Content-Type: application/json" \
  -H "X-Voter-Token: unique-device-id" \
  -d '{"option_id": 2}'
```

**Body:** `{ "option_id": <int> }`

**Anonymous tracking:** pass `X-Voter-Token` header or `voter_token` in body with a stable unique identifier (session ID, device fingerprint, etc.).

**Response codes:**

| Code | Meaning |
|---|---|
| 201 | Vote recorded |
| 401 | Auth required (no voter token and user is anonymous) |
| 403 | Voting disabled |
| 404 | Question not found |
| 409 | Already voted |
| 422 | Missing `option_id` |

---

#### `GET /questions/{id}/results`

Returns vote results. Returns `403 RESULTS_RESTRICTED` if the question has `show_results = false` and the requester has not yet voted.

```bash
curl http://voting-system.lndo.site/api/v1/voting/questions/1/results
```

**Response:**
```json
{
  "status": "success",
  "data": {
    "question_id": 1,
    "question_title": "Best language?",
    "results": {
      "show_results": true,
      "total_votes": 42,
      "options": [
        { "id": 1, "title": "PHP", "vote_count": 30, "percentage": 71.43 }
      ]
    }
  }
}
```

---

### API Authentication (optional)

Enable in settings, then include one of:

```
X-API-Key: <your-key>
Authorization: Bearer <your-key>
```

---

## Permissions

| Permission | Assigned to | Effect |
|---|---|---|
| `access voting system` | Authenticated | Can vote and view results |
| `administer voting system` | Administrator | Full CRUD on questions and settings |

---

## Configuration Reference

Config object: `voting_system.settings`

| Key | Default | Description |
|---|---|---|
| `voting_enabled` | `true` | Global on/off for all voting |
| `api_key_required` | `false` | Require API key on all API requests |
| `api_key` | `''` | The secret API key |
| `votes_per_page` | `25` | Admin listing page size |

---

## Postman Collection

Located in `postman/`:

- `VotingSystem.postman_collection.json` — All 4 endpoints with automated tests
- `VotingSystem.postman_environment.json` — Variables for the local Lando environment

**Import:** Postman → Import → select both files → activate the `Voting System - Local (Lando)` environment → Run Collection.

Tests auto-capture `question_id` and `option_id` between requests so you can run them in sequence (1→4).

