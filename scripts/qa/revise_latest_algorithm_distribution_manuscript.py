"""Audit original aggregates and revise only the named manuscript's split tables.

No model is fitted, no split is constructed, and no learner rows are published.
"""
from __future__ import annotations

import copy
import csv
import hashlib
import importlib.util
import json
import shutil
import sys
import zipfile
from collections import Counter
from datetime import datetime, timezone
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SOURCE = Path("C:/Users/Miles/Downloads/AI_PGAALS_Manuscript_Figure60_and_Class_Distribution_Revised.docx")
OUT = ROOT / "shareable/AI_PGAALS_Latest_Manuscript_Class_Splits_2026-12-22"
DEST = OUT / "AI_PGAALS_Manuscript_Figure60_and_Class_Distribution_Algorithm_Specific_Yellow.docx"
NV = "Not verified"
ALGORITHMS = ["Decision Tree", "Random Forest", "SVM"]
CLASSES = {"literacy": ["Frustration", "Instructional", "Independent"], "numeracy": ["Beginning", "Developing", "Proficient", "Advanced"]}


def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def csv_save(name, rows):
    with (OUT / name).open("w", encoding="utf-8-sig", newline="") as f:
        w = csv.DictWriter(f, fieldnames=list(rows[0]))
        w.writeheader()
        w.writerows(rows)


def md_table(headers, rows):
    cell = lambda x: str(x).replace("|", " / ").replace("\n", " ")
    return "\n".join(["| " + " | ".join(map(cell, headers)) + " |", "| " + " | ".join("---" for _ in headers) + " |"] + ["| " + " | ".join(map(cell, row)) + " |" for row in rows])


def refresh_original_audit():
    spec = importlib.util.spec_from_file_location("original_split_auditor", ROOT / "scripts/qa/audit_historical_split_evidence.py")
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    module.OUT = OUT
    module.SOURCE_MANUSCRIPT = SOURCE
    module.main()
    path = OUT / "historical-evidence-audit.json"
    data = json.loads(path.read_text(encoding="utf-8"))
    data["missing_evidence"] = [r for r in data["missing_evidence"] if not r["evidence"].startswith("Any newer manuscript")]
    data["search"]["drive_search_terms"] = ["20261109T082917Z", "20261109T145443Z"]
    data["search"]["latest_named_manuscript_available_locally"] = str(SOURCE)
    data["manuscript_revision_requirement"] = "Use algorithm-specific class and fold tables because identical original assignments cannot be verified."
    path.write_text(json.dumps(data, indent=2), encoding="utf-8")
    csv_save("missing-evidence.csv", data["missing_evidence"])
    return data


def prepare_tables(data):
    records, tables = [], []
    for subject, labels in CLASSES.items():
        run = next(r for r in data["runs"] if r["subject"] == subject)
        for algorithm in ALGORITHMS:
            values = []
            for label in labels:
                original = next(r for r in data["decision_tree_table_9a"] if r["subject"] == subject and r["class"] == label)
                overall = f"{original['overall_records']} [{original['overall_basis'][0]}]"
                dev = f"{original['development_records_decision_tree']} [C]" if algorithm == "Decision Tree" else NV
                test = f"{original['heldout_records_decision_tree']} [{original['heldout_basis'][0]}]" if algorithm == "Decision Tree" else NV
                people = "0 [C]" if original["overall_records"] == 0 else NV
                values.append([label, overall, dev, test, people])
                records.append({"subject": subject, "algorithm": algorithm, "model_version": run["model_version"], "class": label,
                    "overall_records": overall, "development_records": dev, "heldout_test_records": test,
                    "unique_learners_overall": people, "unique_learners_development": original["development_unique_learners_by_class"] if algorithm == "Decision Tree" else NV,
                    "unique_learners_heldout_test": original["heldout_unique_learners_by_class"] if algorithm == "Decision Tree" else NV,
                    "original_assignment_recount": NV,
                    "basis": "Original overall metadata; DT-only saved test support and subtraction; RF/SVM class allocations not available"})
            d = run["dataset_info_saved"]
            values.append(["Total", f"{d['rows']} [S]", f"{d['development_rows']} [S]", f"{d['held_out_rows']} [S]", f"{d['learners']} [S]"])
            tables.append({"subject": subject, "algorithm": algorithm, "version": run["model_version"], "headers": ["Class", "Overall records", "Development records", "Held-out test records", "Overall unique learners"], "rows": values})
    fold_tables = []
    for subject, labels in CLASSES.items():
        for algorithm in ALGORITHMS:
            rows = []
            for fold in range(1, 6):
                for part, field in [("Training", "training_records"), ("Validation", "validation_records")]:
                    values = [next(r[field] for r in data["fold_counts"] if r["subject"] == subject and r["algorithm"] == algorithm and r["reported_fold"] == fold and r["class"] == label) for label in labels]
                    rows.append([fold, part] + values)
            fold_tables.append({"subject": subject, "algorithm": algorithm, "headers": ["Reported fold", "Partition"] + labels, "rows": rows})
    csv_save("table-9a-class-records-and-learners-by-algorithm.csv", records)
    return tables, fold_tables


def revise_word(data, class_tables, fold_tables):
    sys.path.insert(0, str(ROOT / "storage/app/manuscript-document-libs"))
    from lxml import etree as E
    ns = {"w": "http://schemas.openxmlformats.org/wordprocessingml/2006/main"}
    q = lambda name: "{" + ns["w"] + "}" + name
    with zipfile.ZipFile(SOURCE) as z:
        infos = z.infolist()
        entries = {info.filename: z.read(info.filename) for info in infos}
    tree = E.fromstring(entries["word/document.xml"])
    body = tree.find("w:body", ns)
    old = list(body)
    text = lambda n: "".join(n.xpath(".//w:t/text()", namespaces=ns))
    canon = lambda n: E.tostring(n, method="c14n")
    original_node_bytes = {id(n): canon(n) for n in old}
    start = next(i for i, n in enumerate(old) if text(n).startswith("Table 9a. Saved Class"))
    stop = next(i for i in range(start, len(old)) if text(old[i]).startswith("Table 9c."))
    caption_template, table_template = old[start], old[start + 1]
    prose_template = old[start + 2]
    assert table_template.tag == q("tbl")
    heading_c = old[stop]
    original_c_table = old[stop + 1]
    original_c_bytes = canon(original_c_table)
    original_ten = next(n for n in old if text(n) == "Table 10. Performance Evaluation of Classification Algorithms")
    ten_index = old.index(original_ten)
    original_ten_table = old[ten_index + 1]
    ten_bytes = canon(original_ten_table)
    figure60 = [n for n in old if text(n).startswith("Figure 60 presents")]
    figure60_bytes = [canon(n) for n in figure60]
    section = body.find("w:sectPr", ns)
    page = section.find("w:pgSz", ns)
    margins = section.find("w:pgMar", ns)
    width = int(page.get(q("w"))) - int(margins.get(q("left"))) - int(margins.get(q("right")))
    added, removed, revised = [], old[start:stop], []
    table_titles = []

    def highlighted_run(value, template, bold=None):
        r = E.Element(q("r"))
        props = template.find(".//w:rPr", ns)
        props = copy.deepcopy(props) if props is not None else E.Element(q("rPr"))
        h = props.find("w:highlight", ns)
        if h is None:
            h = E.SubElement(props, q("highlight"))
        h.set(q("val"), "yellow")
        if bold is not None:
            for node in props.findall("w:b", ns):
                props.remove(node)
            if bold:
                E.SubElement(props, q("b"))
        r.append(props)
        t = E.SubElement(r, q("t"))
        t.set("{http://www.w3.org/XML/1998/namespace}space", "preserve")
        t.text = str(value)
        return r

    def para(value, caption=False):
        template = caption_template if caption else prose_template
        p = E.Element(q("p"))
        pp = template.find("w:pPr", ns)
        if pp is not None:
            p.append(copy.deepcopy(pp))
        p.append(highlighted_run(value, template))
        added.append(p)
        return p

    def table(headers, rows, weights=None):
        weights = weights or [1] * len(headers)
        widths = [int(width * w / sum(weights)) for w in weights]
        widths[-1] = width - sum(widths[:-1])
        t = E.Element(q("tbl"))
        props = copy.deepcopy(table_template.find("w:tblPr", ns))
        props.find("w:tblW", ns).set(q("w"), str(width))
        props.find("w:tblW", ns).set(q("type"), "dxa")
        t.append(props)
        grid = E.SubElement(t, q("tblGrid"))
        for cell_width in widths:
            E.SubElement(grid, q("gridCol"), {q("w"): str(cell_width)})
        templates = table_template.findall("w:tr", ns)
        for index, values in enumerate([headers] + rows):
            tr = E.SubElement(t, q("tr"))
            trp = E.SubElement(tr, q("trPr"))
            E.SubElement(trp, q("cantSplit"))
            if index == 0:
                E.SubElement(trp, q("tblHeader"))
            template_cells = templates[0 if index == 0 else 1].findall("w:tc", ns)
            for column, (cell_width, value) in enumerate(zip(widths, values)):
                template = template_cells[min(column, len(template_cells) - 1)]
                tc = E.SubElement(tr, q("tc"))
                cp = template.find("w:tcPr", ns)
                cp = copy.deepcopy(cp) if cp is not None else E.Element(q("tcPr"))
                for special in cp.findall("w:gridSpan", ns) + cp.findall("w:vMerge", ns):
                    cp.remove(special)
                tw = cp.find("w:tcW", ns)
                if tw is None:
                    tw = E.SubElement(cp, q("tcW"))
                tw.set(q("w"), str(cell_width))
                tw.set(q("type"), "dxa")
                tc.append(cp)
                p = E.SubElement(tc, q("p"))
                pp = template.find("w:p/w:pPr", ns)
                if pp is not None:
                    p.append(copy.deepcopy(pp))
                p.append(highlighted_run(value, template, bold=index == 0))
        added.append(t)
        return t

    def caption(value):
        table_titles.append(value)
        return para(value, caption=True)

    block = [para("S denotes a value saved in an original exported aggregate record; C denotes a value calculated from saved totals/supports. Not verified means original input or assignment evidence is unavailable. No original row-assignment recount was possible. Each class and fold table below identifies one algorithm; no shared historical split or fold table is asserted from seed 42 or equal stored fingerprints.")]
    for index, item in enumerate(class_tables):
        title = "Table 9a" + ("." if index == 0 else " (continued).") + f" {item['subject'].title()} — {item['algorithm']}: Class and Partition Evidence"
        block += [caption(title), table(item["headers"], item["rows"], [23, 15, 19, 19, 24])]
    block += [para("Positive overall class counts and record/learner totals are saved S values in each model-version record's dataset provenance. Per-class held-out supports are saved only for the recommended Decision Tree; its development class counts are C = overall minus held-out support. Random Forest and SVM class-wise development/test allocations remain Not verified because their original assignments and algorithm-specific test supports were unavailable. Their saved development/test total rows are metadata values only and do not establish class allocation or membership equality."),
              para("For Literacy Decision Tree, 35 = 32 + 3, 21 = 16 + 5 and 32 = 26 + 6; overall 88 = 74 + 14. For Numeracy Decision Tree, 36 = 25 + 11, 10 = 7 + 3 and 6 = 6 + 0; overall 52 = 38 + 14. Advanced's overall zero is calculated because the other classes account for all 52 records. The reported Numeracy dataset contains no Advanced records, so no Advanced performance is claimed. Proficient has zero saved Decision Tree test support, so that test does not establish Proficient performance. No missing RF/SVM allocation is filled by copying the Decision Tree supports."),
              caption("Table 9a (continued). Saved Learner Totals by Subject and Algorithm")]
    people_rows = [[r["subject"].title(), r["algorithm"], str(r["overall_unique_learners_saved"]) + " [S]", NV,
                    str(r["heldout_unique_learners_saved_decision_tree_only"]) + " [S]" if r["algorithm"] == "Decision Tree" else NV] for r in data["learner_totals"]]
    block += [table(["Subject", "Algorithm", "Overall learners", "Development learners", "Held-out test learners"], people_rows, [15, 22, 18, 23, 22]),
              para("Assessment records are not unique learners. Each learner can contribute multiple records and can appear in more than one proficiency class. Nonzero class-wise learner counts are Not verified; the zero Advanced learner count is a C deduction from reported zero records. Class-specific learner counts may overlap and must not be summed as if classes contain disjoint learners. Development learner totals are not inferred as 18 or 21 because historical group disjointness remains Not verified. Training and validation rotate within development during cross-validation; they are not a separate fixed three-way dataset split."),
              para("[TO BE COMPLETED: Recover the original prepared input snapshots, row order and private grouping evidence for both named versions. Independently recount records and unique learners per class, then verify each algorithm's historical development and held-out memberships. Only aggregate counts should appear in the manuscript.]")]
    for index, item in enumerate(fold_tables):
        title = "Table 9b" + ("." if index == 0 else " (continued).") + f" {item['subject'].title()} — {item['algorithm']}: Five-Fold Training and Validation Class Counts"
        block += [caption(title), table(item["headers"], item["rows"], [13, 18] + [69 / (len(item["headers"]) - 2)] * (len(item["headers"]) - 2))]
    block += [para("Fold numbers 1-5 reflect the saved reported fold count only. All per-fold record counts, class-wise learner counts and learner intersections remain Not verified for each algorithm. No counts were estimated by dividing development totals by five. The expected per-fold check, training records plus validation records equals development records within each class, cannot be completed without original fold assignments."),
              para("[TO BE COMPLETED: Obtain the original training/validation membership for every reported fold and algorithm. Recount class distributions and privately check train/validation learner intersections. Do not claim zero overlap or identical historical folds until the original assignments support those claims. A future evaluation must be labeled NEW RUN and kept separate from these historical results.]")]
    for node in removed:
        body.remove(node)
    for node in block:
        body.insert(body.index(heading_c), node)

    # Revise relevant prose while keeping each original paragraph's formatting.
    def replace_plain_paragraph(node, value):
        assert not node.xpath(".//w:drawing | .//w:pict", namespaces=ns)
        for child in list(node):
            if child.tag != q("pPr"):
                node.remove(child)
        node.append(highlighted_run(value, prose_template))
        revised.append(node)

    intro = next(n for n in old if text(n).startswith("The saved Numeracy metadata for version"))
    replace_plain_paragraph(intro, "The saved Numeracy metadata for version 20261109T145443Z (evaluation 38) reports 52 records from 27 learners, including 36 (69.23%) Beginning records. The reported features were score, attempt count, previous score and intervention count. Table 9a identifies each algorithm separately. Only the recommended Decision Tree has saved per-class test supports; its development class counts are calculated by subtraction. RF/SVM class allocations are Not verified. Matching stored metadata does not establish identical historical partitions across algorithms.")
    evidence_prose = next(n for n in old if text(n).startswith("The supplied audit identifies"))
    replace_plain_paragraph(evidence_prose, "For this revision, the original ai_model_evaluations.csv records 37 and 38 and the six matching ai_model_versions.csv records were read directly and checked against the named versions. The source files are in the supplied pgaals database export folder; their exact locations are listed in the accompanying evidence report. All saved class totals, Decision Tree test supports and matrix row sums reconcile; development class counts are arithmetic deductions. The comparison implementation is ai_pgaals_ml/training/model_comparison.py, with input assembly in app/Support/AlgorithmEvaluationService.php. Source hashes, full dataset fingerprints and field-level count provenance are recorded in the accompanying evidence package. The saved metadata does not identify the actual executed source commit or dependency versions. Original input snapshots, split/fold rosters and fitted fold preprocessing records remain unavailable. A seed or equal fingerprint is not proof of historical memberships. Tuning and reported performance reuse development folds, so the reported means are not nested cross-validation.")
    preprocessor_note = para("The inspected comparison code places median imputation inside each candidate Pipeline and SVM standard scaling inside the SVM Pipeline supplied to GridSearchCV and cross_validate. In that implementation, these transformations are fitted within the training folds. The source matches a pre-run repository revision; actual historical fold-fit objects/statistics and executed runtime versions remain Not verified. This source finding must not be presented as an independent audit of unavailable historical fold execution.")
    body.insert(body.index(evidence_prose), preprocessor_note)

    xml = E.tostring(tree, xml_declaration=True, encoding="UTF-8", standalone=True)
    with zipfile.ZipFile(DEST, "w") as z:
        for info in infos:
            z.writestr(info, xml if info.filename == "word/document.xml" else entries[info.filename])
    with zipfile.ZipFile(DEST) as z:
        assert z.testzip() is None
        assert z.namelist() == list(entries)
        changed = [name for name in entries if z.read(name) != entries[name]]
        assert changed == ["word/document.xml"]
    untouched = [n for n in old if n not in removed and n not in revised]
    current = Counter(canon(n) for n in body)
    for node in untouched:
        assert current[original_node_bytes[id(node)]] >= 1
    assert canon(original_c_table) == original_c_bytes
    assert canon(original_ten_table) == ten_bytes
    assert [canon(n) for n in figure60] == figure60_bytes
    for node in added + revised:
        for t in node.xpath(".//w:t", namespaces=ns):
            h = t.getparent().find("w:rPr/w:highlight", ns)
            assert h is not None and h.get(q("val")) == "yellow"
    assert len([x for x in table_titles if "Class and Partition Evidence" in x]) == 6
    assert len([x for x in table_titles if "Five-Fold Training" in x]) == 6
    preservation = {"source": str(SOURCE), "source_sha256": sha(SOURCE), "output": str(DEST), "output_sha256": sha(DEST),
                    "zip_entries_preserved": len(infos), "media_files_byte_preserved": sum(n.startswith("word/media/") for n in entries),
                    "changed_package_parts": changed, "original_body_nodes_preserved_unchanged": len(untouched),
                    "original_audit_body_nodes_replaced": len(removed), "related_paragraphs_revised": len(revised),
                    "record_tables_each_identifying_one_algorithm": 6, "fold_tables_each_identifying_one_algorithm": 6,
                    "table_9c_verification_values_preserved": True, "table_10_and_figure_60_preserved": True,
                    "all_additions_and_revisions_highlighted_yellow": True, "new_model_runs_or_splits": 0,
                    "table_captions": table_titles}
    (OUT / "manuscript-preservation.json").write_text(json.dumps(preservation, indent=2), encoding="utf-8")
    return preservation, people_rows


def write_report(data, class_tables, fold_tables, preservation, people_rows):
    report = ["# Algorithm-specific historical class and split evidence", "", "Source manuscript: " + SOURCE.name + ". Audit/revision date: 22 December 2026. Original datasets were not changed; no new split or evaluation was created.", "", "S = stored in an original aggregate evaluation/model-version record. C = calculated from stored totals/supports. Every independent historical row/split/fold recount remains Not verified because original assignments were unavailable.", "", "## Original evidence found", "", "- C:/Users/Miles/Downloads/pgaals/ai_model_evaluations.csv: records 37 (Literacy) and 38 (Numeracy).", "- C:/Users/Miles/Downloads/pgaals/ai_model_versions.csv: all six matching Decision Tree, Random Forest and SVM records.", "- ai_pgaals_ml/training/model_comparison.py and app/Support/AlgorithmEvaluationService.php: preparation, grouping, fit and aggregate storage implementation.", "- Original legacy/source datasets and processed files, model reports, available logs and saved application predictions were inspected without creating a replacement split. Their inventory/hashes are included."]
    for run in data["runs"]:
        report += [f"- {run['subject'].title()}: version {run['model_version']}; saved dataset fingerprint `{run['dataset_info_saved']['fingerprint']}`."]
    report += ["", "Each run's three model records have matching stored dataset metadata/fingerprints, seed 42 and five reported folds. These stored matches do not prove identical original row, test or fold assignments. Fingerprints were not independently recomputed because the original prepared snapshots were unavailable.", "", "## Table 9a: algorithm-specific record and learner counts"]
    for item in class_tables:
        report += ["", f"### {item['subject'].title()} — {item['algorithm']}", "", md_table(item["headers"], item["rows"])]
    report += ["", "Overall counts and total development/test rows for all three algorithms are copied from each original model record's stored dataset provenance. Only Decision Tree has saved test class support, and its development class allocations are calculated by subtraction. RF/SVM class allocations are Not verified and are not filled by copying Decision Tree values. The overall Advanced zero is calculated from complete saved class totals; no Advanced performance is claimed. Numeracy Proficient has zero saved Decision Tree held-out support, so the held-out result does not establish Proficient performance.", "", "Class-specific nonzero unique-learner counts remain Not verified; zero Advanced learners is a logical deduction from zero reported records. Learners can contribute multiple records and span more than one class. Do not equate records with unique learners or add overlapping class-wise learner counts.", "", md_table(["Subject", "Algorithm", "Overall learners", "Development learners", "Test learners"], people_rows), "", "## Count reconciliation", "", "Literacy DT: 35=32+3, 21=16+5, 32=26+6; overall 88=74+14. Numeracy DT: 36=25+11, 10=7+3, 6=6+0; overall 52=38+14. Advanced: 52-(36+10+6)=0. Stored test supports equal the corresponding confusion-matrix row sums. Original-assignment recounts remain Not verified. RF/SVM total row counts reconcile as stored metadata; their per-class partition sums and all fold sums cannot be checked without original assignments.", "", "## Table 9b: algorithm-specific fold evidence", "", "Fold numbers 1-5 are labels from the saved reported fold count. Training and validation rotate within development; they are not a fixed three-way training/validation/testing split. No fold count is estimated from totals."]
    for item in fold_tables:
        report += ["", f"### {item['subject'].title()} — {item['algorithm']}", "", md_table(item["headers"], item["rows"])]
    shared_headers = ["Subject", "Algorithm", "Stored metadata", "Same original test membership", "Same original folds", "Dev/test learner overlap", "Train/validation learner overlap"]
    shared_rows = [[r["subject"].title(), r["algorithm"], "Match [S]", NV, NV, NV, NV] for r in data["shared_split_overlap_checks"]]
    report += ["", "## Table 9c: shared-assignment and overlap findings", "", md_table(shared_headers, shared_rows), "", "No identical historical splits/folds or zero learner overlaps are claimed. The inspected source intends one common grouped split and a seeded grouped CV configuration, but original assignments are missing. Imputation and SVM scaling are within the estimator Pipelines in the inspected source; actual original fold-fit execution remains Not verified.", "", "## Missing evidence and expected locations", "", md_table(["Missing evidence", "Expected location / limitation", "Impact"], [[r["evidence"], r["expected_location"], r["impact"]] for r in data["missing_evidence"]]), "", "The versioned model packages are expected under /models/{subject}/{version}/{algorithm}.pkl in the deployed ml_models volume; comparisons/{subject}/latest.json is overwritten by subsequent runs. The inspected implementation does not save original input snapshots, split/fold memberships or evaluation row predictions. Model packages or a later export alone cannot recreate that missing original evidence. The separate 44,497-row baseline and older application prediction records are not used as the requested historical inputs.", "", "## Manuscript revisions", "", "- Used the exact named source manuscript, not an earlier copy.", "- Table 9a now has six explicitly labeled subject/algorithm record tables and an algorithm-labeled learner-total continuation. Supported original numbers were retained; unsupported RF/SVM class partition counts are Not verified.", "- Table 9b now has six explicitly labeled subject/algorithm five-fold tables; all 105 class/fold rows retain Not verified for unavailable training/validation counts.", "- Table 9c was checked; its original algorithm-specific metadata/overlap findings were retained unchanged.", "- Related classification prose now states that the original exports were directly inspected for this revision and distinguishes source preprocessing design from unverified historical execution.", "- Missing-evidence notes use yellow [TO BE COMPLETED: ...] text. Every addition/revision is highlighted yellow. All original figures, Figure 60 discussion, Table 10 and unrelated package parts were preserved.", "", f"Preservation check: {preservation['media_files_byte_preserved']} original media files and {preservation['original_body_nodes_preserved_unchanged']} untouched original body nodes preserved; only word/document.xml changed in the Word package. Source and output hashes are in manuscript-preservation.json.", "", "## Researcher follow-up", "", "Obtain genuinely archived original prepared rows, holdout/fold membership and historical environment evidence from authorized server backups or original research files, if retained. Publish only aggregate counts. If original evidence cannot be recovered, keep Not verified. Any future replacement evaluation must be separately dated and labeled NEW RUN; it must not replace the historical assignments silently. Refresh Word's page/List of Tables fields after repagination; no page numbers were invented."]
    (OUT / "ALGORITHM_CLASS_DISTRIBUTION_EVIDENCE_REPORT.md").write_text("\n".join(report) + "\n", encoding="utf-8")


def main():
    assert SOURCE.exists(), "The exact requested manuscript must be available."
    OUT.mkdir(parents=True, exist_ok=True)
    prior_output_hash = None
    prior_preservation = OUT / "manuscript-preservation.json"
    if prior_preservation.exists():
        prior_output_hash = json.loads(prior_preservation.read_text(encoding="utf-8"))["output_sha256"]
    initial_source_hash = sha(SOURCE)
    data = refresh_original_audit()
    class_tables, fold_tables = prepare_tables(data)
    preservation, people_rows = revise_word(data, class_tables, fold_tables)
    write_report(data, class_tables, fold_tables, preservation, people_rows)
    assert sha(SOURCE) == initial_source_hash
    with (OUT / "source-file-checksums.csv").open(encoding="utf-8-sig", newline="") as f:
        for row in csv.DictReader(f):
            assert sha(Path(row["actual_path"])) == row["sha256_before"] == row["sha256_after"]
    download = Path("C:/Users/Miles/Downloads") / DEST.name
    if download.exists():
        existing_hash = sha(download)
        assert existing_hash in {sha(DEST), prior_output_hash}, "Leave a differing existing download untouched."
        if existing_hash != sha(DEST):
            shutil.copy2(DEST, download)
    else:
        shutil.copy2(DEST, download)
    result = {"checked_at_utc": datetime.now(timezone.utc).isoformat(), "source_manuscript": str(SOURCE), "output_manuscript": str(DEST), "download_copy": str(download),
              "historical_model_versions": [r["model_version"] for r in data["runs"]], "algorithm_records": 6,
              "algorithm_specific_class_tables": 6, "algorithm_specific_fold_tables": 6,
              "unverified_original_fold_class_rows": 105, "original_evidence_unchanged": True,
              "new_splits_or_evaluations": 0, "preservation": preservation}
    (OUT / "final-verification.json").write_text(json.dumps(result, indent=2), encoding="utf-8")
    print(json.dumps({k: v for k, v in result.items() if k != "preservation"}, indent=2))


if __name__ == "__main__":
    main()
