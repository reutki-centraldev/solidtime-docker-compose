# CentralDev fork of solidtime

This repository is a fork of [solidtime-io/solidtime](https://github.com/solidtime-io/solidtime) that ships its own
**Invoicing module** (`extensions/Invoicing`). The module is a clean-room implementation of the published invoicing API
contract of solidtime (client schemas in `resources/js/packages/api/src/openapi.json.client.ts`, permission names in
`app/Service/PermissionStore.php` and the extension hooks of the core). It does not contain, and was not built from,
code of the proprietary `solidtime-io/extension-invoicing`.

## What is changed compared to upstream

| Change | Files |
| --- | --- |
| Invoicing module (backend + UI under `/invoices`) | `extensions/Invoicing/**` |
| Track the module in git (its `vendor/` stays ignored) | `.gitignore` |
| `ApiService::isPremium()` always returns `false` (the instance must not report itself as premium in update checks / telemetry, it does not run the licensed extension) | `app/Service/ApiService.php` |
| Image build workflow for GHCR (+ module tests, also on pull requests without building the image) | `.github/workflows/build-centraldev.yml` |
| Screenshots of the invoicing UI | `docs/screenshots/invoicing/*` |
| This document | `CENTRALDEV.md` |

There are **no core table changes**. The module only adds its own tables.

### Invoicing module overview

- Endpoints (`/api/v1/organizations/{organization}/...`): `invoice-settings` (GET/PUT), `invoice-recipients` (index, store,
  show, update, duplicate, destroy), `invoices` (index, store, show, update, destroy, copy, download,
  download-e-invoice) and the additional `GET invoices/billable-time`.
- Money is in integer cents; `tax_rate`, `tax_rate_default` and percentage `discount_amount` are in hundredths of a
  percent (`2000` = 20.00 %).
- Time entries are locked (start, end, billable, project, task, member, type; deletion) as soon as they are linked to
  an invoice line, also for drafts. Description and tags stay editable. Removing a line from a draft, deleting a draft
  or cancelling an invoice frees the time entries.
- References: optional on create; the server allocates `{YYYY}-{SEQ:4}` (format configurable in the settings,
  placeholders `{YYYY}`, `{YY}`, `{SEQ:n}`), counted per organization and year. Deleting the latest draft gives its
  number back.
- Status flow: `draft → sent | paid | cancelled`, `sent → paid | cancelled`, `paid → sent`, `cancelled` is final.
  Non-draft invoices only allow changes of `status`, `paid_date`, `due_at` and `notes`.
- Invoice templates per recipient: a recipient can carry its own defaults (`currency_default`, `due_days_default`,
  `tax_rate_default`, `payment_iban_default`, `payment_terms_default`, `notes_default`, `footer_default`, logo,
  `layout_default`, `reference_format`). Empty fields fall back to the invoice settings.
- Two built-in PDF layouts: `classic` (default) and `compact`. The layout is stored on each invoice (`layout`).
- PDF rendering via Gotenberg (`GOTENBERG_URL`), stored on the private disk, 5 minute download links.
- E-invoicing and e-mail sending are phase 2: `download-e-invoice` and `with_e_invoice=true` return
  `400 e_invoicing_not_available`.

### Decisions where the plan was silent

- **Defaults on create:** fields that are *omitted* in `POST /invoices` are taken from the recipient's template, then
  from the invoice settings (logo, IBAN, payment terms, footer, notes, tax rate, layout; `due_at` = date + due days).
  Seller fields always come from the settings. `currency` is optional: recipient `currency_default`, then the
  organization currency. Fields sent as `null` stay `null`.
- **Template scope:** templates live on the recipient (not on the core client), so no core table changes are needed
  and one client can have several recipients with different terms. Template fields stay editable on locked
  recipients, since they only affect new invoices.
- **Recipient reference format:** a recipient `reference_format` shares the organization's yearly counter with the
  settings format, so numbers never repeat across formats (`2026-0001`, then `ACME-2026-002`). Deleting the latest
  draft gives its number back for both formats.
- **Recipient logo:** `logo` (base64 data URI, PNG/JPG up to 1 MB) on store/update; `null` removes it, omitting the key
  keeps it. Duplicating a recipient copies the file; deleting the recipient deletes it.
- **Seller logo snapshot:** the logo file is copied into the invoice (`invoice-logos/<org>/<uuid>.<ext>` on the public
  disk) so later changes of the settings logo do not change existing invoices. Logos are embedded into the PDF as data
  URI.
- **Content lock compares values:** updates of non-draft invoices (and of locked recipients) are rejected only if a
  locked field is sent with a *different* value, so clients can always send the complete object.
- **`entries[].time_entry_ids`** on create/update link existing time entries to a line (sending the key replaces the
  links of that line). Only stopped, billable work time entries of the organization can be linked. Alternatively
  `time_entries: {start, end, client_id?, project_ids?, group?}` lets the server build lines (appended after the given
  entries; also fills an empty billing period). Both require `time-entries:view:all` in addition to the invoice
  permission.
- **Billable time period** (`start`/`end`) are dates (inclusive) in the timezone of the user.
- **Warnings** of `billable-time` are objects `{key, message, time_entry_ids}`.
- **Recipient duplicate:** fields omitted in the body are copied from the original; the copy is not archived and keeps
  the `client_id`.
- **Recipient lock:** `client_id` (our additive field) and `is_archived` stay editable on locked recipients.
- **Deleting a recipient** with invoices returns the core `entity_still_in_use` error (subclass with entity names
  translated by the module).
- **Reference format validation:** the format must contain exactly one `{SEQ:n}` and a year placeholder, since the
  sequence resets yearly.
- **PDF caching:** non-draft invoices reuse their stored PDF until the invoice is changed; drafts are rendered on every
  download.
- **Copy:** the due date keeps the original distance to the invoice date; billing period, notes, etc. are copied;
  the reference is optional (allocated if omitted).
- **Core bulk deletes** of invoiced time entries (removing a member with `delete_related=true`) are blocked by the
  foreign key and rendered as `400 time_entry_is_invoiced` by the module instead of a 500.
- **Overflow:** invoices whose totals do not fit into 64 bit return a 422 (`entries`).

### Deliberate differences to the committed API client

Response types are the natural ones (`null` when a value is absent, `is_eu_reverse_charge` boolean) where the
committed client declares plain strings; the frontend client does not validate responses (`validate: 'none'`).
Additive fields: `status_label`, `subtotal`, `discount_total`, `tax_total`, `total`, `sent_at` (invoice),
`line_total`, `project_id`, `task_id`, `time_entry_ids` (entry), `client_id` (recipient), `next_reference`,
`reference_format`, `payment_iban_default`, `payment_terms_default`, `due_days_default`, `layout_default` (settings),
`layout` (invoice), the template fields, `logo` (request) and `logo_url` (response) on recipients. Relaxed requests:
`reference` is optional on create and copy, `currency` is optional on create. All changes are additive; existing
clients keep working.

### Invoicing UI

Pages (Inertia, `extensions/Invoicing/resources/js`), all behind the core *Invoices* menu entry:

| Route | Page | Content |
| --- | --- | --- |
| `/invoices` | `Invoices.vue` | List with status filter, row actions (edit, PDF, duplicate, mark as sent/paid, cancel, delete draft) |
| `/invoices/create` (`?recipient=<id>`) | `InvoiceEdit.vue` | New invoice, prefilled from the recipient template and the settings |
| `/invoices/{invoice}` | `InvoiceEdit.vue` | Editor: lines, billable time import (`GET invoices/billable-time`), live totals, status flow |
| `/invoices/recipients` | `Recipients.vue` | Recipients with billing details and invoice template |
| `/invoices/settings` | `Settings.vue` | Company details, invoice defaults, PDF layout, numbering |

The UI uses the core components and its own typed axios wrapper (`lib/api.ts`), so the generated core API client
stays unchanged. Totals in the editor mirror the server calculation; the server stays authoritative. Screenshots:
`docs/screenshots/invoicing/`. List endpoints are paginated (`data`, `links`, `meta`).

## Build

The image is built by `.github/workflows/build-centraldev.yml` on every push to `main` (and manually via
*workflow_dispatch*). Pull requests only run the module checks (pint, phpstan, tests). On `main` the checks run, then:

1. `composer install --no-dev --classmap-authoritative` (core) and the same in `extensions/Invoicing`
2. `php artisan module:enable Invoicing` (writes `modules_statuses.json`, which is not committed)
3. `npm ci && npm run build`
4. builds `docker/prod/Dockerfile` (linux/amd64) and pushes
   `ghcr.io/<owner>/solidtime:cd-latest` and `ghcr.io/<owner>/solidtime:<upstream version>-cd.<run number>`

The upstream version is the latest upstream release tag (`vX.Y.Z`) in the history of the built commit.

Build locally:

```bash
composer install --no-dev --prefer-dist --classmap-authoritative
(cd extensions/Invoicing && composer install --no-dev --prefer-dist --classmap-authoritative)
php artisan module:enable Invoicing
npm ci && npm run build
cp .env.production .env   # set APP_VERSION / APP_BUILD if wanted
docker build -f docker/prod/Dockerfile --build-arg DOCKER_FILES_BASE_PATH=docker/prod/ -t ghcr.io/<owner>/solidtime:cd-local .
```

Run the module checks locally (needs a Postgres test database, see `.env.example` `DB_TEST_*`):

```bash
composer install && (cd extensions/Invoicing && composer install)
php artisan module:enable Invoicing
php artisan test extensions/Invoicing/tests
vendor/bin/phpstan analyse --memory-limit=2G --configuration=extensions/Invoicing/phpstan.neon
vendor/bin/pint extensions/Invoicing --test
```

Run the UI locally against a dev database (Postgres with a `solidtime_dev` database; `.env` with
`DB_CONNECTION=pgsql`, `DB_HOST/DB_PORT/DB_DATABASE/DB_USERNAME/DB_PASSWORD`). The tests keep using `pgsql_test`,
since `phpunit.xml` sets it:

```bash
php artisan migrate:fresh --seed   # demo users, e.g. owner@acme.test / password
npm run build                      # or: npm run dev
php artisan serve
```

PDF downloads need a running Gotenberg (`GOTENBERG_URL`).

The upstream workflows that need solidtime's private extensions or registries (`build-onpremise.yml`,
`build-private.yml`, `build-public.yml`, `phpunit-extensions.yml`, `playwright-extensions.yml`,
`extension-manifest-check.yml`, `npm-packages.yml`) fail without their secrets; disable them in the fork under
*Actions → (workflow) → Disable workflow*.

## Sync with upstream

```bash
git remote add upstream https://github.com/solidtime-io/solidtime.git   # once
git fetch upstream --tags
git checkout main
git merge vX.Y.Z            # merge upstream release tags (monthly)
composer install && (cd extensions/Invoicing && composer install)
php artisan module:enable Invoicing
php artisan test            # full suite incl. module tests
```

After each sync check the invoicing contract: export the API docs (`php artisan scramble:export --path=api.json`),
regenerate the client (`npx openapi-zod-client api.json --output /tmp/client.ts --base-url /api`) and diff the
invoice schemas/endpoints against `resources/js/packages/api/src/openapi.json.client.ts`. Conflicts are expected only
in the files listed above.

## Dokploy: switch to the CentralDev image

1. **Back up the database first:** `pg_dump -Fc -h <host> -U <user> <db> > solidtime-$(date +%F).dump`.
2. Add registry credentials for `ghcr.io` in Dokploy (user = GitHub user, password = PAT with `read:packages`), or make
   the package public.
3. Set the image of **all** solidtime services (app/http, scheduler, queue worker) to
   `ghcr.io/<owner>/solidtime:cd-latest` (or a pinned `<version>-cd.<n>` tag).
4. Keep `AUTO_DB_MIGRATE=true` (the container runs the migrations incl. the module tables on start).
5. Set `GOTENBERG_URL` (and optionally `GOTENBERG_BASIC_AUTH_USERNAME`/`_PASSWORD`) for PDF downloads.
6. Redeploy and open `/invoices` and `GET /api/v1/organizations/{organization}/invoice-settings` to verify.

Rollback: set the previous image tag again and redeploy. The module tables can stay; if a full rollback to a state
before the module is needed, restore the dump.
