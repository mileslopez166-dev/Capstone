<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class ManualDecisionTreeController extends Controller
{
    public function index()
    {
        return view('admin.manual-decision-tree', ['report' => null]);
    }

    public function sample()
    {
        return response()->download(resource_path('manual-decision-tree/sample.csv'), 'synthetic-decision-tree-example.csv');
    }

    public function evaluate(Request $request)
    {
        $data = $request->validate([
            'dataset' => ['required', 'file', 'max:2048', 'mimes:csv,txt'],
            'feature_columns' => ['required', 'string', 'max:2000'],
            'target_column' => ['required', 'string', 'max:100'],
            'group_column' => ['nullable', 'string', 'max:100'],
            'test_size' => ['required', 'numeric', 'between:0.1,0.4'],
            'max_depth' => ['required', 'integer', 'between:1,20'],
            'min_samples_leaf' => ['required', 'integer', 'between:1,50'],
        ]);
        $features = array_values(array_filter(array_map('trim', explode(',', $data['feature_columns'])), fn ($value) => $value !== ''));
        if (blank(config('manual_decision_tree.token'))) {
            return back()->withErrors(['dataset' => 'Configure DT_EVALUATION_TOKEN in Laravel and Python first.'])->withInput();
        }
        $csv = $request->file('dataset')->get();
        if (! mb_check_encoding($csv, 'UTF-8')) {
            return back()->withErrors(['dataset' => 'Save the CSV with UTF-8 encoding and upload it again.'])->withInput();
        }
        try {
            $response = Http::acceptJson()->asJson()->connectTimeout(5)->timeout(120)
                ->withHeaders(['X-Evaluation-Token' => config('manual_decision_tree.token')])
                ->post(rtrim(config('manual_decision_tree.api_url'), '/').'/evaluate', [
                    'csv_text' => $csv,
                    'feature_columns' => $features,
                    'target_column' => trim($data['target_column']),
                    'group_column' => trim($data['group_column'] ?? '') ?: null,
                    'test_size' => (float) $data['test_size'],
                    'max_depth' => (int) $data['max_depth'],
                    'min_samples_leaf' => (int) $data['min_samples_leaf'],
                ]);
        } catch (ConnectionException $exception) {
            return back()->withErrors(['dataset' => 'The Decision Tree service is unavailable or took too long. Check that Python is running on the configured address.'])->withInput();
        }
        if (! $response->successful()) {
            $detail = $response->json('detail');
            $message = $response->status() === 422 && is_string($detail)
                ? $detail
                : 'Evaluation failed. Check the service token and Python server logs.';

            return back()->withErrors(['dataset' => $message])->withInput();
        }
        $report = $response->json();
        if (! is_array($report) || ! isset($report['validation'], $report['held_out'], $report['dataset'], $report['markdown'])) {
            return back()->withErrors(['dataset' => 'The Python service returned an invalid report.'])->withInput();
        }

        return view('admin.manual-decision-tree', [
            'report' => $report,
            'settings' => $request->except(['dataset', '_token']),
        ]);
    }
}
