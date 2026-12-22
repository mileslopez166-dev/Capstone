"""Build the local, synthetic-only QA report from saved test evidence.

Reads only source code and this task's evidence directory. Never opens a learner
database, a user export, .env, or the private fixture runtime configuration.
"""
from __future__ import annotations

import csv
import hashlib
import json
import re
import subprocess
import sys
import xml.etree.ElementTree as ET
from datetime import datetime, timezone
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
OUT = ROOT / "shareable/remaining-recommendations-evidence/20261221-062400"
HEADERS = ["Recommendation", "Test case and input", "Expected result", "Actual result", "Status", "Evidence and file path"]
GROUPS = ["Assessment interruption and retry", "Classification conflict and teacher review", "Practice and mastery", "Student and teacher features", "Rewards, privacy and security"]


def read_json(path):
    return json.loads(path.read_text(encoding="utf-8-sig"))


def read_log(path):
    raw = path.read_bytes()
    return raw.decode("utf-16" if raw.startswith((b"\xff\xfe", b"\xfe\xff")) else "utf-8-sig")


def write_csv(name, rows, headers=HEADERS):
    with (OUT / name).open("w", encoding="utf-8-sig", newline="") as f:
        writer = csv.DictWriter(f, fieldnames=headers)
        writer.writeheader()
        writer.writerows(rows)


def table(headers, rows):
    def cell(value):
        return str(value).replace("|", " / ").replace("\n", " ")
    return "\n".join(["| " + " | ".join(map(cell, headers)) + " |", "| " + " | ".join("---" for _ in headers) + " |"] + ["| " + " | ".join(map(cell, row)) + " |" for row in rows])


def relative(path):
    try:
        return Path(path).relative_to(ROOT).as_posix()
    except ValueError:
        return str(path).replace("\\", "/")


def main():
    before = read_json(OUT / "source-provenance-before.json")
    xml = ET.parse(OUT / "backend-complete.xml").getroot()
    suite = xml.find("testsuite")
    cases = list(xml.iter("testcase"))
    assert len(cases) == int(suite.attrib["tests"])
    assert int(suite.attrib["errors"]) == int(suite.attrib["failures"]) == int(suite.attrib["skipped"]) == 0
    browser = read_json(OUT / "browser-final/browser-results.json")
    assert len(browser["results"]) == 13 and all(x["status"] == "Passed" for x in browser["results"])
    contrast = read_json(OUT / "browser-contrast-final/browser-results.json")
    assert len(contrast["results"]) == 1 and contrast["results"][0]["status"] == "Passed"
    pdf = read_json(OUT / "F03-offline-verification.json")
    js = read_log(OUT / "javascript-final.log")
    py = read_log(OUT / "python-api-authentication.log")
    js_names = re.findall(r"^[\u2714\u2713] (.+?) \([\d.]+ms\)\s*$", js, re.M)
    py_names = re.findall(r"^(test_\w+)\s+\(", py, re.M)
    assert len(js_names) == 85 and len(py_names) == 10 and "Ran 10 tests" in py and "\nOK" in py
    test_index = {}
    for case in cases:
        test_index[(Path(case.attrib["file"]).name, case.attrib["name"])] = case

    detailed = []
    for result, prefix in [(r, "browser-final/") for r in browser["results"]] + [(r, "browser-contrast-final/") for r in contrast["results"]]:
        detailed.append(dict(zip(HEADERS, [result["recommendation"], result["id"] + ": " + result["input"], result["expected"], result["actual"], result["status"], prefix + result["evidence"].replace("; ", "; " + prefix) + "; tests/Browser/remaining-recommendations.cjs"])))

    def backend(id_, group, source, method, input_, expected, actual):
        matches = [c for (f, n), c in test_index.items() if f == source and n.startswith(method)]
        assert matches, f"No executed test: {source}::{method}"
        assert all(c.find("failure") is None and c.find("error") is None for c in matches)
        evidence = f"backend-complete.xml; {relative(matches[0].attrib['file'])}::{method}"
        detailed.append(dict(zip(HEADERS, [GROUPS[group - 1], id_ + ": " + input_, expected, actual + f" ({len(matches)} executed case(s).)", "Passed", evidence])))

    backend("I06", 1, "NumeracyWorksheetTest.php", "test_typed_answers_drawings_and_current_part_resume_and_stale_saves_do_not_overwrite", "Save typed answers, stroke data and current worksheet part; send an older revision.", "Newer answers, drawings and position retained.", "Backend round-trip and stale-save assertions passed. This is not an offline browser pen-drawing test.")
    backend("I07", 1, "WorksheetInterruptionTest.php", "test_deadlines_survive_saved_progress_and_cannot_be_extended_by_later_autosaves", "Save an item deadline; autosave a later deadline for that item.", "Original deadline retained.", "Server deadline retention passed.")
    backend("I08", 1, "WorksheetInterruptionTest.php", "test_pending_game_position_and_selected_answers_resume_without_a_new_deadline", "Save unchecked partial game cursor; mark checked at revision 2; submit stale revision 1.", "Restore partial item; stale revision cannot reverse checked state or deadline.", "Cursor fields, selected answers, checked flag and original deadline passed.")
    backend("I09", 1, "WorksheetInterruptionTest.php", "test_game_position_cannot_reference_a_missing_item", "Provide a cursor for a nonexistent worksheet item.", "HTTP 422 and no forged game position.", "Invalid item cursor rejected.")
    backend("I10", 1, "AssessmentProgressTest.php", "test_timed_out_questions_are_saved_and_scored_as_incorrect", "Submit a saved timed-out question.", "Timeout remains recorded and scores incorrect.", "Timeout scoring assertions passed.")
    backend("I11", 1, "AssessmentProgressTest.php", "test_duplicate_submission_does_not_consume_another_retry_or_token", "Repeat the same assessment submission.", "Reuse result; do not consume another retake token.", "Duplicate-result and token safeguards passed.")
    backend("C03", 2, "ClassificationReviewTest.php", "test_other_teachers_students_and_unapproved_teachers_cannot_review_or_export", "Try review, refresh and CSV export as student, unrelated teacher and pending teacher.", "HTTP 403/404; no review created.", "All unauthorized access cases rejected.")
    backend("C04", 2, "ClassificationReviewTest.php", "test_a_reason_is_required_and_a_form_for_an_old_revision_is_rejected", "Empty review reason; then submit an old classification revision.", "HTTP 422 for empty reason and 409 for stale revision.", "Both rejected; no review created.")
    backend("C05", 2, "ClassificationReviewTest.php", "test_duplicate_correction_request_is_applied_once", "Submit the same 100-word, 3-miscue oral correction twice.", "One revision, one oral-correction audit and one coin transaction.", "All three counts remained one.")
    backend("C06", 2, "ClassificationReviewTest.php", "test_teacher_correction_refreshes_model_inputs_and_does_not_force_agreement", "Teacher sets 100 words/3 miscues; controlled ML returns Instructional.", "Official Independent at 97%; comprehension missing; retain actual ML disagreement.", "New prediction uses WRP 97, null comprehension and current revision; official label retained.")
    backend("C07", 2, "ClassificationReviewTest.php", "test_oral_correction_invalidates_previous_prediction_when_ml_is_unavailable", "Correct oral miscues while ML is disabled.", "Save official correction and audit; invalidate old ML prediction.", "Official Independent saved, prior prediction invalidated and dashboard status outdated.")
    backend("C08", 2, "ClassificationReviewTest.php", "test_slow_prediction_for_old_revision_is_discarded", "Return an ML response after the source revision changes.", "Do not save stale prediction as current.", "Stale response discarded.")
    backend("C09", 2, "RemainingRecommendationsTest.php", "test_reviewed_numeracy_worksheet_does_not_support_a_second_grade_or_duplicate_reward", "Attempt to change an already-reviewed worksheet from 4/5 to 5/5.", "Existing grade/reward retained and teacher told the grade was not changed.", "Score remained 4/5 (Proficient), one result and one coin transaction; truthful status displayed. General numeracy regrading is unsupported.")
    backend("P01", 3, "LearningAlgorithmsTest.php", "test_rasch_probability_and_map_estimates_are_bounded_and_directional", "theta=b=0; easier/harder contrasts; 50 correct or 50 incorrect observations.", "P=.5 at equal parameters; directional bounded estimates.", "Probability, direction, empty-history zero, symmetry and bounds [-4,4] passed.")
    backend("P02", 3, "LearningAlgorithmsTest.php", "test_rasch_estimates_put_harder_items_higher_on_the_common_scale", "Synthetic 30-person, 3-item connected response matrix with success cutoffs 24/15/6.", "Harder items have higher difficulty; centered common scale.", "Difficulty ordering and sum approximately zero passed.")
    backend("P03", 3, "RemainingRecommendationsTest.php", "test_calibration_boundary_is_nineteen_then_twenty_connected_learners", "For each subject: 19 learners x 5 mixed-response items, then 20 x 5.", "19/95 insufficient; 20/100 locally estimated, five calibrated items.", "Both subjects retained provisional difficulty at 19 learners; both marked five items rasch_estimated at 20. These are project configuration thresholds, not psychometric validation.")
    backend("P04", 3, "ThirdChangeLearningTest.php", "test_calibration_uses_real_connected_mixed_responses_and_latest_person_item_only", "Synthetic 20-person/5-item response matrix plus a repeated person-item response.", "Use latest response per person-item; count 100 unique responses, not 101 attempts.", "100-response count and calibrated difficulty ordering passed; all responses were synthetic.")
    backend("P05", 3, "ThirdChangeLearningTest.php", "test_disconnected_or_uniform_responses_do_not_claim_a_common_calibration", "Disconnected person-item groups or uniform item outcomes.", "Do not label these as a common fitted calibration.", "Insufficient-calibration safeguards passed; no common-scale claim made.")
    backend("P06", 3, "RemainingRecommendationsTest.php", "test_both_practice_subjects_use_sm2_without_creating_assessment_exp_or_coins", "Literacy and numeracy: correct, correct, correct, wrong; duplicate each request.", "Review intervals 1, 6, 15, 1 days; one practice attempt per key; no graded result/EXP/coins.", "Both subjects produced intervals 1/6/15/1 and repetitions 1/2/3/0; zero assessment submissions, coin transactions and achievement reward rows.")
    backend("P07", 3, "RemainingRecommendationsTest.php", "test_mastery_requires_unrounded_eighty_percent_and_five_items_in_both_subjects", "Each subject: 79/100, 4/4 and 4/5 prerequisite evidence.", "79% blocked; 100% on four items blocked; 80% on five items unlocked.", "Both subject branches passed the three boundaries using stored synthetic evidence.")
    backend("P08", 3, "ThirdChangeLearningTest.php", "test_mastery_gate_requires_actual_eighty_percent_and_five_distinct_items", "Answer five distinct prerequisite practice items with four correct.", "Block before five items; unlock at four of five; no practice coin reward.", "Distinct-item practice mastery and assessment-access gate passed.")
    backend("P09", 3, "ThirdChangeLearningTest.php", "test_competency_graph_rejects_cycles_cross_subject_and_other_teacher_edges", "Try circular, cross-subject and other-teacher prerequisites.", "Reject invalid edges without altering the original graph.", "All three invalid prerequisite cases rejected.")
    backend("P10", 3, "ThirdChangeLearningTest.php", "test_due_review_uses_sm2_and_correct_answers_raise_ability_and_select_harder_items", "Correct a middle-difficulty practice item; revisit due review.", "Raise ability, select harder item, use scheduled interval.", "Higher ability, harder next practice item and six-day second interval passed. This test does not change a graded worksheet's fixed question set.")
    backend("F08", 4, "VerifiedEnrollmentTest.php", "test_school_record_is_required_and_name_section_must_match", "Unknown/missing learner number, mismatched name, mismatched section against a synthetic school roster.", "Reject registration; do not claim a roster row or create user.", "All four invalid identity cases rejected.")
    backend("F09", 4, "VerifiedEnrollmentTest.php", "test_matching_registration_claims_one_id_and_still_requires_approval", "Matching roster registration, then duplicate number under a second email; owner-teacher approval.", "One linked pending account; duplicate rejected; approval activates the account.", "Number normalized, user initially pending and guest, duplicate rejected; approval succeeded.")
    backend("F10", 4, "VerifiedEnrollmentTest.php", "test_teacher_manages_only_their_section_and_students_cannot_access_school_list", "Other-section roster access/add/delete and student access.", "Hide unrelated records; deny unauthorized operations.", "Section-scoped roster and HTTP-forbidden checks passed.")
    backend("F11", 4, "PasswordResetTest.php", "test_password_can_be_reset_with_valid_token", "Request reset using faked notification delivery; submit its valid reset token.", "Reset form accepts valid token and redirects to login.", "Application reset flow passed. Actual SMTP transport/delivery was not exercised.")
    backend("R01", 5, "LearningRewardSafeguardsTest.php", "test_retries_reward_only_the_increase_and_spending_does_not_reset_entitlement", "Same assessment scores 40,80,95,100,30; spend 25 coins; repeat 100%.", "Credits 10,10,15,0,0; lifetime entitlement 35; spending cannot reset entitlement.", "Wallet reached 35, became 10 after spending, and stayed 10 on another perfect retake. A different assessment could earn its own 35.")
    backend("R02", 5, "LearningRewardSafeguardsTest.php", "test_missing_work_and_extra_easy_activities_cannot_inflate_common_ranking", "Two eligible assessments; best score 80 on one, other skipped; add unranked/easy and other-section work.", "Common ranking 40%; assigned 2/completed 1; ignore unrelated work and inflated raw points.", "Ranking score 40.0%, completed 1 of 2 and completed-work accuracy 80% passed.")
    backend("R03", 5, "StudentLeaderboardTest.php", "test_retries_use_only_the_best_score_and_count_one_completed_activity", "Same activity attempts with percentages 50,100,0,50,100.", "One completed activity; best percentage remains 100 after improvement.", "Best-score ranking and one-activity count passed despite five result records from distinct attempts.")
    backend("R04", 5, "StudentLeaderboardTest.php", "test_repeated_attempts_cannot_inflate_rank_or_profile_badges", "Five half-score attempts versus another learner's perfect attempt.", "Repeating half scores cannot overtake the perfect result.", "Repeated-attempt student remained rank #2, Diamond, in leaderboard and profile.")
    backend("R05", 5, "RemainingRecommendationsTest.php", "test_badges_unlock_at_distinct_item_assessment_and_day_milestones_without_repeat_inflation", "Four then five distinct practice items; five distinct 80%/5-item assessments over three days; repeat each assessment and practice request.", "Explorer at five items; first-success at one assessment; Steady at three consecutive days; Mastery builder at five distinct assessments.", "All four milestones crossed only at their tested threshold; five achievement reward rows, 57 achievement points, three-day streak and no practice coin reward. Repeated attempts did not add milestones/reward rows.")
    backend("R06", 5, "ThirdChangeLearningTest.php", "test_rewards_use_distinct_successful_assessments_and_permanent_earned_badges", "12 distinct successful assessments over consecutive days with a second attempt each; move clock 30 days later.", "One achievement row per assessment; multiplier capped 2x; earned Steady badge persists after streak expires.", "12 rows, maximum multiplier 2, stable repeated summary; later streak zero and earned badge retained.")
    backend("R07", 5, "ThirdChangeLearningTest.php", "test_rounded_scores_and_unreviewed_oral_results_do_not_unlock_rewards", "39/49 correct (79.59%, displayed rounded 80) and unconfirmed oral reading.", "Neither grants an achievement reward.", "Eligible completed count remained zero.")
    backend("R08", 5, "ThirdChangeLearningTest.php", "test_student_identity_is_encrypted_and_public_views_use_the_id", "Synthetic named learner with learner number; raw DB field, own teacher and other-section teacher; student practice page.", "Encrypted legal name; public alias; legal name only for authorized school staff.", "Plaintext absent from raw encrypted field and practice page; own-section teacher resolved legal name, unrelated teacher received alias.")
    backend("R09", 5, "ClassificationReviewTest.php", "test_csv_evidence_uses_record_ids_and_escapes_spreadsheet_formulas", "Export review containing a formula-like reason.", "No learner/teacher email or model input_data; escape spreadsheet formula text.", "CSV used record IDs and escaped free-text formula; omitted tested email and input fields. Record IDs and review notes remain potentially identifying in real exports.")
    backend("R10", 5, "ClassificationReviewTest.php", "test_attempt_export_provides_counts_without_answer_text_or_names", "Export synthetic attempt with revision 42, two answers, one submitted result and repeated coin-award call.", "Count-only evidence, one result and reward, no answer text/names.", "Revision 42, answered count 2, result count 1 and reward count 1 passed; private answer/name assertions passed.")
    backend("R11", 5, "RequestThrottlingTest.php", "test_every_application_post_route_has_rate_limiting", "Enumerate registered application POST routes.", "Every POST route has write-throttle or explicit route throttle middleware.", "All checked routes passed the middleware assertion; more than 40 routes were checked.")
    backend("R12", 5, "RequestThrottlingTest.php", "test_write_limits_cannot_be_bypassed_by_changing_record_ids_and_expire", "Configured write limit 3/minute; vary record IDs; advance 61 seconds.", "Fourth write HTTP 429 with Retry-After; allow write after expiry.", "Expected 429 and subsequent expiry recovery passed.")
    backend("R13", 5, "RequestThrottlingTest.php", "test_students_sharing_one_ip_have_independent_limits", "Two synthetic signed-in users share an IP; first exceeds limit.", "Do not consume the second user's budget.", "First received 429 while second user's write succeeded.")
    backend("R14", 5, "RequestThrottlingTest.php", "test_autosaves_have_room_for_normal_activity_and_existing_stricter_limits_apply", "Configured autosave limit 5, strict/submission limit 2.", "Autosaves use their own allowance; stricter endpoint caps still apply.", "Autosave 6 and submission/strict request 3 returned 429 after allowed requests.")
    backend("R15", 5, "RequestThrottlingTest.php", "test_reset_requests_are_limited_by_normalized_email_even_when_ip_changes", "Repeat reset requests for differently cased same email from changing synthetic IPs.", "Account-level reset throttling independent of case/IP.", "Final request returned 429 with Retry-After; notification count stayed one.")
    backend("R16", 5, "RequestThrottlingTest.php", "test_login_has_an_account_limit_in_addition_to_failed_login_and_ip_limits", "Account login cap 2/minute; wrong login from changing synthetic IPs.", "Third attempt HTTP 429.", "Account-level login throttling passed.")

    detailed.append(dict(zip(HEADERS, [GROUPS[3], "F12: Open and render the downloaded PDF with Python network sockets disabled.", "All pages open/render with no network request.", f"{pdf['pages_opened_and_rendered']} pages rendered; {pdf['network_requests']} network requests; SHA-256 recorded.", pdf["status"], "F03-offline-verification.json; F03-offline-rendered-page1.png; browser-final/F03-numeracy-worksheet.pdf"])))
    detailed.append(dict(zip(HEADERS, [GROUPS[4], "R17: Python API TestClient: missing/wrong/valid service credentials; service versus administrator privileges; missing server configuration.", "Deny unauthorized calls before processing, fail closed on missing configuration, permit correct privilege pair.", "10 API contract tests passed, including 403 for missing/wrong keys, 503 for absent server configuration and separate administrator checks. No credential values included.", "Passed", "python-api-authentication.log; ai_pgaals_ml/tests/test_api_contract.py; ai_pgaals_ml/api/main.py"])))

    untested = [
        ("N01", 1, "Offline pen drawing, tab close and reconnect on physical touch devices.", "Unsynced strokes and active drawing position recover, if supported by that workflow.", "Not Tested: backend drawing serialization was tested; browser outage case used selected divisors, not pen strokes."),
        ("N02", 1, "Cold start without internet, different browser/device, cleared or blocked browser storage.", "Define and demonstrate any promised recovery behavior.", "Not Tested: only an already-loaded page, same browser profile and reconnect-before-reopen were exercised. No full offline guarantee."),
        ("N03", 2, "Actual deployed classifier agreement/disagreement frequency and real model output after corrected oral data.", "Use a versioned model and authorized de-identified observations.", "Not Tested: controlled model responses were used to test application decisions, not to measure model accuracy."),
        ("N04", 4, "Audible narration on the school's actual phones/PCs, voices and speakers.", "Readable speech, audible stop, correct language and understandable pace.", "Not Tested: speech API behavior was controlled in headless Chrome; no human listening trial or device voice validation."),
        ("N05", 4, "Real uninterrupted 20-minute session with pupil feedback.", "Reminder appears after the configured active-use interval and is understandable.", "Not Tested: timer logic passed with an accelerated browser clock; no pupil or physical-duration study."),
        ("N06", 4, "Password-reset email delivery through the school's production mail provider.", "Email arrives and the delivered link opens the correct HTTPS deployment.", "Not Tested: backend notification delivery was faked; no live mail provider was contacted."),
        ("N07", 4, "Comprehensive accessibility, every screen/control/color state, screen readers and actual mobile hardware.", "Complete applicable usability and accessibility review.", "Not Tested: selected practice controls/text and selected desktop/mobile pages were sampled; no full certification."),
        ("N08", 5, "Live-server deployment, distributed rate-limit behavior and production credential configuration.", "Correct release, shared cache and securely configured live services.", "Not Tested: this task used a dedicated local database, local PHP servers and API TestClient; no live records or deployment accessed."),
        ("N09", 5, "School consent, retention rules, legal/privacy compliance and research approvals.", "Document actual approvals, authorized processing and institutional procedures.", "Not Tested: code and synthetic tests cannot establish institutional or legal compliance."),
    ]
    for id_, group, input_, expected, actual in untested:
        detailed.append(dict(zip(HEADERS, [GROUPS[group - 1], id_ + ": " + input_, expected, actual, "Not Tested", "Scope limit; no test evidence exists. See RECOMMENDATIONS_TEST_REPORT.md."])))
    write_csv("recommendation-test-matrix.csv", detailed)

    # Each executed test gets its own row, including regressions outside this request.
    inventory = []
    for case in cases:
        path = relative(case.attrib["file"])
        name = case.attrib["name"]
        group = "General regression outside the specific recommendation cases"
        for words, candidate in [(["Interruption", "Progress"], GROUPS[0]), (["Classification", "PhilIri", "MLPrediction"], GROUPS[1]), (["LearningAlgorithms", "ThirdChange", "RemainingRecommendations"], GROUPS[2]), (["Enrollment", "Registration", "PasswordReset", "WorksheetReading"], GROUPS[3]), (["Reward", "Leaderboard", "Throttl", "Privacy"], GROUPS[4])]:
            if any(word in path for word in words):
                group = candidate
                break
        status = "Failed" if case.find("failure") is not None or case.find("error") is not None else "Not Tested" if case.find("skipped") is not None else "Passed"
        inventory.append(dict(zip(HEADERS, [group, name, "The named test's source assertions pass using isolated synthetic fixtures; see the source for exact inputs.", f"{case.attrib['assertions']} assertions; {case.attrib['time']} seconds.", status, f"backend-complete.xml; {path}:{case.attrib.get('line', '')}"])))
    js_files = list((ROOT / "tests/js").glob("*.test.mjs"))
    for name in js_names:
        sources = [relative(p) for p in js_files if name in p.read_text(encoding="utf-8-sig")]
        inventory.append(dict(zip(HEADERS, ["Client-side regression", name, "Named JavaScript test's source assertions pass.", "Node test runner reported passed.", "Passed", "javascript-final.log; " + ("; ".join(sources) or "tests/js/*.test.mjs")])))
    for name in py_names:
        inventory.append(dict(zip(HEADERS, [GROUPS[4], name, "Named Python API contract's source assertions pass with test credentials and fixtures.", "unittest reported ok.", "Passed", f"python-api-authentication.log; ai_pgaals_ml/tests/test_api_contract.py::{name}"])))
    inventory += detailed[:14]
    inventory += [r for r in detailed if r["Test case and input"].startswith("F12:")]
    assert len(inventory) == len(cases) + 85 + 10 + 14 + 1
    write_csv("all-executed-tests.csv", inventory)

    snapshots = read_json(OUT / "browser-final/before-after-snapshots.json")
    reward_headers = ["Stage", "Case", "Result records", "Worksheet records", "Assessment EXP", "Total EXP", "Coin transaction count", "Coins for this assessment", "Wallet balance", "Rank", "Achievement transaction count", "Achievement points"]
    rewards = []
    for row in snapshots:
        if row["case"] not in {"num_lost", "num_concurrent", "reward_retry"}:
            continue
        values = [row["label"], row["case"], row["result_rows"], row["worksheet_attempt_rows"], row["assessment_exp"], row["total_exp"], row["reward_rows"], row["reward_coins"], row["wallet"], row["rank"] if row["rank"] is not None else "Not ranked", row["achievement_rows"], row["achievement_points"]]
        rewards.append(dict(zip(reward_headers, values)))
    write_csv("retry-reward-before-after.csv", rewards, reward_headers)

    # Manifest the exact source tree tested; do not mistake the base commit for a clean checkout.
    source_files = {x["file"] for x in before["source_manifest"]}
    current_changes = [
        "resources/css/worksheets.css", "resources/views/student/assessment.blade.php", "resources/js/numeracy-games.js", "resources/js/worksheet-book.js",
        "app/Http/Controllers/WorksheetController.php", "tests/Feature/RemainingRecommendationsTest.php",
        "tests/Feature/WorksheetInterruptionTest.php", "tests/js/worksheet-book.test.mjs", "scripts/qa/remaining-recommendations-fixture.php",
        "tests/Browser/remaining-recommendations.cjs", "scripts/verify-classification-recovery.ps1", "scripts/qa/build_remaining_recommendations_report.py",
    ]
    source_files.update(current_changes)
    final_manifest = [{"file": p, "sha256": hashlib.sha256((ROOT / p).read_bytes()).hexdigest()} for p in sorted(source_files) if (ROOT / p).is_file()]
    old_hashes = {x["file"]: x["sha256"] for x in before["source_manifest"]}
    changed = [x["file"] for x in final_manifest if old_hashes.get(x["file"]) != x["sha256"]]
    provenance = {"source_commit": before["source_commit"], "branch": before["branch"], "testing_started_utc": before["testing_started_utc"], "report_created_utc": datetime.now(timezone.utc).isoformat(), "environment": before["environment"], "working_tree_not_committed": True, "files_changed_since_start_manifest": changed, "source_manifest": final_manifest, "no_real_learner_data_used": True, "deployment_performed": False}
    (OUT / "source-provenance-after.json").write_text(json.dumps(provenance, indent=2), encoding="utf-8")

    summary = {"laravel_final_tests": len(cases), "laravel_final_assertions": int(suite.attrib["assertions"]), "laravel_failures": 0, "javascript_tests": 85, "python_api_contract_tests": 10, "extended_browser_cases": 14, "offline_pdf_checks": 1, "individual_executed_test_rows": len(inventory), "curated_recommendation_rows": len(detailed), "curated_passed_rows": sum(x["Status"] == "Passed" for x in detailed), "curated_not_tested_rows": len(untested), "curated_failed_rows_after_fixes": 0, "all_results_are_local_synthetic_tests": True}
    (OUT / "test-summary.json").write_text(json.dumps(summary, indent=2), encoding="utf-8")

    manuscript = f"""# Manuscript-ready text: controlled local system verification

These paragraphs describe only the tests recorded in this evidence package. They do not replace the study's actual participant data, model evaluation results or school approvals.

## Chapter III: implementation and verification procedure

On 21 December 2026, AI-PGAALS was tested in a local Windows environment using PHP 8.3.38, MySQL 8.0.30 and automated Chrome sessions. The source base was commit {before['source_commit'][:12]}, with the tested working-tree revisions identified by SHA-256 manifests. Dedicated synthetic accounts and a newly initialized, loopback-only test database were used. Existing learner records and uploaded learner exports were not used in these tests. Controlled ML responses tested agreement, disagreement and service-unavailable behavior; they did not measure classifier accuracy.

## Chapter IV: interruption, retry and rewards

After a correct answer to the first adaptive literacy question, the third bank question was saved with a 60-second deadline. The test waited 18 seconds before reopening; including reload overhead, approximately 20 seconds elapsed. The corrected application restored the third question, retained the first answer and original deadline, and displayed 40 seconds remaining. In the numeracy interruption test, two selected divisors and the original deadline were recovered after an offline tab close and reconnection in the same browser profile.

For a numeracy submission whose confirmation was deliberately discarded after the server committed it, retrying retained one worksheet, one result and one coin transaction. Assessment EXP remained 1,750 and the wallet remained 35 coins. These values, the recorded rank and the earned badge state remained unchanged after refresh and sign-out/sign-in. Two simultaneous numeracy requests through independent local PHP servers also produced one result and one coin credit. A separate six-answer literacy submission produced 300 assessment EXP and 35 coins once; repeating its request and signing in again did not duplicate them. Achievement points were checked separately from assessment EXP and wallet coins.

## Chapter IV: classification and teacher review

Controlled agreement and disagreement cases were tested for literacy and numeracy. The application displayed the official formula-based result separately from the ML prediction, and teacher review retained the official result. Oral-reading corrections updated the stored classification and review history. When the ML service was deliberately unavailable, the corrected official result remained available and the earlier prediction was marked outdated. The tests did not establish the accuracy of the deployed classifier. Already-reviewed numeracy worksheets could not be regraded through the tested route; the interface was corrected to state that the saved score was unchanged.

## Chapter IV: adaptive practice, mastery and student support

Both practice subjects produced SM-2 intervals of 1, 6 and 15 days after successive correct answers, followed by a one-day interval after an incorrect answer. In synthetic connected response sets, calibration remained insufficient at 19 learners and 95 responses and was marked locally estimated at 20 learners and 100 responses across five items. These results verify the configured software conditions and do not establish population-level psychometric validity. Prerequisite access was blocked at 79% and when only four items were available, and unlocked at 80% on five items. Circular prerequisites were rejected. Practice responses remained separate from graded assessment records and did not generate assessment EXP or coin credits in the tested flows.

Teacher dashboard access, roster-matching registration, pending approval, duplicate-number rejection, password-reset application logic, POST route throttling and Python API credential checks passed their recorded tests. Narration start/stop and missing-voice behavior were verified with controlled browser speech interfaces. A downloaded numeracy PDF was opened and all three pages rendered using a local PDF engine with network sockets disabled. The 20-minute reminder passed an accelerated active-use clock test. A low-contrast worksheet teacher label was corrected with an opaque panel; the label and name reached 15.44:1 across three themes at desktop and mobile widths. Sampled desktop and mobile screens showed no horizontal page overflow; the sampled practice text had a contrast ratio of 15.53:1, and the sampled primary controls were 48 CSS pixels high.

## Chapter IV: test scope statement

The final Laravel run passed {len(cases)} automated tests with {suite.attrib['assertions']} assertions. Separate runs passed 85 JavaScript tests, 10 Python API contract tests and 14 extended browser scenarios across two runs. A separate offline PDF check also passed. These counts describe software checks at different levels and are not participant sample sizes, classifier accuracy, formal school validation or evidence of learning gains.

## Chapter V: limitations and follow-up

Offline recovery was verified only for an already-loaded page, the same browser profile and reconnection before reopening. Recovery after cleared storage, on another device or during an offline application cold start was not verified. Offline pen-drawing recovery on physical touch devices, audible narration on school devices, real SMTP delivery, production deployment, comprehensive accessibility and pupil acceptance testing remain unverified. Learner numbers and internal record IDs are still linkable identifiers; institutional privacy compliance cannot be inferred from pseudonymous display labels or synthetic tests. School-approved curriculum mapping, consent, research approvals and measured learner outcomes require separate research evidence.
"""
    (OUT / "MANUSCRIPT_READY_TEXT.md").write_text(manuscript, encoding="utf-8")

    report = ["# AI-PGAALS remaining recommendations: local verification report", "", "Four product defects were reproduced and fixed. The requested controlled tests listed as Passed below passed on the revised working tree. Unperformed checks are explicitly marked Not Tested; no deployment or real-learner study was performed.", "", "## 1. Provenance, environment and safety", "", table(["Field", "Recorded value"], [
        ["Testing date", "21 December 2026; Asia/Shanghai (UTC+8); timestamps in saved snapshots are UTC."],
        ["Base source commit", before["source_commit"]], ["Branch", before["branch"]],
        ["Exact tested revision", "Uncommitted working tree, including earlier classification/recovery revisions; before/after SHA-256 manifests identify files. The commit alone does not identify the final tested source."],
        ["Application", "Windows, PHP 8.3.38, Laravel test runner; Node 24.12.0, Vite 8.4.4; Python 3.12; headless installed Chrome via Playwright."],
        ["Database", "New disposable MySQL 8.0.30 data directory, bound to 127.0.0.1:33307; pgaals_testing and uniquely named evidence-only testing databases. Existing Laragon database/data directory not used."],
        ["Local servers", "Independent PHP servers on 8097/8098 sharing the synthetic database; controlled ML fixture on 8099."],
        ["Accounts and data", "Only generated fixture/factory accounts and sample answers. No live access, real learner export import, modification or deletion. Test-only browser databases cleaned after each run."],
        ["Model testing boundary", "Controlled ML responses for workflow testing; actual Python API authentication through TestClient. No retraining, model-accuracy study or live model observation."],
        ["Environment boundary", "Tests use array cache/session and fake notification delivery where configured. Production shared-cache behavior, SMTP and deployment are not verified."],
    ]), "", "Credentials and private fixture runtime files are excluded from this report and evidence package. Synthetic record numbers in evidence refer only to disposable test accounts. environment-cleanup.json records shutdown of the owned disposable database and fixture-process cleanup.", "", "## 2. Executed test runs", "", table(["Run", "Actual outcome", "Evidence"], [
        ["Initial Laravel baseline", "525 passed; 13,940 assertions", "backend-before.xml / backend-before.log"],
        ["Final Laravel regression", f"{len(cases)} passed; {suite.attrib['assertions']} assertions; 0 failures/errors/skips", "backend-complete.xml / backend-complete.log"],
        ["JavaScript", "85 passed; 0 failed", "javascript-final.log"], ["Python API contracts", "10 passed", "python-api-authentication.log"],
        ["Extended browser scenarios", "13 core cases passed, followed by one six-combination theme/viewport case; no recorded page JS errors", "browser-final/browser-results.csv / .json; browser-contrast-final/browser-results.csv / .json"],
        ["Downloaded PDF offline render", "3 pages opened/rendered; 0 network requests", "F03-offline-verification.json / F03-offline-rendered-page1.png"],
        ["Production asset build", "npm run build completed; existing font-resolution and large-chunk warnings retained in the log", "frontend-build-final.log (latest); frontend-build.log (prior)"],
    ]), "", f"These runs overlap in purpose and include general regressions. Do not add before/after runs to inflate a test total or treat the results as an educational validation percentage. all-executed-tests.csv contains {len(inventory)} individual executed rows across the final test layers; recommendation-test-matrix.csv supplies the detailed recommendation inputs/results plus explicit untested work.", "", "## 3. Reproduced defects and focused fixes", "", table(["Defect / cause", "Before fix", "Focused change", "Verified after fix"], [
        ["Adaptive literacy resume chose the first unanswered bank position instead of the saved active adaptive item.", "Q3 was saved, but reopening showed Q2 with 59 seconds and a different deadline.", "Restore the unanswered active item identified by the saved question_timer_index before restarting its saved timer.", "Q3 restored; Q1 answer A retained; same deadline; 40 seconds remaining after 18-second wait plus reload overhead."],
        ["Numeracy treated a partial selected response as a checked/completed item.", "Stored selections survived but reopening skipped the unfinished divisor item.", "Persist and validate game_cursor (page, key, checked); restore pending position and retain its timer alongside selected responses; ignore stale state.", "Same unchecked item restored with both selected divisors and original deadline after offline close/reconnect."],
        ["Already-reviewed numeracy grade request was intentionally ignored, but the controller reported that the new score was saved.", "Regression reproduced a misleading success message for attempted regrade 4/5 to 5/5.", "Keep existing no-regrade policy; report that the worksheet is already graded and its saved score was not changed.", "4/5 and Proficient retained; one result/reward; wallet unchanged; accurate feedback."],
        ["Numeracy teacher label/name inherited dark text directly over themed image backgrounds.", "Space-theme fallback contrast was 2.79:1 for the label and 1.49:1 for the name; the image had no opaque text panel. Exact image-pixel contrast varies.", "Use an opaque navy label panel with pale text so image/theme changes cannot reduce its text contrast.", "F07 passed all space/meadow/crystal x 1366/375 combinations, with 15.44:1 text contrast and no page overflow."],
    ]), "", "Original defect evidence: browser-before-product-fix/I01-measurements.json; browser-after/browser-results.csv (I02); regrading-before.log. Contrast evidence: browser-contrast-before/F07-ui-measurements.json (failed) and browser-contrast-final/F07-ui-measurements.json (passed). The final contrast-only CSS change followed the 535-test backend and 13-case core-browser runs; it was rebuilt and verified separately in F07, without rerunning unrelated backend tests. Earlier browser-before and browser-before-confirmed runs failed because the fixture used guarded mass assignment and did not freeze the intended bank. That fixture was corrected with forceFill; those runs are not valid product-defect observations. Other intermediate failures came from harness assumptions about profile text (Top Rank versus Flaming), local port differences in otherwise identical URLs, and MySQL JSON object-key order. These were test corrections, not extra product fixes. All intermediate logs were retained.", "", "## 4. Recommendation test matrix", "", "Passed means the stated, bounded test was executed. It does not certify every device, the deployed service or the entire feature. Paths under browser-final and log/XML filenames are relative to this report directory; app/, resources/, scripts/, tests/ and ai_pgaals_ml/ paths are relative to the project root."]
    for group in GROUPS:
        report += ["", "### " + group, "", table(HEADERS, [[r[h] for h in HEADERS] for r in detailed if r["Recommendation"] == group])]
    report += ["", "## 5. Retry and reward values", "", "The following are actual database/application snapshots for one dedicated reward-test account. Result, worksheet, assessment EXP and coin-transaction columns apply to the indicated assessment. Total EXP, wallet, rank and achievement columns are account-wide. Thus later cases intentionally begin with rewards from preceding sample assessments. Not ranked is not rank zero.", "", table(reward_headers, [[r[h] for h in reward_headers] for r in rewards]), "", "The badge comparison CSV/JSON and profile images distinguish rank tiers from learning milestones. In I03 the first-successful-assessment milestone appeared after the actual learning page computed achievement rewards and remained unlocked after sign-in. That page added one 10-point achievement entry; it did not issue another assessment result or coin credit. The numeracy/literacy reward-page snapshots likewise add the appropriate distinct-assessment achievement once. Assessment EXP, achievement points and spendable wallet coins are separate quantities.", "", "Source: retry-reward-before-after.csv and browser-final/before-after-snapshots.json. Browser I03 also saves I03-badge-comparison.json. Browser I05 verifies unchanged earned badge text after repeat/refresh/login; the backend milestone test separately checks all four milestone thresholds.", "", "## 6. Classification resolution and correction limits", "", "The official result remains formula based: oral reading uses WRP from confirmed word errors, silent reading uses the applicable question/comprehension scoring, and numeracy uses the project's score bands. The ML prediction is supplementary. Agreement does not overwrite the official result; disagreement remains visible and can be reviewed by the owner teacher with a reason. A review records the retained official result; it is not an arbitrary level override.", "", "Oral correction changes word-count/miscue evidence with a reason and classification revision; it preserves an audit and invalidates stale predictions. ML unavailability does not prevent saving the corrected official result. Refreshing prediction can still produce disagreement. The tested reviewed-numeracy route does not support a second grade, general score correction or retroactive regrading. A broader correction/reward-reconciliation design would require a separate change, not an unsupported manuscript claim.", "", "## 7. Practice, calibration and offline limits", "", "Rasch practice uses P(correct)=1/(1+exp(-(theta-b))) with bounded local estimates; SM-2 schedules review intervals. These operate alongside the existing proficiency classifier and recommendation system. The tested calibration configuration requires at least 20 learners, five usable connected items and ten responses per item with mixed outcomes. Repeated person-item observations are deduplicated to the latest response. Passing these configured checks is not evidence of fit, reliability, item invariance or population calibration.", "", "Mastery prerequisites require the actual, unrounded 80% on at least five distinct items. Practice items and schedules are stored separately from graded assessment submissions. The tests verified no assessment EXP or coin issuance from the tested practice answers; practice can contribute its own explorer milestone.", "", "Offline behavior verified here was local-browser recovery: an already-loaded numeracy page was disconnected, edited, closed, then reopened after reconnection in the same browser profile. A surviving local backup was synchronized; no result was created before submission. Server-saved answers/drawings were round-trip tested separately. The application was not verified as an installable fully offline assessment system. Browser storage deletion, a different device/profile, blocked storage, an offline cold start, and physical-device offline drawings remain outside the tested guarantee. Saved question/game deadlines continued to use elapsed wall time; closing a page did not grant a fresh timer. This is not a claim of resistance to a deliberately altered device clock.", "", "## 8. Identity and export inspection", "", table(["Location", "Verified behavior / source", "Remaining boundary"], [
        ["Student accounts/public practice", "StudentPrivacy creates Learner + learner-number aliases for linked identities; legal_name is encrypted in student_identities. Synthetic raw-storage/public-page tests passed.", "Learner numbers and aliases are linkable personal identifiers. Historical live account migration was not examined."],
        ["Profile account details", "resources/views/profile/edit.blade.php explicitly displays the account's Student ID or an unlinked-account message.", "Account owner can see their own number; not an anonymity guarantee."],
        ["School roster and teacher views", "StudentPrivacy::schoolName allows approved admin or same-section approved teacher to resolve legal names; roster is section scoped. Synthetic authorization tests passed.", "Authorized school staff can still see full legal names and learner numbers; handle exports accordingly."],
        ["Review evidence CSV", "Owner-teacher-only export contains internal student/reviewer record IDs, official/predicted labels, revisions and reason; tested emails/model inputs omitted and spreadsheet-like text escaped.", "Internal IDs and reviewer free text may identify real people. Redact/recode and inspect notes before manuscript sharing."],
        ["Attempt evidence CSV", "Owner-teacher export exposes counts, timing, internal record IDs and reward totals, not answer text/names in the tested case.", "Pseudonymous internal IDs and small groups can still be identifying."],
    ]), "", "This is implementation inspection and synthetic verification, not a legal/privacy-compliance determination. The evidence package contains disposable sample records only.", "", "## 9. Implemented, fixed, failed and untested", "", "Implemented and exercised: saved-progress recovery; retry/concurrency safeguards; distinct reward accounting; separate official/ML classifications and owner-teacher review; corrected oral evidence/history/outdated status; Rasch practice and SM-2; mastery/prerequisite gates; teacher learning dashboard; narration controls/fallback; authorized PDF download; timed break reminder; matching-roster registration and approval; reset-flow logic; common-set leaderboard; milestone/streak rules; POST throttling; Python API credential separation.", "", "Fixed in this task: the four product defects in Section 3. Verification and evidence tooling were added without changing the original learner datasets or classification evaluation metrics.", "", "Failed before correction: adaptive active-item restoration; unfinished numeracy cursor restoration; truthful ignored-regrade feedback. Their focused regressions and final suites passed. There are no remaining failed assertions in the final executed runs. This statement does not treat Not Tested work as passed or imply all possible system bugs are absent.", "", "Untested: N01–N09 in the matrix, including real-device offline drawing/audio, cold offline startup/cleared storage, real model output quality, actual SMTP delivery, production deployment/shared cache, comprehensive accessibility and institutional/privacy validation. Numeracy regrading remains an explicit unsupported capability rather than a promised passing feature.", "", "## 10. Files changed in this task", "", table(["File", "Purpose"], [
        ["resources/views/student/assessment.blade.php", "Restore saved active adaptive item."], ["resources/css/worksheets.css", "Opaque high-contrast teacher-label panel across worksheet themes."], ["resources/js/numeracy-games.js", "Remember and resume unchecked game position with its deadline."], ["resources/js/worksheet-book.js", "Restore well-formed game cursor from a worksheet backup."], ["app/Http/Controllers/WorksheetController.php", "Validate/persist cursor; truthful already-graded message."],
        ["tests/Feature/RemainingRecommendationsTest.php", "Both-subject SM-2/calibration/mastery boundaries, no regrade/reward duplication, explicit milestone thresholds."], ["tests/Feature/WorksheetInterruptionTest.php", "Pending cursor/timer/stale revision and invalid item regression cases."], ["tests/js/worksheet-book.test.mjs", "Valid and malformed cursor restore cases."],
        ["scripts/qa/remaining-recommendations-fixture.php", "Dedicated synthetic fixture and read-only aggregate snapshots."], ["tests/Browser/remaining-recommendations.cjs", "14 extended browser scenarios across two runs, screenshots/CSV/state evidence."], ["scripts/verify-classification-recovery.ps1", "Optional fixture/browser/output selection; controlled process cleanup."], ["scripts/qa/build_remaining_recommendations_report.py", "Build report, individual test inventory and manifests from saved safe evidence."],
    ]), "", "Other pre-existing working-tree changes were preserved. source-provenance-before.json and source-provenance-after.json distinguish the tested source from the base commit. No commit, push, merge or deployment was performed in this task.", "", "## 11. Commands used", "", "Run only against the disposable test instance, not the live database. The fixture scripts enforce testing-only database names and the browser fixture enforces port 33307. The PHP path below is this workspace's PHP 8.3.38 executable; the default global PHP was not used. Commands are shown without credentials.", "", "```powershell", "# Provenance", "git rev-parse HEAD", "git status --short", "# Create a new loopback-only MySQL instance and pgaals_testing (private, synthetic only)", "powershell -ExecutionPolicy Bypass -File storage/app/start_recommendation_test_mysql.ps1", "$qaPhp = 'C:/laragon/www/AI-PGAALS/storage/app/deployment-tools/php-8.3.38/php.exe'", "$qaPython = 'C:/Users/Miles/AppData/Local/Programs/Python/Python312/python.exe'", "$qaOut = 'C:/laragon/www/AI-PGAALS/shareable/remaining-recommendations-evidence/20261221-062400'", "$env:DB_PORT = '33307'", "# Baseline used backend-before.xml; final verification:", '& $qaPhp artisan test --no-ansi --fail-on-warning --log-junit="$qaOut/backend-complete.xml"', "# Focused checks also saved backend-additional.xml, backend-milestones.xml and regrading-before.log", "& $qaPython -m unittest discover -s ai_pgaals_ml/tests -p test_api_contract.py -v", "node --test tests/js/*.test.mjs", "npm run build", "# PGAALS_PLAYWRIGHT_PATH was set to the already-installed local Playwright package.", "# Initial targeted reproduction used PGAALS_CASE_FILTER=I01; final run removed that filter.", 'powershell -ExecutionPolicy Bypass -File scripts/verify-classification-recovery.ps1 -Php $qaPhp -Python $qaPython -FixtureScript scripts/qa/remaining-recommendations-fixture.php -BrowserScript tests/Browser/remaining-recommendations.cjs -OutputDirectory "$qaOut/browser-final"', "# Offline PDF: local PDF engine rendered all pages with network sockets disabled.", "# Recorded command method/result: F03-offline-verification.json; PDF hash retained.", "# Additional contrast reproduction and post-fix check (same runner/fixture):", "$env:PGAALS_CASE_FILTER = 'F07'", 'powershell -ExecutionPolicy Bypass -File scripts/verify-classification-recovery.ps1 -Php $qaPhp -Python $qaPython -FixtureScript scripts/qa/remaining-recommendations-fixture.php -BrowserScript tests/Browser/remaining-recommendations.cjs -OutputDirectory "$qaOut/browser-contrast-final"', "Remove-Item Env:PGAALS_CASE_FILTER", "& $qaPython scripts/qa/build_remaining_recommendations_report.py", "git diff --check", "```", "", "Intermediate runs were intentionally retained, including backend-final.xml (an array-key-order assertion failure), backend-confirmed.xml (534 passing tests before the added milestone test), and regrading-before.log (expected product regression before the message fix). Only backend-complete.xml is the final full Laravel result.", "", "## 12. Evidence placement in the manuscript", "", table(["Evidence", "Suggested manuscript location", "How to describe it"], [
        ["recommendation-test-matrix.csv and this report Sections 3–4", "Chapter IV, system/functional testing results", "Use the actual inputs/statuses; distinguish controlled synthetic tests from participant validation."],
        ["retry-reward-before-after.csv; I01 screenshots/measurement; I02 image; I03–I05 profiles", "Chapter IV interruption/retry findings; full table in testing-evidence appendix", "Show one saved result and one applicable reward, elapsed timer and unchanged post-login totals."],
        ["C01-*.csv/.png; C02-*.csv/.png", "Chapter III conflict resolution workflow; Chapter IV review/correction results; appendix audit examples", "Official formulas prevail; supplementary ML may disagree or be outdated; use only the supplied synthetic records."],
        ["P01–P10 and source tests", "Chapter III practice/mastery implementation; Chapter IV boundary test table", "Describe functional parameter/gate checks. Do not label synthetic calibration as formal psychometric validation."],
        ["F01/F02/F04/F05/F06 images and F05 measurements", "Chapter IV interface/support tests; appendix sample screens", "Identify sampled widths, controlled speech API and accelerated clock."],
        ["F03 PDF and offline rendered image/JSON", "Appendix sample input/output or offline worksheet example; Chapter IV PDF-download test", "Three pages rendered without network; does not mean full application offline support."],
        ["backend-complete.xml/log; javascript-final.log; Python log; all-executed-tests.csv", "Testing-evidence appendix; Chapter IV summary counts", "Final run counts only; no summing overlapping reruns, no classifier-accuracy inference."],
        ["Source manifests, code/test paths and command list", "Appendix relevant source code / reproducibility record", "Include base commit plus working-tree hashes, not an unsupported clean-commit claim."],
        ["N01–N09 and Section 13", "Chapter V limitations/future work; actual ethics/curriculum approval appendices when obtained", "Mark unavailable evidence explicitly; obtain researcher/school records."],
    ]), "", "MANUSCRIPT_READY_TEXT.md contains copy-ready paragraphs based on these actual results. This task produced a separate report; it did not rewrite an existing manuscript or alter previous figures/tables.", "", "## 13. Information still required from researchers or the school", "", "- Actual school-approved competency mapping, item/content review and any written endorsement. Passing a graph/threshold test does not validate curriculum alignment.", "- Actual parental consent, pupil assent, school authorization, retention/access policy and applicable research/ethics approvals. Do not infer these from source code.", "- Real teacher/pupil acceptance results and supervised accessibility/audio/device observations; record device, browser, voice/language and network conditions.", "- Any paired pre/post learning study, educational effect-size/significance analysis or formal psychometric fit/reliability evidence. None was generated from these synthetic tests.", "- Authorized production deployment confirmation, actual shared-cache/mail configuration verification and release logs, followed by synthetic staging checks. Do not provide production credentials in the manuscript.", "- A separate specification if corrected numeracy grading or retrospective reward reconciliation is required. The existing reviewed-worksheet route intentionally keeps its first grade.", "", "## 14. Sampled contrast criterion", "", "The sampled normal-text test used a 4.5:1 minimum from [W3C's contrast explanation](https://www.w3.org/WAI/WCAG22/Understanding/contrast-minimum.html), accessed 21 December 2026. The measured sample was 15.529:1. This reference does not turn the sampled check into full WCAG conformance. The 48-pixel primary-control target was a project UI recommendation, not attributed to that contrast criterion."]
    (OUT / "RECOMMENDATIONS_TEST_REPORT.md").write_text("\n".join(report) + "\n", encoding="utf-8")

    # A standalone Word copy, without modifying any manuscript document.
    sys.path.insert(0, str(ROOT / "storage/app/manuscript-document-libs"))
    from docx import Document
    from docx.shared import Inches, Pt, RGBColor
    from docx.oxml import OxmlElement
    from docx.oxml.ns import qn
    from docx.enum.section import WD_ORIENT
    doc = Document()
    section = doc.sections[0]
    section.orientation = WD_ORIENT.LANDSCAPE
    section.page_width, section.page_height = Inches(11.7), Inches(8.3)
    section.top_margin = section.bottom_margin = Inches(.5)
    section.left_margin = section.right_margin = Inches(.5)
    normal = doc.styles["Normal"]
    normal.font.name = "Calibri"
    normal.font.size = Pt(10)
    normal.paragraph_format.space_after = Pt(6)
    doc.core_properties.title = "AI-PGAALS remaining recommendations: controlled local verification"
    doc.core_properties.author = "AI-PGAALS documentation"
    lines = (OUT / "RECOMMENDATIONS_TEST_REPORT.md").read_text(encoding="utf-8").splitlines()
    in_code = False
    i = 0
    while i < len(lines):
        line = lines[i]
        if line.startswith("```"):
            in_code = not in_code
        elif in_code:
            run = doc.add_paragraph().add_run(line)
            run.font.name, run.font.size = "Consolas", Pt(8)
        elif line.startswith("| "):
            block = []
            while i < len(lines) and lines[i].startswith("| "):
                block.append([x.strip() for x in lines[i].strip().strip("|").split("|")])
                i += 1
            grid = doc.add_table(rows=1, cols=len(block[0]))
            grid.style = "Table Grid"
            if len(block[0]) == 6:
                widths = [.8, 2.05, 1.75, 2.65, .55, 2.9]
            elif len(block[0]) == 12:
                widths = [1.5, .65] + [.85] * 10
            else:
                widths = [10.7 / len(block[0])] * len(block[0])
            for c, text in zip(grid.rows[0].cells, block[0]):
                c.text = text
            repeat = OxmlElement("w:tblHeader")
            grid.rows[0]._tr.get_or_add_trPr().append(repeat)
            for row in block[2:]:
                for c, text in zip(grid.add_row().cells, row):
                    c.text = text
            grid.autofit = False
            for n, col in enumerate(grid.columns):
                col.width = Inches(widths[n])
            for n, row in enumerate(grid.rows):
                for col_num, c in enumerate(row.cells):
                    c.width = Inches(widths[col_num])
                    for p in c.paragraphs:
                        p.paragraph_format.space_after = Pt(3)
                        for run in p.runs:
                            run.font.size = Pt(8 if len(block[0]) >= 6 else 9)
                            if n == 0:
                                run.bold = True
                                run.font.color.rgb = RGBColor.from_string("FFFFFF")
                    if n == 0:
                        shade = OxmlElement("w:shd")
                        shade.set(qn("w:fill"), "17365D")
                        c._tc.get_or_add_tcPr().append(shade)
                    elif "Not Tested" in c.text:
                        shade = OxmlElement("w:shd")
                        shade.set(qn("w:fill"), "FFF2CC")
                        c._tc.get_or_add_tcPr().append(shade)
            doc.add_paragraph()
            continue
        elif line.startswith("#"):
            level = len(line) - len(line.lstrip("#"))
            doc.add_heading(line[level:].strip(), min(level - 1, 3))
        elif line.startswith("- "):
            doc.add_paragraph(line[2:], style="List Bullet")
        elif line.strip():
            # Convert Markdown link text into readable title + URL for Word.
            doc.add_paragraph(re.sub(r"\[([^]]+)\]\(([^)]+)\)", r"\1 (\2)", line))
        i += 1
    doc.add_page_break()
    for line in manuscript.splitlines():
        if line.startswith("#"):
            level = len(line) - len(line.lstrip("#"))
            doc.add_heading(line[level:].strip(), min(level - 1, 3))
        elif line.strip():
            doc.add_paragraph(line)
    doc.save(OUT / "AI_PGAALS_Remaining_Recommendations_Test_Report.docx")
    print(json.dumps(summary, indent=2))


if __name__ == "__main__":
    main()
