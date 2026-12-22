# Manuscript-ready text: controlled local system verification

These paragraphs describe only the tests recorded in this evidence package. They do not replace the study's actual participant data, model evaluation results or school approvals.

## Chapter III: implementation and verification procedure

On 21 December 2026, AI-PGAALS was tested in a local Windows environment using PHP 8.3.38, MySQL 8.0.30 and automated Chrome sessions. The source base was commit a5a92cfe029f, with the tested working-tree revisions identified by SHA-256 manifests. Dedicated synthetic accounts and a newly initialized, loopback-only test database were used. Existing learner records and uploaded learner exports were not used in these tests. Controlled ML responses tested agreement, disagreement and service-unavailable behavior; they did not measure classifier accuracy.

## Chapter IV: interruption, retry and rewards

After a correct answer to the first adaptive literacy question, the third bank question was saved with a 60-second deadline. The test waited 18 seconds before reopening; including reload overhead, approximately 20 seconds elapsed. The corrected application restored the third question, retained the first answer and original deadline, and displayed 40 seconds remaining. In the numeracy interruption test, two selected divisors and the original deadline were recovered after an offline tab close and reconnection in the same browser profile.

For a numeracy submission whose confirmation was deliberately discarded after the server committed it, retrying retained one worksheet, one result and one coin transaction. Assessment EXP remained 1,750 and the wallet remained 35 coins. These values, the recorded rank and the earned badge state remained unchanged after refresh and sign-out/sign-in. Two simultaneous numeracy requests through independent local PHP servers also produced one result and one coin credit. A separate six-answer literacy submission produced 300 assessment EXP and 35 coins once; repeating its request and signing in again did not duplicate them. Achievement points were checked separately from assessment EXP and wallet coins.

## Chapter IV: classification and teacher review

Controlled agreement and disagreement cases were tested for literacy and numeracy. The application displayed the official formula-based result separately from the ML prediction, and teacher review retained the official result. Oral-reading corrections updated the stored classification and review history. When the ML service was deliberately unavailable, the corrected official result remained available and the earlier prediction was marked outdated. The tests did not establish the accuracy of the deployed classifier. Already-reviewed numeracy worksheets could not be regraded through the tested route; the interface was corrected to state that the saved score was unchanged.

## Chapter IV: adaptive practice, mastery and student support

Both practice subjects produced SM-2 intervals of 1, 6 and 15 days after successive correct answers, followed by a one-day interval after an incorrect answer. In synthetic connected response sets, calibration remained insufficient at 19 learners and 95 responses and was marked locally estimated at 20 learners and 100 responses across five items. These results verify the configured software conditions and do not establish population-level psychometric validity. Prerequisite access was blocked at 79% and when only four items were available, and unlocked at 80% on five items. Circular prerequisites were rejected. Practice responses remained separate from graded assessment records and did not generate assessment EXP or coin credits in the tested flows.

Teacher dashboard access, roster-matching registration, pending approval, duplicate-number rejection, password-reset application logic, POST route throttling and Python API credential checks passed their recorded tests. Narration start/stop and missing-voice behavior were verified with controlled browser speech interfaces. A downloaded numeracy PDF was opened and all three pages rendered using a local PDF engine with network sockets disabled. The 20-minute reminder passed an accelerated active-use clock test. A low-contrast worksheet teacher label was corrected with an opaque panel; the label and name reached 15.44:1 across three themes at desktop and mobile widths. Sampled desktop and mobile screens showed no horizontal page overflow; the sampled practice text had a contrast ratio of 15.53:1, and the sampled primary controls were 48 CSS pixels high.

## Chapter IV: test scope statement

The final Laravel run passed 535 automated tests with 14075 assertions. Separate runs passed 85 JavaScript tests, 10 Python API contract tests and 14 extended browser scenarios across two runs. A separate offline PDF check also passed. These counts describe software checks at different levels and are not participant sample sizes, classifier accuracy, formal school validation or evidence of learning gains.

## Chapter V: limitations and follow-up

Offline recovery was verified only for an already-loaded page, the same browser profile and reconnection before reopening. Recovery after cleared storage, on another device or during an offline application cold start was not verified. Offline pen-drawing recovery on physical touch devices, audible narration on school devices, real SMTP delivery, production deployment, comprehensive accessibility and pupil acceptance testing remain unverified. Learner numbers and internal record IDs are still linkable identifiers; institutional privacy compliance cannot be inferred from pseudonymous display labels or synthetic tests. School-approved curriculum mapping, consent, research approvals and measured learner outcomes require separate research evidence.
