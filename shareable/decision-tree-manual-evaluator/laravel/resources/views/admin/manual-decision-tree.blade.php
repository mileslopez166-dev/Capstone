<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Manual Decision Tree Evaluation</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f2f5fa; color: #16233b; font: 16px/1.6 system-ui, sans-serif; }
        main { width: min(1100px, 94%); margin: 36px auto; }
        h1, h2 { line-height: 1.2; } h1 { margin-bottom: 10px; }
        .card { background: white; border: 1px solid #d5dce7; border-radius: 12px; padding: 24px; margin: 22px 0; }
        .fields, .metrics { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 18px; }
        label { display: block; font-weight: 650; } input, select { width: 100%; padding: 10px; border: 1px solid #aab9ce; border-radius: 6px; font: inherit; }
        small { display: block; color: #526075; font-weight: normal; }
        button, .button { display: inline-block; background: #124fbd; color: white; padding: 11px 18px; border: 0; border-radius: 6px; font: inherit; cursor: pointer; text-decoration: none; }
        button:disabled { opacity: .65; cursor: wait; }
        .secondary { background: #e6edfa; color: #15366a; }
        .actions { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 22px; align-items: center; }
        .errors { background: #fff0f0; border-color: #d08383; }
        .metric { background: #eef4ff; padding: 16px; border-radius: 8px; }
        .metric strong { display: block; font-size: 28px; }
        .scroll { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; margin: 14px 0; }
        th, td { padding: 10px; border: 1px solid #d5dce7; text-align: left; overflow-wrap: anywhere; }
        th { background: #eef2f8; }
        pre { background: #101a2d; color: #e7efff; padding: 20px; overflow: auto; border-radius: 8px; }
        code { overflow-wrap: anywhere; }
        a { color: #124fbd; }
        :focus-visible { outline: 3px solid #008cc2; outline-offset: 3px; }
    </style>
</head>
<body>
<main>
    <header>
        <h1>Manual Decision Tree Evaluation</h1>
        <p>Upload your own labeled CSV, choose the columns, and click Evaluate Decision Tree.</p>
        <small>Only Decision Tree is evaluated. This page does not collect records from the application database.</small>
    </header>

    @if ($errors->any())
        <section class="card errors" role="alert">
            <h2>Evaluation could not finish</h2>
            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            <p>Select your CSV file again after correcting the issue.</p>
        </section>
    @endif

    @php $setting = fn ($key, $default) => old($key, $settings[$key] ?? $default); @endphp
    <form class="card" method="POST" enctype="multipart/form-data" action="{{ route('admin.manual-decision-tree.evaluate') }}" id="evaluation-form">
        @csrf
        <h2>1. Supply your data</h2>
        <label for="dataset">Labeled CSV file (UTF-8, maximum 2 MB)</label>
        <input id="dataset" name="dataset" type="file" accept=".csv,text/csv" required>
        <p><a href="{{ route('admin.manual-decision-tree.sample') }}">Download synthetic example CSV</a>. Its made-up records demonstrate the format; its metrics are not research findings.</p>

        <div class="fields">
            <label for="feature_columns">Numeric feature columns
                <input id="feature_columns" name="feature_columns" value="{{ $setting('feature_columns', 'score,attempts,previous_score') }}" maxlength="2000" required>
                <small>Comma-separated names. Do not include names, learner IDs, or the label column.</small>
            </label>
            <label for="target_column">Class/label column
                <input id="target_column" name="target_column" value="{{ $setting('target_column', 'proficiency_label') }}" maxlength="100" required>
                <small>Your manually labeled outcome column. Labels are not generated from scores.</small>
            </label>
            <label for="group_column">Learner/group ID column
                <input id="group_column" name="group_column" value="{{ $setting('group_column', 'learner_code') }}" maxlength="100">
                <small>Use this for repeated records from the same person. Leave blank only when rows are independent.</small>
            </label>
        </div>
        <h2>2. Set the evaluation parameters</h2>
        <div class="fields">
            <label for="test_size">Held-out test fraction
                <input id="test_size" name="test_size" type="number" min="0.1" max="0.4" step="0.05" value="{{ $setting('test_size', '0.20') }}" required>
                <small>0.20 holds out 20% of rows or groups. Grouped row counts can differ.</small>
            </label>
            <label for="max_depth">Maximum tree depth
                <input id="max_depth" name="max_depth" type="number" min="1" max="20" value="{{ $setting('max_depth', '3') }}" required>
            </label>
            <label for="min_samples_leaf">Minimum records per leaf
                <input id="min_samples_leaf" name="min_samples_leaf" type="number" min="1" max="50" value="{{ $setting('min_samples_leaf', '1') }}" required>
            </label>
        </div>
        <p>Uses Gini impurity, balanced class weights, median imputation, and random seed 42. Parameters are fixed before evaluation; this page does not run automatic tuning.</p>
        <div class="actions">
            <button id="evaluate-button" type="submit">Evaluate Decision Tree</button>
            <span id="evaluation-status" role="status" aria-live="polite"></span>
        </div>
    </form>

    @if ($report)
        @php $pct = fn ($value) => number_format($value * 100, 2).'%'; @endphp
        <section class="card" id="results">
            <h2>Decision Tree evaluation results</h2>
            <p>Evaluated at {{ $report['evaluated_at'] }} (UTC). Upload another CSV to run a separate evaluation.</p>
            <div class="scroll" role="region" aria-label="Dataset summary" tabindex="0">
                <table>
                    <tbody>
                    <tr><th>Data source</th><td>Manually uploaded CSV only</td></tr>
                    <tr><th>Total records</th><td>{{ $report['dataset']['rows'] }}</td></tr>
                    <tr><th>Development / held-out records</th><td>{{ $report['dataset']['development_rows'] }} / {{ $report['dataset']['test_rows'] }}</td></tr>
                    <tr><th>Features</th><td>{{ implode(', ', $report['dataset']['features']) }}</td></tr>
                    <tr><th>Labels</th><td>@foreach ($report['dataset']['class_distribution'] as $label => $count){{ $label }}: {{ $count }}{{ $loop->last ? '' : '; ' }}@endforeach</td></tr>
                    <tr><th>Split</th><td>{{ $report['protocol']['holdout'] }}</td></tr>
                    <tr><th>Learners/groups</th><td>{{ $report['dataset']['learners'] ?? 'Not grouped' }}</td></tr>
                    <tr><th>Validation</th><td>{{ $report['protocol']['validation'] }}</td></tr>
                    <tr><th>Parameters</th><td>Depth {{ $report['parameters']['max_depth'] }}; minimum leaf {{ $report['parameters']['min_samples_leaf'] }}; Gini; balanced weights</td></tr>
                    </tbody>
                </table>
            </div>
            <h3>Development cross-validation</h3>
            <div class="scroll" role="region" aria-label="Cross-validation metrics" tabindex="0">
                <table>
                    <thead><tr><th>Accuracy</th><th>Macro Precision</th><th>Macro Recall</th><th>Macro F1</th><th>F1 standard deviation</th></tr></thead>
                    <tbody><tr>
                        @foreach (['accuracy','precision_macro','recall_macro','f1_macro','f1_standard_deviation'] as $key)<td>{{ $pct($report['validation'][$key]) }}</td>@endforeach
                    </tr></tbody>
                </table>
            </div>
            <h3>Final held-out results</h3>
            <div class="metrics">
                @foreach (['accuracy'=>'Accuracy','precision_macro'=>'Macro Precision','recall_macro'=>'Macro Recall','f1_macro'=>'Macro F1'] as $key => $label)
                    <div class="metric"><strong>{{ $pct($report['held_out'][$key]) }}</strong>{{ $label }}</div>
                @endforeach
            </div>
            <h3>Held-out classification report</h3>
            <pre>{{ $report['held_out']['classification_report'] }}</pre>
            <h3>Held-out confusion matrix</h3>
            <p>Rows are actual classes. Columns are predicted classes.</p>
            <div class="scroll" role="region" aria-label="Confusion matrix" tabindex="0">
                <table>
                    <thead><tr><th>Actual / Predicted</th>@foreach ($report['held_out']['labels'] as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
                    <tbody>
                    @foreach ($report['held_out']['confusion_matrix'] as $index => $row)
                        <tr><th>{{ $report['held_out']['labels'][$index] }}</th>@foreach ($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <p>Holdout records were excluded from fitting and cross-validation. Keep the holdout separate from model selection. Repeatedly changing parameters to improve these test results makes them unsuitable as an untouched final test.</p>
            <div class="actions">
                <button id="download-report" class="secondary" type="button">Download Markdown report</button>
                <button id="download-json" class="secondary" type="button">Download JSON results</button>
            </div>
        </section>
    @endif
</main>
<script>
    document.getElementById('evaluation-form').addEventListener('submit', function () {
        document.getElementById('evaluate-button').disabled = true;
        document.getElementById('evaluation-status').textContent = 'Evaluating your uploaded data. Please wait...';
    });
    window.addEventListener('pageshow', function () {
        document.getElementById('evaluate-button').disabled = false;
        document.getElementById('evaluation-status').textContent = '';
    });
    @if ($report)
    const report = {{ Illuminate\Support\Js::from($report) }};
    function downloadReport(content, filename, type) {
        const url = URL.createObjectURL(new Blob([content], { type }));
        const link = document.createElement('a');
        link.href = url;
        link.download = filename;
        document.body.appendChild(link);
        link.click();
        link.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    }
    document.getElementById('download-report').addEventListener('click', () => downloadReport(report.markdown, 'decision-tree-evaluation.md', 'text/markdown;charset=utf-8'));
    document.getElementById('download-json').addEventListener('click', () => downloadReport(JSON.stringify(report, null, 2), 'decision-tree-evaluation.json', 'application/json'));
    @endif
</script>
</body>
</html>
