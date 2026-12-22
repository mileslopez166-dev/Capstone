# Decision Tree Formula Guide for Literacy and Numeracy

Project: AI-PGAALS  
Prepared: November 11, 2026

## Main Explanation

AI-PGAALS uses the same Decision Tree method for two separately trained models:
one for Literacy and one for Numeracy. They use different assessment features
and proficiency labels.

The system calculates the official assessment score using its scoring rules.
The trained Decision Tree provides a supplementary proficiency prediction.

## 1. Gini Impurity: How the Tree Learns

The Decision Tree implementation uses Scikit-learn's default Gini criterion:

$$
Gini = 1 - \sum_{k=1}^{K} p_k^2
$$

```text
Gini = 1 - (p1 squared + p2 squared + ... + pK squared)
```

| Symbol | Meaning |
|---|---|
| Gini | How mixed the proficiency classes are at a node |
| K | Number of classes represented in the model |
| p_k | Proportion belonging to class k at that node |
| Node | A group of training records at a point in the tree |

The project uses balanced class weights, so the class proportions account for
those weights. A lower Gini value means a more uniform group.

For an illustrative node with weighted proportions of 0.50, 0.25, and 0.25:

```text
Gini = 1 - (0.50^2 + 0.25^2 + 0.25^2)
     = 1 - (0.2500 + 0.0625 + 0.0625)
     = 0.625
```

If every record at a node belongs to one class, its Gini value is zero. The
example above explains the calculation; it is not an actual node exported
from the project's trained models.

## 2. Choosing a Split

During training, the tree compares possible feature thresholds using the
weighted impurity of the resulting branches:

$$
Gini_{split} = \frac{W_L}{W}Gini_L + \frac{W_R}{W}Gini_R
$$

```text
Split Impurity = (Left Weight / Parent Weight) * Left Gini
               + (Right Weight / Parent Weight) * Right Gini
```

| Symbol | Meaning |
|---|---|
| W_L | Total weight of training records in the left branch |
| W_R | Total weight of training records in the right branch |
| W | Total weight in the parent node; W = W_L + W_R |
| Gini_L | Impurity of the left branch |
| Gini_R | Impurity of the right branch |

The tree favors a valid split that reduces impurity. The actual feature
thresholds are learned from training data and depend on the trained version.

## 3. Producing a Prediction

A learner's features follow the learned conditions until they reach a leaf,
which is the final decision point. The predicted class is the class with the
highest weighted proportion at that leaf:

$$
\hat{y} = \operatorname*{arg\,max}_{k} p_k
$$

```text
Predicted Level = Class with the highest weighted proportion at the leaf
```

The resulting confidence is a model estimate, not the student's assessment
score or a guarantee that the prediction is correct.

## 4. Literacy and Numeracy Models Compared

| Item | Literacy | Numeracy |
|---|---|---|
| Algorithm | Decision Tree | Decision Tree |
| Training criterion | Gini impurity | Gini impurity |
| Assessment features | Reading score, oral-reading accuracy/WRP, reading speed, comprehension where applicable, attempts, previous score, recorded time, and intervention count | Numeracy score, attempts, previous score, and intervention count |
| Target labels | Frustration, Instructional, Independent | Beginning, Developing, Proficient, Advanced |
| Label basis | Saved valid Phil-IRI-referenced assessment levels | Project-defined completed-assessment score bands |
| Output | Supplementary literacy proficiency prediction | Supplementary numeracy proficiency prediction |

Only features with available data are included in a training run. The pipeline
uses median imputation for missing values. For oral-reading ML requests, the
current reading score and accuracy come from WRP; comprehension is sent as
missing rather than as a fabricated zero.

## 5. Official Assessment Score Formulas

These formulas calculate assessment scores. They are separate from the Gini
formula used to train the Decision Tree.

| Assessment | Score Formula |
|---|---|
| Oral Reading | `WRP = ((Total Words - Recorded Word Errors) / Total Words) * 100` |
| Silent Reading | `Comprehension Percentage = (Correct Answers / Total Questions) * 100` |
| Numeracy | `Numeracy Percentage = (Correct Answers / Total Questions) * 100` |

The denominators must be greater than zero for the respective calculation.

### Examples of Official Scores

```text
ORAL READING
Total Words = 104
Recorded Word Errors = 19
WRP = ((104 - 19) / 104) * 100
    = 81.73%
Word-reading level = Frustration

SILENT READING
Correct Answers = 2
Total Questions = 8
Comprehension Percentage = (2 / 8) * 100
                         = 25%
Comprehension level = Frustration

NUMERACY
Correct Answers = 12
Total Questions = 30
Numeracy Percentage = (12 / 30) * 100
                    = 40%
Numeracy level = Beginning
```

These examples apply the configured scoring rules. They do not demonstrate
the exact branches or predictions of a trained Decision Tree.

## 6. Short Defense Explanation

> We trained separate Decision Tree models for Literacy and Numeracy. Both use
> Gini impurity to learn splits that separate proficiency groups. Literacy uses
> reading-related features, while Numeracy uses mathematics scores and
> assessment history. During prediction, the learner's features follow the
> learned branches until the model produces a proficiency prediction. The
> formula-based assessment score remains the official result.

## 7. Possible Panel Questions

| Question | Suggested Answer |
|---|---|
| Do Literacy and Numeracy use different Decision Tree formulas? | They use the same learning method but separate training data, features, labels, and learned trees. |
| What does Gini calculate? | It measures how mixed the classes are within a training node. |
| How does the model choose a split? | It compares possible feature thresholds and favors splits that reduce weighted impurity. |
| Are the official score bands the actual learned tree branches? | The score bands define the target labels. The model learns its own thresholds from the training data. The actual branches must be inspected in the trained model. |
| Is model confidence the assessment score? | No. Confidence is a model estimate for its prediction; the assessment score comes from the scoring formula. |
| Does Decision Tree select each next question? | The current system selects adaptive literacy questions using implemented performance-based rules. It does not call Decision Tree to choose each next question. |
| Does high classification accuracy prove learning improvement? | It measures how well the model predicts the defined labels. Learning improvement requires separate outcome evidence. |
| Was the Advanced Numeracy level evaluated? | The previously supplied evaluation dataset had no Advanced examples, so those results do not establish performance for Advanced learners. Check the latest evaluation if the dataset has changed. |

## 8. Implementation and Technical References

| Reference | Purpose |
|---|---|
| [model_comparison.py](../ai_pgaals_ml/training/model_comparison.py) | Separate model training, balanced class weights, tuning, and validation |
| [MLPredictionService.php](../app/Support/MLPredictionService.php) | Features sent for prediction and supplementary prediction storage |
| [PhilIri.php](../app/Support/PhilIri.php) | Reading calculations and configured reading-level rules |
| [NumeracyProficiency.php](../app/Support/NumeracyProficiency.php) | Project-defined Numeracy proficiency bands |
| [Scikit-learn DecisionTreeClassifier](https://scikit-learn.org/stable/modules/generated/sklearn.tree.DecisionTreeClassifier.html) | Gini criterion, class weights, and split behavior |
| [Scikit-learn Decision Tree Mathematical Formulation](https://scikit-learn.org/stable/modules/tree.html#mathematical-formulation) | Mathematical explanation of training and leaf predictions |
