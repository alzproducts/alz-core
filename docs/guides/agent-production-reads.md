# Agent production reads

Agents query production with `bin/agent-db` as the role `agent_readonly`, which reads only the columns `database/agent-read/grants.sql` lists. The grants are the boundary: `default_transaction_read_only` is not a security boundary.

## Set-up (human, once)

Only after COR-393's production check returns no rows and the deploy that creates the role has run.

1. Install `psql`: `brew install libpq`.
2. Download the Supabase root certificate (Database settings, SSL configuration) to `~/.config/alz-core/supabase-root.crt`.
3. Create the Keychain item with a new random password (account: the Session pooler user; comment: the Session pooler host):
   `security add-generic-password -U -s alz-core-agent-db -a 'agent_readonly.<project-ref>' -j '<session pooler host>' -w`
4. Turn the password into a SCRAM verifier locally, so the plaintext never reaches Postgres's DDL log:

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

5. Enable login with the verifier in the dashboard SQL editor: `ALTER ROLE agent_readonly LOGIN PASSWORD 'SCRAM-SHA-256$4096:...';`
6. Confirm pgaudit is enabled (`SELECT extname FROM pg_extension WHERE extname = 'pgaudit';` returns a row).
7. `bin/agent-db -f database/agent-read/privilege-audit.sql` must print no rows. It skips a SECURITY DEFINER function only when the role holds `EXECUTE` on it by its own grant, as `database/agent-read/grants.sql` writes them, in a schema it holds `USAGE` on directly, and PUBLIC holds none; any other route to a definer function is reported.
8. Run one `bin/agent-db -c` query, then filter the dashboard's Postgres logs on `AUDIT`: an entry under `agent_readonly` must appear.

Revoke: `ALTER ROLE agent_readonly NOLOGIN;` in the dashboard SQL editor. To rotate, repeat steps 3 to 5.

## Known limits

The role can write large objects (`lo_from_bytea`, `lowrite` and the rest): PUBLIC can execute them and `supabase_admin` owns them, so no `REVOKE` run as `postgres` removes this. `bin/agent-db -f database/agent-read/known-limits.sql` lists them; every call is a `SELECT`, so the pgaudit `read` log records it.
