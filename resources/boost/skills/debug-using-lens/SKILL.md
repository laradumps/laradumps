---
name: debug-using-lens
description: >
  Use this skill to find and fix N+1 queries, slow pages, extra queries or a regression against a saved baseline
  in a Laravel app with LaraDumps Lens, by reading what Lens recorded through Artisan commands. Use it whenever
  the user pastes a "Lens:" report or a "Lens context" block, mentions Lens or a baseline, or asks why a page got
  slower, runs more queries or throws.
compatibility: Requires laradumps/laradumps with Lens and APP_DEBUG=true, outside a git worktree (see Git worktrees). With Sail, run the commands with `vendor/bin/sail artisan`.
---

## Git worktrees

In a git worktree that is not the main checkout (one made with `git worktree add`), LaraDumps turns itself off: Lens records nothing and the automatic observers (queries, logs, jobs and the rest) do not run. Only explicit `ds()` calls still reach the desktop app. The `lens:*` commands then exit with 1 and say so, and `php artisan ds:check` shows `Git worktree: off`.

Do not turn it on yourself. Several worktrees running at once with Lens and every observer on can use a lot of CPU, memory and disk. Tell the user that Lens is off in this worktree, and debug with `ds()` or in the main checkout. Only the user turns it on, with `LARADUMPS_WORKTREE=true` in that worktree's `.env`.

## Pasted "Lens context" block

When the user pastes text that starts with `Lens context ·` (the Lens "Copy for AI" action), run its last line before you answer, for example:
```bash
php artisan lens:context a1b2c3 --item=7
```
The pasted text is a short summary; the command prints the full, redacted report: request, route and controller, summary, exceptions, query shapes, dumps, adapter screens and, when the user copied a Livewire component, its state, with the selected item first and in full. Answer from that report.

## Workflow

1. Find the request:
   ```bash
   php artisan lens:requests --issues
   php artisan lens:requests --route="GET /orders"
   ```
2. Read everything Lens recorded for it in one Markdown report. Use `--item` with an item id from the report to see that item in full:
   ```bash
   php artisan lens:context {id}
   php artisan lens:context {id} --item={item}
   ```
3. Read its queries, grouped by SQL shape (values become `?`, so 30 runs of one query are one line):
   ```bash
   php artisan lens:queries {id}
   ```
4. Drill into the shape that matters: its code, its trace, EXPLAIN and the table's indexes:
   ```bash
   php artisan lens:queries {id} --shape=N --explain
   ```
5. Fix the code, ask the user to reload the page (or request it yourself when it needs no login), then check:
   ```bash
   php artisan lens:compare "GET /orders"
   ```
   It exits with 2 while the run is worse than the baseline. Repeat until it exits 0 and the report's "Done when" holds.

## Reading the output

- `N+1` on a shape: the same SQL ran with different values from one place. Eager load the relation (`->with()`, `->load()`), or move the query out of the loop.
- `(past the cap: counted, not kept)`: Lens keeps the first 50 queries of a request in full and only counts the rest by shape.
- `N more, run with --item: …` at the end of `lens:context`: the report hit its size cap; the listed ids are the items left out.
- `cold`: the first run of a route after the commit changed. Views compile and caches fill, so its time is not compared; counts still are.
- A compare shows time only when both runs are warm and it moved 20% and 10 ms or more. Query counts and shapes are exact.

## Limits

- Lens keeps each page's requests 10 minutes after its last request. When an id is gone, load the page again and use the new id from `lens:requests`.
- Baselines stay until the user removes them in the Lens drawer (Settings).
- Prefer these commands to other debug tools when the report came from Lens: they read the same run the user saw.
