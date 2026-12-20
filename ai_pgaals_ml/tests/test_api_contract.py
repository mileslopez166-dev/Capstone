import sys
import tempfile
import unittest
from unittest.mock import Mock, patch
import numpy as np
from pathlib import Path

from fastapi.testclient import TestClient

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT))

from api import main
from api.main import app


class ApiContractTest(unittest.TestCase):
    def setUp(self):
        token_patch = patch.object(main, "API_TOKEN", "unit-test-api-token")
        token_patch.start()
        self.addCleanup(token_patch.stop)

    def client(self):
        return TestClient(app, headers={"X-ML-API-Key": "unit-test-api-token"})

    def test_health(self):
        response = TestClient(app).get("/health")
        self.assertEqual(response.status_code, 200)
        self.assertEqual(response.json(), {"status": "ok"})

    def test_administrator_health_checks_both_credentials_without_loading_models(self):
        with patch.object(main, "ADMIN_TOKEN", "unit-test-admin-token"):
            self.assertEqual(TestClient(app).get("/admin/health").status_code, 403)
            self.assertEqual(self.client().get("/admin/health").status_code, 403)
            response = self.client().get("/admin/health", headers={"X-ML-Admin-Token": "unit-test-admin-token"})
            self.assertEqual(response.status_code, 200)
            self.assertEqual(response.json(), {"status": "ok"})

    def test_invalid_percentage_is_rejected_before_model_load(self):
        response = self.client().post("/predict", json={"reading_accuracy": 150})
        self.assertEqual(response.status_code, 422)

    def test_prediction_exposes_only_packaged_test_metrics(self):
        model = Mock()
        model.classes_ = np.array(["Independent", "Instructional"])
        model.predict_proba.return_value = np.array([[0.11, 0.89]])
        evaluation = {"method": "held_out_test", "accuracy": 0.925, "test_rows": 80}
        package = {"model": model, "features": ["reading_score"], "evaluation": evaluation}
        with patch("api.main.load_package", return_value=package):
            response = self.client().post("/predict", json={"reading_score": 75})
        self.assertEqual(response.status_code, 200)
        self.assertEqual(response.json()["confidence"], 0.89)
        self.assertEqual(response.json()["evaluation"], evaluation)
        del package["evaluation"]
        with patch("api.main.load_package", return_value=package):
            response = self.client().post("/predict", json={"reading_score": 75})
        self.assertNotIn("evaluation", response.json())

    def test_prediction_accepts_grouped_validation_metadata(self):
        model = Mock()
        model.classes_ = np.array(["Frustration", "Instructional"])
        model.predict_proba.return_value = np.array([[0.3, 0.7]])
        evaluation = {"method": "learner_grouped_cross_validation", "f1_macro": 0.81,
                      "folds": 3, "rows": 60, "learners": 20}
        package = {"model": model, "features": ["reading_score"], "evaluation": evaluation}
        with patch("api.main.load_package", return_value=package):
            response = self.client().post("/predict", json={"reading_score": 70})
        self.assertEqual(response.status_code, 200)
        self.assertEqual(response.json()["evaluation"], evaluation)

    def test_activation_uses_exact_server_owned_model_version(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            version = "20261011T120000Z"
            artifact = root / "literacy" / version / "decision_tree.pkl"
            artifact.parent.mkdir(parents=True)
            joblib_package = {
                "task": "literacy", "algorithm": "decision_tree", "version": version,
                "model_name": f"literacy_decision_tree_{version}",
                "evaluation": {"method": "learner_grouped_cross_validation"},
            }
            import joblib
            joblib.dump(joblib_package, artifact)
            registry_path = root / "active_models.json"
            with patch.object(main, "ADMIN_TOKEN", "secret"), patch.object(main, "MODEL_ROOT", root), \
                    patch.object(main, "ACTIVE_REGISTRY", registry_path):
                response = self.client().post("/admin/activate", headers={"X-ML-Admin-Token": "secret"}, json={
                    "task": "literacy", "algorithm": "decision_tree", "version": version,
                    "model_name": f"literacy_decision_tree_{version}",
                })
                self.assertEqual(response.status_code, 200)
                self.assertEqual(response.json()["model_name"], f"literacy_decision_tree_{version}")
                self.assertEqual(main.registry()["literacy"], str(artifact))

                joblib_package["evaluation"] = {"method": "held_out_test", "accuracy": 0.8, "test_rows": 12}
                joblib.dump(joblib_package, artifact)
                winner = self.client().post("/admin/activate", headers={"X-ML-Admin-Token": "secret"}, json={
                    "task": "literacy", "algorithm": "decision_tree", "version": version,
                    "model_name": f"literacy_decision_tree_{version}",
                })
                self.assertEqual(winner.status_code, 200)

                mismatch = self.client().post("/admin/activate", headers={"X-ML-Admin-Token": "secret"}, json={
                    "task": "literacy", "algorithm": "decision_tree", "version": version,
                    "model_name": "literacy_decision_tree_wrong",
                })
                self.assertEqual(mismatch.status_code, 409)

    def test_all_data_endpoints_reject_missing_or_wrong_api_keys_before_processing(self):
        with patch.object(main, "load_package") as load, patch.object(main, "registry") as registry:
            for endpoint in ["/predict", "/admin/evaluate", "/admin/activate"]:
                for headers in [{}, {"X-ML-API-Key": "wrong"}, {"X-ML-Admin-Token": "secret"}]:
                    response = TestClient(app).post(endpoint, headers=headers, content="invalid JSON")
                    self.assertEqual(response.status_code, 403)
            self.assertEqual(TestClient(app).get("/status").status_code, 403)
            load.assert_not_called()
            registry.assert_not_called()

    def test_missing_api_configuration_disables_data_endpoints(self):
        for token in ["", "   "]:
            with patch.object(main, "API_TOKEN", token), patch.object(main, "load_package") as load:
                self.assertEqual(self.client().post("/predict", json={"reading_score": 75}).status_code, 503)
                self.assertEqual(TestClient(app).get("/health").json(), {"status": "ok"})
                load.assert_not_called()

    def test_valid_api_key_does_not_grant_admin_privileges(self):
        with patch.object(main, "ADMIN_TOKEN", "admin-only-token"), patch.object(main, "load_package") as load:
            response = self.client().post("/admin/evaluate", json={"task": "literacy", "records": []})
            self.assertEqual(response.status_code, 403)
            load.assert_not_called()
        with patch.object(main, "ADMIN_TOKEN", "   "):
            self.assertEqual(self.client().post("/admin/evaluate", json={"task": "literacy", "records": []}).status_code, 503)
            with patch.object(main, "registry", return_value={}):
                self.assertFalse(self.client().get("/status").json()["admin_enabled"])

    def test_status_is_authenticated_and_validation_errors_do_not_echo_records(self):
        with patch.object(main, "registry", return_value={}):
            self.assertIn("model_available", self.client().get("/status").json())
        response = self.client().post("/predict", json={"reading_score": {"private": "PRIVATE_RECORD_SENTINEL"}})
        self.assertEqual(response.status_code, 422)
        self.assertNotIn("PRIVATE_RECORD_SENTINEL", response.text)
        self.assertNotIn("unit-test-api-token", response.text)
        self.assertEqual(self.client().get("/docs").status_code, 404)


if __name__ == "__main__":
    unittest.main()
