# ClickUp tasks

A staff user saves their own ClickUp API key, lists the products team's ClickUp tasks and marks one complete; every ClickUp call uses the key they saved.

## Sub-features

- `clickup-api-key-save` validates a key against ClickUp's `GET /user` and stores it, encrypted, for the user.
- `clickup-tasks-list` returns the tasks of the products team list.
- `clickup-task-complete` moves one task to the complete status.

## How to get to it (user POV)

- The dashboard's ClickUp settings save the key with `POST /api/clickup/api-key`.
- The tasks panel calls `GET /api/clickup/tasks`, and its complete button calls `POST /api/clickup/tasks/{taskId}/complete`.

## Driving it with verify

Preconditions:

- `up` printed `base_url=` and `doctor` exits 0.
- `.agents/skills/verify/verify exec --evidence <dir> -- printenv CLICKUP_BASE_URL` prints `http://clickup-fake:8080/api/v2`.

- **Save key.** Run `.agents/skills/verify/verify http --evidence <dir> POST /api/clickup/api-key --data '{"api_key":"verify-placeholder"}' --expect 204`. Exit 0, and `logs/clickup-fake/requests.log` holds a `GET` line whose path ends `/user`.
- **List.** After the save, run `.agents/skills/verify/verify http --evidence <dir> GET /api/clickup/tasks`. Exit 0, `status=200`, a non-empty `data` array, and a log line `GET …/list/9000000001/task`.
- **Complete.** Take a `data[].id` from the list capture, then run `.agents/skills/verify/verify http --evidence <dir> POST /api/clickup/tasks/<id>/complete --expect 204`. Exit 0, and a log line `PUT …/task/<id>` whose body carries the complete status.
- **Proof.** The `http/` captures plus the fake's log lines; the log never holds `Authorization` or the saved key.

## Gotchas

- ClickUp calls go to the run's vendor fake (`clickup-fake`), which serves one fixed user and a fixed task set and keeps no writes: a completed task still lists as open.
- Save the key in each run before listing or completing.
- A run whose built commit predates `CLICKUP_BASE_URL` (a base run, or a branch not merged with `develop` since that seam landed) sends ClickUp calls to the real API: never drive these journeys there.
- A blank `CLICKUP_COMPLETE_STATUS=` line in the env file makes the complete route throw; with the key absent, the default `CLOSED` applies.
- Not driven: a rejected key, an unknown task id, and `GET` and `DELETE /api/clickup/api-key`, which reach no ClickUp endpoint.
