# AI-PGAALS Manuscript Alignment Review

Reviewed manuscript: `AI_PGAALS_Manuscript_Organized.docx`  
Code reference: `ce7471f` - Merge verified defense readiness fixes  
Review date: November 10, 2026

## Overall Assessment

The manuscript broadly matches the system, but the corrections below are
needed before describing it as fully aligned. This file is a review checklist;
the original Word document has not been edited.

Locations refer to manuscript headings, tables, and figures. Page numbers may
change when the Word document is revised.

## 1. Parts That Already Align

| Area | Alignment with the implemented system |
|---|---|
| Main application | PHP and Laravel handle application operations. |
| Database | MySQL stores accounts, assessments, submissions, predictions, and related records. |
| Machine learning | Python and Scikit-learn implement proficiency classification. |
| User roles | The system provides Student, Teacher, and Administrator functions. |
| Assessment subjects | Literacy and Numeracy have separate assessment workflows. |
| Literacy results | Reading levels include Frustration, Instructional, and Independent. |
| Numeracy results | Project-defined bands include Beginning, Developing, Proficient, and Advanced. |
| Numeracy activities | The worksheet games use fixed questions, scoring, and answer review. |
| Gamification | Assessment activities support points, levels, coins, and rewards. |
| Evaluation types | Classification metrics and recommendation ranking metrics are distinguished. |
| AI assistance | The system provides student assistance and teacher planning/story-generation assistance. |

## 2. Corrections to Prioritize Before the Defense

| ID | Manuscript Location | Problem | Required Correction | Evidence Needed |
|---|---|---|---|---|
| C01 | Chapters III-IV; Table 19; descriptions connecting Decision Tree to adaptive difficulty | The text implies that Decision Tree selects each succeeding question. | Explain that proficiency prediction uses ML, while adaptive question selection follows performance-based rules in Laravel and JavaScript. | Current source code; see Section 5 below. |
| C02 | Table 9 - Recommendation Algorithm Comparison | The Framework column lists Python for the recommendation algorithms. | Change the implementation to PHP/Laravel for Content-Based, Collaborative, and Hybrid Recommendation. | `app/Support/LearningRecommender.php`. |
| C03 | Table 11; Figure 62; Table 12; Chapter V; other references to recommendation results | The manuscript repeats the previously supplied results from before the recommendation-scoring correction. | Rerun evaluation after the corrected deployment. Replace the metrics, selected alpha, screenshots, and discussion with the new recorded results. | A fresh live-server recommendation evaluation. |
| C04 | Tables 10 and 12; Figure 60 discussion | Literacy Macro F1 is 97.5% in the tables but 97.6% in the Figure 60 explanation. | Verify the saved evaluation record and use the same correctly rounded value throughout. Do not choose a value merely to make the text consistent. | The authoritative Literacy evaluation record. |
| C05 | Figure 19 - System Flowchart | Oral and Silent Reading share a path that requires comprehension questions. | Split the paths. Oral Reading uses recorded word errors and WRP; Silent Reading uses comprehension questions and comprehension percentage. | The current assessment workflows. |
| C06 | Scope, objectives, methodology, validation, and adaptive assessment descriptions | General wording can imply that every literacy assessment changes question difficulty. | State that automatic-mode literacy question assessments use adaptive selection. Fixed question sets and oral reading do not use this question-selection mechanism. | Assessment settings and adaptive question code. |
| C07 | Appendix E login instructions; Appendix C questionnaire login item | The text says username and password. | Use email address and password. | The current login form. |
| C08 | Appendix D - Figure D.12; assessment assignment descriptions | The text says the standard creation form assigns assessments to selected individual students or sections. | Describe assignment to a section or all sections. Distinguish this from selecting a student for teacher-assisted assessment. | The current assessment creation form. |
| C09 | Figure 49; teacher AI assistant and publishing descriptions | The wording suggests that the assistant directly publishes generated assessments. | Explain that teachers generate draft text, review it, then prepare and publish the assessment through the separate assessment builder. | Teacher AI assistant and assessment builder workflows. |
| C10 | Appendix C introduction | The evaluation-tool description names TalkEase. | Replace TalkEase with AI-PGAALS. | A direct manuscript text correction. |

### Completion Checklist

- [ ] C01: Correct the relationship between ML prediction and adaptive rules.
- [ ] C02: Correct Table 9 to PHP/Laravel.
- [ ] C03: Replace old recommendation results after fresh live evaluation.
- [ ] C04: Resolve the Literacy Macro F1 inconsistency.
- [ ] C05: Split Oral and Silent Reading in Figure 19.
- [ ] C06: State when adaptive question selection is enabled.
- [ ] C07: Replace username with email address in login instructions/items.
- [ ] C08: Correct the assessment assignment description.
- [ ] C09: Clarify the separate generation and publishing steps.
- [ ] C10: Replace TalkEase with AI-PGAALS.

## 3. Other Unfinished Documentation Items

| ID | Location | Finding | What the Team Should Do |
|---|---|---|---|
| D01 | Teacher Evaluation Results | The section contains introductory discussion but no summarized teacher ratings or results. | Add the actual respondent count, results, and interpretation supported by the completed questionnaires. If evaluation was not completed, describe that status accurately. |
| D02 | Ethical and Privacy Concerns | Bracketed instructions remain, including requests to insert approval dates, retention details, and agreement information. | Replace them with verified project information. Refer to actual approval and consent records. |
| D03 | Appendix F - System Development Stage | Several timeline entries say Development period - insert actual dates. | Enter the actual documented development dates. |
| D04 | Figure 15 - System Architecture | The diagram shows clients, Laravel/PHP, and MySQL but omits the separate ML service and OpenAI connection. | Add the Python/FastAPI ML service and OpenAI service, with their connections to Laravel. |

- [ ] D01: Complete the teacher evaluation section using actual records.
- [ ] D02: Resolve the remaining ethics/privacy placeholders.
- [ ] D03: Complete the development timeline.
- [ ] D04: Update the architecture diagram.

## 4. Suggested Replacement Wording

### A. Machine Learning and Adaptive Question Selection

> AI-PGAALS uses machine learning to provide supplementary proficiency
> predictions. Adaptive literacy question selection follows implemented
> performance-based rules: correct answers favor harder available questions,
> while incorrect answers favor easier questions. The system also uses recorded
> assessment history to prepare the automatic question set. Official assessment
> scores remain based on the configured scoring formulas.

### B. Scope of Adaptation

> Adaptive question selection is enabled for automatic-mode literacy assessments
> that contain questions. Fixed question sets and oral reading do not use this
> question-selection mechanism. Numeracy worksheet games use fixed assessment
> questions with automated scoring and answer review.

### C. Recommendation Implementation

> Content-Based Filtering, Collaborative Filtering, and Hybrid Recommendation
> are implemented in PHP through the Laravel application. The separate
> Python/Scikit-learn service performs proficiency classification. Hybrid
> Recommendation combines normalized content and collaborative scores and uses
> Content-Based Filtering as a fallback when collaborative evidence is
> insufficient.

### D. Teacher AI Assistant

> The teacher AI assistant generates draft reading materials in response to
> suggested prompts or teacher-provided instructions. Teachers review the
> generated text and prepare the assessment through the separate assessment
> builder before publishing it to the intended section or all sections.

### E. Login Instructions

> Enter the registered email address and password, then select Sign In. Access
> depends on valid credentials and the account's approval status.

### F. Oral and Silent Reading Flowchart Labels

```text
ORAL READING
Read passage aloud
    -> Record word errors
    -> Calculate word-reading percentage (WRP)
    -> Determine the word-reading level
    -> Save and display the result

SILENT READING
Read passage and record reading time
    -> Answer comprehension questions
    -> Apply adaptive question rules when automatic mode is enabled
    -> Calculate comprehension percentage
    -> Determine the comprehension level
    -> Save and display the result
```

The illustrated oral-reading path describes the current no-question workflow.
The code can also retain teacher-recorded comprehension for compatible records;
do not make comprehension questions a mandatory step for every oral assessment.

## 5. Source Code References

| Finding | Source |
|---|---|
| Automatic question set and history-based placement | [AdaptiveQuestions.php](../app/Support/AdaptiveQuestions.php) |
| Correct-answer/harder and incorrect-answer/easier selection | [student/assessment.blade.php](../resources/views/student/assessment.blade.php) - `nextAdaptiveIndex` |
| PHP recommendation scoring and evaluation | [LearningRecommender.php](../app/Support/LearningRecommender.php) |
| Python classifier comparison | [model_comparison.py](../ai_pgaals_ml/training/model_comparison.py) |
| Formula-based reading levels | [PhilIri.php](../app/Support/PhilIri.php) |
| Project-defined Numeracy proficiency bands | [NumeracyProficiency.php](../app/Support/NumeracyProficiency.php) |
| Supplementary ML prediction storage | [MLPredictionService.php](../app/Support/MLPredictionService.php) |
| Email-based login | [login.blade.php](../resources/views/auth/login.blade.php) |
| Teacher AI assistant | [AiAssistantController.php](../app/Http/Controllers/Teacher/AiAssistantController.php) |
| Section assignment settings | [assessments/create.blade.php](../resources/views/assessments/create.blade.php) |

## 6. Recommendation Results That Must Be Rechecked

These are the previously supplied values, listed only to help locate and
replace them. They are not verified results for the corrected deployment.

| Historical Item | Previously Reported Value | Action |
|---|---|---|
| Precision@5 | 10.0% | Replace using a fresh evaluation. |
| Recall@5 | 50.0% | Replace using a fresh evaluation. |
| NDCG@5 | 32.1% | Replace using a fresh evaluation. |
| Catalog coverage | 81.3% | Replace using a fresh evaluation. |
| Hybrid fallback rate | 5.6% | Replace using a fresh evaluation. |
| Hybrid response time | 11.03 ms | Replace using a fresh evaluation. |
| Selected Hybrid alpha | 0.25 | Use the newly selected value; it may change. |

Update the comparison table for all three recommendation approaches, not only
Hybrid. Even if some new values match the old values, retain the new evaluation
date and evidence. Use the same evaluation record throughout the manuscript.

## 7. Final Review Before Printing or Submitting

- [ ] Search the document for TalkEase and remove the incorrect project name.
- [ ] Search for username and correct login-related uses.
- [ ] Search for 97.5% and 97.6% and reconcile Literacy Macro F1 references.
- [ ] Search for alpha 0.25 and old recommendation metrics and update them from the fresh evaluation.
- [ ] Search for descriptions saying Decision Tree adjusts the next question.
- [ ] Search for insert actual, [Insert, and [State and complete the unfinished entries.
- [ ] Confirm table values agree with their screenshots and discussion.
- [ ] Verify the claimed active models against the live configuration.
- [ ] Update the table of contents, table list, figure list, and cross-references after editing.

Code review establishes implementation alignment. It cannot verify survey
responses, signed approvals, consent records, actual costs, or activities
performed during school testing. Those claims require the team's original
research records.
