---
name: debug-using-lens
description: >
  Use this skill to find and fix N+1 queries, slow pages, extra queries or a regression against a saved baseline
  in a Laravel app with LaraDumps Lens, by reading what Lens recorded through Artisan commands. Use it whenever
  the user pastes a "Lens:" report, mentions Lens or a baseline, or asks why a page got slower or runs more queries.
compatibility: Requires laradumps/laradumps with Lens and APP_DEBUG=true. With Sail, run the commands with `vendor/bin/sail artisan`.
---

## Workflow

1. Find the request:
   ```bash
   php artisan lens:requests --issues
   php artisan lens:requests --route="GET /orders"
   ```
2. Read its queries, grouped by SQL shape (values become `?`, so 30 runs of one query are one line):
   ```bash
   php artisan lens:queries {id}
   ```
3. Drill into the shape that matters: its code, its trace, EXPLAIN and the table's indexes:
   ```bash
   php artisan lens:queries {id} --shape=N --explain
   ```
4. Fix the code, ask the user to reload the page (or request it yourself when it needs no login), then check:
   ```bash
   php artisan lens:compare "GET /orders"
   ```
   It exits with 2 while the run is worse than the baseline. Repeat until it exits 0 and the report's "Done when" holds.

## Reading the output

- `N+1` on a shape: the same SQL ran with different values from one place. Eager load the relation (`->with()`, `->load()`), or move the query out of the loop.
- `(past the cap: counted, not kept)`: Lens keeps the first 50 queries of a request in full and only counts the rest by shape.
- `cold`: the first run of a route after the commit changed. Views compile and caches fill, so its time is not compared; counts still are.
- A compare shows time only when both runs are warm and it moved 20% and 10 ms or more. Query counts and shapes are exact.

## Limits

- Lens keeps each page's requests 10 minutes after its last request. When an id is gone, load the page again and use the new id from `lens:requests`.
- Baselines stay until the user removes them in the Lens drawer (Settings).
- Prefer these commands to other debug tools when the report came from Lens: they read the same run the user saw.
