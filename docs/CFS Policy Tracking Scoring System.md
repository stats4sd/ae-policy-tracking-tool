# CFS Policy Tracking: Scoring System

Nov 30, 2026 · @Dave Mills

## Overview

Each coded quotation gets one score from -4 to +5, which measures how far the statement moves from rhetoric to funded, enforced implementation. Sources: Scoring System Doc 1 (per-quotation scale) and Doc 2 (summary per recommendation), plus decisions in the Atlas.ti import tool spec.

- **Unit scored:** a quotation (extract) from a policy or legal document, linked to one or more CFS priority actions.
- **Alignment (1 to 4):** supports a CFS recommendation. An ordered ladder: Nominal, Programmatic, Institutionalized, Operationalized.
- **Going beyond (5):** exceeds normal CFS practice. Not a higher rung on the ladder: a flag that adds a bonus when aggregated.
- **Perverse incentive (-1 to -4):** undermines agroecological transition. The same ladder in reverse, aggregated separately as a penalty.
- **Constraint:** a capacity or system gap that limits implementation. Identified, not scored.
- **No 0 per quotation.** 0 only arises at recommendation level, when there is no evidence or the positives and negatives cancel out.

Score codes are labels, not points on one number line. They only behave like numbers within their own group: 1 to 4 and -1 to -4.

## Score levels

There are nine scores plus Constraint. Descriptions are drafted from Doc 1's criteria, with the spelling corrected.

| Score | Group | Name | Description |
| --- | --- | --- | --- |
| 5 | Going beyond | Exemplary | Meets the bar for Operationalized and goes beyond normal CFS practice: enforceable accountability, sanctions for non-compliance, rights-based remedies, results-based financing, or systemic innovation. |
| 4 | Alignment | Operationalized | Formally in place and backed by delivery arrangements: at least one of dedicated funding, measurable targets, a monitoring or reporting framework, a timeline, or an accountable agency. It is clear who does what, with what resources, by when. |
| 3 | Alignment | Institutionalized | Already in place and formally embedded in law, regulation or institutions, using binding language ("shall", "must", "establishes") and naming an authority with a clear mandate. May have no funding or KPIs. |
| 2 | Alignment | Programmatic | A commitment to act set out in a plan, strategy or programme ("will promote", "will support"). Looks forward; not binding, not legally established, no dedicated funding shown. |
| 1 | Alignment | Nominal | Recognises or describes the issue ("recognises", "acknowledges", "plays an important role") without committing to action, an implementing body, or any legal, budget or monitoring reference. |
| -1 | Perverse incentive | Nominally regressive | Language that reinforces harmful norms, exclusion or practices that undermine agroecology, with no policy mechanism attached. |
| -2 | Perverse incentive | Programmatically regressive | Planned or proposed measures that exclude, disadvantage or undermine agroecological transition, without legal standing. |
| -3 | Perverse incentive | Institutionally regressive | Harmful or exclusionary provisions written into law, regulation or formal governance, such as legal barriers or formal exclusion from decision-making. |
| -4 | Perverse incentive | Operationalized regressive | Harmful measures that are formally in place and funded, enforced or monitored, such as subsidies for harmful inputs or budgets for exclusionary programmes. |
| none | Constraint | Constraint | A capacity, infrastructure or system gap that limits implementation, without proposing a measure or reinforcing harm ("lack of…", "limited capacity to…"). |

## Aggregation to recommendation level

A recommendation's score is its highest alignment score, minus the size of its most severe perverse-incentive score, plus 1 if any quotation scores 5. Doc 1 and Doc 2 do not conflict on scoring; they differ only on this step, and this rule replaces Doc 2's fixed -1/-2 deduction.

```latex
R_k = \max(A_k) + \min(P_k) + E_k
```

- A = scores 1 to 4 on the recommendation's quotations; 0 if there are none.
- P = scores -1 to -4; 0 if there are none. Its minimum is the most severe, so adding it subtracts that score's size.
- E = 1 if at least one quotation scores 5, otherwise 0. Further 5s add nothing.
- Constraints are left out.
- Possible range per recommendation: -4 to 5. The country index (APII) stays the mean of R1 to R5.

### Worked examples

| Quotation scores for one recommendation | Highest 1–4 | Most severe -1 to -4 | Any 5 | Score |
| --- | --- | --- | --- | --- |
| 1, 2, 2, 3 | 3 | none | no | 3 |
| 2, 3, -1, -2 | 3 | -2 | no | 1 |
| 3, 4, 5, 5 | 4 | none | yes | 5 |
| 4, 5, -4 | 4 | -4 | yes | 1 |
| -1, -3 | none | -3 | no | -3 |
| 5 only | none | none | yes | 1 |
| Constraints only, or no quotations | none | none | no | 0 |

Doc 2's Kenya example for R3 (alignment 2, systemic fertiliser subsidy) still gives 0 if that subsidy scores -2. If it scores -4, as Doc 1's own -4 example (a subsidy) suggests, R3 becomes -2.

## Import tool decisions

The Atlas.ti importer stores the per-quotation score only. Aggregation is a separate, later feature, so the import must keep everything it needs.

- One score for each priority action on an extract (decided 2026-12-08), from the nine values above, or Constraint. No 0. An extract can have a different score for each of its priority actions. A score must belong to a priority action.
- Kenya's sub-levels 4.1, 4.2 and 4.3 all become 4. The original code names stay in the import staging tables as a record of where each score came from.
- 5 is stored as its own value, never converted to 4 + 1, so aggregation can tell it apart.
- Constraint is a tenth score category with no numeric value, left out of all arithmetic (decided 2026-11-30).
- Atlas does not record which score goes with which priority action. One score is applied to every priority action of its quotation. When a quotation has several distinct scores and the pairing with its priority actions is unknown, the importer never guesses: a person pairs them in the review queue.
- Decided 2026-11-30: the `scores` table gets a group field (alignment, going beyond, perverse incentive, constraint), so aggregation does not depend on the sign or size of the value.

## Open questions and issues in the source docs

The questions below need a team decision before the aggregation feature is built; the issues are fixes to Doc 1.

### Aggregation

- [ ] Which set of quotations is aggregated: all documents in a country assessment, or each policy instrument separately? Doc 2 talks about both.
- [ ] Does a 5 with no alignment score ("5 only" above) give 1? Under Doc 1 a 5 implies Operationalized, so 5 may be the better result.
- [ ] Is the penalty capped? Doc 2 capped it at 2; this rule allows up to 4.
- [ ] Should the qualitative bands in Doc 2 (e.g. "Moderate integration" for 2.6) be redefined for the -4 to 5 range?
- [x] Constraint: a score category or a separate flag on the extract? Decided 2026-11-30: a score category.

### Fixes to Doc 1

- Typos in the first table: "Institutionnalized", "Operationnalized", "Examplary", "Normally regressive".
- Level 4 says "Institutionalized AND resourced", then accepts any one element (a timeline alone would do). The bar may be too low.
- Two of the three examples for 3 read as Programmatic ("will be granted", "Strengthening…").
- Two of the three examples for -1 are tagged as constraints and should be replaced.
- No example yet for -3.
