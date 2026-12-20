# AI-PGAALS ML Workspace

This folder contains the explainable ML support pipeline for AI-PGAALS.

## 1. Install Dependencies

```bash
cd ai_pgaals_ml
python -m pip install -r requirements.txt
```

## 2. Add Datasets

Place files here:

- CRLA files: `datasets/raw/CRLA/`
- NAT files: `datasets/raw/NAT/`
- LaNA SPSS or CSV files: `datasets/raw/LaNA/`
- Student performance ZIP/CSV files: `datasets/raw/student+performance/`

Do not place files with student names, emails, passwords, addresses, or other sensitive personal data.

The processors scan subfolders recursively. ZIP files with CSV or Excel files are supported.
Raw dataset files are kept local and ignored by Git to avoid bloating the repository or publishing source data.

## 3. Process Data

```bash
python preprocessing/crla_processor.py
python preprocessing/nat_processor.py
python preprocessing/lana_processor.py
python preprocessing/student_performance_processor.py
python preprocessing/merge_dataset.py
```

Output:

- `processed/ai_pgaals_training_dataset.csv`
- `processed/clean_dataset.csv`

## 4. Train And Evaluate

```bash
python training/train_model.py
python training/evaluate_model.py
```

Output:

- `models/reading_level_model.pkl`
- `processed/model_evaluation_report.md`
- `processed/feature_importance.csv`

Current baseline model: 44,497 cleaned training rows from CRLA, NAT, LaNA, and student performance data.
Training now packages held-out test accuracy and test sample count with the model.
Student results keep a snapshot of those metrics alongside prediction confidence;
neither value replaces the formula-based assessment score. These are internal
validation metrics, not proof of accuracy on new Grade 6 students; some baseline
labels are derived from score thresholds.

Older models and saved predictions show "Not available" for model test accuracy.
To produce metrics for future predictions, run training again and restart the ML
API. Existing predictions are not relabeled or backfilled. Apply the Laravel
migration with `php artisan migrate` before using this update.

`evaluate_model.py` writes `processed/full_dataset_diagnostic_report.md` separately:
it evaluates all rows (including training data), so it must not overwrite or be
presented as the held-out test result.
Trained `.pkl` model files are kept local and ignored by Git. Run the training command again on another device after adding the local datasets.

The administrator comparison workflow does not use the legacy merged baseline as
proof of production performance. It exports real, anonymized AI-PGAALS
submissions and compares Decision Tree, Random Forest, and SVM with
learner-grouped validation. Start it from **Administration > AI Model
Evaluation** while the Laravel queue worker and FastAPI service are running.

Literacy uses valid saved Phil-IRI levels. Numeracy correctly reports
`Insufficient Data` until approved ARAL proficiency targets are available.

## 5. Run API

For the hosted API, install the reviewed runtime lock in a Python 3.12 environment:

```bash
python -m pip install --require-hashes -r requirements-api.lock
```

`requirements-api.txt` describes the runtime dependencies; the lock pins all
transitive versions and hashes used by the production image. When updating it,
resolve in an isolated environment, retain compatible scikit-learn/model versions,
record hashes from the package index, audit the new lock and rerun the API and
model tests. Install development tools separately from the hash-enforced runtime
installation.

```bash
uvicorn api.main:app --reload --host 127.0.0.1 --port 8001
```

Laravel integration is disabled by default. Enable it in `.env` only after the model is trained:

```env
ML_PREDICTIONS_ENABLED=true
ML_PREDICTION_API_URL=http://127.0.0.1:8001
ML_API_TOKEN=private-service-key-at-least-32-characters
ML_ADMIN_TOKEN=different-private-admin-key-at-least-32-characters
```

Export `ML_API_TOKEN` and `ML_ADMIN_TOKEN` in the Python process environment as
well; Python does not automatically read Laravel's `.env`. Use different values
for the API key and admin token. No secret belongs in browser JavaScript.

All data endpoints require the `X-ML-API-Key` header. Administration endpoints
also require `X-ML-Admin-Token`. Missing API configuration disables data endpoints
with HTTP 503; missing or wrong credentials return HTTP 403. The public `/health`
endpoint returns only `{"status":"ok"}`. Use authenticated `GET /status` to check
model availability and active model names. `GET /admin/health` requires both
headers and returns only `{"status":"ok"}`; deployment preflight uses it to verify
matching service and administrator credentials. Interactive documentation is disabled.

The internal administration endpoints are disabled when `ML_ADMIN_TOKEN` is
empty. See `docs/ai-algorithm-comparison.md` for the complete evaluation,
activation, rollback, and manuscript procedure.
