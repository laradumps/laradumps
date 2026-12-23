## LaraDumps

LaraDumps records what this app just did, per request: route, status, timing, exceptions with source, queries with N+1, duplicate and slow flags and file:line, Livewire and Inertia updates, jobs, mail, HTTP calls, logs and the developer's `ds()` dumps.

- To debug a request, a slow page, extra queries or an exception, read what LaraDumps recorded before reading log files or guessing from code.
- With the `laradumps` MCP server connected: `lens_requests` to find the request, then `lens_request` with its id (or `latest`). `analyze_profiler` shows where its time went; `get_dumps` and `get_logs` show `ds()` output and logs.
- Without it: `php artisan lens:requests --issues`, then `php artisan lens:context {id}` (the `debug-using-lens` skill has the full workflow).
- When nothing matches, ask the developer to reload the page or rerun the command: records are kept 10 minutes.
- To inspect a value while debugging, add `ds($value)` and ask the developer to rerun; remove the call when done.
