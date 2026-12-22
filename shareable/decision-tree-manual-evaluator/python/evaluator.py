"""Decision Tree evaluation using only a manually supplied CSV file."""
from __future__ import annotations

import csv
import io
import time
from datetime import datetime, timezone

import numpy as np
import pandas as pd
from sklearn.impute import SimpleImputer
from sklearn.metrics import (
    accuracy_score, classification_report, confusion_matrix,
    precision_recall_fscore_support, make_scorer,
)
from sklearn.model_selection import (
    GroupShuffleSplit, StratifiedGroupKFold, StratifiedKFold,
    cross_validate, train_test_split,
)
from sklearn.pipeline import Pipeline
from sklearn.tree import DecisionTreeClassifier


class DatasetError(ValueError):
    """A useful validation message that can be shown on the admin page."""


def read_dataset(csv_text: str, features: list[str], target: str, group: str | None):
    if len(csv_text.encode("utf-8")) > 2 * 1024 * 1024:
        raise DatasetError("CSV must be 2 MB or smaller.")
    try:
        reader = csv.reader(io.StringIO(csv_text.lstrip("\ufeff")), strict=True)
        header = [value.strip() for value in next(reader)]
        if not header or any(not value for value in header) or len(set(header)) != len(header):
            raise DatasetError("CSV headers must be nonempty and unique.")
        records = []
        for row in reader:
            if not row or all(not value.strip() for value in row):
                continue
            if len(row) != len(header):
                raise DatasetError(f"CSV line {reader.line_num} has the wrong number of columns.")
            records.append([value.strip() for value in row])
            if len(records) > 10000:
                raise DatasetError("This evaluator accepts at most 10,000 records.")
    except (StopIteration, csv.Error) as exc:
        raise DatasetError("Upload a valid CSV with a header and data rows.") from exc
    if len(records) < 20:
        raise DatasetError("Provide at least 20 labeled records.")
    if not features or len(features) > 20 or len(features) != len(set(features)):
        raise DatasetError("Choose between 1 and 20 different numeric feature columns.")
    required = features + [target] + ([group] if group else [])
    if any(column not in header for column in required):
        raise DatasetError("One or more selected columns do not exist in the CSV header.")
    if target in features or (group and (group in features or group == target)):
        raise DatasetError("The label and learner ID must not be selected as input features.")
    frame = pd.DataFrame(records, columns=header)
    if frame[target].eq("").any():
        raise DatasetError("Every row must have a proficiency/class label.")
    if frame[target].str.len().gt(100).any():
        raise DatasetError("Class labels must be 100 characters or fewer.")
    counts = frame[target].value_counts()
    if not 2 <= len(counts) <= 20 or counts.min() < 4:
        raise DatasetError("Use 2 to 20 classes, with at least 4 records in each class.")
    if group and frame[group].eq("").any():
        raise DatasetError("Every row must contain a learner ID when grouping is enabled.")
    for feature in features:
        try:
            values = pd.to_numeric(frame[feature].replace("", np.nan), errors="raise")
        except ValueError as exc:
            raise DatasetError(f"Feature '{feature}' must contain numbers or blank cells.") from exc
        if not values.notna().any() or not np.isfinite(values.dropna()).all():
            raise DatasetError(f"Feature '{feature}' needs finite numeric values; it cannot be entirely blank.")
        frame[feature] = values.astype(float)
    return frame, sorted(counts.index.tolist())


def evaluate_csv(
    csv_text: str, features: list[str], target: str = "proficiency_label",
    group: str | None = None, test_size: float = .2,
    max_depth: int = 3, min_samples_leaf: int = 1, seed: int = 42,
) -> dict:
    if not .1 <= test_size <= .4:
        raise DatasetError("The holdout fraction must be between 0.10 and 0.40.")
    if not 1 <= max_depth <= 20 or not 1 <= min_samples_leaf <= 50:
        raise DatasetError("Use depth 1-20 and minimum samples per leaf 1-50.")
    frame, labels = read_dataset(csv_text, features, target, group)
    x, y = frame[features], frame[target]
    indexes = np.arange(len(frame))
    if group:
        if frame[group].nunique() < 10:
            raise DatasetError("Grouped evaluation requires at least 10 different learner IDs.")
        splitter = GroupShuffleSplit(n_splits=1, test_size=test_size, random_state=seed)
        train_index, test_index = next(splitter.split(x, y, frame[group]))
        method = "learner-grouped holdout"
    else:
        try:
            train_index, test_index = train_test_split(
                indexes, test_size=test_size, stratify=y, random_state=seed,
            )
        except ValueError as exc:
            raise DatasetError("Not enough records per class for this holdout size. Add data or change the fraction.") from exc
        method = "stratified row holdout (independent records only)"
    if set(y.iloc[train_index]) != set(labels) or set(y.iloc[test_index]) != set(labels):
        raise DatasetError("The split does not cover every class in both training and test data. Add more representative records/learner groups.")
    development = frame.iloc[train_index]
    x_train, y_train = x.iloc[train_index], y.iloc[train_index]
    if not x_train.notna().any().all():
        raise DatasetError("A feature is entirely blank in development data. Supply more values or remove that feature.")
    groups = development[group] if group else None
    smallest = (development.groupby(target)[group].nunique().min()
                if group else y_train.value_counts().min())
    folds = min(5, int(smallest))
    if folds < 2:
        raise DatasetError("Development data need at least two records/groups per class for validation.")
    cv = (StratifiedGroupKFold(n_splits=folds, shuffle=True, random_state=seed)
          if group else StratifiedKFold(n_splits=folds, shuffle=True, random_state=seed))
    splits = list(cv.split(x_train, y_train, groups))
    for train_fold, valid_fold in splits:
        if set(y_train.iloc[train_fold]) != set(labels) or set(y_train.iloc[valid_fold]) != set(labels):
            raise DatasetError("A validation fold lacks a class. Add more balanced records/learner groups.")
        if not x_train.iloc[train_fold].notna().any().all():
            raise DatasetError("A feature is entirely blank in a training fold. Supply more values or remove that feature.")
        if group and set(groups.iloc[train_fold]) & set(groups.iloc[valid_fold]):
            raise RuntimeError("Learner overlap detected in cross-validation.")
    if group and set(frame.iloc[train_index][group]) & set(frame.iloc[test_index][group]):
        raise RuntimeError("Learner overlap detected in holdout.")
    model = Pipeline([
        ("imputer", SimpleImputer(strategy="median")),
        ("classifier", DecisionTreeClassifier(
            criterion="gini", class_weight="balanced", random_state=seed,
            max_depth=max_depth, min_samples_leaf=min_samples_leaf,
        )),
    ])
    scoring = {"accuracy": "accuracy"}
    # Explicit labels make fold metrics comparable even when a prediction omits a class.
    for metric_index, name in enumerate(["precision_macro", "recall_macro", "f1_macro"]):
        def metric(actual, predicted, index=metric_index):
            return precision_recall_fscore_support(
                actual, predicted, labels=labels, average="macro", zero_division=0,
            )[index]
        scoring[name] = make_scorer(metric)
    validation = cross_validate(model, x_train, y_train, cv=splits, scoring=scoring, error_score="raise", n_jobs=1)
    model.fit(x_train, y_train)
    started = time.perf_counter()
    predicted = model.predict(x.iloc[test_index])
    latency = (time.perf_counter() - started) * 1000 / len(test_index)
    actual = y.iloc[test_index]
    precision, recall, f1, support = precision_recall_fscore_support(actual, predicted, labels=labels, zero_division=0)
    macro = precision_recall_fscore_support(actual, predicted, labels=labels, average="macro", zero_division=0)
    report = {
        "algorithm": "Decision Tree",
        "evaluated_at": datetime.now(timezone.utc).isoformat(),
        "parameters": {"criterion": "gini", "class_weight": "balanced", "max_depth": max_depth,
                       "min_samples_leaf": min_samples_leaf, "random_seed": seed},
        "dataset": {"rows": len(frame), "development_rows": len(train_index), "test_rows": len(test_index),
                    "features": features, "target_column": target, "group_column": group,
                    "learners": int(frame[group].nunique()) if group else None,
                    "development_learners": int(development[group].nunique()) if group else None,
                    "test_learners": int(frame.iloc[test_index][group].nunique()) if group else None,
                    "class_distribution": {label: int((y == label).sum()) for label in labels}},
        "protocol": {"holdout": method, "requested_test_fraction": test_size,
                     "validation": f"{folds}-fold " + ("stratified learner-grouped cross-validation" if group else "stratified cross-validation"),
                     "tuning": "None: parameters fixed before evaluation; holdout not used for training or tuning."},
        "validation": {**{name: float(validation['test_' + name].mean()) for name in scoring},
                       "f1_standard_deviation": float(validation["test_f1_macro"].std()), "folds": folds},
        "held_out": {"accuracy": float(accuracy_score(actual, predicted)),
                     "precision_macro": float(macro[0]), "recall_macro": float(macro[1]), "f1_macro": float(macro[2]),
                     "prediction_latency_ms_per_row": round(latency, 4),
                     "per_class": [{"label": label, "precision": float(precision[i]), "recall": float(recall[i]),
                                    "f1": float(f1[i]), "support": int(support[i])} for i, label in enumerate(labels)],
                     "labels": labels, "confusion_matrix": confusion_matrix(actual, predicted, labels=labels).tolist(),
                     "classification_report": classification_report(actual, predicted, labels=labels, digits=4, zero_division=0)},
    }
    report["markdown"] = markdown_report(report)
    return report


def markdown_report(report: dict) -> str:
    dataset, validation, held_out = report["dataset"], report["validation"], report["held_out"]
    lines = ["# Manual Decision Tree Evaluation Report", "", "Algorithm: Decision Tree", "",
             f"Evaluated (UTC): {report['evaluated_at']}", "", f"Rows: {dataset['rows']}", "",
             f"Development / held-out rows: {dataset['development_rows']} / {dataset['test_rows']}", "",
             f"Features: {', '.join(dataset['features'])}", "",
             f"Validation: {report['protocol']['validation']}", "",
             f"Holdout: {report['protocol']['holdout']}", "",
             f"Parameters: {report['parameters']}", "", "## Cross-Validation Results", "",
             "```text", "Metric                         Value"]
    for key in ["accuracy", "precision_macro", "recall_macro", "f1_macro", "f1_standard_deviation"]:
        lines.append(f"{key:<28} {validation[key]:.4f}")
    lines += ["```", "", "## Final Held-Out Classification Report", "", "```text",
              held_out["classification_report"].rstrip(), "```", "", "## Confusion Matrix", "",
              f"Labels: {held_out['labels']}", "", "Rows = actual classes; columns = predicted classes.", "", "```text"]
    lines += ["[" + " ".join(f"{value:5}" for value in row) + "]" for row in held_out["confusion_matrix"]]
    lines += ["```", "", "## Notes", "", report["protocol"]["tuning"], "",
              "Only the uploaded labeled data were used. No student database was queried.", "",
              "Score-derived labels measure reproduction of those labels, not independent learning improvement.", ""]
    return "\n".join(lines)
