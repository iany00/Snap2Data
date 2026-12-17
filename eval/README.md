# Eval dataset

```
eval/dataset/
  receipt/
    dev/       ~5 images: prompts are tuned on these
    frozen/    ~10 images: only for the numbers in the README
  timesheet/
    dev/
    frozen/
```

Each image (`.jpg`, `.png` or `.webp`) has a ground-truth file with the same
name: `r01.jpg` → `r01.json`. The JSON has exactly the shape the model returns
(see `app/Extraction/Schema/*Schema.php`), written by hand from the photo:

```json
{
  "merchant": "Corner Grocer",
  "date": "2026-11-03",
  "currency": "EUR",
  "prices_include_vat": true,
  "lines": [
    { "description": "Apples", "quantity": "0.456", "unit_price": "3.20", "line_total": "1.46", "kind": "product" },
    { "description": "Loyalty discount", "quantity": null, "unit_price": null, "line_total": "-2.00", "kind": "discount" }
  ],
  "vat_rates": [{ "rate": "9", "base": "22.44", "amount": "2.02" }],
  "vat_total": "2.02",
  "total": "24.46",
  "unreadable_fields": []
}
```

Write the truth as the document **says**, not as it should add up: if a till
printed a wrong total, the truth has the wrong total. Use `null` for what is
not on the document.

## Rules for the images

- **Only images made for this project.** Own receipts, and timesheets written
  for it (by me and, with their consent, one or two other people, so it is not
  only one handwriting).
- **Mask before committing:** the last digits of card numbers, loyalty IDs,
  receipt / till numbers and the exact time of purchase. Mask on the original,
  before any copy is made.
- **No personal data** of anyone else. Timesheets use invented names.
- **Vary the conditions on purpose:** dim light, an angle, crumpled paper, hurried
  handwriting. A set of clean scans says nothing.
- Never tune prompts on `frozen`. If a frozen image shows a problem, add a
  similar image to `dev` and tune there.

## Licence

The images and ground-truth files in this directory are released under
[CC0 1.0](https://creativecommons.org/publicdomain/zero/1.0/).

## Running

```bash
php artisan snap2data:eval --split=dev --runs=1                 # while tuning
php artisan snap2data:eval --config=haiku,sonnet,cascade,cascade@2576 --runs=3   # for the README
```

The command prints the worst-case cost and asks before calling the API.
Raw results, including every wrong field, go to `eval/results/` (not committed).
