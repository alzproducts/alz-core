# No outbound calls

A storefront contact submission and the dashboard's "mark as lead" both complete on a local set-up without the app or the queue worker trying to reach anything outside it. This is [contact and lead](./contact-lead.md) in a run that refuses and counts every outside connection.

## Sub-features

- `up --no-outbound` gives every vendor setting a dummy value, except the secrets whose blank value turns an integration off.
- A connection or DNS lookup the app or worker sends out of the run is refused and counted, from boot.
- The script submits a contact and marks it a lead, draining the queue after each.

## How to get to it (user POV)

- The storefront's contact form, then "mark as lead" on the dashboard's contact submission view.

## Driving it with verify

Preconditions: a run brought up with `--no-outbound`, `doctor` exits 0, and `jq` on the host.

```bash
.agents/skills/verify/verify up --no-outbound --evidence <dir>
.agents/skills/verify/features/no-outbound.sh --evidence <dir>
```

- Pass: exit 0, with `ok` lines for the `helpscout`, `lead_received bing` and `lead_received google` actions and for `outbound`.

To prove it can fail, make a client dial out in the worker, on a run no contact has been submitted to yet, then run the script; it must exit 1 with a `FAIL outbound` line:

```bash
.agents/skills/verify/verify exec --evidence <dir> worker -- sed -i 's#\$conversationId = self::fakeConversationId();#& @file_get_contents("https://api.helpscout.net");#' app/Infrastructure/HelpScout/StandIns/StandInConversationWriteClient.php
```

## Gotchas

- The count never resets: after a failure, run `down` and `up` again. It counts packets, retries included, so read it as zero or not zero.
- A real email domain makes the app look up its mail server, which counts. The script submits a reserved `.invalid` address.
