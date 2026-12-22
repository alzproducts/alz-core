#!/usr/bin/env bash
# The no-outbound.md journey: contact and lead against an `up --no-outbound` run, then the count of refused connections.
set -euo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd -P)"
VERIFY="$HERE/../verify"
DRAIN_SECONDS=90

DRAIN_PHP='$queues = array_unique(array_merge(...array_column(config("horizon.defaults"), "queue")));
$end = time() + '"$DRAIN_SECONDS"';
do {
    $left = array_sum(array_map(fn ($queue) => Illuminate\Support\Facades\Queue::size($queue), $queues));
    if ($left === 0) { echo "DRAINED"; return; }
    sleep(1);
} while (time() < $end);
echo "NOT DRAINED: {$left} jobs left";'

fail() {
    echo "FAIL $*"
    FAILED=1
}

v() { "$VERIFY" "$1" --evidence "$EVIDENCE" "${@:2}"; }

if [ "$#" -ne 2 ] || [ "$1" != --evidence ]; then
    echo 'Usage (cwd = the repo checkout): .agents/skills/verify/features/no-outbound.sh --evidence <dir>' >&2
    exit 64
fi
EVIDENCE="$2"
FAILED=0
command -v jq >/dev/null 2>&1 || { echo 'no-outbound: needs jq' >&2; exit 75; }
grep -qx 'no_outbound=yes' "$EVIDENCE/.verify/state.env" 2>/dev/null ||
    { echo 'no-outbound: wants a run brought up with --no-outbound' >&2; exit 75; }

drain() {
    local out
    out="$(v exec app -- php artisan tinker --no-interaction --execute="$DRAIN_PHP" || true)"
    case "$out" in *'NOT DRAINED'*) fail "$1: $out" ;; *DRAINED*) echo "ok $1: queue drained" ;; *) fail "$1: cannot read the queue: $out" ;; esac
}

# intentional: a reserved .invalid address, which the app's deliverability check refuses without a DNS lookup.
CONTACT="$(jq -nc --arg now "$(date -u +%Y-%m-%dT%H:%M:%SZ)" '{
    form: {name: "Verify Probe", email: "probe@verify.invalid", phone: "07700 900123", reason: "Other", message: "Verify probe message"},
    consent: {marketing: false, statistics: false, preferences: false, has_responded: true},
    context: {timestamp: $now},
    attribution: {gclid: "probe-gclid", msclkid: "probe-msclkid"}
}')"

submission=''
if response="$(v http --expect 200 POST /api/contact --data "$CONTACT")"; then
    submission="$(printf '%s\n' "$response" | sed 1d | jq -r '.. | .id? // empty' | head -1)"
fi
if [[ "$submission" =~ ^[0-9a-f-]{36}$ ]]; then
    echo "ok contact: submission $submission"
    drain contact
    v http --expect 202 POST /api/conversions/lead --data "{\"id\":\"$submission\",\"is_potential_quote\":false}" >/dev/null || fail 'lead: the request was refused'
    drain lead
    # intentional: the three actions this submission must create; a missing row fails like an unfinished one.
    if rows="$(v db "select action_type || ' ' || coalesce(ad_platform, '-') || ' ' || status as action from customer_service.contact_submission_actions where contact_submission_id = '$submission'")"; then
        for action in 'helpscout -' 'lead_received bing' 'lead_received google'; do
            if printf '%s\n' "$rows" | grep -q "^ *$action completed *\$"; then echo "ok $action: completed"; else fail "$action: not completed"; fi
        done
    else
        fail "actions: cannot read them: $rows"
    fi
else
    fail "contact: no submission id in the response: $response"
fi

refused="$(v exec outbound-guard -- iptables -nvxL OUTPUT | awk '$3 == "REJECT" { print $1 }' || true)"
case "$refused" in
    0) echo 'ok outbound: no connection attempted outside the run' ;;
    '') fail 'outbound: cannot read the refused-connection count' ;;
    *)
        fail "outbound: $refused packets refused on their way out of the run"
        cat "$EVIDENCE"/logs/app/*.log "$EVIDENCE"/logs/worker/*.log 2>/dev/null |
            grep -oE 'Could not resolve host: [^ ")]+|Failed to connect to [^ ]+' | sort | uniq -c || true
        ;;
esac

v note "no-outbound journey exit=$FAILED refused=${refused:-unknown}"
exit "$FAILED"
