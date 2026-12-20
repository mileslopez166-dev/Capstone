# Deployment Preparation Guide

Prepared December 20, 2026 for the current First through Third Change release.

The application now requires **PHP 8.3 or later** and uses Laravel 13. The Docker image supplies PHP 8.3 and the required extensions. Local Laravel commands must also use PHP 8.3; the previous Laragon PHP 8.1 executable cannot run the upgraded dependencies. Select a PHP build appropriate to Laragon's web-server integration before switching its server runtime.

## 1. Preserve the existing installation

- Retain the **existing `APP_KEY`** exactly. Do not run `php artisan key:generate` for this upgrade. Encrypted student names depend on that key.
- Retain the current database, application storage and ML model volumes, and the Compose project identity that owns them. Changing the project name can create empty replacement volumes.
- Make an independent, access-controlled backup of the database, uploaded storage, ML artifacts and application key. The release service additionally writes a SQL backup to `storage/app/private/deployment-backups/` on the application volume; that backup does not protect against losing the same volume.
- Check that administrators use individual private credentials. If the known legacy default password is still in use, change it through the current account password workflow before rollout. Preflight blocks that credential; it does not reset anyone's password.
- Existing administrator accounts remain usable with `ADMIN_BOOTSTRAP_ENABLED=false`. Keep password synchronization disabled. For a new installation only, opt in to bootstrap with an explicitly supplied private password of at least 16 characters; turn bootstrap off afterwards.
- This release retains the existing MySQL 8.0 image family and volume format. Plan and verify any database major-version upgrade separately.

## 2. Set private deployment variables

Configure these in Dokploy's environment for the existing Compose application. Use the real server values; do not put them in a committed file, manuscript or screenshot.

| Variable | Required value or purpose |
| --- | --- |
| `APP_KEY` | Existing Laravel application key, unchanged |
| `APP_ENV` / `APP_DEBUG` | `production` / `false` |
| `APP_URL` | Real public HTTPS URL |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `DB_ROOT_PASSWORD` | Existing intended MySQL configuration; changing environment variables does not change credentials in an initialized database volume |
| `ADMIN_EMAIL` | Existing administrator email address; also used by administrator identity/notification logic |
| `ADMIN_BOOTSTRAP_ENABLED` / `ADMIN_SYNC_PASSWORD` | `false` / `false` for the existing system |
| `ML_API_TOKEN` | Private random service key, at least 32 characters |
| `ML_ADMIN_TOKEN` | A different private random administrator key, at least 32 characters |
| `QUEUE_CONNECTION` | `database` |
| `MAIL_MAILER` | `smtp` with a real delivery provider, or another deliberately configured delivery transport |
| `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION` | Real SMTP provider settings; use its required TLS mode and port |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | Verified sender identity accepted by the provider |
| `SESSION_DOMAIN`, `SANCTUM_STATEFUL_DOMAINS` | Real application hostname, matching the public URL |
| `SESSION_SECURE_COOKIE` | `true` |
| `TRUSTED_PROXIES` | Intended ingress proxy addresses; ensure the ingress replaces untrusted forwarding headers |
| `TEACHER_REGISTRATION_CODE` | Existing private teacher-registration code |

Compose shares each ML token consistently between Laravel, its queue worker and Python. Python stays on the private application network. The service and administrator keys must differ. Retain existing VAPID and any deliberately enabled tutor credentials in private configuration.

The default single-instance cache is persisted on the shared application storage volume. Multiple application replicas need a suitable shared limiter cache and a coordinated rollout; the current release procedure is intended for the existing single Compose application.

## 3. Require CI and staging checks

Include the required application files, migrations, lockfiles, Docker files and workflow in a reviewable release commit. Do not bulk-add unrelated appendix ZIPs, exports, local tools or secrets.

Run **Deployment checks** in GitHub Actions against that commit. It tests PHP and Python, audits dependencies, builds the images, seeds a disposable old-schema student/result fixture, runs the release service and checks preservation, login rendering and SMTP transport. Its public synthetic values in `docker/ci.env` are restricted to the disposable `pgaals_ci` database. Never use them in production.

Push the candidate to a non-production branch and open a pull request into `main`. Wait for the workflow to pass before merging into a branch watched by Dokploy. The workflow itself does not prevent a separately configured Dokploy webhook from deploying an unchecked push.

On a Docker-capable test host the same isolated check is:

```sh
docker compose --env-file docker/ci.env -p pgaals-release-check -f compose.yaml -f compose.smoke.yaml config --quiet
docker compose --env-file docker/ci.env -p pgaals-release-check -f compose.yaml -f compose.smoke.yaml build
docker compose --env-file docker/ci.env -p pgaals-release-check -f compose.yaml -f compose.smoke.yaml up -d --wait database ml-api mailpit
docker compose --env-file docker/ci.env -p pgaals-release-check -f compose.yaml -f compose.smoke.yaml run --rm --no-deps -e DEPLOYMENT_ROLE=manual app php docker/seed-release-smoke.php
docker compose --env-file docker/ci.env -p pgaals-release-check -f compose.yaml -f compose.smoke.yaml up -d --wait --wait-timeout 600
docker compose --env-file docker/ci.env -p pgaals-release-check -f compose.yaml -f compose.smoke.yaml exec -T app php docker/smoke.php
```

Use a fresh isolated project. In staging, also check real password-reset inbox delivery, existing accounts/results, assessment creation/submission, rewards/rankings, private identity access, PDFs and ML prediction/administration. CI's mail sink does not verify the real mail provider or inbox.

## 4. Controlled production rollout

1. Schedule a short maintenance window. Put the current application in maintenance, let in-flight requests/jobs finish, and stop the old queue service before changing the running release. Existing jobs must not span the schema change.
2. In Dokploy, retain the existing project and volumes. Validate the private environment with `docker compose config --quiet`, then deploy the prepared commit using the base `compose.yaml`. Do not add `compose.smoke.yaml` or `docker/ci.env` to production.
3. The `release` service checks production configuration and both ML credentials, acquires a MySQL release lock, enables maintenance, creates a private SQL backup, applies migrations and verifies the schema/services.
4. Only after release succeeds does the web service perform final checks, cache configuration/routes/views, and resume traffic. The new worker waits for healthy web and ML services and the successful release. Public application `/health` returns only `{"status":"ok"}` when its schema is current; otherwise it reports unavailability.
   Release commands, workers and cache preparation use Apache's `www-data` account so shared files remain writable by the application.
5. Confirm `release` exited successfully and `app`, `queue`, `ml-api` and `database` are running as expected. Run in the app container:

   ```sh
   php artisan deployment:check --schema --services --no-interaction
   ```

6. Repeat important user workflows and review private logs. Record the deployed commit and verification evidence before updating manuscript screenshots or describing the changes as deployed.

Never remove persistent volumes during an upgrade. A normal container restart does not substitute for release preparation for a new commit. Ensure the `release` container is recreated for each deployment of changed code.

## 5. Failure handling

If preflight fails, correct the named setting or connection privately and rerun the release. Reports contain labels, not secret values. When encrypted-name samples exist, the key check detects a mismatched key; before encrypted records exist, it can validate format only, so the operator must still retain the original value.

If backup, migration or final verification fails after maintenance begins, maintenance stays enabled and the new web/worker services do not start. Keep the old worker stopped, inspect private logs and the last backup, then fix the cause and rerun preparation. Do not bypass the checks with `artisan up` or remove the maintenance file to force traffic through a partially migrated schema.

The release command does not automatically reverse migrations or restore backups. Review partially applied migrations before retrying. If rollback is necessary, coordinate the matching application version, database, storage and key; preserve new submissions. Restoring a database can discard later writes and requires an operator-controlled recovery plan.

Private SQL snapshots contain school records, including legacy names. Restrict access, copy them to approved backup storage, and apply the school's retention policy. `DATABASE_DUMP_BINARY` selects a compatible dump client for non-container installations; Docker supplies `mariadb-dump`.

See [Deployment Readiness Review](deployment-readiness-review.md) for completed checks and remaining CI/staging limits.
