# Manual Decision Tree Admin Evaluator

A shareable Laravel + Python example for another group to adapt to its own
project. Only **Decision Tree** is included. An administrator uploads a CSV
and clicks **Evaluate Decision Tree**. No assessment database is queried.

This folder is a separate package. It has not been installed into the existing
AI-PGAALS admin page. The instructions below are for the group receiving it.

## What Is Included

| File | Purpose |
|---|---|
| `python/evaluator.py` | CSV validation, Decision Tree training, cross-validation, and final holdout evaluation |
| `python/main.py` | Protected FastAPI endpoint used by Laravel |
| `python/requirements.txt` | Python dependencies |
| `laravel/app/Http/Controllers/Admin/ManualDecisionTreeController.php` | Accepts a manual upload and requests evaluation |
| `laravel/resources/views/admin/manual-decision-tree.blade.php` | Upload form, Evaluate button, metrics, classification report, confusion matrix, and downloads |
| `laravel/config/manual_decision_tree.php` | Service address and shared token |
| `laravel/routes/manual_decision_tree.php` | Admin-only page and evaluation routes |
| `laravel/resources/manual-decision-tree/sample.csv` | Clearly synthetic example data for learning the format |
| `python/test_evaluator.py` | Python evaluator/API tests |
| `tests/ManualDecisionTreeIntegrationTest.php` | Laravel package integration checks, runnable from an existing Laravel host |

## Requirements

- An existing Laravel 10+ application with login and administrator accounts.
- PHP 8.1+ with Laravel's HTTP client and `mbstring` available.
- Python 3.10+.
- Numeric input features and a manually labeled target column.

The included page has its own CSS. It does not require Tailwind, Vite, a new
database table, a queue worker, or any AI-PGAALS assessment models.

## 1. Copy the Laravel Files

Copy files from the package's `laravel/` folder into the receiving Laravel
project, keeping the same relative paths:

```text
receiving-project/
  app/Http/Controllers/Admin/ManualDecisionTreeController.php
  config/manual_decision_tree.php
  resources/views/admin/manual-decision-tree.blade.php
  resources/manual-decision-tree/sample.csv
  routes/manual_decision_tree.php
```

At the bottom of the receiving project's `routes/web.php`, add:

```php
require __DIR__.'/manual_decision_tree.php';
```

Keep this inside the web routing setup so that login sessions, CSRF protection,
and form-validation messages are available.

## 2. Authorize Administrators

In Laravel 10, add this Gate definition to `boot()` in
`app/Providers/AuthServiceProvider.php`:

```php
use Illuminate\Support\Facades\Gate;

public function boot(): void
{
    Gate::define('use-manual-decision-tree', function ($user): bool {
        return $user->role === 'admin';
    });
}
```

If `boot()` already exists, add only the `Gate::define(...)` statement to its
body; keep existing policies and Gates. For newer Laravel applications without
that provider, define the Gate in an existing registered provider such as
`AppServiceProvider::boot()`.

Adapt `$user->role === 'admin'` to the receiving group's actual administrator
check. Do not remove the `auth` and `can` middleware just to bypass a 403.

## 3. Configure the Connection

Add these entries to the receiving Laravel project's `.env`:

```dotenv
DT_EVALUATION_API_URL=http://127.0.0.1:8002
DT_EVALUATION_TOKEN=replace-with-your-own-long-random-token
```

Generate a token in a terminal and copy it into the `.env` value:

```bash
python -c "import secrets; print(secrets.token_hex(32))"
```

Use the same private token for the Python service in the next step. Keep the
real `.env` and token out of files sent to another group.

In the receiving Laravel project directory, run:

```bash
php artisan optimize:clear
```

## 4. Run the Python Service

Open a second terminal and go to this package's `python` directory. For example,
if the package was extracted to Downloads on Windows:

```powershell
cd C:\path\to\decision-tree-manual-evaluator\python
python -m venv .venv
.\.venv\Scripts\python.exe -m pip install -r requirements.txt
$env:DT_EVALUATION_TOKEN = 'paste-the-same-private-token-from-Laravel-here'
.\.venv\Scripts\python.exe -m uvicorn main:app --host 127.0.0.1 --port 8002
```

Using the virtual environment's executable directly avoids needing to activate
PowerShell scripts. Keep this terminal running while evaluating data.

For macOS/Linux, the executable is `.venv/bin/python`; set the token with:

```bash
export DT_EVALUATION_TOKEN='paste-the-same-private-token-from-Laravel-here'
.venv/bin/python -m uvicorn main:app --host 127.0.0.1 --port 8002
```

If the application and Python run in different containers, configure a reachable
internal service address instead of `127.0.0.1`. Keep the evaluator on the
private network and pass the token through each service's environment.

## 5. Open the Admin Page

Run or open the receiving Laravel project, log in as an authorized admin, and
visit:

```text
/admin/manual-decision-tree
```

An optional link for an existing admin menu is:

```blade
<a href="{{ route('admin.manual-decision-tree.index') }}">
    Manual Decision Tree Evaluation
</a>
```

## 6. Supply Your Own CSV Manually

Example header and records:

```csv
learner_code,score,attempts,previous_score,proficiency_label
P001,40,1,,Beginning
P002,65,2,50,Developing
P003,85,1,,Proficient
```

The three rows above only illustrate the format. Evaluation needs more data.
Download the included **30-row synthetic CSV** from the page to try the form.
Replace the example with the receiving group's real approved labeled dataset
for actual research evaluation.

| Form Field | What to Enter |
|---|---|
| CSV file | Your manually prepared UTF-8 `.csv` file |
| Feature columns | Numeric column names separated by commas, such as `score,attempts,previous_score` |
| Class/label column | The column containing your expected classifications |
| Learner/group ID column | A pseudonymous ID when the same person can appear more than once; leave blank only for independent rows |
| Test fraction | For example, `0.20` for a 20% holdout |
| Maximum depth | For example, `3` |
| Minimum records per leaf | For example, `1` |

The default form values match the included synthetic CSV. Other groups can use
their own numeric features and class labels. Labels are **not** automatically
generated from scores, Literacy rules, Numeracy bands, or database records.

The target column and group ID must not be included as input features. Blank
feature values are imputed using training data. Non-numeric feature values,
missing labels, missing group IDs, duplicate headers, and entirely blank
training features are rejected with a message.

Limits: 2 MB, 10,000 records, 20 features, 2-20 classes, at least 20 records,
and at least 4 records per class. Grouped mode also requires at least 10 groups.
Those are basic checks, not a guarantee of a usable split: every class must
also be represented in training, testing, and validation folds. Small or uneven
datasets may need more examples or learner groups.

## 7. Click Evaluate Decision Tree

The button performs these operations:

1. Laravel validates the uploaded file and selected settings.
2. Laravel sends only that CSV and the settings to the Python evaluator.
3. Python validates the columns, labels, numeric values, and dataset size.
4. Python separates development and held-out test data with seed 42. When a
   group column is supplied, learners/groups cannot appear in both partitions.
5. Cross-validation runs only on development data, with up to five stratified
   folds. Grouped mode also keeps each learner out of both sides of a fold.
6. A Decision Tree with Gini impurity and balanced class weights is trained on
   development data. Median imputation is fitted inside each training pipeline.
7. The final model is evaluated on the held-out records.
8. The results are displayed on the page. Markdown and JSON downloads are
   generated in the browser when the administrator clicks the download buttons.

The page shows separate cross-validation and held-out Accuracy, Macro Precision,
Macro Recall, and Macro F1. It also shows validation F1 standard deviation,
the held-out per-class report, and the held-out confusion matrix. Class support
in the classification report refers to held-out rows, not total CSV rows.

## Important Interpretation

- This is evaluation only. It does not activate a prediction model or alter the
  receiving application's assessment scores or student records.
- No dataset or trained model is saved by this example. Uploaded data are
  processed in memory after normal PHP upload handling. Application/server
  logging and temporary-file policies remain the host project's responsibility.
- Parameters are chosen before evaluation. The example does not run a grid
  search. Repeatedly changing parameters to improve the same holdout results
  makes that holdout unsuitable as an untouched final test.
- A high score on the synthetic sample only demonstrates that the code runs.
  It is not evidence of research validity or real-world performance.
- If labels are derived directly from an input score, metrics can be very high
  because the model is reproducing those labeling rules. They do not independently
  establish learning improvement or another real-world outcome.

## Troubleshooting

| Message or Problem | What to Check |
|---|---|
| 404 on the admin page | Copy the route file and require it from `routes/web.php`; clear cached routes. |
| 403 on the admin page | Register the Gate and check that the signed-in account satisfies it. |
| Service token missing or invalid | Use the same real `DT_EVALUATION_TOKEN` in Laravel and the Python terminal; restart Python and clear Laravel's cached configuration. |
| Service unavailable | Keep Uvicorn running on port 8002 and check the configured service address. |
| CSV rejected | Check UTF-8 encoding, exact column names, numeric features, class counts, and group counts. |
| A split or fold lacks a class | Add representative records/groups. Do not select splits only because they improve the metrics. |
| Empty results after refresh | Results are not persisted. Download the report before leaving, or submit the file again. |
| File too large before Laravel validation | Check the host's PHP/web-server upload limits as well as the evaluator's 2 MB limit. |

## Test Commands

From the package's `python` directory:

```bash
python -m unittest discover -s . -p test_evaluator.py -v
```

The included Laravel integration checks can run from an existing Laravel host
when the whole package is placed at `shareable/decision-tree-manual-evaluator`:

```bash
php artisan test shareable/decision-tree-manual-evaluator/tests/ManualDecisionTreeIntegrationTest.php
```

The package's integration tests register its routes only for testing, use
in-memory login identities, and fake the HTTP service. They do not require
student database records or installation of the package into the host app.

## Technical References

- [Scikit-learn DecisionTreeClassifier](https://scikit-learn.org/stable/modules/generated/sklearn.tree.DecisionTreeClassifier.html)
- [Scikit-learn StratifiedGroupKFold](https://scikit-learn.org/stable/modules/generated/sklearn.model_selection.StratifiedGroupKFold.html)
- [Laravel HTTP client](https://laravel.com/docs/10.x/http-client)
- [FastAPI request bodies](https://fastapi.tiangolo.com/tutorial/body/)
