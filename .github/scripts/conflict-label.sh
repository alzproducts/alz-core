#!/usr/bin/env bash
# Vendored by ~/.agents/bin/conflict-label sync; edit only the harness's own
# ~/.agents/.github/scripts/conflict-label.sh and re-sync. It ships outside
# the harness, so it sources nothing outside its own repo (AGN-521).
#
# Labels the open PRs into the repo's trunk that a push left conflicted
# (AGN-498), for the conflict-label workflow; the resolve-conflict cloud
# scheduled task fires on the label.
#
# GitHub recomputes mergeability against the base branch's new head after a
# push, lazily, reading UNKNOWN meanwhile. It does not move a PR's baseRefOid,
# which stays at the PR's last head push (AGN-525: agents#1021 read CONFLICTING
# with base fe9801e while develop was at b6d15d4), so baseRefOid says nothing
# about whether mergeability is current. A push run waits one interval for the
# recompute to start, then polls `gh pr list` until no PR reads UNKNOWN, and
# adds `conflict` to each CONFLICTING PR that carries neither `conflict` nor
# `conflict-needs-tom`, and removes both labels from each MERGEABLE PR that
# carries either (AGN-566). At the poll cap it acts on the PRs whose
# mergeability is known, logs the UNKNOWN ones and exits 0; the next push or
# the daily run picks them up. A PR in a GitHub stack is never labelled: a
# trunk merge on one layer leaves the layers above it behind, so a stack is
# rebased whole by `work restack` (AGN-724).
#
# A resolver run swaps `conflict` for `conflict-resolving` until it ends
# (AGN-890). While that label is under CL_STALE old the PR is left alone; older,
# the run is dead: a CONFLICTING PR gets `conflict` in its place and a MERGEABLE
# one loses it. The daily run (no PUSHED_BRANCH, no PR_NUMBER) also takes off and
# adds again a `conflict` older than CL_STALE, which fires the resolver anew for
# a PR whose first run never started. CL_STALE must outlast the longest resolver
# run: each one up to January 2027 took under an hour, verification included.
#
# Env: GH_TOKEN; REPO (owner/name); BASE (default: main when the repo's
# .claude/settings.local.json or, failing that, .claude/settings.json sets
# env.BRANCH_FROM_MAIN true, else develop); PUSHED_BRANCH (on a push
# run, the pushed branch: a push to any branch but BASE exits 0 untouched);
# PR_NUMBER (on a pull_request run, the pushed PR: the run waits one interval
# first, as a push run does, then polls and acts on that PR alone, so another
# PR's label call never fails the check run on this PR's head);
# TARGET_SHA (the pushed SHA, logged to tie the run to it; empty: the base
# branch's current head);
# CL_INTERVAL (seconds between polls, default 20); CL_CAP (seconds of polling,
# default 180); CL_STALE (seconds, default 7200: see above).
# Exit: 0 done, cap reached and non-trunk push included; 1 a gh call or the
# trunk lookup failed (see action:); 64 usage; 69 gh or jq missing.
set -euo pipefail

CL_ROOT=$(CDPATH='' cd -P -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." >/dev/null && pwd)

cl_fail() {  # <code> <what> <cause> <fix> <action>
    printf 'conflict-label: %s\ncause: %s\nfix: %s\naction: %s\n' "$2" "$3" "$4" "$5" >&2
    exit "$1"
}

cl_trunk() {  # the first settings file defining BRANCH_FROM_MAIN, even as "", decides: true is main, else develop
    local f v
    for f in "$CL_ROOT/.claude/settings.local.json" "$CL_ROOT/.claude/settings.json"; do
        [[ -f "$f" ]] || continue
        v=$(jq -r '.env // {} | if has("BRANCH_FROM_MAIN") then "set:" + (.BRANCH_FROM_MAIN | tostring) else empty end' "$f") || return 1
        [[ -n "$v" ]] || continue
        if [[ "$v" == set:true ]]; then echo main; else echo develop; fi
        return 0
    done
    echo develop
}

cl_stale() {  # <pr> <label> — prints true when the label was last added over CL_STALE seconds ago, else false; 1 when unreadable
    local at
    at=$(gh api "repos/$REPO/issues/$1/events?per_page=100" --paginate \
        --jq ".[] | select(.event == \"labeled\" and .label.name == \"$2\") | .created_at" | tail -n 1) || return 1
    jq -nr --arg at "$at" --argjson max "$CL_STALE" '$at != "" and now - ($at | fromdate) > $max'
}

cl_unlabel() {  # <pr> <label> — 0 removed, 2 already gone (404: another run or the resolver took it), 1 failed
    local err
    if err=$(gh api -X DELETE "repos/$REPO/issues/$1/labels/$2" 2>&1 >/dev/null); then return 0; fi
    [[ "$err" != *"HTTP 404"* ]] || return 2
    printf '%s\n' "$err" >&2
    return 1
}

for tool in gh jq; do
    command -v "$tool" >/dev/null 2>&1 ||
        cl_fail 69 "$tool is not installed" "the runner image lacks $tool" "install $tool in a step before this one" escalate
done

REPO=${REPO:-}
BASE=${BASE:-}
PUSHED_BRANCH=${PUSHED_BRANCH:-}
PR_NUMBER=${PR_NUMBER:-}
TARGET_SHA=${TARGET_SHA:-}
CL_INTERVAL=${CL_INTERVAL:-20}
CL_CAP=${CL_CAP:-180}
CL_STALE=${CL_STALE:-7200}
[[ "$REPO" =~ ^[A-Za-z0-9._-]+/[A-Za-z0-9._-]+$ ]] ||
    cl_fail 64 "REPO must be owner/name: ${REPO:-<unset>}" "the workflow did not pass github.repository" "set REPO" fix-call
[[ -z "$PR_NUMBER" || "$PR_NUMBER" =~ ^[1-9][0-9]*$ ]] ||
    cl_fail 64 "PR_NUMBER must be a PR number: $PR_NUMBER" "the workflow passed something else" "pass the pull_request number or leave it empty" fix-call
[[ "$CL_INTERVAL" =~ ^[1-9][0-9]*$ && "$CL_CAP" =~ ^[0-9]+$ && "$CL_STALE" =~ ^[1-9][0-9]*$ ]] ||
    cl_fail 64 "CL_INTERVAL and CL_STALE must be positive integers and CL_CAP a whole number" "got '$CL_INTERVAL', '$CL_STALE' and '$CL_CAP'" \
        "unset them for the defaults (20, 7200 and 180)" fix-call

if [[ -z "$BASE" ]]; then
    # shellcheck disable=SC2310  # intentional: cl_fail handles the failure
    BASE=$(cl_trunk) ||
        cl_fail 1 "cannot resolve the trunk" "jq could not read BRANCH_FROM_MAIN from $CL_ROOT/.claude" \
            "fix the repo's .claude settings JSON, or set BASE" escalate
fi
if [[ -n "$PUSHED_BRANCH" && "$PUSHED_BRANCH" != "$BASE" ]]; then
    echo "skip: the push was to $PUSHED_BRANCH; the trunk is $BASE"
    exit 0
fi
if [[ -z "$TARGET_SHA" ]]; then
    TARGET_SHA=$(gh api "repos/$REPO/branches/$BASE" --jq .commit.sha) ||
        cl_fail 1 "cannot read the head of $BASE" "gh api failed: the token, the network or the branch name" \
            "re-run the workflow" retry
fi
[[ "$TARGET_SHA" =~ ^[0-9a-f]{40}$ ]] ||
    cl_fail 64 "TARGET_SHA must be a full SHA: $TARGET_SHA" "the push event or branch read gave no SHA" "pass the pushed SHA" fix-call
echo "repo: $REPO"
echo "base: $BASE"
echo "target_sha: $TARGET_SHA"
[[ -z "$PR_NUMBER" ]] || echo "pr: #$PR_NUMBER"

# Unsettled: GitHub has not finished computing mergeability.
UNSETTLED='[.[] | select(.mergeable == "UNKNOWN")]'
polls=$((CL_CAP / CL_INTERVAL + 1))
list='[]'
capped=true
if [[ -n "$PUSHED_BRANCH" || -n "$PR_NUMBER" ]]; then sleep "$CL_INTERVAL"; fi
for ((poll = 1; poll <= polls; poll++)); do
    list=$(gh pr list --repo "$REPO" --base "$BASE" --state open --limit 1000 --json number,mergeable,baseRefOid,labels) ||  # gh-porcelain-lint: allow vendored into Actions runners, which have gh but no gh-wrapper
        cl_fail 1 "gh pr list failed on poll $poll" "the token, the network or a GitHub outage" "re-run the workflow" retry
    if [[ -n "$PR_NUMBER" ]]; then list=$(jq -c --argjson n "$PR_NUMBER" '[.[] | select(.number == $n)]' <<<"$list"); fi
    pending=$(jq -r "$UNSETTLED"' | map("#\(.number) \(.mergeable) base \((.baseRefOid // "none")[0:7])") | join(", ")' <<<"$list")
    if [[ -z "$pending" ]]; then
        echo "poll $poll: every open PR's mergeability is known"
        capped=false
        break
    fi
    echo "poll $poll: not settled: $pending"
    if ((poll < polls)); then sleep "$CL_INTERVAL"; fi
done
if [[ "$capped" == true ]]; then
    echo "cap: stopped after ${CL_CAP}s; left unlabelled until a later run: $pending"
fi

# Conflicted PRs: "<number> <label>", the label being the one that decides, or none.
# shellcheck disable=SC2016  # intentional: $l is a jq variable
CONFLICTED='.[] | select(.mergeable == "CONFLICTING") | [.labels[].name] as $l
    | "\(.number) \(first(("conflict-needs-tom", "conflict-resolving", "conflict") | select(IN($l[]))) // "none")"'
daily=false
[[ -n "$PUSHED_BRANCH$PR_NUMBER" ]] || daily=true
to_label=()
already=()
failed=()
while read -r n label; do
    [[ -n "$n" ]] || continue
    stale=false
    if [[ "$label" == conflict-resolving || ("$label" == conflict && "$daily" == true) ]]; then
        # shellcheck disable=SC2310  # intentional: a failed read is recorded
        if ! stale=$(cl_stale "$n" "$label"); then failed+=("#$n"); continue; fi
    fi
    if [[ "$label" == none || "$stale" == true ]]; then
        to_label+=("$n $label")
    elif [[ "$label" == conflict-resolving ]]; then
        echo "being resolved: #$n"
    else
        already+=("#$n")
    fi
done < <(jq -r "$CONFLICTED" <<<"$list")
((${#already[@]} == 0)) || echo "already labelled: ${already[*]}"

for entry in ${to_label[@]+"${to_label[@]}"}; do
    read -r n label <<<"$entry"
    if ! stack=$(gh api "repos/$REPO/pulls/$n" --jq '.stack.number // "none"'); then failed+=("#$n"); continue; fi
    if [[ "$stack" != none ]]; then
        echo "stacked: #$n is in stack $stack; run work restack --pr $n"
        # A dead run's label would keep merge-gate waiting for it.
        [[ "$label" == conflict-resolving ]] || continue
    fi
    if [[ "$label" != none ]]; then
        rc=0
        # shellcheck disable=SC2310  # intentional: its status is the answer
        cl_unlabel "$n" "$label" || rc=$?
        if [[ "$rc" == 2 ]]; then echo "left alone: #$n lost $label during this run"; continue; fi
        if [[ "$rc" != 0 ]]; then failed+=("#$n"); continue; fi
        echo "stale: #$n carried $label for over ${CL_STALE}s"
    fi
    [[ "$stack" == none ]] || continue
    # REST, not gh pr edit: it creates the label on first use and needs no projects scope.
    if gh api -X POST "repos/$REPO/issues/$n/labels" -f 'labels[]=conflict' >/dev/null; then
        echo "labelled: #$n conflict"
    else
        failed+=("#$n")
    fi
done
((${#to_label[@]} > 0)) || echo "labelled: none"
if ((${#failed[@]} > 0)); then
    cl_fail 1 "adding conflict failed on ${failed[*]}" "gh api refused the PR read, the label events or a label call: token permissions or the network" \
        "check the workflow's issues and pull-requests write permissions, then re-run" retry
fi

# Mergeable again (AGN-566): "<number> <label>" for each conflict label to drop.
# shellcheck disable=SC2016  # intentional: $n is a jq variable
CLEARED='.[] | select(.mergeable == "MERGEABLE") | .number as $n
    | .labels[].name | select(IN("conflict", "conflict-needs-tom", "conflict-resolving")) | "\($n) \(.)"'
unfailed=()
while read -r n label; do
    [[ -n "$n" ]] || continue
    if [[ "$label" == conflict-resolving ]]; then
        # shellcheck disable=SC2310  # intentional: a failed read is recorded
        if ! stale=$(cl_stale "$n" "$label"); then unfailed+=("#$n"); continue; fi
        if [[ "$stale" != true ]]; then echo "being resolved: #$n"; continue; fi
    fi
    rc=0
    # shellcheck disable=SC2310  # intentional: its status is the answer
    cl_unlabel "$n" "$label" || rc=$?
    if [[ "$rc" == 1 ]]; then unfailed+=("#$n"); else echo "unlabelled: #$n $label"; fi
done < <(jq -r "$CLEARED" <<<"$list")
if ((${#unfailed[@]} > 0)); then
    cl_fail 1 "removing a conflict label failed on ${unfailed[*]}" "gh api refused the label call: token permissions or the network" \
        "check the workflow's issues and pull-requests write permissions, then re-run" retry
fi
