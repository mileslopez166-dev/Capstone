import json
import os
import unittest
from pathlib import Path
from unittest.mock import patch

from fastapi.testclient import TestClient

from evaluator import DatasetError, evaluate_csv
from main import app

SAMPLE = Path(__file__).resolve().parents[1] / 'laravel/resources/manual-decision-tree/sample.csv'


class ManualEvaluatorTests(unittest.TestCase):
    def setUp(self):
        self.csv = SAMPLE.read_text(encoding='utf-8')
        self.features = ['score', 'attempts', 'previous_score']

    def test_grouped_evaluation_contains_true_holdout_support_and_json_safe_report(self):
        result = evaluate_csv(self.csv, self.features, group='learner_code')
        self.assertEqual(result['algorithm'], 'Decision Tree')
        self.assertEqual(result['dataset']['rows'], 30)
        self.assertEqual(result['dataset']['test_rows'], 6)
        self.assertEqual(result['dataset']['development_rows'], 24)
        self.assertEqual(sum(row['support'] for row in result['held_out']['per_class']), 6)
        self.assertEqual(sum(sum(row) for row in result['held_out']['confusion_matrix']), 6)
        self.assertIn('Final Held-Out Classification Report', result['markdown'])
        self.assertNotIn('F01', result['markdown'])
        json.dumps(result, allow_nan=False)

    def test_independent_rows_are_stratified_and_reproducible(self):
        first = evaluate_csv(self.csv, self.features)
        second = evaluate_csv(self.csv, self.features)
        self.assertEqual(first['validation'], second['validation'])
        self.assertEqual(first['held_out']['confusion_matrix'], second['held_out']['confusion_matrix'])
        self.assertIsNone(first['dataset']['learners'])

    def test_repeated_learners_are_kept_in_one_partition(self):
        rows = self.csv.strip().splitlines()
        repeated = '\n'.join([rows[0]] + [row for row in rows[1:] for _ in range(2)])
        result = evaluate_csv(repeated, self.features, group='learner_code')
        self.assertEqual(result['dataset']['rows'], 60)
        self.assertEqual(result['dataset']['learners'], 30)
        self.assertEqual(result['dataset']['test_rows'], result['dataset']['test_learners'] * 2)

    def test_invalid_datasets_are_rejected_without_silently_dropping_records(self):
        cases = [
            (self.csv, ['proficiency_label'], None),
            (self.csv, ['learner_code'], 'learner_code'),
            (self.csv, ['missing_column'], None),
            (self.csv.replace('F01,30', 'F01,not-a-number'), self.features, None),
            (self.csv.replace(',Frustration\n', ',\n', 1), self.features, None),
            (self.csv.replace('learner_code,score', 'score,score'), self.features, None),
            ('score,proficiency_label\n1,A\n2,B', ['score'], None),
            (self.csv.replace('F01,30', 'F01,inf'), self.features, None),
        ]
        for csv_text, features, group in cases:
            with self.subTest(features=features, group=group, csv_text=csv_text[:40]):
                with self.assertRaises(DatasetError):
                    evaluate_csv(csv_text, features, group=group)

    def test_api_requires_a_matching_service_token(self):
        client = TestClient(app)
        payload = {'csv_text': self.csv, 'feature_columns': self.features, 'group_column': 'learner_code'}
        with patch.dict(os.environ, {'DT_EVALUATION_TOKEN': ''}):
            self.assertEqual(client.post('/evaluate', json=payload).status_code, 503)
        with patch.dict(os.environ, {'DT_EVALUATION_TOKEN': 'test-only-token'}):
            self.assertEqual(client.post('/evaluate', json=payload).status_code, 403)
            response = client.post('/evaluate', json=payload, headers={'X-Evaluation-Token': 'test-only-token'})
            self.assertEqual(response.status_code, 200, response.text)
            self.assertEqual(response.json()['algorithm'], 'Decision Tree')

    def test_validation_errors_do_not_echo_the_uploaded_csv(self):
        response = TestClient(app).post('/evaluate', json={'csv_text': 'private-example-do-not-echo'})
        self.assertEqual(response.status_code, 422)
        self.assertNotIn('private-example-do-not-echo', response.text)


if __name__ == '__main__':
    unittest.main()
