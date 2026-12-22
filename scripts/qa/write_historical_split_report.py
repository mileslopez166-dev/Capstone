"""Write aggregate historical findings and a yellow-highlighted manuscript copy."""
from __future__ import annotations

import copy
import hashlib
import json
import re
import sys
import zipfile
from collections import Counter
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
OUT = ROOT / "shareable/AI_PGAALS_Historical_Split_Evidence_2026-12-22"
AUDIT = json.loads((OUT / "historical-evidence-audit.json").read_text(encoding="utf-8"))
NV = "Not verified"
PRETTY = {"literacy": "Literacy", "numeracy": "Numeracy"}


def md_table(headers, rows):
    cell = lambda x: str(x).replace("|", " / ").replace("\n", " ")
    return "\n".join(["| " + " | ".join(map(cell, headers)) + " |", "| " + " | ".join("---" for _ in headers) + " |"] + ["| " + " | ".join(map(cell, r)) + " |" for r in rows])


def count_mark(value, basis):
    return f"{value} [{basis[0]}]"


def class_table_rows():
    rows = []
    for subject in PRETTY:
        for r in AUDIT["decision_tree_table_9a"]:
            if r["subject"] == subject:
                rows.append([PRETTY[subject], r["class"], count_mark(r["overall_records"], r["overall_basis"]), f"{r['development_records_decision_tree']} [C]", count_mark(r["heldout_records_decision_tree"], r["heldout_basis"]), r["overall_unique_learners_by_class"]])
        run = next(r for r in AUDIT["runs"] if r["subject"] == subject)
        d = run["dataset_info_saved"]
        rows.append([PRETTY[subject], "Total", f"{d['rows']} [S]", f"{d['development_rows']} [S]", f"{d['held_out_rows']} [S]", f"{d['learners']} [S]"])
    return rows


def main():
    headers_a = ["Subject", "Class", "Overall records", "Development (DT)", "Held-out (DT)", "Overall unique learners"]
    rows_a = class_table_rows()
    classes = {"literacy": ["Frustration", "Instructional", "Independent"], "numeracy": ["Beginning", "Developing", "Proficient", "Advanced"]}
    fold_tables = {subject: [[fold, part] + [NV] * len(labels) for fold in range(1, 6) for part in ["Training", "Validation"]] for subject, labels in classes.items()}
    shared_headers = ["Subject", "Algorithm", "Stored dataset metadata/fingerprint", "Same original holdout membership", "Same original CV fold membership", "Dev/heldout learner overlap", "Train/validation learner overlap"]
    shared_rows = [[PRETTY[r["subject"]], r["algorithm"], "Match [S]", NV, NV, NV, NV] for r in AUDIT["shared_split_overlap_checks"]]
    total_headers = ["Subject", "Overall records / learners", "Development records / learners", "Held-out records / learners", "Independent historical recount"]
    total_rows = []
    for run in AUDIT["runs"]:
        d, h = run["dataset_info_saved"], run["final_test_metrics_saved"]
        total_rows.append([PRETTY[run["subject"]], f"{d['rows']} [S] / {d['learners']} [S]", f"{d['development_rows']} [S] / {NV}", f"{d['held_out_rows']} [S] / {h['learners']} [S] (DT only)", NV])
    methodology = "The saved records for Literacy version 20261109T082917Z (evaluation 37) and Numeracy version 20261109T145443Z (evaluation 38) report random seed 42 and five-fold stratified learner-grouped cross-validation. The inspected implementation creates a learner-grouped holdout once before comparing candidates and passes learner groups to both GridSearchCV and cross_validate. The code uses GroupShuffleSplit(test_size=0.2), which targets a proportion of learner groups rather than guaranteeing exactly 20% of assessment records. Median imputation is contained within each candidate Pipeline, and SVM standard scaling is inside its Pipeline; in this implementation these transformations are fitted on each training fold. Numeric conversion, duplicate removal and selection of nonempty feature columns occur before splitting. The comparison source matches a repository revision preceding the runs, but the saved model metadata does not identify the actual executed source commit or dependency versions. Original input snapshots, split/fold rosters, fitted fold preprocessors and execution logs were unavailable; consequently historical membership equality, learner disjointness, per-fold class counts and actual historical fold-fit execution remain Not verified. A seed or matching dataset fingerprint does not establish the original assignments. No new split or model evaluation was run for this audit."
    findings = "The saved Literacy dataset metadata reports 88 records from 23 learners, including 35 Frustration, 21 Instructional and 32 Independent records. The recommended Decision Tree's held-out report stores supports of 3, 5 and 6, respectively. Subtracting those supports from the overall class totals gives development counts of 32, 16 and 26, totaling 74. The saved Numeracy metadata reports 52 records from 27 learners, including 36 Beginning, 10 Developing and 6 Proficient records. Its recommended Decision Tree held-out supports are 11 Beginning, 3 Developing and 0 Proficient; development counts calculated by subtraction are 25, 7 and 6, totaling 38. Advanced is omitted from the saved class distribution; its zero total is calculated because all 52 records are accounted for by the other three classes. These figures match Table 9a as saved aggregates and arithmetic, while an independent recount from original assignments remains Not verified."
    limits = "All three algorithm-version records within each subject contain the same stored dataset metadata and fingerprint. This corroborates a common reported dataset but does not independently prove identical training rows, held-out membership or fold assignments. Decision Tree is the only algorithm with a saved final-holdout report in these exports; its class supports are not presented as independently verified Random Forest or SVM allocations. Overall learner totals (23 and 27) and Decision Tree held-out learner totals (5 and 6) are saved aggregates. Development learner totals and nonzero class-wise learner counts remain Not verified; the development totals were not filled by subtracting learner counts because historical disjointness is unverified. Class-wise unique-learner counts can overlap if one learner has records in more than one class."
    class_limit = "No Advanced records are represented in the reported Numeracy dataset, so no Advanced performance is claimed. Proficient has six reported records overall but zero support in the Decision Tree held-out set; that held-out evaluation does not establish performance for Proficient. Original validation-fold class coverage is Not verified. A zero-support metric placeholder is not an observed class-performance result."
    original_paths = ["C:/Users/Miles/Downloads/pgaals/ai_model_evaluations.csv", "C:/Users/Miles/Downloads/pgaals/ai_model_versions.csv", "C:/Users/Miles/Downloads/pgaals/ml_predictions.csv"]
    lines = ["# AI-PGAALS historical class and split evidence audit", "", "Audit date: 22 December 2026 (Asia/Shanghai). No split generation, evaluation, model fitting or original-data modification was performed. Only aggregate findings are published.", "", "## Evidence level", "", "- **S — Saved:** a value in the original exported evaluation/model-version aggregate record, checked for internal consistency. Its independent original-row recount is **Not verified**.", "- **C — Calculated:** arithmetic from saved totals or supports. Its independent original-assignment recount is **Not verified**.", "- **R — Recounted:** independently counted from the original named-run input/split/fold assignments. **No historical R counts were available.**", "", "This distinction applies even when a saved number matches the manuscript exactly. The report verifies what the saved records contain; it cannot certify unavailable row memberships.", "", "## Original evidence and model versions", "", md_table(["Evidence", "Source locator / scope"], [
        [original_paths[0], "Evaluation records id=37 (Literacy) and id=38 (Numeracy); dataset_info, final_test_metrics, comparison_metrics."],
        [original_paths[1], "Six records selected by subject and exact model version: Decision Tree, Random Forest and SVM for each named run; provenance.dataset, protocol, seed and training_date."],
        [original_paths[2], "104 application prediction rows; no predictions for either requested model version; no partition/fold fields. Only aggregate inventory inspected/exported."],
        ["ai_pgaals_ml/training/model_comparison.py", "Original comparison implementation; source SHA-256 and pre-run Git revision recorded below."],
        ["app/Support/AlgorithmEvaluationService.php", "Collects current completed submissions/features in memory and stores aggregate evaluation/model provenance. It does not persist a time-frozen input snapshot."],
        ["compose.yaml", "Deployed ML_MODEL_ROOT=/models, backed by ml_models volume. Historical artifact paths are in metadata, but those versioned packages are absent locally."],
    ]), "", "Original CSVs are not copied into the output package. historical-evidence-audit.json contains only selected aggregate model/evaluation metadata. source-file-checksums.csv records SHA-256 checksums for all 55 inspected original evidence files; all were unchanged after inspection.", "", "## Stored dataset fingerprints", ""]
    for run in AUDIT["runs"]:
        d = run["dataset_info_saved"]
        lines += [f"- {PRETTY[run['subject']]} — version `{run['model_version']}`, evaluation {run['evaluation_reference']}, dataset fingerprint `{d['fingerprint']}`."]
    lines += ["", "These fingerprints are stored values, identical across each run's three model records. They were not recomputed from original inputs because those snapshots were unavailable. The implementation hashes the ordered prepared DataFrame's learner-group column, label and selected features using pandas row hashes followed by SHA-256. This is different from a raw CSV file's SHA-256 checksum; a file checksum must not be substituted for the saved dataset fingerprint.", "", "## Table 9a. Saved class distributions and Decision Tree partition counts", "", md_table(headers_a, rows_a), "", "All seven class triplets match the manuscript. Positive overall counts are S; Decision Tree held-out supports (including Proficient support 0) are S and match their confusion-matrix row sums; all per-class development counts are C = overall minus held-out. Numeracy Advanced 0 is C because that class is absent from the saved distribution and all rows/supports are already accounted for. Total development and held-out record counts are directly saved S values. Unique learners by nonzero class are Not verified; zero-record class learner counts are only logical C deductions from reported zero records.", "", "The split class columns above apply to the recommended Decision Tree's saved support report. They are not independently verified RF/SVM class allocations. all-algorithm-count-availability.csv explicitly marks RF/SVM class-wise development/held-out counts Not verified. The original source intends one common split, but original equality cannot be established from metadata alone.", "", "## Record and learner totals", "", md_table(total_headers, total_rows), "", "Do not infer development learner counts of 18 or 21 by subtracting saved held-out counts: doing so assumes disjointness that cannot be independently checked. Nonzero per-class learner counts are unavailable in all partitions and algorithms. The stored overall learner counts apply to each algorithm's copied dataset provenance; the held-out learner counts occur only in the Decision Tree final-test report. See learner-partition-totals.csv for all six algorithm records.", "", "## Table 9b. Five-fold training and validation class counts", "", "The original assignments were not found. Every affected count is Not verified. Fold numbers 1–5 are labels based on the saved reported count, not reconstructed folds. The absence of fold evidence is shared by all three algorithms; this is not a claim that their historical memberships were identical. No count was guessed by dividing class totals by five."]
    for subject in PRETTY:
        lines += ["", f"### {PRETTY[subject]} — all three algorithms", "", md_table(["Reported fold", "Partition"] + classes[subject], fold_tables[subject])]
    lines += ["", "The complete algorithm-specific table is table-9b-all-algorithms-fold-counts.csv: 105 class/fold rows (3 algorithms x 5 folds x 7 subject-specific classes), with training records, validation records, class-wise learner counts and learner overlap all marked Not verified. Overall zero Advanced records imply no basis for claiming Advanced validation; they do not provide an archived fold roster.", "", "## Table 9c. Shared dataset, split and learner-overlap verification", "", md_table(shared_headers, shared_rows), "", "Verified: all six records reference the correct evaluation, stored fingerprint, seed 42 and reported five folds; dataset metadata agrees across the three algorithms within each subject. Not verified: independently identical input rows, original shared held-out/fold membership, development/heldout learner intersections and each training/validation learner intersection. The seed is never used as proof of membership.", "", "## Fold preprocessing and source provenance", "", md_table(["Question", "Source finding", "Historical-run verification"], [
        ["Median imputation", "SimpleImputer(strategy=median) is a Pipeline step in each estimator passed into GridSearchCV and cross_validate.", "Actual original fold fit objects/statistics/logs: Not verified."],
        ["SVM scaling", "StandardScaler follows imputation inside the SVM Pipeline.", "Actual original fold fit objects/statistics/logs: Not verified."],
        ["Other preprocessing", "Numeric coercion, duplicate removal and usable-column detection occur before splitting.", "Do not claim every preprocessing operation was fitted separately within folds."],
        ["Holdout", "GroupShuffleSplit(n_splits=1, test_size=.2, random_state=42), grouping by learner; explicit overlap assertion in source.", "Original heldout indices/groups: Not verified. The 20% setting is group-based, not an exact row proportion."],
        ["Cross-validation", "StratifiedGroupKFold(shuffle=True, random_state=42); groups passed to tuning and cross_validate. Code can reduce folds below five; these records report five.", "Exact historical five fold rosters/class coverage: Not verified."],
        ["Across algorithms", "One prepared frame and holdout split outside candidate loop; same seeded CV configuration is supplied to each candidate.", "Membership identity at historical execution: Not verified."],
        ["Selection / final model", "The reported CV estimate reuses tuning folds; it is not nested CV. The recommended winner's heldout metrics come from a development-only clone; deployment packages are refitted on all rows.", "Do not use the full-data deployment package to recreate an independent heldout test."],
    ]), "", f"Current comparison source SHA-256: `{AUDIT['source_implementation_evidence']['current_comparison_source_sha256']}`. It exactly matches the Git blob at pre-run commit `{AUDIT['source_implementation_evidence']['pre_run_git_commit']}`. The inspected base checkout is `{AUDIT['base_source_commit']}`, with existing uncommitted system changes preserved. Matching pre-run source corroborates the implementation; it does not bind the November server process to that code or prove executed fold statistics. The metadata lacks executed source-commit and historical dependency-version attestations.", "", "## Evidence excluded from the historical counts", "", md_table(["Available file/evidence", "Actual observation", "Why it cannot establish the named runs"], [
        ["ai_pgaals_ml/processed/clean_dataset.csv", "44,497 independently recounted legacy rows; same total in ai_pgaals_training_dataset.csv.", "Separate reading_level_random_forest_v1 baseline, not the 88/52-record comparisons."],
        ["ai_pgaals_ml/processed/model_evaluation_report.md", "Legacy model: 44,497 rows; 8,900 heldout rows.", "Different model identity, scale and evaluation pipeline. Its heldout supports/folds are not transferred."],
        ["Other CRLA/NAT/LaNA/student-performance processed datasets and raw sources", "Source/legacy inventories and byte hashes retained; no matching frozen 88/52-row input snapshot found.", "Presence of source datasets does not establish the historical live-submission dataset or row order."],
        ["ml_predictions.csv", "87 reading_level_random_forest_v1; 11 older Literacy 20261108T085439Z; 6 older Numeracy 20261108T134303Z; 0 requested-version rows.", "Application inference records are not original out-of-fold or heldout evaluation predictions."],
        ["Later assessment_submissions.csv / assessments.csv export", "Byte hashes retained; not imported, recomputed or filtered into a replacement training set.", "Later records/corrections and unavailable historical feature/input state cannot be silently treated as either frozen run."],
        ["Reports/screenshots/previous audit", "Useful secondary summaries only.", "Not substitutes for original row/split/fold rosters."],
    ]), "", "No notebooks were found in the inspected project evidence directories. The 57 available application/QA logs contained no mention of either requested model version; no original run-linked split/fold log was identified. training-log-search.csv records their paths, byte sizes, checksums and zero target-version mention counts without publishing raw log content. No matching historical run archives or newer named manuscript were found by the connected Drive searches, and no Word session was connected. Search roots, candidate paths and archive inspections are recorded in historical-evidence-audit.json; these findings do not claim a search of every unavailable school/server backup.", "", "## Missing evidence and expected locations", "", md_table(["Missing evidence", "Expected location, if known", "Effect"], [[r["evidence"], r["expected_location"], r["impact"]] for r in AUDIT["missing_evidence"]]), "", "The inspected compare_models writes versioned .pkl packages and an overwritable comparisons/{subject}/latest.json. It does not save input snapshots, row/fold assignments or per-row evaluation predictions. Such original evidence may never have been retained; do not promise that retrieving the model package alone will recover it. Keep any future new evaluation in a separately dated run and do not relabel its split as November evidence.", "", "## Manuscript-ready methodology", "", methodology, "", "## Manuscript-ready results", "", findings, "", limits, "", class_limit, "", "## Manuscript update scope", "", "The available latest relevant local copy, AI_PGAALS_Manuscript_Verified_Class_Distributions_Yellow.docx (21 December), was used as the editable source. It contained Tables 10A–10C rather than the requested 9a–9c captions. The new copy replaces that earlier audit block with Tables 9a–9c and places it before the original Table 10. Table 9b has separate Literacy/Numeracy continuations. Related methodology claims are qualified and Appendix J is revised. All new/revised text and table text is highlighted yellow. Original figures and unrelated manuscript content are retained. If there is a later unprovided manuscript, merge the supplied highlighted changes into that version. Update Word's table/page fields after repagination; no page numbers are guessed.", "", "## Reproduction and checks", "", "Commands used: `python scripts/qa/audit_historical_split_evidence.py`, `python scripts/qa/write_historical_split_report.py`, read-only Git history/blob inspection and connected Drive discovery. The scripts read aggregate exports and static source; they never call train/evaluate/prepare/split functions. No scikit-learn model was fit. Original byte hashes, count/support arithmetic, per-algorithm metadata equality and original manuscript package preservation were checked. source-file-checksums.csv and manuscript-preservation.json contain the verification details."]
    (OUT / "HISTORICAL_SPLIT_EVIDENCE_REPORT.md").write_text("\n".join(lines) + "\n", encoding="utf-8")
    (OUT / "MANUSCRIPT_READY_TEXT.md").write_text("# Historical evaluation evidence: manuscript-ready text\n\n## Methodology\n\n" + methodology + "\n\n## Findings\n\n" + findings + "\n\n" + limits + "\n\n" + class_limit + "\n", encoding="utf-8")
    write_manuscript(headers_a, rows_a, classes, fold_tables, shared_headers, shared_rows, methodology, findings, limits, class_limit)


def write_manuscript(headers_a, rows_a, classes, fold_tables, shared_headers, shared_rows, methodology, findings, limits, class_limit):
    sys.path.insert(0, str(ROOT / "storage/app/manuscript-document-libs"))
    from lxml import etree as E
    source = Path(AUDIT["source_manuscript"])
    dest = OUT / "AI_PGAALS_Manuscript_Historical_Split_Evidence_Yellow_2026-12-22.docx"
    ns = {"w": "http://schemas.openxmlformats.org/wordprocessingml/2006/main"}
    q = lambda t: "{" + ns["w"] + "}" + t
    with zipfile.ZipFile(source) as archive:
        original_entries = {info.filename: archive.read(info.filename) for info in archive.infolist()}
        infos = archive.infolist()
    tree = E.fromstring(original_entries["word/document.xml"])
    body = tree.find("w:body", ns)
    old = list(body)
    text = lambda node: "".join(node.xpath(".//w:t/text()", namespaces=ns))
    start = next(i for i, n in enumerate(old) if text(n) == "Verification of Class Distributions and Evaluation Partitions")
    end = next(i for i in range(start + 1, len(old)) if text(old[i]).startswith("Table 10 presents the classification results"))
    caption_10 = next(n for n in old if text(n) == "Table 10. Performance Evaluation of Classification Algorithms")
    appendix_start = next(i for i, n in enumerate(old) if text(n) == "APPENDIX J")
    appendix_end = next(i for i in range(appendix_start, len(old)) if old[i].tag == q("sectPr"))
    old_audit_tables = [n for n in old[start:end] if n.tag == q("tbl")]
    assert len(old_audit_tables) == 3
    original_j2_caption = next(n for n in old[appendix_start:appendix_end] if text(n).startswith("Table J.2."))
    original_j2_table = old[old.index(original_j2_caption) + 1]
    assert original_j2_table.tag == q("tbl")
    page = body.find("w:sectPr/w:pgSz", ns)
    margins = body.find("w:sectPr/w:pgMar", ns)
    width = int(page.get(q("w"))) - int(margins.get(q("left"))) - int(margins.get(q("right")))
    added, modified, removed = [], [], []

    def mark(run):
        props = run.find("w:rPr", ns)
        if props is None:
            props = E.Element(q("rPr"))
            run.insert(0, props)
        highlight = props.find("w:highlight", ns)
        if highlight is None:
            highlight = E.SubElement(props, q("highlight"))
        highlight.set(q("val"), "yellow")

    def run(value, bold=False, italic=False, size=22):
        node = E.Element(q("r"))
        props = E.SubElement(node, q("rPr"))
        E.SubElement(props, q("rFonts"), {q("ascii"): "Times New Roman", q("hAnsi"): "Times New Roman"})
        E.SubElement(props, q("sz"), {q("val"): str(size)})
        E.SubElement(props, q("szCs"), {q("val"): str(size)})
        if bold:
            E.SubElement(props, q("b"))
        if italic:
            E.SubElement(props, q("i"))
        E.SubElement(props, q("highlight"), {q("val"): "yellow"})
        t = E.SubElement(node, q("t"))
        t.set("{http://www.w3.org/XML/1998/namespace}space", "preserve")
        t.text = str(value)
        return node

    def para(value, bold=False, caption=False, page_break=False):
        node = E.Element(q("p"))
        template = caption_10 if caption else old[start + 1]
        props = copy.deepcopy(template.find("w:pPr", ns))
        if props is None:
            props = E.Element(q("pPr"))
        for c in list(props):
            if c.tag in {q("sectPr"), q("numPr"), q("rPr"), q("pageBreakBefore")}:
                props.remove(c)
        if caption or bold:
            E.SubElement(props, q("keepNext"))
        if page_break:
            E.SubElement(props, q("pageBreakBefore"))
        node.append(props)
        node.append(run(value, bold=bold, italic=caption))
        added.append(node)
        return node

    def table(headers, rows, weights=None):
        weights = weights or [1] * len(headers)
        widths = [int(width * w / sum(weights)) for w in weights]
        widths[-1] = width - sum(widths[:-1])
        node = E.Element(q("tbl"))
        props = copy.deepcopy(old_audit_tables[0].find("w:tblPr", ns))
        props.find("w:tblW", ns).set(q("w"), str(width))
        props.find("w:tblW", ns).set(q("type"), "dxa")
        layout = props.find("w:tblLayout", ns)
        if layout is None:
            layout = E.SubElement(props, q("tblLayout"))
        layout.set(q("type"), "fixed")
        node.append(props)
        grid = E.SubElement(node, q("tblGrid"))
        for w in widths:
            E.SubElement(grid, q("gridCol"), {q("w"): str(w)})
        for index, row in enumerate([headers] + rows):
            tr = E.SubElement(node, q("tr"))
            trp = E.SubElement(tr, q("trPr"))
            E.SubElement(trp, q("cantSplit"))
            if index == 0:
                E.SubElement(trp, q("tblHeader"))
            for w, value in zip(widths, row):
                tc = E.SubElement(tr, q("tc"))
                cp = E.SubElement(tc, q("tcPr"))
                E.SubElement(cp, q("tcW"), {q("w"): str(w), q("type"): "dxa"})
                p = E.SubElement(tc, q("p"))
                pp = E.SubElement(p, q("pPr"))
                E.SubElement(pp, q("spacing"), {q("after"): "60", q("line"): "240", q("lineRule"): "auto"})
                p.append(run(value, bold=index == 0, size=18 if len(headers) >= 6 else 20))
        added.append(node)
        return node

    block = [para("Historical Class Distributions and Partition Evidence (22 December 2026)", bold=True),
             para("This revision uses the saved aggregates for Literacy 20261109T082917Z (evaluation 37) and Numeracy 20261109T145443Z (evaluation 38). S means saved in an original exported aggregate record; C means calculated from saved totals/supports; R means independently recounted from original assignments. No historical R counts were available. Every original-assignment recount, membership comparison and learner-overlap check remains Not verified. Seed 42 and equal stored fingerprints are not proof of the original split."),
             para("Table 9a. Saved Class Distributions and Decision Tree Partition Counts", caption=True),
             table(headers_a, rows_a, [12, 20, 14, 17, 15, 22]), para(findings),
             para("The 23 and 27 overall learners are S values in dataset_info.learners. Held-out learner totals of 5 (Literacy) and 6 (Numeracy) are S values only in the recommended Decision Tree report. Development learner totals are Not verified and are not inferred as 18 or 21. Nonzero class-wise learner counts in every partition are Not verified; a learner may have records in more than one class, so class-wise learner counts need not be disjoint. The zero Advanced learner count is a C deduction from reported zero Advanced records."),
             para("[TO BE COMPLETED: Obtain the exact original prepared input snapshots for both named versions, including original row order and the private learner-group mapping. Match their dataset fingerprints and independently recount records and learners overall and by class. Publish aggregate counts only.]"),
             para("Table 9b. Original Five-Fold Class-Count Availability: Literacy", caption=True),
             table(["Reported fold", "Partition"] + classes["literacy"], fold_tables["literacy"], [11, 17, 24, 24, 24]),
             para("Table 9b (continued). Original Five-Fold Class-Count Availability: Numeracy", caption=True),
             table(["Reported fold", "Partition"] + classes["numeracy"], fold_tables["numeracy"], [10, 16, 19, 19, 19, 17]),
             para("The missing-evidence status applies to Decision Tree, Random Forest and SVM. It does not assert shared historical folds. Fold numbers 1-5 come only from the reported fold count. No training/validation count, per-fold learner count or learner intersection is invented or obtained by dividing totals by five. The complete algorithm-specific 105-row availability table is table-9b-all-algorithms-fold-counts.csv in the accompanying audit package."),
             para("[TO BE COMPLETED: Retrieve the original development/held-out and five-fold training/validation assignments, then privately verify exact membership equality and zero learner overlap for each algorithm. Replace Not verified only with counts recounted from those original assignments.]"),
             para("Table 9c. Shared-Dataset, Split and Learner-Overlap Verification", caption=True),
             table(shared_headers, shared_rows, [12, 15, 15, 14, 14, 15, 15]), para(limits), para(methodology), para(class_limit)]
    for node in old[start:end]:
        body.remove(node)
        removed.append(node)
    for node in block:
        body.insert(body.index(caption_10), node)

    # Qualify actual-execution claims while retaining surrounding runs and layout.
    replacements = [
        ("The models were evaluated using five-fold stratified learner-grouped cross-validation.", "The saved evaluation records report five-fold stratified learner-grouped cross-validation; actual historical fold assignments remain Not verified."),
        ("This method kept records from the same learner within the same validation group.", "This method is intended to keep each learner's records together; original learner disjointness could not be independently checked without the saved assignments."),
        ("The researchers also used five-fold stratified learner-grouped cross-validation to reduce the risk of data leakage by keeping records belonging to the same learner within the same validation group during each fold.", "The saved protocol reports five-fold stratified learner-grouped cross-validation, intended to reduce learner leakage. Original per-fold learner assignments were unavailable, so actual historical disjointness remains Not verified."),
    ]
    replacement_count = 0
    for node in list(body):
        if node in added or node.tag != q("p"):
            continue
        for t in node.xpath(".//w:t", namespaces=ns):
            for old_text, new_text in replacements:
                if old_text in (t.text or ""):
                    t.text = t.text.replace(old_text, new_text)
                    mark(t.getparent())
                    if node not in modified:
                        modified.append(node)
                    replacement_count += 1
    assert replacement_count == 3, f"Expected three targeted methodology changes, got {replacement_count}"

    appendix = [para("APPENDIX J", bold=True, page_break=True), para("HISTORICAL CLASS, SPLIT AND LEARNER EVIDENCE", bold=True),
                para("Audit date: 22 December 2026. The original datasets were not modified. No new split, synthetic replacement split or model evaluation was created. The following learner counts retain S/C provenance; all independent historical assignment recounts remain Not verified."),
                para("Table J.1. Class-Wise Unique-Learner Evidence by Partition", caption=True)]
    learner_rows = []
    for subject in PRETTY:
        for r in AUDIT["decision_tree_table_9a"]:
            if r["subject"] == subject:
                learner_rows.append([PRETTY[subject], r["class"], r["overall_unique_learners_by_class"], r["development_unique_learners_by_class"], r["heldout_unique_learners_by_class"]])
        subject_run = next(r for r in AUDIT["runs"] if r["subject"] == subject)
        learner_rows.append([PRETTY[subject], "Total", str(subject_run["dataset_info_saved"]["learners"]) + " [S]", NV, str(subject_run["final_test_metrics_saved"]["learners"]) + " [S]"])
    appendix += [table(["Subject", "Class", "Overall learners", "Development learners (DT)", "Held-out learners (DT)"], learner_rows, [12, 20, 22, 23, 23]),
                 para("Class-wise nonzero learner counts are unavailable; zero entries are logical C deductions from reported zero records. RF/SVM learner totals for the held-out set are Not verified because their original memberships are absent. The class-wise learner counts may overlap, and should not be summed as if each learner belongs permanently to one class."),
                 copy.deepcopy(original_j2_caption), copy.deepcopy(original_j2_table),
                 para("The Table J.2 metrics are retained from the existing manuscript; no evaluation or metric values were recalculated in this audit."),
                 para("Primary evidence: C:/Users/Miles/Downloads/pgaals/ai_model_evaluations.csv, entries 37 and 38; matching ai_model_versions.csv records for all three algorithms in each named version. The original comparison source is ai_pgaals_ml/training/model_comparison.py; inputs are assembled by app/Support/AlgorithmEvaluationService.php. The accompanying count-source-ledger.csv identifies the exact saved fields and each arithmetic step."),
                 para("Literacy saved dataset fingerprint: " + AUDIT["runs"][0]["dataset_info_saved"]["fingerprint"]),
                 para("Numeracy saved dataset fingerprint: " + AUDIT["runs"][1]["dataset_info_saved"]["fingerprint"]),
                 para("These are copied dataset fingerprints, not recomputed from original input snapshots and not raw CSV checksums. Current comparison source exactly matches pre-run repository commit " + AUDIT["source_implementation_evidence"]["pre_run_git_commit"] + "; historical executed commit and library versions remain Not verified."),
                 para("The available clean_dataset.csv and ai_pgaals_training_dataset.csv each contain 44,497 legacy rows. They belong to reading_level_random_forest_v1 and do not establish the 88-record or 52-record runs. The 104 saved application predictions use that legacy model or two older 8 November versions; none belongs to the requested versions, and no split/fold column exists. Their identities and outputs are not substituted for the missing original run predictions."),
                 para("Expected deployed artifact paths are /models/{literacy|numeracy}/{version}/{decision_tree|random_forest|svm}.pkl within the ml_models volume. The comparison summary /models/comparisons/{subject}/latest.json can be overwritten by later runs. The inspected implementation does not persist input snapshots, split/fold rosters or per-row evaluation predictions, so no original filenames for those missing assignments are known."),
                 para("[TO BE COMPLETED: Obtain any genuinely archived original input rows, held-out and fold memberships, out-of-fold/heldout predictions, historical execution logs and dependency versions from authorized server backups or original research files. Verify their match to the named runs before replacing Not verified entries. A new evaluation must be separately dated and must not be presented as the original November split.]"),
                 para("[TO BE COMPLETED: This copy uses the latest relevant local 21 December highlighted manuscript available during the audit. If a later manuscript exists, merge these verified additions into that version. Update the List of Tables, Table of Contents and pagination for Tables 9a-9c and Appendix J after Word repaginates; no replacement page numbers have been guessed.]")]
    for node in old[appendix_start:appendix_end]:
        body.remove(node)
        removed.append(node)
    section = body.find("w:sectPr", ns)
    for node in appendix:
        body.insert(body.index(section), node)
    xml = E.tostring(tree, xml_declaration=True, encoding="UTF-8", standalone=True)
    with zipfile.ZipFile(dest, "w") as archive:
        for info in infos:
            archive.writestr(info, xml if info.filename == "word/document.xml" else original_entries[info.filename])

    # Preserve all unrelated package parts, original figures, tables and body nodes.
    with zipfile.ZipFile(dest) as archive:
        assert archive.testzip() is None
        assert archive.namelist() == list(original_entries)
        changed_parts = [n for n in original_entries if archive.read(n) != original_entries[n]]
        assert changed_parts == ["word/document.xml"]
    canon = lambda n: E.tostring(n, method="c14n")
    unchanged_nodes = [n for n in old if n not in removed and n not in modified]
    current_nodes = Counter(canon(n) for n in body)
    for node in unchanged_nodes:
        assert current_nodes[canon(node)] >= 1
    for node in added:
        for t in node.xpath(".//w:t", namespaces=ns):
            highlight = t.getparent().find("w:rPr/w:highlight", ns)
            assert highlight is not None and highlight.get(q("val")) == "yellow"
    all_text = text(tree)
    assert all("Table " + cap in all_text for cap in ["9a.", "9b.", "9c."])
    assert "Table 10A." not in all_text and "Table 10B." not in all_text and "Table 10C." not in all_text
    preservation = {"source_manuscript": str(source), "source_sha256": hashlib.sha256(source.read_bytes()).hexdigest(), "output_manuscript": str(dest), "output_sha256": hashlib.sha256(dest.read_bytes()).hexdigest(), "zip_entries_preserved": len(infos), "changed_package_parts": changed_parts, "original_media_files_preserved": sum(n.startswith("word/media/") for n in original_entries), "unchanged_original_body_nodes_preserved": len(unchanged_nodes), "targeted_original_methodology_paragraphs_revised": len(modified), "targeted_methodology_phrase_replacements": replacement_count, "previous_audit_block_and_appendix_replaced": True, "original_table_9_and_10_and_other_unrelated_tables_preserved": True, "all_new_text_and_table_text_highlighted_yellow": True, "new_splits": 0, "new_evaluations": 0, "learner_identifiers_added": False}
    (OUT / "manuscript-preservation.json").write_text(json.dumps(preservation, indent=2), encoding="utf-8")
    print(json.dumps(preservation, indent=2))


if __name__ == "__main__":
    main()
