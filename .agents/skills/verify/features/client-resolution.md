# Client resolution

With `APP_ENV=local` and blank vendor credentials, nothing in the app can hold a client that talks to a real vendor. The script resolves every `App\` container binding in the run's app. Each vendor client must turn out to be one of:

- `stand-in`: a class under a `StandIns` namespace;
- `vendor-fake`: ClickUp alone, whose only host must be the run's `clickup-fake`. Every ClickUp call takes a user's own key, so a blank set-up has none to send;
- `missing-config`: an `InvalidConfigurationException`, printed with the setting it names.

Anything else fails, as does any binding, client or not, that holds a URL on an outside host.

## Sub-features

- Every other vendor setting is filled with a dummy ([`vendor-settings.txt`](./vendor-settings.txt)), so only the blank credential can stop a client.
- A client is known by its name, or by the script's `ClientNames::OUTSIDE_THE_PATTERN`. A listed class that is no longer bound fails.

## How to get to it (user POV)

- A developer's fresh checkout, whose `.env` holds no vendor secret.

## Driving it with verify

Preconditions: a run brought up with `verify up` (with or without `--no-outbound`), and `doctor` exits 0.

```bash
.agents/skills/verify/features/client-resolution.sh --evidence <dir>
```

- Pass: exit 0 and a last line ending `0 failed`.

To prove it can fail, point one binding at production inside the container and run it again; it must exit 1 with `FAIL` lines naming `api.clickup.com`:

```bash
.agents/skills/verify/verify exec --evidence <dir> app -- sed -i "s#self::configString('clickup.base_url', \('https[^']*'\))#\1#" app/Providers/ClickUpServiceProvider.php
```

## Gotchas

- ClickUp's production URL is its default outside a verify run, so a user's key saved on a local set-up does reach ClickUp. This journey does not cover that.
- That edit stays in the container: run `down` before any other journey.
