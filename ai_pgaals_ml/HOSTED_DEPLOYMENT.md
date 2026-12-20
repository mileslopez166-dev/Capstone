# Hosted ML API Deployment

The Docker Compose stack runs the ML API as a private service named `ml-api`.
Laravel reaches it at `http://ml-api:8001`; the API port is not exposed publicly.
The baseline model is copied into the persistent `ml_models` volume on first
startup. New comparison artifacts and the active-model registry are also stored
there. Raw training datasets are not included in the image.

## Deploy with Dokploy

1. Select `main` (the production branch) and the repository's `compose.yaml`.
2. Retain the existing `APP_KEY`, database and persistent volumes. Set a private
   `ML_API_TOKEN` and a separate private `ML_ADMIN_TOKEN`, each at least 32 characters,
   in the Compose environment. The app, queue worker and Python service receive
   matching values for each variable. Compose requires both tokens, the existing
   application key and administrator email. Configure real SMTP delivery and
   `QUEUE_CONNECTION=database`, replacing any previous `sync` value.
3. Run the deployment workflow and staging checks first. For the existing installation,
   enter maintenance, let active requests/jobs finish, and stop the old worker before
   replacing the release. Follow `docs/deployment-preparation-guide.md`.
4. Deploy or rebuild the base Compose application. Its one-shot `release` service
   validates configuration and authenticated ML connectivity, makes a private SQL
   backup and runs migrations. Web and new queue services wait for its success.
   The web entrypoint finishes cache preparation and resumes traffic. Confirm
   `release` exited successfully, then run
   `php artisan deployment:check --schema --services` in the app container.
5. Keep the `ml_models` volume during redeployment so trained artifacts and the
   active registry survive image replacement.
6. The public `/health` endpoint returns only `{"status":"ok"}`. Check the
   authenticated `/status` endpoint using `X-ML-API-Key` from the app container
   to review `model_available`, `admin_enabled`, and the active model registry.
   `GET /admin/health` requires both ML headers and returns only `{"status":"ok"}`;
   release preflight uses it to verify both credentials without exposing model data.

The image installs `requirements-api.lock` with hash verification. Its 24 runtime
dependencies were audited on December 20, 2026. Preserve the pinned scikit-learn
version when loading existing trusted model artifacts; review compatibility and
rerun tests when updating the runtime. Datasets and local artifacts are excluded
from its Docker build context.

The queue service processes administrator comparisons on the `ai` queue.
Its 1200-second timeout is shorter than the 1260-second database retry window.
The PHP image includes PCNTL for worker timeouts and graceful stops.
Administrator evaluations train from anonymized application records through the
private API. Activation always names an exact validated model version. Do not
publish the ML API port or accept user-uploaded pickle files.

New assessment submissions can receive predictions after deployment. Existing
submissions are not recalculated automatically. Official assessment scores are
saved even when the ML API is unavailable.

See `docs/ai-algorithm-comparison.md` for data requirements, evaluation rules,
activation, rollback, and known limitations.
