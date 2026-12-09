#!/usr/bin/env bash
#
# review-blocking.sh — recount one PR's blocking review comments, post the
# `review-blocking` commit status on its head, and move its Linear issue
# between In Review and Changes Requested (AGN-395).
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
#   --report print {repo, pr, owner, head_ref, head_sha, issue, count, items}
#            as JSON and write nothing (no status, no Linear call)
# Env: GH_TOKEN for gh; LINEAR_API_KEY, the Linear credential, read only here.
#   An empty key, a closed PR or a fork PR skips the Linear step.
#
# Counted: an unresolved review thread holding a comment by the owner that
# applies (blocking), [blocking] or \[blocking\]; a top-level PR comment or
# review body by the owner carrying the label that is not hidden. Agent-marked
# bodies, quotes and code never count (review-blocking.jq).
#
# Linear: count > 0 with the issue In Review → Changes Requested; count 0 with
# the issue in Changes Requested → In Review; any other state is left alone.
# Every run recounts from scratch, so re-running is always safe.
#
# Exit: 0 done, 1 failed (see action:), 64 usage, 69 gh, jq or curl missing.
set -euo pipefail

RB_DIR=$(CDPATH='' cd -P -- "$(dirname -- "${BASH_SOURCE[0]}")" >/dev/null && pwd)
RB_LINEAR_URL="${REVIEW_BLOCKING_LINEAR_URL:-https://api.linear.app/graphql}"
RB_CONTEXT=review-blocking

rb_fail() {  # <exit> <message> <cause> <fix> <action>
    printf 'review-blocking: %s\ncause: %s\nfix: %s\naction: %s\n' "$2" "$3" "$4" "$5" >&2
    [[ -z "${GITHUB_ACTIONS:-}" ]] || printf '::error::review-blocking: %s\n' "$2" >&2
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
    'id isResolved comments(first: 100) { nodes { url body author { login } } }'
rb_page "$RB_TMP/comments.json" comments 'id url body isMinimized author { login }'
rb_page "$RB_TMP/reviews.json" reviews 'id url body isMinimized author { login }'

# shellcheck disable=SC2016  # jq program; $names are jq variables
jq -n -L "$RB_DIR" --arg repo "$RB_REPO" --argjson pr "$RB_PR" --arg owner "$RB_OWNER" \
    --slurpfile t "$RB_TMP/threads.json" --slurpfile c "$RB_TMP/comments.json" --slurpfile r "$RB_TMP/reviews.json" '
    include "review-blocking";
    def pr($f): [$f[] | .data.repository.pullRequest];
    if (pr($t) | length) == 0 or pr($t)[0] == null then error("no such pull request") else . end
    | pr($t)[0] as $head
    | {threads: [pr($t)[].reviewThreads.nodes[] | {id, isResolved, comments: .comments.nodes}],
       comments: [pr($c)[].comments.nodes[]], reviews: [pr($r)[].reviews.nodes[]]}
    | blocking_items($owner) as $items
    | {repo: $repo, pr: $pr, owner: $owner, head_ref: $head.headRefName, head_sha: $head.headRefOid,
       open: (($head.state // "OPEN") == "OPEN"), fork: ($head.isCrossRepository == true),
       issue: ($head.headRefName | [match("(?:^|[^A-Za-z0-9])([A-Za-z]{2,10}-[0-9]+)(?![0-9])").captures[0].string]
           | if length == 0 then null else (.[0] | ascii_upcase) end),
       count: ($items | length), items: $items}' >"$RB_TMP/report.json" 2>"$RB_TMP/jq.err" \
    || rb_fail 1 "cannot count the blocking comments of $RB_REPO#$RB_PR: $(head -c 300 "$RB_TMP/jq.err")" \
        "the GraphQL response was not the expected shape, or review-blocking.jq is missing beside this script" \
        "re-run; if it repeats, re-sync the vendored files with ~/.agents/bin/review-blocking sync" escalate

if [[ "$RB_REPORT" == 1 ]]; then
    cat "$RB_TMP/report.json"
    exit 0
fi

RB_COUNT=$(jq -r .count "$RB_TMP/report.json")
RB_SHA=$(jq -r .head_sha "$RB_TMP/report.json")
RB_ISSUE=$(jq -r '.issue // ""' "$RB_TMP/report.json")

# ------------------------------------------------------------------ status

if [[ "$RB_COUNT" -gt 0 ]]; then
    RB_STATE=failure
    RB_DESC="$RB_COUNT unresolved blocking review comment(s): fix, then resolve or hide each"
else
    RB_STATE=success
    RB_DESC="No unresolved blocking review comments"
fi
RB_TARGET=()
[[ -z "${GITHUB_RUN_ID:-}" ]] \
    || RB_TARGET=(-f "target_url=${GITHUB_SERVER_URL:-https://github.com}/$RB_REPO/actions/runs/$GITHUB_RUN_ID")
gh api -X POST "repos/$RB_REPO/statuses/$RB_SHA" -f state="$RB_STATE" -f context="$RB_CONTEXT" \
    -f description="$RB_DESC" ${RB_TARGET[@]+"${RB_TARGET[@]}"} >/dev/null 2>"$RB_TMP/gh.err" \
    || rb_fail 1 "cannot post the $RB_CONTEXT status on $RB_SHA: $(head -c 300 "$RB_TMP/gh.err")" \
        "the token lacks statuses: write (a fork PR's token is read-only), or GitHub is unreachable" \
        "re-run; nothing was written" retry
echo "status: $RB_CONTEXT $RB_STATE on $RB_SHA ($RB_COUNT blocking)"

# ------------------------------------------------------------------ Linear

if [[ -z "$RB_ISSUE" ]]; then
    echo "linear: skipped (head branch names no issue)"
    exit 0
fi
# A closed PR's old branch, or a fork's branch name, never moves an issue.
if [[ $(jq -r .open "$RB_TMP/report.json") != true ]]; then
    echo "linear: skipped (the PR is not open)"
    exit 0
fi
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
}

# shellcheck disable=SC2016  # GraphQL variables, not shell
rb_linear "$RB_TMP/issue.json" "$(jq -nc --arg id "$RB_ISSUE" '{query: "query($id: String!) { issue(id: $id) { id identifier state { name } team { states(first: 100) { nodes { id name } } } } }", variables: {id: $id}}')"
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
if [[ "$RB_COUNT" -gt 0 && "$RB_FROM_LC" == "in review" ]]; then RB_TO="Changes Requested"
elif [[ "$RB_COUNT" -eq 0 && "$RB_FROM_LC" == "changes requested" ]]; then RB_TO="In Review"; fi
if [[ -z "$RB_TO" ]]; then
    echo "linear: $RB_ISSUE stays $RB_FROM"
    exit 0
fi

RB_STATE_ID=$(jq -r --arg n "$RB_TO" \
    'first(.data.issue.team.states.nodes[] | select((.name | ascii_downcase) == ($n | ascii_downcase)) | .id) // ""' \
    "$RB_TMP/issue.json")
[[ -n "$RB_STATE_ID" ]] || rb_fail 1 "$RB_ISSUE's team has no workflow state named $RB_TO" \
    "the team was never given the $RB_TO status" \
    "add a started-type $RB_TO state between In Progress and In Review in the team's Linear workflow; the $RB_CONTEXT status is already posted" escalate

# shellcheck disable=SC2016  # GraphQL variables, not shell
rb_linear "$RB_TMP/update.json" "$(jq -nc --arg id "$(jq -r .data.issue.id "$RB_TMP/issue.json")" --arg s "$RB_STATE_ID" \
    '{query: "mutation($id: String!, $stateId: String!) { issueUpdate(id: $id, input: {stateId: $stateId}) { success } }", variables: {id: $id, stateId: $s}}')"
jq -e '.data.issueUpdate.success == true' "$RB_TMP/update.json" >/dev/null 2>&1 \
    || rb_fail 1 "Linear refused moving $RB_ISSUE to $RB_TO: $(head -c 300 "$RB_TMP/update.json")" \
        "the key lacks write access to the issue" \
        "re-run once the key can write; the $RB_CONTEXT status is already posted" escalate
echo "linear: $RB_ISSUE $RB_FROM -> $RB_TO"
