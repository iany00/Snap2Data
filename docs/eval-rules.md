# Eval rules

How `php artisan snap2data:eval` decides whether a reading is right. The
implementation is `app/Eval/Comparer.php`; this file and that class must agree.

## What is compared

Every leaf field of the ground truth and of the reading: top-level fields
(`total`, `merchant`, …) and every cell of every row (`lines.2.unit_price`).

- A field that is empty in both the truth and the reading is **not counted**:
  fields that are not on the document do not inflate accuracy.
- A field that is empty in the truth but filled in the reading is **wrong**
  (the model invented it).
- A field that is filled in the truth but empty in the reading is **wrong**
  (the model did not read it), even if it was marked unreadable. Marking it
  unreadable makes it a *caught* misread, not a correct field.

## Normalization

| Kind | Fields | Equal when |
|---|---|---|
| number | amounts, quantities, VAT rates, break minutes | same decimal value: `12.5` = `12.50` = `12.500` |
| clock | `start`, `end` | same minute of the day: `8:30` = `08:30` |
| duration | `hours`, `total_hours` | same number of minutes: `7.5` = `7:30` |
| date, code | `date`, `week_start`, `currency`, `kind` | same text, case-insensitive (dates are ISO `YYYY-MM-DD`) |
| bool | `prices_include_vat` | same truth value |
| free text | `merchant`, `description`, `person`, `activity` | similarity ≥ 0.9 after folding |

**Folding** for free text: Unicode decomposition with diacritics removed,
lower case, repeated whitespace collapsed, trimmed. **Similarity** is
1 − Levenshtein distance / length of the longer string, counted in bytes after
folding (so `€` counts as three characters). Text longer than 255 bytes, where
Levenshtein stops, uses PHP's `similar_text` percentage instead. So "Cafea  boabe" and
"cafea boabe" are equal, and one wrong character in ten is still accepted
(0.9), two are not. That tolerance also accepts "Lapte 1.5%" for "Lapte 3.5%":
free text is scored leniently on purpose, and the numbers that matter are in
the number fields.

The same normalization decides when Haiku and Sonnet disagree in the cascade
(`app/Extraction/Support/FieldValue.php`), so `8:30` and `08:30` are never a
disagreement.

## Matching rows

Rows are matched before their cells are compared, so one missing line does not
make every following line wrong.

1. Each truth row is matched to the predicted row **at the same position** if
   their match keys agree.
2. Otherwise to the **best-agreeing unmatched** predicted row.
3. A truth row still unmatched after that takes the predicted row **at the same
   position**, if no other truth row took it: a row whose key was misread or
   left empty is still compared cell by cell, and costs one wrong field, not five.
4. Otherwise it is **missing**: all its cells count as wrong.

Match keys: receipt lines by `description` (text similarity ≥ 0.8), VAT rows by
`rate` (same number: `9` = `9.00`), timesheet rows by `date` (same date). An
empty key never agrees.

A predicted row matched to no truth row is an **extra row**: it counts as one
wrong field.

## Metrics

| Metric | Definition |
|---|---|
| Fields correct | correct fields / counted fields |
| Lines correct | truth lines matched to a row whose every cell is correct / truth lines (`lines` only, not VAT rows) |
| Documents fully correct | documents with no wrong field and no extra row / documents |
| Misreads caught | wrong fields the user was told to look at / wrong fields (see below) |
| Misreads missed | wrong fields shown as `ok`: what the user would have trusted |
| False alarms | correct fields that were still marked `suspect`, `invalid` or `unreadable` |
| Escalated | documents where the cascade called the second model |
| Failed readings | documents where no model returned a usable reading (their fields count as wrong and caught) |
| Cost / document | sum of `usage` × the prices in `config/snap2data.php`, divided by documents |
| Latency p50 / p95 | per document, sum of the API calls |

A wrong field is **caught** when:

- it is a cell of a matched row, or a top-level field, and **that field** was
  not `ok` (a flag on the whole collection does not count for it);
- it belongs to a **missing** row and the collection was not `ok`;
- it is an **extra** row and the collection or one of the row's cells was not `ok`;
- **every reading failed**: the UI says nothing could be read and shows an
  empty form, so nothing is trusted by mistake.

A flag on a *different* field does not count. If an extra line makes the sum
disagree with the total, the total turns red, but the extra line is still
*missed*: the user is not pointed at it.

## Runs and splits

- Each configuration runs **3 times** by default (`--runs`). Tables show the mean
  and, when runs differ, the range `[min–max]`.
- `dev` images are for tuning prompts. `frozen` images are only for reporting;
  prompts are never changed because of a frozen result.
- With n ≈ 20 the numbers are indicative. A difference of one or two fields is noise.
