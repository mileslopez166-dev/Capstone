# Panel Checklist: Password Recovery, Rate Limits and Python API Security

Implemented locally for AI-PGAALS on December 19, 2026. Live deployment verification is pending.

| Panel recommendation | Implemented change | Compliance remarks |
| --- | --- | --- |
| Fix Forgot Password layout and add a Back button | The page uses the application's login styling, a contained email form, readable feedback, and a **Back to login** button. | Existing password reset email/token workflow is preserved. Desktop, mobile and error/success states are checked before completion. |
| Verify all POST routes have rate limiting | All web writes use a central limiter, existing stricter route limits remain, API routes retain their API limiter, and provider/package routes outside both groups receive the write limiter. | Repeated requests return HTTP 429 with a Retry-After header. GET/HEAD reads do not consume the web-write allowance. PUT/PATCH/DELETE are covered too. |
| Restrict unauthorized access to Python API | Every data/status request requires `X-ML-API-Key`. Administration additionally requires the existing `X-ML-Admin-Token`. | Authentication runs before processing the body or loading a model. Missing configuration returns 503; invalid credentials return 403. The public health response contains only `status: ok`. |

## Where to see the changes

- Login screen → **Forgot password?** → styled recovery form → **Back to login**.
- Repeated writes exceeding their configured budget receive the existing friendly Too Many Requests page or a JSON 429 response.
- ML prediction, evaluation, activation and rollback requests send server-side credentials. Tokens are never added to frontend JavaScript, HTML forms, model feature data or error responses.

## Request budgets

Settings are centralized in `config/request_limits.php`.

| Request category | Default budget |
| --- | --- |
| All writes combined | 300 per minute per authenticated account; guests share an IP budget |
| Normal writes | 60 per minute per route and actor |
| Assessment autosaves | 120 per minute per route and actor |
| Assessment submissions | 20 per minute per route and actor |
| Notification read updates | 120 per minute per route and actor |
| Administrator model operations | 5 per minute per route and account |
| Login requests | 60 per minute per IP plus 10 per minute per normalized email |
| Password recovery/reset | 10 per minute per IP plus 3 per minute per normalized email |
| Password confirmation | 10 per minute per authenticated actor |

An actor is an authenticated account, or an IP for guests. Email-based limits also apply independently of IP changes. Cache keys store a digest rather than the address. The existing failed-login lockout, reset-broker cooldown, registration throttle and AI/chat-specific limits remain in effect and may be stricter.

Write attempts reaching the limiter consume their allowance even if subsequent form validation fails. Earlier authentication or CSRF checks can reject a request before it reaches the limiter. Changing an assessment/student/record ID does not create a new route budget. Distinct authenticated students sharing a school connection have separate account budgets.

For multiple app replicas, configure a shared rate-limiter cache, such as the existing Redis/database cache driver supported by Laravel; independent per-replica caches cannot enforce one aggregate budget. Use trusted ingress proxy addresses and ensure the ingress replaces untrusted forwarding headers so guest IP attribution is accurate. No proxy setting is changed automatically by this task.

## Python API credentials

| Endpoint | Required headers |
| --- | --- |
| `GET /health` | None; returns only `{"status":"ok"}` |
| `GET /status` | `X-ML-API-Key` |
| `GET /admin/health` | `X-ML-API-Key` and `X-ML-Admin-Token`; minimal authenticated readiness response |
| `POST /predict` | `X-ML-API-Key` |
| `POST /admin/evaluate` | `X-ML-API-Key` and `X-ML-Admin-Token` |
| `POST /admin/activate` | `X-ML-API-Key` and `X-ML-Admin-Token` |

Interactive `/docs`, `/redoc` and `/openapi.json` endpoints are disabled. Validation errors report field locations and messages without echoing submitted records. Existing validated models, official assessment scoring and stored results are not retrained or relabeled by these changes.

## Required deployment setup

1. Generate a new long random service key privately using the standard Python library:

   ```sh
   python -c "import secrets; print(secrets.token_urlsafe(32))"
   ```

2. Set that value as **ML_API_TOKEN** in the deployment's secret environment. Keep **ML_ADMIN_TOKEN** as a separate credential. Do not copy real values into this document, source control or screenshots.
3. Compose supplies matching values to Laravel, its worker and Python. Both keys are required, must differ and must each contain at least 32 characters. For a non-Compose installation, configure matching process environments; Python does not automatically load Laravel's `.env`.
4. Follow the [Deployment Preparation Guide](deployment-preparation-guide.md). Validate private Compose configuration with `docker compose config --quiet`. Keep Python private; use HTTPS across untrusted networks. Retain the existing application key and volumes. Stop the old worker and drain active work before rollout; the new release service backs up the database and migrates before the new web and worker services start. After release, run in the app container:

   ```sh
   php artisan deployment:check --schema --services
   ```

5. Check `GET /health` for liveness. Use authenticated `GET /status` from the app container to check model availability without displaying credentials:

   ```sh
   php artisan tinker --execute="dump(Illuminate\Support\Facades\Http::withHeaders(['X-ML-API-Key' => config('ml.api_token')])->timeout(5)->get(config('ai_models.endpoint').'/status')->json());"
   ```

6. Confirm an unauthenticated prediction request is rejected and a normal assessment still saves, with predictions available when the matching model is active. Check the actual reset email reaches its intended inbox using the configured live mail service.

Laravel skips prediction requests when its API key is missing. Model evaluation/activation reports a configuration error. Official assessment results continue to save if ML is unavailable. No live secrets have been generated or changed by this task.

## Main implementation files

- `resources/views/auth/forgot-password.blade.php` and `resources/css/login.css` — recovery screen.
- `app/Http/Middleware/ThrottleWriteRequests.php`, `app/Support/WriteRequestLimits.php`, `config/request_limits.php`, `app/Providers/RouteServiceProvider.php` and `app/Http/Kernel.php` — rate-limit coverage.
- `ai_pgaals_ml/api/main.py` — authenticated Python API.
- `app/Support/MLPredictionService.php` and `app/Support/AlgorithmEvaluationService.php` — authenticated Laravel callers.
- `config/ml.php`, `.env.example` and `compose.yaml` — secret configuration wiring.

Implementation uses the existing framework mechanisms described in [Laravel 10 rate limiting](https://laravel.com/docs/10.x/routing#rate-limiting) and the standard credential comparison shown in [FastAPI security documentation](https://fastapi.tiangolo.com/advanced/security/http-basic-auth/).

## Completed local verification

- **483 Laravel tests passed**, with **13,691 assertions**.
- **18 Python tests passed**, including missing/incorrect key rejection, fail-closed configuration, separate administrator privileges, authenticated prediction/activation, and redacted validation errors. The 9 API contract tests were repeated after the final status check adjustment and passed.
- All **52 locally registered POST routes** passed the middleware coverage check, including development/package routes. The route inventory is saved locally as `storage/app/compliance-post-routes.json`.
- **24 recovery-screen browser checks passed**: normal/error/success states, light/dark preferences, and 375×812, 667×375, 768×600 and 1366×768 viewports. The Back button remains reachable and pages show no horizontal overflow or JavaScript errors.
- Production asset build, PHP formatting, and whitespace checks passed.
- At the Second Change checkpoint Docker was unavailable locally; subsequent preparation validated Compose configuration using a standalone client, but no Docker engine is available for image execution. Container checks and live SMTP delivery remain pending. The live server and its secrets have not been modified.

December 20 deployment preparation updated Laravel and supporting dependencies. The latest run passed **512 Laravel tests / 13,843 assertions**, **19 Python tests** and the repeated **24 recovery + 18 learning browser cases**. Composer, npm and pinned Python runtime audits report zero known vulnerabilities. These replace earlier checkpoints as the latest local results; see [Deployment Readiness Review](deployment-readiness-review.md).

Local screenshots are available in `storage/app/compliance-forgot-password-1366-light.png` and `storage/app/compliance-forgot-password-error-375-dark.png`.
