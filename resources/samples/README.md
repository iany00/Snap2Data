# Sample images

The landing page offers these with precomputed results: instant, free, and
still working when the daily budget is spent.

List them in `samples.json` (pick from the frozen eval set, already masked):

```json
[
  { "slug": "receipt-crumpled", "type": "receipt", "title": "Crumpled receipt", "source": "eval/dataset/receipt/frozen/r03.jpg" }
]
```

Then run `php artisan snap2data:samples`. It writes the resized image to
`public/samples/{slug}.jpg` and the result to `results/{slug}.json`. Results
stay frozen until the command runs again, so the GIF and the live demo match.
Check every result by hand before publishing: a false alarm on a sample is the
first thing a visitor sees.
