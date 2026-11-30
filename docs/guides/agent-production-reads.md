# Agent production reads

Agents read production through `bin/agent-db` as the Postgres role `agent_readonly`. The role's grants are the boundary: `USAGE` on the allowlisted schemas and column-level `SELECT` on the columns `database/agent-read/grants.sql` lists, nothing else. Its `default_transaction_read_only` and `statement_timeout` are session defaults only, which the role can `SET` back: `default_transaction_read_only` is not a security boundary. `pgaudit.log = 'read'` logs every query the role runs, and only a superuser can change it.

## How it is kept

- A migration creates the role `NOLOGIN`. It never grants anything.
- `database/agent-read/grants.sql` is the Read allowlist. A listener runs it after every forward `migrate`, including a run with nothing pending: locally, in CI, in verify and on deploy. The file revokes everything the role holds, then grants exactly what it lists. A view a later migration drops and recreates gets its grants back on the same run, and a grant made by hand is undone on the next deploy.
- A new table or column stays unreadable until `grants.sql` lists it. Every grant names its columns, so `SELECT *` fails on every relation.
- `database/agent-read/privilege-audit.sql`, run as the role, lists every privilege it can use beyond its own grants and the PUBLIC set accepted for every role (`CONNECT` and `TEMPORARY` on the database, `USAGE` on `public`, catalog reads): any role attribute or membership, any write or `CREATE`, any read reached through PUBLIC, and any executable `SECURITY DEFINER` function. No rows means clean. CI runs it as the role after migrating and fails on any row, and the human step below runs it in production.

## Known limit: large-object writes

The role can store data in production as large objects: PUBLIC can execute `lo_from_bytea`, `lo_create`, `lowrite`, `lo_put` and the other large-object write functions, and the role can `SET` its read-only default off. `supabase_admin` owns those functions, so a `REVOKE ... FROM PUBLIC` run as `postgres` does nothing, locally or in production. `database/agent-read/known-limits.sql` lists them; CI prints it for information only. Every such call is a `SELECT`, so the role's pgaudit `read` log records it: that log is the detection.

## Changing the allowlist

Edit `database/agent-read/grants.sql`. No migration is needed: the next `migrate` applies it. PR review is the check on what it lists:

- Name every column; never grant `SELECT` on a whole table or on all tables in a schema.
- Only the nine business schemas: `catalog`, `linnworks`, `shopwired`, `operations`, `reviews_io`, `marketing`, `checkout`, `customer_service` and `quickbooks`.
- Leave out every column that identifies a person or their parcel (names, emails, phones, street, town, postcode, IP addresses, ad click IDs, tracking numbers, date of birth, user agent, company names on orders and customers, staff identifiers such as `added_by` and `updated_by`), every customer-written free-text column, and every secret or token.
- Grant `json`/`jsonb` columns only in the file's Product JSON block, which names no order, customer, basket, contact or call relation.
- Keep opaque keys (order reference, external IDs, `customer_id`), supplier business names and system-written error text.

## One-time production set-up (human)

Do this only after both of these are true:

- COR-393's production check returns no rows.
- The deploy that creates the role has run.

PUBLIC must not be able to execute any `SECURITY DEFINER` function before the role can log in.

1. **Install `psql`:** `brew install libpq`. The wrapper also finds Homebrew's keg-only `/opt/homebrew/opt/libpq/bin/psql`.
2. **Place the Supabase root certificate:**
   - In the dashboard, open Database settings, then SSL configuration, then Download certificate.
   - Save the file as `~/.config/alz-core/supabase-root.crt`.
   - The wrapper connects with `sslmode=verify-full` against it.
3. **Create the Keychain item.**
   - The account is the Session pooler user, `agent_readonly.<project-ref>`.
   - The comment is the Session pooler host from the dashboard's Connect panel.
   - The password is new and random; `-w` given last makes `security` prompt for it.

   ```bash
   security add-generic-password -U -s alz-core-agent-db -a 'agent_readonly.<project-ref>' -j '<session pooler host>' -w
   ```

4. **Turn the password into a SCRAM verifier** on this machine, so the plaintext never reaches Postgres or its DDL log. Hosted Supabase logs DDL and masks only the plaintext `PASSWORD '...'` form.

   ```bash
   security find-generic-password -s alz-core-agent-db -w | python3 -c '
   import base64, hashlib, hmac, os, sys
   pw = sys.stdin.read().rstrip("\n").encode(); salt = os.urandom(16); it = 4096
   salted = hashlib.pbkdf2_hmac("sha256", pw, salt, it)
   client = hmac.new(salted, b"Client Key", "sha256").digest()
   server = hmac.new(salted, b"Server Key", "sha256").digest()
   b = lambda x: base64.b64encode(x).decode()
   print(f"SCRAM-SHA-256${it}:{b(salt)}${b(hashlib.sha256(client).digest())}:{b(server)}")'
   ```

5. **Set the verifier and enable login** in the dashboard SQL editor:

   ```sql
   ALTER ROLE agent_readonly LOGIN PASSWORD 'SCRAM-SHA-256$4096:...';
   ```

6. **Confirm pgaudit is enabled.** `SELECT extname FROM pg_extension WHERE extname = 'pgaudit';` must return a row. If it doesn't, enable pgaudit under Database, then Extensions. Whether production needs the extension created for the role's `AUDIT` entries is unverified until the first audited query shows one.
7. **Audit the role's production privileges** through the wrapper. It must print no rows:

   ```bash
   bin/agent-db -f database/agent-read/privilege-audit.sql
   ```

   Then list the known limits. Rows here are expected (see Known limit above), not a failure:

   ```bash
   bin/agent-db -f database/agent-read/known-limits.sql
   ```

8. **Check the audit trail.** Run one `bin/agent-db -c` query on allowlisted columns. In the dashboard's Postgres logs, filter on `AUDIT`: an entry for that query under `agent_readonly` must appear. The entries are kept 7 days on Pro.

## Revoke

Run this in the dashboard SQL editor:

```sql
ALTER ROLE agent_readonly NOLOGIN;
```

The wrapper's next connection fails, and the next deploy leaves the role `NOLOGIN`. A re-run of the migration never changes an existing role. Delete the Keychain item (`security delete-generic-password -s alz-core-agent-db`) if login stays off. To rotate the password, repeat steps 3 to 5 with a new password.
