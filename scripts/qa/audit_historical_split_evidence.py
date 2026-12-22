"""Read-only historical evidence audit; never generates a split or fits a model.

Only aggregate counts and model metadata are written. Learner identifiers,
group-code values, names, input rows and credentials are never exported.
"""
from __future__ import annotations

import ast
import csv
import hashlib
import json
import os
import subprocess
import zipfile
from collections import Counter
from datetime import datetime, timezone
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
EXPORT = Path("C:/Users/Miles/Downloads/pgaals")
OUT = ROOT / "shareable/AI_PGAALS_Historical_Split_Evidence_2026-12-22"
SOURCE_MANUSCRIPT = Path("C:/Users/Miles/Downloads/AI_PGAALS_Manuscript_Verified_Class_Distributions_Yellow.docx")
NV = "Not verified"
ALGORITHMS = {"decision_tree": "Decision Tree", "random_forest": "Random Forest", "svm": "SVM"}
RUNS = {"literacy": {"evaluation": "37", "version": "20261109T082917Z", "classes": ["Frustration", "Instructional", "Independent"]},
        "numeracy": {"evaluation": "38", "version": "20261109T145443Z", "classes": ["Beginning", "Developing", "Proficient", "Advanced"]}}
EXPECTED = {"literacy": {"Frustration": (35, 32, 3), "Instructional": (21, 16, 5), "Independent": (32, 26, 6)},
            "numeracy": {"Beginning": (36, 25, 11), "Developing": (10, 7, 3), "Proficient": (6, 6, 0), "Advanced": (0, 0, 0)}}


def digest(path):
    h = hashlib.sha256()
    with path.open("rb") as f:
        for block in iter(lambda: f.read(1024 * 1024), b""):
            h.update(block)
    return h.hexdigest()


def exported(name):
    with (EXPORT / (name + ".csv")).open(encoding="utf-8-sig", newline="") as f:
        return list(csv.DictReader(f))


def csv_out(name, rows):
    with (OUT / name).open("w", encoding="utf-8-sig", newline="") as f:
        writer = csv.DictWriter(f, fieldnames=list(rows[0]))
        writer.writeheader()
        writer.writerows(rows)


def path_label(path):
    return path.relative_to(ROOT).as_posix() if path.is_relative_to(ROOT) else "supplied_database_exports/" + path.name


def main():
    OUT.mkdir(parents=True, exist_ok=True)
    inputs = [EXPORT / (t + ".csv") for t in ["ai_model_evaluations", "ai_model_versions", "ml_predictions", "assessment_submissions", "assessments"]]
    inputs += [p for p in (ROOT / "ai_pgaals_ml").rglob("*") if p.is_file() and p.suffix.lower() in {".csv", ".sav", ".xlsx", ".zip", ".pkl", ".ipynb", ".json"} and "__pycache__" not in p.parts]
    code_paths = [ROOT / p for p in ["ai_pgaals_ml/training/model_comparison.py", "ai_pgaals_ml/training/train_model.py", "ai_pgaals_ml/training/evaluate_model.py", "app/Support/AlgorithmEvaluationService.php", "ai_pgaals_ml/processed/model_evaluation_report.md", "docs/evaluation-reports/literacy-decision-tree-evaluation-report.md", "docs/evaluation-reports/numeracy-decision-tree-evaluation-report.md", "compose.yaml"]]
    code_paths += list((ROOT / "ai_pgaals_ml/preprocessing").glob("*.py"))
    inputs += code_paths
    if SOURCE_MANUSCRIPT.exists():
        inputs.append(SOURCE_MANUSCRIPT)
    inputs = sorted(set(inputs), key=str)
    before_hashes = {str(p): digest(p) for p in inputs}
    evaluations = exported("ai_model_evaluations")
    versions = exported("ai_model_versions")
    safe_runs, counts, ledger, algorithm_counts, learners, models, folds, comparisons = [], [], [], [], [], [], [], []

    for subject, spec in RUNS.items():
        evaluation = next(r for r in evaluations if r["id"] == spec["evaluation"])
        dataset = json.loads(evaluation["dataset_info"])
        held = json.loads(evaluation["final_test_metrics"])
        metrics = json.loads(evaluation["comparison_metrics"])
        vv = [v for v in versions if v["version"] == spec["version"] and v["subject"] == subject]
        assert len(vv) == 3 and {v["algorithm"] for v in vv} == set(ALGORITHMS)
        assert all(v["evaluation_id"] == spec["evaluation"] for v in vv)
        assert held["algorithm"] == "decision_tree" and held["rows"] == dataset["held_out_rows"]
        assert dataset["rows"] == sum(dataset["class_distribution"].values())
        assert dataset["development_rows"] + dataset["held_out_rows"] == dataset["rows"]
        assert sum(map(sum, held["confusion_matrix"])) == held["rows"]
        for i, label in enumerate(held["labels"]):
            assert sum(held["confusion_matrix"][i]) == held["per_class"][label]["support"]
        loc = f"ai_model_evaluations.csv[id={spec['evaluation']}]"
        safe_versions = []
        for version in vv:
            provenance = json.loads(version["provenance"])
            vm = json.loads(version["metrics"])
            assert provenance["dataset"] == dataset
            assert provenance["random_seed"] == 42 and vm["folds"] == 5
            assert vm == metrics[version["algorithm"]]
            safe_versions.append({k: version[k] for k in ["subject", "algorithm", "model_name", "version", "status", "artifact_path"]} | {"evaluation_reference": spec["evaluation"], "metrics": vm, "provenance": provenance})
            models.append({"subject": subject, "algorithm": ALGORITHMS[version["algorithm"]], "version": spec["version"], "evaluation_reference": spec["evaluation"], "dataset_fingerprint_saved": dataset["fingerprint"], "fingerprint_independently_recomputed": NV, "seed_saved": provenance["random_seed"], "folds_saved": vm["folds"], "training_date_saved": provenance["training_date"], "artifact_path_saved": version["artifact_path"], "artifact_available_locally": (ROOT / "ai_pgaals_ml/models" / subject / spec["version"] / (version["algorithm"] + ".pkl")).exists()})
            learners.append({"subject": subject, "algorithm": ALGORITHMS[version["algorithm"]], "overall_records_saved": dataset["rows"], "overall_unique_learners_saved": dataset["learners"], "development_records_saved": dataset["development_rows"], "development_unique_learners": NV, "heldout_records_saved": held["rows"], "heldout_unique_learners_saved_decision_tree_only": held["learners"] if version["algorithm"] == "decision_tree" else NV, "independent_original_assignment_recount": NV})
            comparisons.append({"subject": subject, "algorithm": ALGORITHMS[version["algorithm"]], "matching_saved_dataset_metadata_and_fingerprint": "Verified: stored metadata agrees", "original_input_snapshot_identity": NV, "same_historical_heldout_membership_across_algorithms": NV, "same_historical_fold_membership_across_algorithms": NV, "development_vs_heldout_learner_overlap": NV, "training_vs_validation_learner_overlap_each_fold": NV, "imputation_inside_training_fold_implementation": "Verified by source inspection", "svm_scaling_inside_training_fold_implementation": "Verified by source inspection" if version["algorithm"] == "svm" else "Not applicable", "historical_fit_execution_and_statistics": NV})

        for label in spec["classes"]:
            overall_saved = label in dataset["class_distribution"]
            overall = dataset["class_distribution"].get(label, 0)
            support_saved = label in held["per_class"]
            support = held["per_class"].get(label, {}).get("support", 0)
            development = overall - support
            assert (overall, development, support) == EXPECTED[subject][label]
            overall_basis = "S: stored class_distribution" if overall_saved else "C: total minus all stored class counts; class absent from saved distribution"
            support_basis = "S: stored per-class support; checked against confusion-matrix row" if support_saved else "C: heldout total minus all stored supports; absent class"
            row = {"subject": subject, "model_version": spec["version"], "class": label, "overall_records": overall, "overall_basis": overall_basis, "development_records_decision_tree": development, "development_basis": "C: overall minus Decision Tree heldout support", "heldout_records_decision_tree": support, "heldout_basis": support_basis, "overall_unique_learners_by_class": "0 (C: zero reported records)" if overall == 0 else NV, "development_unique_learners_by_class": "0 (C: zero derived records)" if development == 0 else NV, "heldout_unique_learners_by_class": "0 (C: zero support)" if support == 0 else NV, "original_assignments_independently_recounted": NV, "manuscript_table_9a_match": "Matches saved metadata/arithmetic"}
            counts.append(row)
            for partition, value, basis, field in [
                ("Overall", overall, overall_basis, f"{loc}.dataset_info.class_distribution.{label}" if overall_saved else f"{loc}.dataset_info.rows minus sum(class_distribution)"),
                ("Development", development, "C: subtraction", f"{loc}.dataset_info.class_distribution / final_test_metrics.per_class.{label}.support"),
                ("Heldout", support, support_basis, f"{loc}.final_test_metrics.per_class.{label}.support" if support_saved else f"{loc}.final_test_metrics.rows minus sum(per_class.support)"),
            ]:
                ledger.append({"subject": subject, "class": label, "partition": partition, "value": value, "basis": basis, "exact_source_field": field, "independently_recounted_from_original_assignments": NV})
            for algorithm, pretty in ALGORITHMS.items():
                algorithm_counts.append({"subject": subject, "algorithm": pretty, "model_version": spec["version"], "class": label, "overall_records": overall, "overall_basis": overall_basis, "overall_unique_learners_by_class": row["overall_unique_learners_by_class"], "development_records": development if algorithm == "decision_tree" else NV, "heldout_records": support if algorithm == "decision_tree" else NV, "development_heldout_basis": "DT saved support and subtraction; original roster Not verified" if algorithm == "decision_tree" else "Common split intended by source, but no original assignments or algorithm-specific heldout supports", "independent_original_assignment_recount": NV})
                for fold in range(1, 6):
                    folds.append({"subject": subject, "model_version": spec["version"], "algorithm": pretty, "reported_fold": fold, "class": label, "training_records": NV, "validation_records": NV, "training_unique_learners": NV, "validation_unique_learners": NV, "learner_overlap": NV, "basis": "Five reported folds; no original fold roster. No replacement split generated."})
        assert sum(r["development_records_decision_tree"] for r in counts if r["subject"] == subject) == dataset["development_rows"]
        safe_runs.append({"subject": subject, "evaluation_reference": spec["evaluation"], "model_version": spec["version"], "dataset_info_saved": dataset, "final_test_metrics_saved": held, "comparison_metrics_saved": metrics, "model_versions_saved": safe_versions, "original_input_snapshot_found": False, "original_split_assignments_found": False, "original_fold_assignments_found": False})

    # Inventory evidence locations without copying record values or identifiers.
    excluded = {"vendor", "node_modules", ".git", "deployment-tools", "manuscript-document-libs", "pdf-tools", "recommendation-verification-mysql", "qa-browser", "__pycache__", ".venv"}
    search_roots = [ROOT / "ai_pgaals_ml", ROOT / "storage/app", ROOT / "storage/logs", ROOT / "docs", EXPORT]
    candidates, notebook_paths = [], []
    needles = ["20261109", "fold", "split", "snapshot", "manifest", "comparison", "training", "evaluation", "prediction"]
    for base in search_roots:
        for directory, dirs, files in os.walk(base):
            dirs[:] = [d for d in dirs if d not in excluded]
            for name in files:
                path = Path(directory) / name
                if path.suffix.lower() == ".ipynb":
                    notebook_paths.append(path_label(path))
                if path.suffix.lower() in {".json", ".jsonl", ".csv", ".tsv", ".parquet", ".npz", ".log", ".txt", ".md", ".ipynb", ".pkl", ".joblib"} and any(n in name.lower() for n in needles):
                    candidates.append({"path": path_label(path), "bytes": path.stat().st_size})
    archive_inventory = []
    archive_paths = [p for p in (ROOT / "ai_pgaals_ml/datasets").rglob("*.zip")]
    archive_paths += list(ROOT.glob("*.zip"))
    archive_paths += [p for p in Path("C:/Users/Miles/Downloads").glob("*.zip") if any(t in p.name.lower() for t in ["pgaal", "model", "evaluat", "dataset"])]
    for path in archive_paths:
        if not zipfile.is_zipfile(path):
            continue
        with zipfile.ZipFile(path) as z:
            names = [n for n in z.namelist() if any(x in n.lower() for x in ["20261109", "fold_assign", "split_assign", "input_snapshot", "heldout_prediction"]) and not any(x in n.lower().split("/") for x in ["node_modules", "vendor"])]
            archive_inventory.append({"archive": path_label(path), "members": len(z.namelist()), "historical_assignment_candidates": names})
    processed = []
    for path in sorted((ROOT / "ai_pgaals_ml/processed").glob("*.csv")):
        with path.open(encoding="utf-8-sig", newline="") as f:
            reader = csv.DictReader(f)
            if "reading_level_label" not in reader.fieldnames:
                continue
            tally = Counter(r.get("reading_level_label") or "Unlabeled" for r in reader)
        processed.append({"file": path.relative_to(ROOT).as_posix(), "records_recounted": sum(tally.values()), "class_counts_recounted": dict(tally), "historical_target_run_match": "No: legacy/source preprocessing, not either named hosted comparison input"})
    prediction_rows = exported("ml_predictions")
    prediction_counts = Counter(r["model_name"] for r in prediction_rows)
    target_prediction_rows = sum(count for name, count in prediction_counts.items() if any(run["version"] in name for run in RUNS.values()))
    assert target_prediction_rows == 0
    prediction_audit = {"rows": len(prediction_rows), "model_name_counts": dict(prediction_counts), "target_run_prediction_rows": target_prediction_rows, "split_or_fold_fields_present": any(c in prediction_rows[0] for c in ["fold", "fold_id", "split", "partition", "evaluation_id"]), "limitation": "Application inference history from older models; not original OOF/holdout predictions. No learner IDs or inputs exported."}
    log_inventory = []
    for path in sorted((ROOT / "storage/logs").glob("*.log")):
        raw = path.read_bytes()
        contents = raw.decode("utf-16" if raw.startswith((b"\xff\xfe", b"\xfe\xff")) else "utf-8-sig", errors="replace")
        log_inventory.append({"file": path.relative_to(ROOT).as_posix(), "bytes": len(raw), "sha256": hashlib.sha256(raw).hexdigest(),
            "literacy_target_version_mentions": contents.count(RUNS["literacy"]["version"]),
            "numeracy_target_version_mentions": contents.count(RUNS["numeracy"]["version"]),
            "evidence_type": "Application/QA log; no raw content published; no original run-linked assignment log identified"})
    assert all(r["literacy_target_version_mentions"] == r["numeracy_target_version_mentions"] == 0 for r in log_inventory)
    csv_out("training-log-search.csv", log_inventory)
    source = ROOT / "ai_pgaals_ml/training/model_comparison.py"
    old = subprocess.run(["git", "show", "b2fd1fb:ai_pgaals_ml/training/model_comparison.py"], cwd=ROOT, check=True, capture_output=True).stdout
    tree = ast.parse(source.read_text(encoding="utf-8"))
    code_evidence = {"current_comparison_source_sha256": digest(source), "pre_run_git_commit": subprocess.run(["git", "rev-parse", "b2fd1fb"], cwd=ROOT, check=True, capture_output=True, text=True).stdout.strip(), "pre_run_git_blob_sha256": hashlib.sha256(old).hexdigest(), "source_bytes_equal_pre_run_blob": source.read_bytes() == old, "functions": {n.name: {"start_line": n.lineno, "end_line": n.end_lineno} for n in tree.body if isinstance(n, ast.FunctionDef)}, "pipeline_logic": "Median imputer in all candidate Pipelines; StandardScaler inside SVM Pipeline; GroupShuffleSplit once before candidate loop; seeded StratifiedGroupKFold supplied with learner groups to GridSearchCV and cross_validate.", "historical_runtime_code_commit_and_dependency_versions": NV, "historical_fitted_preprocessor_objects_or_fold_statistics": NV, "new_split_generated": False, "new_model_evaluation_run": False}
    missing = [
        {"evidence": "Original prepared input snapshots for both named versions", "expected_location": "Not persisted by inspected compare_models implementation; check separately archived requests, frozen assessment exports, notebooks or server backups, if any.", "impact": "No independent overall/class learner recount or fingerprint recomputation."},
        {"evidence": "Original development/heldout row and learner assignments", "expected_location": "Not written by inspected implementation; only in-memory indices. No known original filename.", "impact": "Exact memberships, RF/SVM per-class allocation and learner overlap Not verified."},
        {"evidence": "Original training/validation membership for each of five folds", "expected_location": "Not written by inspected implementation; check separately retained fold manifests/notebooks, if any.", "impact": "All original per-fold class/learner counts and overlap Not verified."},
        {"evidence": "Historical model packages", "expected_location": "/models/{literacy|numeracy}/{named_version}/{decision_tree|random_forest|svm}.pkl in deployed ml_models Docker volume; paths saved in ai_model_versions.csv.", "impact": "Packages absent locally. Inspect only in authorized server/backup access; packages alone do not restore missing rosters."},
        {"evidence": "Comparison JSON", "expected_location": "/models/comparisons/{literacy|numeracy}/latest.json in deployed ml_models volume; latest.json is overwritten by later runs.", "impact": "May corroborate aggregate metadata if still the matching version; does not contain input rows/fold rosters in inspected source."},
        {"evidence": "Original out-of-fold and heldout true/predicted row pairs", "expected_location": "Not saved by inspected comparison function. ml_predictions.csv is older application inference history, not evaluation predictions.", "impact": "No row-level audit of historical metrics or partition class support beyond stored DT aggregate report."},
        {"evidence": "Historical source commit and environment/package lock for execution", "expected_location": "Deployment build/release logs or image digest and historical Python/pandas/scikit-learn versions, if retained.", "impact": "Pre-run source is corroborated, but actual historical execution and preprocessing fit statistics Not verified."},
        {"evidence": "Any newer manuscript with existing Tables 9a-9c", "expected_location": "No connected Word session or matching newer Drive file found. Latest relevant local copy is the 21 December highlighted manuscript.", "impact": "New highlighted copy based on that available local file; no claim it includes unprovided later edits."},
    ]
    # Hash again after all read-only inspection; dataset contents must be unchanged.
    after_hashes = {str(path): digest(path) for path in inputs}
    assert after_hashes == before_hashes
    manifest = [{"file": path_label(path), "actual_path": str(path), "bytes": path.stat().st_size, "sha256_before": before_hashes[str(path)], "sha256_after": after_hashes[str(path)], "unchanged": True} for path in inputs]
    audit = {"audited_at_utc": datetime.now(timezone.utc).isoformat(), "base_source_commit": subprocess.run(["git", "rev-parse", "HEAD"], cwd=ROOT, capture_output=True, check=True, text=True).stdout.strip(), "working_tree_has_existing_changes": True, "runs": safe_runs, "count_provenance_codes": {"S": "Saved in original exported aggregate record, checked for internal consistency; original assignment recount Not verified", "C": "Calculated from saved totals/supports; original assignment recount Not verified", "R": "Independently recounted from original named-run row/split/fold assignments (none available)"}, "decision_tree_table_9a": counts, "algorithm_count_availability": algorithm_counts, "learner_totals": learners, "model_metadata": models, "fold_counts": folds, "shared_split_overlap_checks": comparisons, "legacy_processed_recounts_excluded": processed, "prediction_export_inventory": prediction_audit, "source_implementation_evidence": code_evidence, "search": {"roots": [path_label(p) if p.is_relative_to(ROOT) else str(p) for p in search_roots], "candidate_files": candidates, "notebooks_found": notebook_paths, "archives_checked": archive_inventory, "drive_search_terms": ["PGAALS", "AI-PGAALS", "AI_PGAALS_Manuscript", "20261109T082917Z", "20261109T145443Z"], "matching_manuscript_or_named_run_archive_found_on_drive": False, "connected_word_sessions": 0}, "missing_evidence": missing, "all_original_evidence_unchanged": True, "new_split_generated": False, "new_evaluation_run": False, "independently_recounted_historical_assignment_counts": 0, "source_manuscript": str(SOURCE_MANUSCRIPT)}
    audit["search"]["training_log_inventory"] = log_inventory
    (OUT / "historical-evidence-audit.json").write_text(json.dumps(audit, indent=2), encoding="utf-8")
    csv_out("table-9a-decision-tree-counts.csv", counts)
    csv_out("count-source-ledger.csv", ledger)
    csv_out("all-algorithm-count-availability.csv", algorithm_counts)
    csv_out("learner-partition-totals.csv", learners)
    csv_out("table-9b-all-algorithms-fold-counts.csv", folds)
    csv_out("table-9c-shared-split-overlap.csv", comparisons)
    csv_out("model-version-metadata.csv", models)
    csv_out("source-file-checksums.csv", manifest)
    csv_out("missing-evidence.csv", missing)
    print(json.dumps({"output": str(OUT), "historical_runs": len(safe_runs), "matching_model_records": len(models), "class_rows_matching_table_9a": len(counts), "original_assignment_recounts": 0, "fold_class_rows_marked_not_verified": len(folds), "original_files_unchanged": len(manifest), "new_splits": 0, "new_evaluations": 0}, indent=2))


if __name__ == "__main__":
    main()
