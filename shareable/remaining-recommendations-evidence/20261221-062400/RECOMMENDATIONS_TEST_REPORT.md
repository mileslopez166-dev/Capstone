# AI-PGAALS remaining recommendations: local verification report

Four product defects were reproduced and fixed. The requested controlled tests listed as Passed below passed on the revised working tree. Unperformed checks are explicitly marked Not Tested; no deployment or real-learner study was performed.

## 1. Provenance, environment and safety

| Field | Recorded value |
| --- | --- |
| Testing date | 21 December 2026; Asia/Shanghai (UTC+8); timestamps in saved snapshots are UTC. |
| Base source commit | a5a92cfe029f9edb9ed1002162372e1bcc02fd80 |
| Branch | codex/classification-review-interruption-evidence |
| Exact tested revision | Uncommitted working tree, including earlier classification/recovery revisions; before/after SHA-256 manifests identify files. The commit alone does not identify the final tested source. |
| Application | Windows, PHP 8.3.38, Laravel test runner; Node 24.12.0, Vite 8.4.4; Python 3.12; headless installed Chrome via Playwright. |
| Database | New disposable MySQL 8.0.30 data directory, bound to 127.0.0.1:33307; pgaals_testing and uniquely named evidence-only testing databases. Existing Laragon database/data directory not used. |
| Local servers | Independent PHP servers on 8097/8098 sharing the synthetic database; controlled ML fixture on 8099. |
| Accounts and data | Only generated fixture/factory accounts and sample answers. No live access, real learner export import, modification or deletion. Test-only browser databases cleaned after each run. |
| Model testing boundary | Controlled ML responses for workflow testing; actual Python API authentication through TestClient. No retraining, model-accuracy study or live model observation. |
| Environment boundary | Tests use array cache/session and fake notification delivery where configured. Production shared-cache behavior, SMTP and deployment are not verified. |

Credentials and private fixture runtime files are excluded from this report and evidence package. Synthetic record numbers in evidence refer only to disposable test accounts. environment-cleanup.json records shutdown of the owned disposable database and fixture-process cleanup.

## 2. Executed test runs

| Run | Actual outcome | Evidence |
| --- | --- | --- |
| Initial Laravel baseline | 525 passed; 13,940 assertions | backend-before.xml / backend-before.log |
| Final Laravel regression | 535 passed; 14075 assertions; 0 failures/errors/skips | backend-complete.xml / backend-complete.log |
| JavaScript | 85 passed; 0 failed | javascript-final.log |
| Python API contracts | 10 passed | python-api-authentication.log |
| Extended browser scenarios | 13 core cases passed, followed by one six-combination theme/viewport case; no recorded page JS errors | browser-final/browser-results.csv / .json; browser-contrast-final/browser-results.csv / .json |
| Downloaded PDF offline render | 3 pages opened/rendered; 0 network requests | F03-offline-verification.json / F03-offline-rendered-page1.png |
| Production asset build | npm run build completed; existing font-resolution and large-chunk warnings retained in the log | frontend-build-final.log (latest); frontend-build.log (prior) |

These runs overlap in purpose and include general regressions. Do not add before/after runs to inflate a test total or treat the results as an educational validation percentage. all-executed-tests.csv contains 645 individual executed rows across the final test layers; recommendation-test-matrix.csv supplies the detailed recommendation inputs/results plus explicit untested work.

## 3. Reproduced defects and focused fixes

| Defect / cause | Before fix | Focused change | Verified after fix |
| --- | --- | --- | --- |
| Adaptive literacy resume chose the first unanswered bank position instead of the saved active adaptive item. | Q3 was saved, but reopening showed Q2 with 59 seconds and a different deadline. | Restore the unanswered active item identified by the saved question_timer_index before restarting its saved timer. | Q3 restored; Q1 answer A retained; same deadline; 40 seconds remaining after 18-second wait plus reload overhead. |
| Numeracy treated a partial selected response as a checked/completed item. | Stored selections survived but reopening skipped the unfinished divisor item. | Persist and validate game_cursor (page, key, checked); restore pending position and retain its timer alongside selected responses; ignore stale state. | Same unchecked item restored with both selected divisors and original deadline after offline close/reconnect. |
| Already-reviewed numeracy grade request was intentionally ignored, but the controller reported that the new score was saved. | Regression reproduced a misleading success message for attempted regrade 4/5 to 5/5. | Keep existing no-regrade policy; report that the worksheet is already graded and its saved score was not changed. | 4/5 and Proficient retained; one result/reward; wallet unchanged; accurate feedback. |
| Numeracy teacher label/name inherited dark text directly over themed image backgrounds. | Space-theme fallback contrast was 2.79:1 for the label and 1.49:1 for the name; the image had no opaque text panel. Exact image-pixel contrast varies. | Use an opaque navy label panel with pale text so image/theme changes cannot reduce its text contrast. | F07 passed all space/meadow/crystal x 1366/375 combinations, with 15.44:1 text contrast and no page overflow. |

Original defect evidence: browser-before-product-fix/I01-measurements.json; browser-after/browser-results.csv (I02); regrading-before.log. Contrast evidence: browser-contrast-before/F07-ui-measurements.json (failed) and browser-contrast-final/F07-ui-measurements.json (passed). The final contrast-only CSS change followed the 535-test backend and 13-case core-browser runs; it was rebuilt and verified separately in F07, without rerunning unrelated backend tests. Earlier browser-before and browser-before-confirmed runs failed because the fixture used guarded mass assignment and did not freeze the intended bank. That fixture was corrected with forceFill; those runs are not valid product-defect observations. Other intermediate failures came from harness assumptions about profile text (Top Rank versus Flaming), local port differences in otherwise identical URLs, and MySQL JSON object-key order. These were test corrections, not extra product fixes. All intermediate logs were retained.

## 4. Recommendation test matrix

Passed means the stated, bounded test was executed. It does not certify every device, the deployed service or the entire feature. Paths under browser-final and log/XML filenames are relative to this report directory; app/, resources/, scripts/, tests/ and ai_pgaals_ml/ paths are relative to the project root.

### Assessment interruption and retry

| Recommendation | Test case and input | Expected result | Actual result | Status | Evidence and file path |
| --- | --- | --- | --- | --- | --- |
| Assessment interruption and retry | I01: Answer Q1 correctly; save active bank item Q3 with 60-second deadline; close and reopen after 18 seconds | Restore Q3 and its original deadline, with approximately 42 seconds remaining; Q1 answer retained | {"active_question":"QA Q3 challenging","remaining_seconds":40,"closed_duration_seconds":20,"deadline_unchanged":true,"answer1":"A"} | Passed | browser-final/I01-measurements.json; browser-final/I01-before-close-Q3.png; browser-final/I01-after-reopen.png; tests/Browser/remaining-recommendations.cjs |
| Assessment interruption and retry | I02: Numeracy: select an option online, another offline; close, reconnect and reopen in the same browser | Both selections and the original item deadline restored to the same attempt | Two selected divisors restored and synchronized; one attempt, no result, original deadline unchanged. Recovery required the same browser and reconnection. | Passed | browser-final/I02-numeracy-offline-restored.png; browser-final/before-after-snapshots.json; tests/Browser/remaining-recommendations.cjs |
| Assessment interruption and retry | I03: Numeracy: discard confirmation after server commit; retry; refresh; sign out and sign in | One worksheet/result/reward, same EXP, wallet, rank and earned badge state after retry and login | One result, one worksheet and one coin transaction; 1750 assessment EXP and 35 coins. Totals, rank and badges unchanged after refresh/sign-in. | Passed | browser-final/before-after-snapshots.json; browser-final/I03-badge-comparison.json; browser-final/I03-numeracy-profile-after-signin.png; tests/Browser/remaining-recommendations.cjs |
| Assessment interruption and retry | I04: Numeracy: simultaneous identical submissions from two tabs and two independent PHP servers | Both calls return the same worksheet; one result/reward; no duplicate EXP or coins | Both HTTP 200 responses reference the same worksheet. One result/reward; EXP delta 1750; wallet delta 35. | Passed | browser-final/before-after-snapshots.json; browser-final/I04-concurrent-numeracy-profile.png; tests/Browser/remaining-recommendations.cjs |
| Assessment interruption and retry | I06: Save typed answers, stroke data and current worksheet part; send an older revision. | Newer answers, drawings and position retained. | Backend round-trip and stale-save assertions passed. This is not an offline browser pen-drawing test. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/NumeracyWorksheetTest.php::test_typed_answers_drawings_and_current_part_resume_and_stale_saves_do_not_overwrite |
| Assessment interruption and retry | I07: Save an item deadline; autosave a later deadline for that item. | Original deadline retained. | Server deadline retention passed. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/WorksheetInterruptionTest.php::test_deadlines_survive_saved_progress_and_cannot_be_extended_by_later_autosaves |
| Assessment interruption and retry | I08: Save unchecked partial game cursor; mark checked at revision 2; submit stale revision 1. | Restore partial item; stale revision cannot reverse checked state or deadline. | Cursor fields, selected answers, checked flag and original deadline passed. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/WorksheetInterruptionTest.php::test_pending_game_position_and_selected_answers_resume_without_a_new_deadline |
| Assessment interruption and retry | I09: Provide a cursor for a nonexistent worksheet item. | HTTP 422 and no forged game position. | Invalid item cursor rejected. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/WorksheetInterruptionTest.php::test_game_position_cannot_reference_a_missing_item |
| Assessment interruption and retry | I10: Submit a saved timed-out question. | Timeout remains recorded and scores incorrect. | Timeout scoring assertions passed. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/AssessmentProgressTest.php::test_timed_out_questions_are_saved_and_scored_as_incorrect |
| Assessment interruption and retry | I11: Repeat the same assessment submission. | Reuse result; do not consume another retake token. | Duplicate-result and token safeguards passed. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/AssessmentProgressTest.php::test_duplicate_submission_does_not_consume_another_retry_or_token |
| Assessment interruption and retry | N01: Offline pen drawing, tab close and reconnect on physical touch devices. | Unsynced strokes and active drawing position recover, if supported by that workflow. | Not Tested: backend drawing serialization was tested; browser outage case used selected divisors, not pen strokes. | Not Tested | Scope limit; no test evidence exists. See RECOMMENDATIONS_TEST_REPORT.md. |
| Assessment interruption and retry | N02: Cold start without internet, different browser/device, cleared or blocked browser storage. | Define and demonstrate any promised recovery behavior. | Not Tested: only an already-loaded page, same browser profile and reconnect-before-reopen were exercised. No full offline guarantee. | Not Tested | Scope limit; no test evidence exists. See RECOMMENDATIONS_TEST_REPORT.md. |

### Classification conflict and teacher review

| Recommendation | Test case and input | Expected result | Actual result | Status | Evidence and file path |
| --- | --- | --- | --- | --- | --- |
| Classification conflict and teacher review | C01: Inspect Literacy agreement/disagreement and Numeracy agreement/disagreement; record owner-teacher review | Separate official and ML labels; matching/disagreement status correct; review keeps official result | All four cases displayed the expected status/official label. Teacher reviews retained Frustration and Beginning and exported review history. Teacher dashboard loaded. | Passed | browser-final/C01-*.csv; browser-final/C01-*.png; tests/Browser/remaining-recommendations.cjs |
| Classification conflict and teacher review | C02: Correct two oral records to 97% and 95%; ML fixture deliberately unavailable for 95% | Correction saved with reason/history; 97% prediction current; 95% prediction outdated; rewards issued after confirmation | 97% correction produced matching/current prediction. 95% correction remained official while old ML was outdated; both correction histories exported. Reward details also checked by backend tests. | Passed | browser-final/C02-oral_correction.csv; browser-final/C02-oral_unavailable.csv; browser-final/C02-*.png; tests/Browser/remaining-recommendations.cjs |
| Classification conflict and teacher review | C03: Try review, refresh and CSV export as student, unrelated teacher and pending teacher. | HTTP 403/404; no review created. | All unauthorized access cases rejected. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/ClassificationReviewTest.php::test_other_teachers_students_and_unapproved_teachers_cannot_review_or_export |
| Classification conflict and teacher review | C04: Empty review reason; then submit an old classification revision. | HTTP 422 for empty reason and 409 for stale revision. | Both rejected; no review created. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/ClassificationReviewTest.php::test_a_reason_is_required_and_a_form_for_an_old_revision_is_rejected |
| Classification conflict and teacher review | C05: Submit the same 100-word, 3-miscue oral correction twice. | One revision, one oral-correction audit and one coin transaction. | All three counts remained one. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/ClassificationReviewTest.php::test_duplicate_correction_request_is_applied_once |
| Classification conflict and teacher review | C06: Teacher sets 100 words/3 miscues; controlled ML returns Instructional. | Official Independent at 97%; comprehension missing; retain actual ML disagreement. | New prediction uses WRP 97, null comprehension and current revision; official label retained. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/ClassificationReviewTest.php::test_teacher_correction_refreshes_model_inputs_and_does_not_force_agreement |
| Classification conflict and teacher review | C07: Correct oral miscues while ML is disabled. | Save official correction and audit; invalidate old ML prediction. | Official Independent saved, prior prediction invalidated and dashboard status outdated. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/ClassificationReviewTest.php::test_oral_correction_invalidates_previous_prediction_when_ml_is_unavailable |
| Classification conflict and teacher review | C08: Return an ML response after the source revision changes. | Do not save stale prediction as current. | Stale response discarded. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/ClassificationReviewTest.php::test_slow_prediction_for_old_revision_is_discarded |
| Classification conflict and teacher review | C09: Attempt to change an already-reviewed worksheet from 4/5 to 5/5. | Existing grade/reward retained and teacher told the grade was not changed. | Score remained 4/5 (Proficient), one result and one coin transaction; truthful status displayed. General numeracy regrading is unsupported. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/RemainingRecommendationsTest.php::test_reviewed_numeracy_worksheet_does_not_support_a_second_grade_or_duplicate_reward |
| Classification conflict and teacher review | N03: Actual deployed classifier agreement/disagreement frequency and real model output after corrected oral data. | Use a versioned model and authorized de-identified observations. | Not Tested: controlled model responses were used to test application decisions, not to measure model accuracy. | Not Tested | Scope limit; no test evidence exists. See RECOMMENDATIONS_TEST_REPORT.md. |

### Practice and mastery

| Recommendation | Test case and input | Expected result | Actual result | Status | Evidence and file path |
| --- | --- | --- | --- | --- | --- |
| Practice and mastery | P01: theta=b=0; easier/harder contrasts; 50 correct or 50 incorrect observations. | P=.5 at equal parameters; directional bounded estimates. | Probability, direction, empty-history zero, symmetry and bounds [-4,4] passed. (1 executed case(s).) | Passed | backend-complete.xml; tests/Unit/LearningAlgorithmsTest.php::test_rasch_probability_and_map_estimates_are_bounded_and_directional |
| Practice and mastery | P02: Synthetic 30-person, 3-item connected response matrix with success cutoffs 24/15/6. | Harder items have higher difficulty; centered common scale. | Difficulty ordering and sum approximately zero passed. (1 executed case(s).) | Passed | backend-complete.xml; tests/Unit/LearningAlgorithmsTest.php::test_rasch_estimates_put_harder_items_higher_on_the_common_scale |
| Practice and mastery | P03: For each subject: 19 learners x 5 mixed-response items, then 20 x 5. | 19/95 insufficient; 20/100 locally estimated, five calibrated items. | Both subjects retained provisional difficulty at 19 learners; both marked five items rasch_estimated at 20. These are project configuration thresholds, not psychometric validation. (2 executed case(s).) | Passed | backend-complete.xml; tests/Feature/RemainingRecommendationsTest.php::test_calibration_boundary_is_nineteen_then_twenty_connected_learners |
| Practice and mastery | P04: Synthetic 20-person/5-item response matrix plus a repeated person-item response. | Use latest response per person-item; count 100 unique responses, not 101 attempts. | 100-response count and calibrated difficulty ordering passed; all responses were synthetic. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/ThirdChangeLearningTest.php::test_calibration_uses_real_connected_mixed_responses_and_latest_person_item_only |
| Practice and mastery | P05: Disconnected person-item groups or uniform item outcomes. | Do not label these as a common fitted calibration. | Insufficient-calibration safeguards passed; no common-scale claim made. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/ThirdChangeLearningTest.php::test_disconnected_or_uniform_responses_do_not_claim_a_common_calibration |
| Practice and mastery | P06: Literacy and numeracy: correct, correct, correct, wrong; duplicate each request. | Review intervals 1, 6, 15, 1 days; one practice attempt per key; no graded result/EXP/coins. | Both subjects produced intervals 1/6/15/1 and repetitions 1/2/3/0; zero assessment submissions, coin transactions and achievement reward rows. (2 executed case(s).) | Passed | backend-complete.xml; tests/Feature/RemainingRecommendationsTest.php::test_both_practice_subjects_use_sm2_without_creating_assessment_exp_or_coins |
| Practice and mastery | P07: Each subject: 79/100, 4/4 and 4/5 prerequisite evidence. | 79% blocked; 100% on four items blocked; 80% on five items unlocked. | Both subject branches passed the three boundaries using stored synthetic evidence. (2 executed case(s).) | Passed | backend-complete.xml; tests/Feature/RemainingRecommendationsTest.php::test_mastery_requires_unrounded_eighty_percent_and_five_items_in_both_subjects |
| Practice and mastery | P08: Answer five distinct prerequisite practice items with four correct. | Block before five items; unlock at four of five; no practice coin reward. | Distinct-item practice mastery and assessment-access gate passed. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/ThirdChangeLearningTest.php::test_mastery_gate_requires_actual_eighty_percent_and_five_distinct_items |
| Practice and mastery | P09: Try circular, cross-subject and other-teacher prerequisites. | Reject invalid edges without altering the original graph. | All three invalid prerequisite cases rejected. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/ThirdChangeLearningTest.php::test_competency_graph_rejects_cycles_cross_subject_and_other_teacher_edges |
| Practice and mastery | P10: Correct a middle-difficulty practice item; revisit due review. | Raise ability, select harder item, use scheduled interval. | Higher ability, harder next practice item and six-day second interval passed. This test does not change a graded worksheet's fixed question set. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/ThirdChangeLearningTest.php::test_due_review_uses_sm2_and_correct_answers_raise_ability_and_select_harder_items |

### Student and teacher features

| Recommendation | Test case and input | Expected result | Actual result | Status | Evidence and file path |
| --- | --- | --- | --- | --- | --- |
| Student and teacher features | F01: Open teacher learning dashboard on desktop/mobile and attempt access as student | Teacher miscue/competency evidence visible; student access denied; no page overflow | Teacher dashboard showed competency and miscue sections on 1366px/375px views; student request returned HTTP 403. | Passed | browser-final/F01-teacher-learning-desktop.png; browser-final/F01-teacher-learning-mobile.png; tests/Browser/remaining-recommendations.cjs |
| Student and teacher features | F02: Narration start/stop, no installed voice, and unavailable speech API using controlled browser API fixtures | Start requests speech, Stop cancels; missing voice/API presents readable fallback | Controlled API: start invoked speech once, Stop cancelled it; no-voice fallback appeared; unavailable API disabled Listen. Audible real-device output was not assessed. | Passed | browser-final/F02-narration-stopped.png; browser-final/F02-no-voice-fallback.png; tests/Browser/remaining-recommendations.cjs |
| Student and teacher features | F03: Download an authorized Numeracy worksheet PDF for subsequent offline opening | HTTP 200 PDF attachment with a valid PDF header | Downloaded 470574 bytes as a PDF attachment. Offline open/render is recorded separately by the PDF verification command. | Passed | browser-final/F03-numeracy-worksheet.pdf; tests/Browser/remaining-recommendations.cjs |
| Student and teacher features | F04: Clock-controlled test of 20 active minutes, then acknowledgement | Reminder hidden before 20 minutes, visible at threshold, hidden/reset after acknowledgement | With the browser clock advanced through active intervals, reminder was hidden at 19:55, visible at 20:00 and reset by I took a break. This is accelerated timing verification. | Passed | browser-final/F04-twenty-minute-reminder.png; tests/Browser/remaining-recommendations.cjs |
| Student and teacher features | F05: Inspect practice text contrast, primary controls, saved-progress feedback and desktop/mobile layout | Selected primary controls at least 48px; normal text contrast at least 4.5:1; no horizontal page overflow | Selected text contrast 15.53:1; sampled primary controls meet 48px; no page overflow at 375px. This is a sampled check, not a complete accessibility certification. | Passed | browser-final/F05-ui-measurements.json; browser-final/F05-student-desktop.png; browser-final/F05-student-mobile.png; tests/Browser/remaining-recommendations.cjs |
| Student and teacher features | F06: Forgot-password page, visible back-to-login link, registration layout at desktop/mobile widths | Both forms render; back link leads to login; no horizontal page overflow | Password recovery and registration forms rendered at desktop/mobile widths; Back to login opened /login. Valid/mismatched/duplicate/pending registration and reset flows are covered in backend evidence. | Passed | browser-final/F06-forgot-password-desktop.png; browser-final/F06-forgot-password-mobile.png; browser-final/F06-register-mobile.png; tests/Browser/remaining-recommendations.cjs |
| Student and teacher features | F07: Inspect numeracy teacher-label contrast in space, meadow and crystal themes at 1366px and 375px | Teacher label and name have at least 4.5:1 contrast against an opaque panel independent of the theme image; no horizontal page overflow | Teacher label/name contrast 15.44:1 or higher; opaque panel and no horizontal overflow in six theme/viewport combinations. | Passed | browser-contrast-final/F07-ui-measurements.json; browser-contrast-final/F07-*.png; tests/Browser/remaining-recommendations.cjs |
| Student and teacher features | F08: Unknown/missing learner number, mismatched name, mismatched section against a synthetic school roster. | Reject registration; do not claim a roster row or create user. | All four invalid identity cases rejected. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/VerifiedEnrollmentTest.php::test_school_record_is_required_and_name_section_must_match |
| Student and teacher features | F09: Matching roster registration, then duplicate number under a second email; owner-teacher approval. | One linked pending account; duplicate rejected; approval activates the account. | Number normalized, user initially pending and guest, duplicate rejected; approval succeeded. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/VerifiedEnrollmentTest.php::test_matching_registration_claims_one_id_and_still_requires_approval |
| Student and teacher features | F10: Other-section roster access/add/delete and student access. | Hide unrelated records; deny unauthorized operations. | Section-scoped roster and HTTP-forbidden checks passed. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/VerifiedEnrollmentTest.php::test_teacher_manages_only_their_section_and_students_cannot_access_school_list |
| Student and teacher features | F11: Request reset using faked notification delivery; submit its valid reset token. | Reset form accepts valid token and redirects to login. | Application reset flow passed. Actual SMTP transport/delivery was not exercised. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/Auth/PasswordResetTest.php::test_password_can_be_reset_with_valid_token |
| Student and teacher features | F12: Open and render the downloaded PDF with Python network sockets disabled. | All pages open/render with no network request. | 3 pages rendered; 0 network requests; SHA-256 recorded. | Passed | F03-offline-verification.json; F03-offline-rendered-page1.png; browser-final/F03-numeracy-worksheet.pdf |
| Student and teacher features | N04: Audible narration on the school's actual phones/PCs, voices and speakers. | Readable speech, audible stop, correct language and understandable pace. | Not Tested: speech API behavior was controlled in headless Chrome; no human listening trial or device voice validation. | Not Tested | Scope limit; no test evidence exists. See RECOMMENDATIONS_TEST_REPORT.md. |
| Student and teacher features | N05: Real uninterrupted 20-minute session with pupil feedback. | Reminder appears after the configured active-use interval and is understandable. | Not Tested: timer logic passed with an accelerated browser clock; no pupil or physical-duration study. | Not Tested | Scope limit; no test evidence exists. See RECOMMENDATIONS_TEST_REPORT.md. |
| Student and teacher features | N06: Password-reset email delivery through the school's production mail provider. | Email arrives and the delivered link opens the correct HTTPS deployment. | Not Tested: backend notification delivery was faked; no live mail provider was contacted. | Not Tested | Scope limit; no test evidence exists. See RECOMMENDATIONS_TEST_REPORT.md. |
| Student and teacher features | N07: Comprehensive accessibility, every screen/control/color state, screen readers and actual mobile hardware. | Complete applicable usability and accessibility review. | Not Tested: selected practice controls/text and selected desktop/mobile pages were sampled; no full certification. | Not Tested | Scope limit; no test evidence exists. See RECOMMENDATIONS_TEST_REPORT.md. |

### Rewards, privacy and security

| Recommendation | Test case and input | Expected result | Actual result | Status | Evidence and file path |
| --- | --- | --- | --- | --- | --- |
| Rewards, privacy and security | I05: Literacy: submit six correct answers, repeat the same request, refresh and sign in again | Exactly 300 assessment EXP and 35 coins once; same saved result, wallet, rank and badge state | One result and one reward; 300 assessment EXP and 35 coins. Wallet, total EXP, rank and badge list unchanged by repeat, refresh and sign-in. | Passed | browser-final/before-after-snapshots.json; browser-final/I05-literacy-profile-after-signin.png; tests/Browser/remaining-recommendations.cjs |
| Rewards, privacy and security | R01: Same assessment scores 40,80,95,100,30; spend 25 coins; repeat 100%. | Credits 10,10,15,0,0; lifetime entitlement 35; spending cannot reset entitlement. | Wallet reached 35, became 10 after spending, and stayed 10 on another perfect retake. A different assessment could earn its own 35. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/LearningRewardSafeguardsTest.php::test_retries_reward_only_the_increase_and_spending_does_not_reset_entitlement |
| Rewards, privacy and security | R02: Two eligible assessments; best score 80 on one, other skipped; add unranked/easy and other-section work. | Common ranking 40%; assigned 2/completed 1; ignore unrelated work and inflated raw points. | Ranking score 40.0%, completed 1 of 2 and completed-work accuracy 80% passed. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/LearningRewardSafeguardsTest.php::test_missing_work_and_extra_easy_activities_cannot_inflate_common_ranking |
| Rewards, privacy and security | R03: Same activity attempts with percentages 50,100,0,50,100. | One completed activity; best percentage remains 100 after improvement. | Best-score ranking and one-activity count passed despite five result records from distinct attempts. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/StudentLeaderboardTest.php::test_retries_use_only_the_best_score_and_count_one_completed_activity |
| Rewards, privacy and security | R04: Five half-score attempts versus another learner's perfect attempt. | Repeating half scores cannot overtake the perfect result. | Repeated-attempt student remained rank #2, Diamond, in leaderboard and profile. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/StudentLeaderboardTest.php::test_repeated_attempts_cannot_inflate_rank_or_profile_badges |
| Rewards, privacy and security | R05: Four then five distinct practice items; five distinct 80%/5-item assessments over three days; repeat each assessment and practice request. | Explorer at five items; first-success at one assessment; Steady at three consecutive days; Mastery builder at five distinct assessments. | All four milestones crossed only at their tested threshold; five achievement reward rows, 57 achievement points, three-day streak and no practice coin reward. Repeated attempts did not add milestones/reward rows. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/RemainingRecommendationsTest.php::test_badges_unlock_at_distinct_item_assessment_and_day_milestones_without_repeat_inflation |
| Rewards, privacy and security | R06: 12 distinct successful assessments over consecutive days with a second attempt each; move clock 30 days later. | One achievement row per assessment; multiplier capped 2x; earned Steady badge persists after streak expires. | 12 rows, maximum multiplier 2, stable repeated summary; later streak zero and earned badge retained. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/ThirdChangeLearningTest.php::test_rewards_use_distinct_successful_assessments_and_permanent_earned_badges |
| Rewards, privacy and security | R07: 39/49 correct (79.59%, displayed rounded 80) and unconfirmed oral reading. | Neither grants an achievement reward. | Eligible completed count remained zero. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/ThirdChangeLearningTest.php::test_rounded_scores_and_unreviewed_oral_results_do_not_unlock_rewards |
| Rewards, privacy and security | R08: Synthetic named learner with learner number; raw DB field, own teacher and other-section teacher; student practice page. | Encrypted legal name; public alias; legal name only for authorized school staff. | Plaintext absent from raw encrypted field and practice page; own-section teacher resolved legal name, unrelated teacher received alias. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/ThirdChangeLearningTest.php::test_student_identity_is_encrypted_and_public_views_use_the_id |
| Rewards, privacy and security | R09: Export review containing a formula-like reason. | No learner/teacher email or model input_data; escape spreadsheet formula text. | CSV used record IDs and escaped free-text formula; omitted tested email and input fields. Record IDs and review notes remain potentially identifying in real exports. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/ClassificationReviewTest.php::test_csv_evidence_uses_record_ids_and_escapes_spreadsheet_formulas |
| Rewards, privacy and security | R10: Export synthetic attempt with revision 42, two answers, one submitted result and repeated coin-award call. | Count-only evidence, one result and reward, no answer text/names. | Revision 42, answered count 2, result count 1 and reward count 1 passed; private answer/name assertions passed. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/ClassificationReviewTest.php::test_attempt_export_provides_counts_without_answer_text_or_names |
| Rewards, privacy and security | R11: Enumerate registered application POST routes. | Every POST route has write-throttle or explicit route throttle middleware. | All checked routes passed the middleware assertion; more than 40 routes were checked. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/RequestThrottlingTest.php::test_every_application_post_route_has_rate_limiting |
| Rewards, privacy and security | R12: Configured write limit 3/minute; vary record IDs; advance 61 seconds. | Fourth write HTTP 429 with Retry-After; allow write after expiry. | Expected 429 and subsequent expiry recovery passed. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/RequestThrottlingTest.php::test_write_limits_cannot_be_bypassed_by_changing_record_ids_and_expire |
| Rewards, privacy and security | R13: Two synthetic signed-in users share an IP; first exceeds limit. | Do not consume the second user's budget. | First received 429 while second user's write succeeded. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/RequestThrottlingTest.php::test_students_sharing_one_ip_have_independent_limits |
| Rewards, privacy and security | R14: Configured autosave limit 5, strict/submission limit 2. | Autosaves use their own allowance; stricter endpoint caps still apply. | Autosave 6 and submission/strict request 3 returned 429 after allowed requests. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/RequestThrottlingTest.php::test_autosaves_have_room_for_normal_activity_and_existing_stricter_limits_apply |
| Rewards, privacy and security | R15: Repeat reset requests for differently cased same email from changing synthetic IPs. | Account-level reset throttling independent of case/IP. | Final request returned 429 with Retry-After; notification count stayed one. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/RequestThrottlingTest.php::test_reset_requests_are_limited_by_normalized_email_even_when_ip_changes |
| Rewards, privacy and security | R16: Account login cap 2/minute; wrong login from changing synthetic IPs. | Third attempt HTTP 429. | Account-level login throttling passed. (1 executed case(s).) | Passed | backend-complete.xml; tests/Feature/RequestThrottlingTest.php::test_login_has_an_account_limit_in_addition_to_failed_login_and_ip_limits |
| Rewards, privacy and security | R17: Python API TestClient: missing/wrong/valid service credentials; service versus administrator privileges; missing server configuration. | Deny unauthorized calls before processing, fail closed on missing configuration, permit correct privilege pair. | 10 API contract tests passed, including 403 for missing/wrong keys, 503 for absent server configuration and separate administrator checks. No credential values included. | Passed | python-api-authentication.log; ai_pgaals_ml/tests/test_api_contract.py; ai_pgaals_ml/api/main.py |
| Rewards, privacy and security | N08: Live-server deployment, distributed rate-limit behavior and production credential configuration. | Correct release, shared cache and securely configured live services. | Not Tested: this task used a dedicated local database, local PHP servers and API TestClient; no live records or deployment accessed. | Not Tested | Scope limit; no test evidence exists. See RECOMMENDATIONS_TEST_REPORT.md. |
| Rewards, privacy and security | N09: School consent, retention rules, legal/privacy compliance and research approvals. | Document actual approvals, authorized processing and institutional procedures. | Not Tested: code and synthetic tests cannot establish institutional or legal compliance. | Not Tested | Scope limit; no test evidence exists. See RECOMMENDATIONS_TEST_REPORT.md. |

## 5. Retry and reward values

The following are actual database/application snapshots for one dedicated reward-test account. Result, worksheet, assessment EXP and coin-transaction columns apply to the indicated assessment. Total EXP, wallet, rank and achievement columns are account-wide. Thus later cases intentionally begin with rewards from preceding sample assessments. Not ranked is not rank zero.

| Stage | Case | Result records | Worksheet records | Assessment EXP | Total EXP | Coin transaction count | Coins for this assessment | Wallet balance | Rank | Achievement transaction count | Achievement points |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| numeracy-before-lost-confirmation | num_lost | 0 | 0 | 0 | 0 | 0 | 0 | 0 | Not ranked | 0 | 0 |
| numeracy-committed-response-lost | num_lost | 1 | 1 | 1750 | 1750 | 1 | 35 | 35 | 1 | 0 | 0 |
| numeracy-after-duplicate-retry | num_lost | 1 | 1 | 1750 | 1750 | 1 | 35 | 35 | 1 | 0 | 0 |
| numeracy-after-retry-and-reward-page | num_lost | 1 | 1 | 1750 | 1750 | 1 | 35 | 35 | 1 | 1 | 10 |
| numeracy-after-profile-refresh | num_lost | 1 | 1 | 1750 | 1750 | 1 | 35 | 35 | 1 | 1 | 10 |
| numeracy-after-signin | num_lost | 1 | 1 | 1750 | 1750 | 1 | 35 | 35 | 1 | 1 | 10 |
| numeracy-before-concurrent | num_concurrent | 0 | 0 | 0 | 1750 | 0 | 0 | 35 | 1 | 1 | 10 |
| numeracy-after-concurrent | num_concurrent | 1 | 1 | 1750 | 3500 | 1 | 35 | 70 | 1 | 1 | 10 |
| numeracy-concurrent-rewards-rendered | num_concurrent | 1 | 1 | 1750 | 3500 | 1 | 35 | 70 | 1 | 2 | 20 |
| literacy-before-submit | reward_retry | 0 | 0 | 0 | 3500 | 0 | 0 | 70 | 1 | 2 | 20 |
| literacy-after-first-submit | reward_retry | 1 | 0 | 300 | 3800 | 1 | 35 | 105 | 1 | 2 | 20 |
| literacy-after-repeated-submit | reward_retry | 1 | 0 | 300 | 3800 | 1 | 35 | 105 | 1 | 2 | 20 |
| literacy-reward-state-before-signout | reward_retry | 1 | 0 | 300 | 3800 | 1 | 35 | 105 | 1 | 3 | 30 |
| literacy-after-refresh | reward_retry | 1 | 0 | 300 | 3800 | 1 | 35 | 105 | 1 | 3 | 30 |
| literacy-after-signin | reward_retry | 1 | 0 | 300 | 3800 | 1 | 35 | 105 | 1 | 3 | 30 |

The badge comparison CSV/JSON and profile images distinguish rank tiers from learning milestones. In I03 the first-successful-assessment milestone appeared after the actual learning page computed achievement rewards and remained unlocked after sign-in. That page added one 10-point achievement entry; it did not issue another assessment result or coin credit. The numeracy/literacy reward-page snapshots likewise add the appropriate distinct-assessment achievement once. Assessment EXP, achievement points and spendable wallet coins are separate quantities.

Source: retry-reward-before-after.csv and browser-final/before-after-snapshots.json. Browser I03 also saves I03-badge-comparison.json. Browser I05 verifies unchanged earned badge text after repeat/refresh/login; the backend milestone test separately checks all four milestone thresholds.

## 6. Classification resolution and correction limits

The official result remains formula based: oral reading uses WRP from confirmed word errors, silent reading uses the applicable question/comprehension scoring, and numeracy uses the project's score bands. The ML prediction is supplementary. Agreement does not overwrite the official result; disagreement remains visible and can be reviewed by the owner teacher with a reason. A review records the retained official result; it is not an arbitrary level override.

Oral correction changes word-count/miscue evidence with a reason and classification revision; it preserves an audit and invalidates stale predictions. ML unavailability does not prevent saving the corrected official result. Refreshing prediction can still produce disagreement. The tested reviewed-numeracy route does not support a second grade, general score correction or retroactive regrading. A broader correction/reward-reconciliation design would require a separate change, not an unsupported manuscript claim.

## 7. Practice, calibration and offline limits

Rasch practice uses P(correct)=1/(1+exp(-(theta-b))) with bounded local estimates; SM-2 schedules review intervals. These operate alongside the existing proficiency classifier and recommendation system. The tested calibration configuration requires at least 20 learners, five usable connected items and ten responses per item with mixed outcomes. Repeated person-item observations are deduplicated to the latest response. Passing these configured checks is not evidence of fit, reliability, item invariance or population calibration.

Mastery prerequisites require the actual, unrounded 80% on at least five distinct items. Practice items and schedules are stored separately from graded assessment submissions. The tests verified no assessment EXP or coin issuance from the tested practice answers; practice can contribute its own explorer milestone.

Offline behavior verified here was local-browser recovery: an already-loaded numeracy page was disconnected, edited, closed, then reopened after reconnection in the same browser profile. A surviving local backup was synchronized; no result was created before submission. Server-saved answers/drawings were round-trip tested separately. The application was not verified as an installable fully offline assessment system. Browser storage deletion, a different device/profile, blocked storage, an offline cold start, and physical-device offline drawings remain outside the tested guarantee. Saved question/game deadlines continued to use elapsed wall time; closing a page did not grant a fresh timer. This is not a claim of resistance to a deliberately altered device clock.

## 8. Identity and export inspection

| Location | Verified behavior / source | Remaining boundary |
| --- | --- | --- |
| Student accounts/public practice | StudentPrivacy creates Learner + learner-number aliases for linked identities; legal_name is encrypted in student_identities. Synthetic raw-storage/public-page tests passed. | Learner numbers and aliases are linkable personal identifiers. Historical live account migration was not examined. |
| Profile account details | resources/views/profile/edit.blade.php explicitly displays the account's Student ID or an unlinked-account message. | Account owner can see their own number; not an anonymity guarantee. |
| School roster and teacher views | StudentPrivacy::schoolName allows approved admin or same-section approved teacher to resolve legal names; roster is section scoped. Synthetic authorization tests passed. | Authorized school staff can still see full legal names and learner numbers; handle exports accordingly. |
| Review evidence CSV | Owner-teacher-only export contains internal student/reviewer record IDs, official/predicted labels, revisions and reason; tested emails/model inputs omitted and spreadsheet-like text escaped. | Internal IDs and reviewer free text may identify real people. Redact/recode and inspect notes before manuscript sharing. |
| Attempt evidence CSV | Owner-teacher export exposes counts, timing, internal record IDs and reward totals, not answer text/names in the tested case. | Pseudonymous internal IDs and small groups can still be identifying. |

This is implementation inspection and synthetic verification, not a legal/privacy-compliance determination. The evidence package contains disposable sample records only.

## 9. Implemented, fixed, failed and untested

Implemented and exercised: saved-progress recovery; retry/concurrency safeguards; distinct reward accounting; separate official/ML classifications and owner-teacher review; corrected oral evidence/history/outdated status; Rasch practice and SM-2; mastery/prerequisite gates; teacher learning dashboard; narration controls/fallback; authorized PDF download; timed break reminder; matching-roster registration and approval; reset-flow logic; common-set leaderboard; milestone/streak rules; POST throttling; Python API credential separation.

Fixed in this task: the four product defects in Section 3. Verification and evidence tooling were added without changing the original learner datasets or classification evaluation metrics.

Failed before correction: adaptive active-item restoration; unfinished numeracy cursor restoration; truthful ignored-regrade feedback. Their focused regressions and final suites passed. There are no remaining failed assertions in the final executed runs. This statement does not treat Not Tested work as passed or imply all possible system bugs are absent.

Untested: N01–N09 in the matrix, including real-device offline drawing/audio, cold offline startup/cleared storage, real model output quality, actual SMTP delivery, production deployment/shared cache, comprehensive accessibility and institutional/privacy validation. Numeracy regrading remains an explicit unsupported capability rather than a promised passing feature.

## 10. Files changed in this task

| File | Purpose |
| --- | --- |
| resources/views/student/assessment.blade.php | Restore saved active adaptive item. |
| resources/css/worksheets.css | Opaque high-contrast teacher-label panel across worksheet themes. |
| resources/js/numeracy-games.js | Remember and resume unchecked game position with its deadline. |
| resources/js/worksheet-book.js | Restore well-formed game cursor from a worksheet backup. |
| app/Http/Controllers/WorksheetController.php | Validate/persist cursor; truthful already-graded message. |
| tests/Feature/RemainingRecommendationsTest.php | Both-subject SM-2/calibration/mastery boundaries, no regrade/reward duplication, explicit milestone thresholds. |
| tests/Feature/WorksheetInterruptionTest.php | Pending cursor/timer/stale revision and invalid item regression cases. |
| tests/js/worksheet-book.test.mjs | Valid and malformed cursor restore cases. |
| scripts/qa/remaining-recommendations-fixture.php | Dedicated synthetic fixture and read-only aggregate snapshots. |
| tests/Browser/remaining-recommendations.cjs | 14 extended browser scenarios across two runs, screenshots/CSV/state evidence. |
| scripts/verify-classification-recovery.ps1 | Optional fixture/browser/output selection; controlled process cleanup. |
| scripts/qa/build_remaining_recommendations_report.py | Build report, individual test inventory and manifests from saved safe evidence. |

Other pre-existing working-tree changes were preserved. source-provenance-before.json and source-provenance-after.json distinguish the tested source from the base commit. No commit, push, merge or deployment was performed in this task.

## 11. Commands used

Run only against the disposable test instance, not the live database. The fixture scripts enforce testing-only database names and the browser fixture enforces port 33307. The PHP path below is this workspace's PHP 8.3.38 executable; the default global PHP was not used. Commands are shown without credentials.

```powershell
# Provenance
git rev-parse HEAD
git status --short
# Create a new loopback-only MySQL instance and pgaals_testing (private, synthetic only)
powershell -ExecutionPolicy Bypass -File storage/app/start_recommendation_test_mysql.ps1
$qaPhp = 'C:/laragon/www/AI-PGAALS/storage/app/deployment-tools/php-8.3.38/php.exe'
$qaPython = 'C:/Users/Miles/AppData/Local/Programs/Python/Python312/python.exe'
$qaOut = 'C:/laragon/www/AI-PGAALS/shareable/remaining-recommendations-evidence/20261221-062400'
$env:DB_PORT = '33307'
# Baseline used backend-before.xml; final verification:
& $qaPhp artisan test --no-ansi --fail-on-warning --log-junit="$qaOut/backend-complete.xml"
# Focused checks also saved backend-additional.xml, backend-milestones.xml and regrading-before.log
& $qaPython -m unittest discover -s ai_pgaals_ml/tests -p test_api_contract.py -v
node --test tests/js/*.test.mjs
npm run build
# PGAALS_PLAYWRIGHT_PATH was set to the already-installed local Playwright package.
# Initial targeted reproduction used PGAALS_CASE_FILTER=I01; final run removed that filter.
powershell -ExecutionPolicy Bypass -File scripts/verify-classification-recovery.ps1 -Php $qaPhp -Python $qaPython -FixtureScript scripts/qa/remaining-recommendations-fixture.php -BrowserScript tests/Browser/remaining-recommendations.cjs -OutputDirectory "$qaOut/browser-final"
# Offline PDF: local PDF engine rendered all pages with network sockets disabled.
# Recorded command method/result: F03-offline-verification.json; PDF hash retained.
# Additional contrast reproduction and post-fix check (same runner/fixture):
$env:PGAALS_CASE_FILTER = 'F07'
powershell -ExecutionPolicy Bypass -File scripts/verify-classification-recovery.ps1 -Php $qaPhp -Python $qaPython -FixtureScript scripts/qa/remaining-recommendations-fixture.php -BrowserScript tests/Browser/remaining-recommendations.cjs -OutputDirectory "$qaOut/browser-contrast-final"
Remove-Item Env:PGAALS_CASE_FILTER
& $qaPython scripts/qa/build_remaining_recommendations_report.py
git diff --check
```

Intermediate runs were intentionally retained, including backend-final.xml (an array-key-order assertion failure), backend-confirmed.xml (534 passing tests before the added milestone test), and regrading-before.log (expected product regression before the message fix). Only backend-complete.xml is the final full Laravel result.

## 12. Evidence placement in the manuscript

| Evidence | Suggested manuscript location | How to describe it |
| --- | --- | --- |
| recommendation-test-matrix.csv and this report Sections 3–4 | Chapter IV, system/functional testing results | Use the actual inputs/statuses; distinguish controlled synthetic tests from participant validation. |
| retry-reward-before-after.csv; I01 screenshots/measurement; I02 image; I03–I05 profiles | Chapter IV interruption/retry findings; full table in testing-evidence appendix | Show one saved result and one applicable reward, elapsed timer and unchanged post-login totals. |
| C01-*.csv/.png; C02-*.csv/.png | Chapter III conflict resolution workflow; Chapter IV review/correction results; appendix audit examples | Official formulas prevail; supplementary ML may disagree or be outdated; use only the supplied synthetic records. |
| P01–P10 and source tests | Chapter III practice/mastery implementation; Chapter IV boundary test table | Describe functional parameter/gate checks. Do not label synthetic calibration as formal psychometric validation. |
| F01/F02/F04/F05/F06 images and F05 measurements | Chapter IV interface/support tests; appendix sample screens | Identify sampled widths, controlled speech API and accelerated clock. |
| F03 PDF and offline rendered image/JSON | Appendix sample input/output or offline worksheet example; Chapter IV PDF-download test | Three pages rendered without network; does not mean full application offline support. |
| backend-complete.xml/log; javascript-final.log; Python log; all-executed-tests.csv | Testing-evidence appendix; Chapter IV summary counts | Final run counts only; no summing overlapping reruns, no classifier-accuracy inference. |
| Source manifests, code/test paths and command list | Appendix relevant source code / reproducibility record | Include base commit plus working-tree hashes, not an unsupported clean-commit claim. |
| N01–N09 and Section 13 | Chapter V limitations/future work; actual ethics/curriculum approval appendices when obtained | Mark unavailable evidence explicitly; obtain researcher/school records. |

MANUSCRIPT_READY_TEXT.md contains copy-ready paragraphs based on these actual results. This task produced a separate report; it did not rewrite an existing manuscript or alter previous figures/tables.

## 13. Information still required from researchers or the school

- Actual school-approved competency mapping, item/content review and any written endorsement. Passing a graph/threshold test does not validate curriculum alignment.
- Actual parental consent, pupil assent, school authorization, retention/access policy and applicable research/ethics approvals. Do not infer these from source code.
- Real teacher/pupil acceptance results and supervised accessibility/audio/device observations; record device, browser, voice/language and network conditions.
- Any paired pre/post learning study, educational effect-size/significance analysis or formal psychometric fit/reliability evidence. None was generated from these synthetic tests.
- Authorized production deployment confirmation, actual shared-cache/mail configuration verification and release logs, followed by synthetic staging checks. Do not provide production credentials in the manuscript.
- A separate specification if corrected numeracy grading or retrospective reward reconciliation is required. The existing reviewed-worksheet route intentionally keeps its first grade.

## 14. Sampled contrast criterion

The sampled normal-text test used a 4.5:1 minimum from [W3C's contrast explanation](https://www.w3.org/WAI/WCAG22/Understanding/contrast-minimum.html), accessed 21 December 2026. The measured sample was 15.529:1. This reference does not turn the sampled check into full WCAG conformance. The 48-pixel primary-control target was a project UI recommendation, not attributed to that contrast criterion.
