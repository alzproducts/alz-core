# Blocking-label rules for PR review comments, and the one
# branch-to-issue mapping, in one home: bin/pr-comments,
# bin/pr-state, iv_issue_id (bin/lib/issue-verification.sh) and the vendored
# review-blocking.sh all include this file, and `bin/review-blocking sync`
# copies it into each repo beside the script.

# The issue ID a head branch names, upper-cased, or null. chore/* and
# release/* name none. Otherwise the branch is `<type>/<id>-...` (one prefix
# segment, as references/branching.md builds it; <id> is a Linear ID such as
# agn-12 or a GitHub issue number) or bare `<team>-<n>-...` (as in
# con-39-...); the ID ends the branch or is followed by `-`.
def branch_issue: ascii_downcase as $b
    | if ($b | test("^(chore|release)/")) then null
      else [$b | match("^(?:[^/]+/((?:[a-z]+-)?[0-9]+)|([a-z]+-[0-9]+))(?:-|$)").captures[].string
            | select(. != null)] | first // null | if . == null then null else ascii_upcase end
      end;

# A body opening with an agent marker: '<Name> (agent)' or 'Agent merge'.
# Agents post as the user's own login, so the marker is what tells them apart.
def agent: test("^[\\s*_#>]*([A-Za-z][A-Za-z -]{0,30}\\(agent\\)|Agent merge\\b)");

# The body without fenced code, inline code and '>' quotes: quoted and code
# text names a label without applying it.
def own: gsub("(?s)```.*?```"; " ") | gsub("`[^`\n]*`"; " ")
    | split("\n") | map(select(test("^\\s*>") | not)) | join("\n");

# A Conventional Comments label: (l), [l], or Linear's escaped \[l\].
def has_label($l): test("[\\[(]\\s*" + $l + "\\s*\\\\*[\\]),]"; "i");

def severity: own | if has_label("blocking") then "blocking"
    elif has_label("non-blocking") then "non-blocking" else null end;

# A comment {author: {login}, body} by $owner that applies the blocking label.
def blocking($owner): ((.author.login // "") | ascii_downcase) == ($owner | ascii_downcase)
    and ((.body // "") | (agent | not) and severity == "blocking");

# The blocking items of {threads: [{id, isResolved, comments}], comments,
# reviews}: an unresolved thread holding a blocking comment by $owner, and a
# top-level comment or review body by $owner that is not hidden.
def blocking_items($owner):
    def item($kind; $id): {kind: $kind, id: $id, url: (.url // null), body: (.body // "")};
    [((.threads // [])[] | select(.isResolved | not) | . as $t
        | [(.comments // [])[] | select(blocking($owner))] | select(length > 0)
        | .[0] | item("thread"; $t.id)),
     ((.comments // [])[] | select((.isMinimized | not) and blocking($owner)) | item("comment"; .id)),
     ((.reviews // [])[] | select((.isMinimized | not) and blocking($owner)) | item("review"; .id))];
