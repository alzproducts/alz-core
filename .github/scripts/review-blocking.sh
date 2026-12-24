#!/usr/bin/env bash
#
# review-blocking.sh — recount one PR's blocking review comments, post the
# `review-blocking` commit status on its head, move its Linear issue between
# In Review and Changes Requested, and keep the issue's awaiting-decision label.
#
# Vendored: `~/.agents/bin/review-blocking sync` copies this file, its jq
# module (review-blocking.jq, beside it) and the workflow into each repo;
# edit the harness copy in ~/.agents/bin/lib/review-blocking/ only.
# It ships outside the harness, so it meets the CLI contract by hand.
#
# Usage: review-blocking.sh [--report] [--repo OWNER/NAME] [--pr N] [--owner LOGIN]
#   --repo   default $REPO, then $GITHUB_REPOSITORY
#   --pr     default $PR_NUMBER
#   --owner  the reviewer whose labels count; default $REVIEW_OWNER_LOGIN
#   --report print {repo, pr, owner, head_ref, head_sha, issue, count,
#            awaiting_count, items} as JSON and write nothing (no status, no
#            Linear call)
# Env: GH_TOKEN for gh; LINEAR_API_KEY, the Linear credential, read only here.
#   An empty key, a closed PR or a fork PR skips the Linear step.
#
# Counted: an unresolved review thread holding a comment by the owner that
# applies (blocking), [blocking] or \[blocking\], alone or among other
# decorations; a top-level PR comment or
# review body by the owner carrying the label that is not hidden. Agent-marked
# bodies, quotes and code never count (review-blocking.jq).
#
# Before counting (not with --report), each unresolved thread whose latest
# comment is the owner's '<Name> (agent) resolved: ' reply is resolved; a
# failed resolve posts a failure status and exits 1. The reply then gets an eyes
# reaction, so a thread the owner reopens after it stays open.
#
# Linear: count > 0 with the issue In Review → Changes Requested; count 0 with
# the issue in Changes Requested → In Review; any other state is left alone.
# In every state the issue carries the awaiting-decision label exactly while an
# item awaits the owner's answer to an agent's reply (review-blocking.jq). A
# team without that label fails the job once an item needs it. A PR closed
# unmerged (PR_ACTION=closed) awaits nothing: its label goes, its state stays.
# A failed Linear step adds "Linear not updated" to the status description, so
# `review-blocking sweep` runs the job again.
# Every run recounts from scratch, so re-running is always safe.
#
# Exit: 0 done, 1 failed (see action:), 64 usage, 69 gh, jq or curl missing.
set -euo pipefail

RB_DIR=$(CDPATH='' cd -P -- "$(dirname -- "${BASH_SOURCE[0]}")" >/dev/null && pwd)
RB_LINEAR_URL="${REVIEW_BLOCKING_LINEAR_URL:-https://api.linear.app/graphql}"
RB_CONTEXT=review-blocking
RB_LABEL=awaiting-decision

RB_POSTED=""  # set once the status is posted, so a later failure amends it
rb_fail() {  # <exit> <message> <cause> <fix> <action>
    printf 'review-blocking: %s\ncause: %s\nfix: %s\naction: %s\n' "$2" "$3" "$4" "$5" >&2
    [[ -z "${GITHUB_ACTIONS:-}" ]] || printf '::error::review-blocking: %s\n' "$2" >&2
    # shellcheck disable=SC2310  # best effort: the job already fails
    [[ -z "$RB_POSTED" ]] || rb_status "$RB_DESC; Linear not updated" >/dev/null 2>&1 || true
    exit "$1"
}
rb_usage() {
    rb_fail 64 "$1" "the call is missing or misstates an argument" \
        "usage: review-blocking.sh [--report] [--repo OWNER/NAME] [--pr N] [--owner LOGIN]" fix-call
}

RB_REPORT=0
RB_REPO="${REPO:-${GITHUB_REPOSITORY:-}}"
RB_PR="${PR_NUMBER:-}"
RB_OWNER="${REVIEW_OWNER_LOGIN:-}"
while [[ $# -gt 0 ]]; do
    case "$1" in
        --report) RB_REPORT=1 ;;
        --repo|--pr|--owner)
            [[ $# -ge 2 ]] || rb_usage "$1 needs a value"
            case "$1" in --repo) RB_REPO=$2 ;; --pr) RB_PR=$2 ;; *) RB_OWNER=$2 ;; esac
            shift ;;
        -h|--help) sed -n '2,/^set -euo/p' "${BASH_SOURCE[0]}" | sed '$d; s/^# \{0,1\}//'; exit 0 ;;
        *) rb_usage "unknown argument: $1" ;;
    esac
    shift
done
[[ "$RB_REPO" =~ ^[A-Za-z0-9._-]+/[A-Za-z0-9._-]+$ ]] || rb_usage "no repo as OWNER/NAME (got '${RB_REPO}')"
[[ "$RB_PR" =~ ^[1-9][0-9]*$ ]] || rb_usage "no PR number (got '${RB_PR}')"
[[ "$RB_OWNER" =~ ^[A-Za-z0-9-]+$ ]] \
    || rb_usage "no reviewer login (got '${RB_OWNER}'); set the REVIEW_OWNER_LOGIN repo variable or pass --owner"
for tool in gh jq curl; do
    command -v "$tool" >/dev/null 2>&1 || rb_fail 69 "$tool not found on PATH" "the runner lacks it" "install $tool" escalate
done

RB_TMP=$(mktemp -d "${TMPDIR:-/tmp}/review-blocking.XXXXXX")
trap 'rm -rf "$RB_TMP"' EXIT

# ------------------------------------------------------------------ GitHub read

rb_page() {  # <out> <connection> <fields> — every page of one PR connection
    local q
    q="query(\$owner: String!, \$name: String!, \$pr: Int!, \$endCursor: String) {
  repository(owner: \$owner, name: \$name) { pullRequest(number: \$pr) { headRefName headRefOid state isCrossRepository
    $2(first: 100, after: \$endCursor) { pageInfo { hasNextPage endCursor } nodes { $3 } } } } }"
    gh api graphql --paginate -f query="$q" -f owner="${RB_REPO%%/*}" -f name="${RB_REPO#*/}" -F pr="$RB_PR" \
        >"$1" 2>"$RB_TMP/gh.err" \
        || rb_fail 1 "cannot read $2 of $RB_REPO#$RB_PR: $(head -c 300 "$RB_TMP/gh.err")" \
            "gh is not authenticated, the PR does not exist, or GitHub is unreachable" \
            "check the token and the PR number, then re-run (nothing was written)" retry
}

rb_page "$RB_TMP/threads.json" reviewThreads \
    'id isResolved comments(first: 100) { nodes { id url body author { login } reactions(content: EYES) { totalCount } } }'
rb_page "$RB_TMP/comments.json" comments 'id url body isMinimized createdAt author { login }'
rb_page "$RB_TMP/reviews.json" reviews 'id url body isMinimized submittedAt author { login }'

# shellcheck disable=SC2016  # jq program; $names are jq variables
jq -n --slurpfile t "$RB_TMP/threads.json" --slurpfile c "$RB_TMP/comments.json" --slurpfile r "$RB_TMP/reviews.json" '
    def pr($f): [$f[] | .data.repository.pullRequest];
    if (pr($t) | length) == 0 or pr($t)[0] == null then error("no such pull request") else . end
    | {head: pr($t)[0],
       threads: [pr($t)[].reviewThreads.nodes[] | {id, isResolved, comments: .comments.nodes}],
       comments: [pr($c)[].comments.nodes[] | . + {created_at: .createdAt}],
       reviews: [pr($r)[].reviews.nodes[] | . + {created_at: .submittedAt}]}' \
    >"$RB_TMP/pr.json" 2>"$RB_TMP/jq.err" \
    || rb_fail 1 "cannot read the review comments of $RB_REPO#$RB_PR: $(head -c 300 "$RB_TMP/jq.err")" \
        "the GraphQL response was not the expected shape" "re-run; nothing was written" escalate

# ------------------------------------------------------------------ resolved replies

# A thread whose latest comment is the owner's '<Name> (agent) resolved: '
# reply is resolved here, before the count: resolving fires no event, so this
# run is the one that must see it closed. --report writes nothing. A failed
# resolve fails the job, so the PR shows a red check, not a silent open thread.
if [[ "$RB_REPORT" == 0 ]]; then
    jq -L "$RB_DIR" --arg owner "$RB_OWNER" 'include "review-blocking"; resolved_replies($owner) | map(select(.seen | not))' \
        "$RB_TMP/pr.json" >"$RB_TMP/replies.json"
    jq -r '.[] | select(.isResolved | not) | .id' "$RB_TMP/replies.json" >"$RB_TMP/resolve.ids"
    rb_resolve() {  # <thread id>
        # shellcheck disable=SC2016  # GraphQL variables, not shell
        local q='mutation($id: ID!) { resolveReviewThread(input: {threadId: $id}) { thread { isResolved } } }'
        gh api graphql -f query="$q" -f id="$1" >"$RB_TMP/resolve.json" 2>"$RB_TMP/gh.err"
    }
    # A comment adds no commit, so the head keeps its last status: post
    # failure, so an earlier success cannot pass the gates.
    rb_resolve_failed() {
        gh api -X POST "repos/$RB_REPO/statuses/$(jq -r .head.headRefOid "$RB_TMP/pr.json")" -f state=failure \
            -f context="$RB_CONTEXT" -f description="Cannot resolve a thread closed by a resolved reply; see the run" \
            >/dev/null 2>&1 || true
    }
    while IFS= read -r tid; do
        # shellcheck disable=SC2310  # the failure is reported here
        { rb_resolve "$tid" && jq -e '.data.resolveReviewThread.thread.isResolved == true' "$RB_TMP/resolve.json" >/dev/null 2>&1; } \
            || { rb_resolve_failed; rb_fail 1 "cannot resolve thread $tid on $RB_REPO#$RB_PR, whose latest comment is a resolved reply: $(head -c 300 "$RB_TMP/gh.err")" \
                "the workflow token lacks contents: write or pull-requests: write, or GitHub refused the resolve" \
                "grant both (re-sync with ~/.agents/bin/review-blocking sync), then re-run the job" escalate; }
        echo "resolved: thread $tid (latest comment is a resolved reply)"
    done <"$RB_TMP/resolve.ids"
    jq --rawfile ids "$RB_TMP/resolve.ids" '($ids | split("\n") | map(select(. != ""))) as $r
        | .threads |= map(.id as $i | if any($r[]; . == $i) then .isResolved = true else . end)' \
        "$RB_TMP/pr.json" >"$RB_TMP/pr2.json" && mv "$RB_TMP/pr2.json" "$RB_TMP/pr.json"
    # After the resolves, so a failed run marks nothing and the next one tries again.
    # shellcheck disable=SC2016  # GraphQL variables, not shell
    RB_MARK='mutation($id: ID!) { addReaction(input: {subjectId: $id, content: EYES}) { reaction { content } } }'
    while IFS= read -r rid; do
        gh api graphql -f query="$RB_MARK" -f id="$rid" >/dev/null 2>"$RB_TMP/gh.err" \
            || echo "warning: cannot mark resolved reply $rid as handled, so a reopened thread would be resolved again: $(head -c 300 "$RB_TMP/gh.err")"
    done < <(jq -r '.[].reply // empty' "$RB_TMP/replies.json")
fi

# shellcheck disable=SC2016  # jq program; $names are jq variables
jq -L "$RB_DIR" --arg repo "$RB_REPO" --argjson pr "$RB_PR" --arg owner "$RB_OWNER" '
    include "review-blocking";
    .head as $head
    | blocking_items($owner) as $items
    | {repo: $repo, pr: $pr, owner: $owner, head_ref: $head.headRefName, head_sha: $head.headRefOid,
       open: (($head.state // "OPEN") == "OPEN"), fork: ($head.isCrossRepository == true),
       issue: ($head.headRefName | branch_issue),
       count: ($items | length), awaiting_count: ($items | awaiting_count), items: $items}' "$RB_TMP/pr.json" >"$RB_TMP/report.json" 2>"$RB_TMP/jq.err" \
    || rb_fail 1 "cannot count the blocking comments of $RB_REPO#$RB_PR: $(head -c 300 "$RB_TMP/jq.err")" \
        "the GraphQL response was not the expected shape, or review-blocking.jq is missing beside this script" \
        "re-run; if it repeats, re-sync the vendored files with ~/.agents/bin/review-blocking sync" escalate

if [[ "$RB_REPORT" == 1 ]]; then
    cat "$RB_TMP/report.json"
    exit 0
fi

RB_COUNT=$(jq -r .count "$RB_TMP/report.json")
RB_AWAITING=$(jq -r .awaiting_count "$RB_TMP/report.json")
RB_SHA=$(jq -r .head_sha "$RB_TMP/report.json")
RB_ISSUE=$(jq -r '.issue // ""' "$RB_TMP/report.json")

# ------------------------------------------------------------------ status

if [[ "$RB_AWAITING" -gt 0 ]]; then
    # `review-blocking sweep` reads the awaiting count back from this wording.
    RB_STATE=failure
    RB_DESC="$RB_COUNT blocking ($RB_AWAITING awaiting your decision)"
elif [[ "$RB_COUNT" -gt 0 ]]; then
    RB_STATE=failure
    RB_DESC="$RB_COUNT unresolved blocking review comment(s): fix, then resolve or hide each"
else
    RB_STATE=success
    RB_DESC="No unresolved blocking review comments"
fi
RB_TARGET=()
[[ -z "${GITHUB_RUN_ID:-}" ]] \
    || RB_TARGET=(-f "target_url=${GITHUB_SERVER_URL:-https://github.com}/$RB_REPO/actions/runs/$GITHUB_RUN_ID")
rb_status() {  # <description>
    gh api -X POST "repos/$RB_REPO/statuses/$RB_SHA" -f state="$RB_STATE" -f context="$RB_CONTEXT" \
        -f description="$1" ${RB_TARGET[@]+"${RB_TARGET[@]}"} >/dev/null 2>"$RB_TMP/gh.err"
}
# shellcheck disable=SC2310  # the failure is reported here
rb_status "$RB_DESC" \
    || rb_fail 1 "cannot post the $RB_CONTEXT status on $RB_SHA: $(head -c 300 "$RB_TMP/gh.err")" \
        "the token lacks statuses: write (a fork PR's token is read-only), or GitHub is unreachable" \
        "re-run; nothing was written" retry
RB_POSTED=1
echo "status: $RB_CONTEXT $RB_STATE on $RB_SHA ($RB_COUNT blocking)"

# ------------------------------------------------------------------ Linear

if [[ -z "$RB_ISSUE" ]]; then
    echo "linear: skipped (head branch names no issue)"
    exit 0
fi
# A closed PR's old branch, or a fork's branch name, never moves an issue.
RB_OPEN=$(jq -r .open "$RB_TMP/report.json")
if [[ "$RB_OPEN" != true && "${PR_ACTION:-}" != closed ]]; then
    echo "linear: skipped (the PR is not open)"
    exit 0
fi
[[ "$RB_OPEN" == true ]] || RB_AWAITING=0
if [[ $(jq -r .fork "$RB_TMP/report.json") == true ]]; then
    echo "linear: skipped (fork PR)"
    exit 0
fi
if [[ -z "${LINEAR_API_KEY:-}" ]]; then
    echo "linear: skipped (LINEAR_API_KEY is empty)"
    exit 0
fi

# The key goes in a header file, never on a command line.
(umask 077 && printf 'Authorization: %s\n' "$LINEAR_API_KEY" >"$RB_TMP/auth.hdr")

rb_linear() {  # <out> <payload-json>
    printf '%s' "$2" >"$RB_TMP/payload.json"
    curl -sS --max-time 30 -X POST "$RB_LINEAR_URL" -H "@$RB_TMP/auth.hdr" -H 'Content-Type: application/json' \
        --data-binary "@$RB_TMP/payload.json" >"$1" 2>"$RB_TMP/curl.err" \
        || rb_fail 1 "the Linear API call failed: $(head -c 300 "$RB_TMP/curl.err")" \
            "Linear is unreachable" "re-run; the $RB_CONTEXT status is already posted" retry
    jq -e . "$1" >/dev/null 2>&1 \
        || rb_fail 1 "the Linear API returned no JSON: $(head -c 300 "$1")" \
            "Linear is down or a proxy answered" "re-run; the $RB_CONTEXT status is already posted" retry
    ! jq -e 'any(.errors[]?; .extensions.code? == "RATELIMITED" or ((.message // "") | test("rate limit"; "i")))' "$1" >/dev/null 2>&1 \
        || rb_fail 1 "Linear refused the call for its rate limit: $(jq -c '[.errors[].message]' "$1")" \
            "every session using this Linear key shares one hourly request limit, and it is used up; the key is fine" \
            "re-run the job after the limit resets, within the hour, or let review-blocking sweep do it; the $RB_CONTEXT status is already posted" retry
}

# The label lookup covers the workspace, so a team label and a workspace label both serve.
# shellcheck disable=SC2016  # GraphQL variables, not shell
rb_linear "$RB_TMP/issue.json" "$(jq -nc --arg id "$RB_ISSUE" --arg label "$RB_LABEL" '{query: "query($id: String!, $label: String!) { issue(id: $id) { id identifier state { name } labels(first: 100) { nodes { id name } } team { id states(first: 100) { nodes { id name } } } } issueLabels(first: 100, filter: { name: { eqIgnoreCase: $label } }) { nodes { id team { id } } } }", variables: {id: $id, label: $label}}')"
if jq -e '(.errors // []) | length > 0' "$RB_TMP/issue.json" >/dev/null 2>&1; then
    if jq -e '[.errors[].message] | any(test("not found"; "i"))' "$RB_TMP/issue.json" >/dev/null; then
        echo "linear: skipped (no Linear issue $RB_ISSUE)"
        exit 0
    fi
    rb_fail 1 "Linear refused the read of $RB_ISSUE: $(jq -c '[.errors[].message]' "$RB_TMP/issue.json")" \
        "LINEAR_API_KEY is invalid or lacks access to the issue's team" \
        "replace the LINEAR_API_KEY secret, then re-run; the $RB_CONTEXT status is already posted" escalate
fi
jq -e '.data.issue' "$RB_TMP/issue.json" >/dev/null 2>&1 || { echo "linear: skipped (no Linear issue $RB_ISSUE)"; exit 0; }

RB_FROM=$(jq -r '.data.issue.state.name // ""' "$RB_TMP/issue.json")
RB_TO=""
RB_FROM_LC=$(printf '%s' "$RB_FROM" | tr '[:upper:]' '[:lower:]')
if [[ "$RB_OPEN" != true ]]; then :
elif [[ "$RB_COUNT" -gt 0 && "$RB_FROM_LC" == "in review" ]]; then RB_TO="Changes Requested"
elif [[ "$RB_COUNT" -eq 0 && "$RB_FROM_LC" == "changes requested" ]]; then RB_TO="In Review"; fi
RB_STATE_ID=""
if [[ -n "$RB_TO" ]]; then
    RB_STATE_ID=$(jq -r --arg n "$RB_TO" \
        'first(.data.issue.team.states.nodes[] | select((.name | ascii_downcase) == ($n | ascii_downcase)) | .id) // ""' \
        "$RB_TMP/issue.json")
    [[ -n "$RB_STATE_ID" ]] || rb_fail 1 "$RB_ISSUE's team has no workflow state named $RB_TO" \
        "the team was never given the $RB_TO status" \
        "add a started-type $RB_TO state between In Progress and In Review in the team's Linear workflow; the $RB_CONTEXT status is already posted" escalate
fi

RB_HELD_ID=$(jq -r --arg l "$RB_LABEL" 'first((.data.issue.labels.nodes // [])[] | select((.name | ascii_downcase) == $l) | .id) // ""' "$RB_TMP/issue.json")
RB_ADD_ID="" RB_DROP_ID="" RB_NO_LABEL=0
if [[ "$RB_AWAITING" -eq 0 ]]; then RB_DROP_ID=$RB_HELD_ID
elif [[ -z "$RB_HELD_ID" ]]; then
    RB_ADD_ID=$(jq -r '.data.issue.team.id as $t
        | first((.data.issueLabels.nodes // [])[] | select(.team == null or .team.id == $t) | .id) // ""' "$RB_TMP/issue.json")
    [[ -n "$RB_ADD_ID" ]] || RB_NO_LABEL=1
fi

# One update carries every change, and none is sent when nothing changed.
RB_INPUT=$(jq -nc --arg s "$RB_STATE_ID" --arg a "$RB_ADD_ID" --arg d "$RB_DROP_ID" '
    (if $s != "" then {stateId: $s} else {} end) + (if $a != "" then {addedLabelIds: [$a]} else {} end)
    + (if $d != "" then {removedLabelIds: [$d]} else {} end)')
if [[ "$RB_INPUT" != "{}" ]]; then
    # shellcheck disable=SC2016  # GraphQL variables, not shell
    rb_linear "$RB_TMP/update.json" "$(jq -nc --arg id "$(jq -r .data.issue.id "$RB_TMP/issue.json")" --argjson input "$RB_INPUT" \
        '{query: "mutation($id: String!, $input: IssueUpdateInput!) { issueUpdate(id: $id, input: $input) { success } }", variables: {id: $id, input: $input}}')"
    jq -e '.data.issueUpdate.success == true' "$RB_TMP/update.json" >/dev/null 2>&1 \
        || rb_fail 1 "Linear refused updating $RB_ISSUE with $RB_INPUT: $(head -c 300 "$RB_TMP/update.json")" \
            "the key lacks write access to the issue" \
            "re-run once the key can write; the $RB_CONTEXT status is already posted" escalate
fi
if [[ -n "$RB_TO" ]]; then echo "linear: $RB_ISSUE $RB_FROM -> $RB_TO"; else echo "linear: $RB_ISSUE stays $RB_FROM"; fi
[[ -z "$RB_ADD_ID" ]] || echo "linear: $RB_ISSUE gains $RB_LABEL"
[[ -z "$RB_DROP_ID" ]] || echo "linear: $RB_ISSUE loses $RB_LABEL"
[[ "$RB_NO_LABEL" == 0 ]] || rb_fail 1 "$RB_ISSUE awaits the owner's decision, but its team has no $RB_LABEL label" \
    "the label was never created in Linear" \
    "create the label $RB_LABEL in the team (or the workspace) in Linear, then re-run; the $RB_CONTEXT status is already posted" escalate
