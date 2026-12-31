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
# A body that opens with a quoted marker is the user quoting an agent.
def agent: test("^[\\s*_#]*([A-Za-z][A-Za-z -]{0,30}\\(agent\\)|Agent merge\\b)");

# A body opening with the resolved marker, '<Name> (agent) resolved: ': the
# one agent reply that closes a comment (GLOBAL.md §Issue Tracking).
def resolved_reply: test("^[\\s*_#]*[A-Za-z][A-Za-z -]{0,30}\\(agent\\) resolved:");

# What may stand before a quote or a fence on its line: list markers and a task's checkbox.
def lead: "^[ \t]*(?:(?:[-*+]|[0-9]+[.)]|\\[[ xX]\\])[ \t]+)*";
def quoted: test(lead + ">");
# The marks a line opens a code fence with, or null.
def fence: [match(lead + "(`{3,}(?=[^`]*$)|~{3,})").captures[0].string] | first;

# The body without fenced code, '>' quotes and inline code: quoted and code
# text names a label without applying it. A fence closes on a line of nothing
# but its own marks, at least as many; one that never closes is kept as text.
# Line by line, and each line once: a regex over the body backtracks on long
# runs of marks. n numbers the fences, and in is the n of a line inside one.
def own: [foreach (split("\n")[] | rtrimstr("\r")) as $l ({n: 0, marks: null};
        if .marks == null then .marks = (if $l | quoted then null else $l | fence end)
            | if .marks == null then .in = null else .n += 1 | .in = .n end
        elif ($l | test("^[ \t]*(`+|~+)[ \t]*$")) and (.marks as $m | $l | gsub("[ \t]"; "") | startswith($m)) then .marks = null
        else . end;
        {l: $l, in, marks})]
    | (last | if .marks == null then null else .in end) as $open
    | map(select((.in == null or .in == $open) and (.l | quoted | not)) | .l) | join("\n")
    | gsub("(?s)(?<!`)(`{3,})(?!`).*?(?<!`)\\1(?!`)"; " ") | gsub("(?<!`)(`{1,2})(?!`)[^\n]*?(?<!`)\\1(?!`)"; " ");

# A comment or review {author: {login}} by $owner, in any case.
def by($owner): ((.author.login // "") | ascii_downcase) == ($owner | ascii_downcase);

# The threads of {threads} whose latest comment is a resolved reply by $owner,
# as {id, reply, isResolved, seen}: reply is the comment's id, and seen says an
# earlier run marked it (an eyes reaction). The workflow resolves an open one
# before it counts, so a reply posted without review-blocking clear still closes
# its thread, and then marks it. An open one already seen was reopened by the
# owner, so it stays open: GitHub records no time for a reopen. Read without
# quotes and code, so the owner quoting such a reply resolves nothing.
def resolved_replies($owner): [(.threads // [])[] | . as $t | (.comments // []) | last
    | select(. != null and by($owner) and ((.body // "") | own | resolved_reply))
    | {id: $t.id, reply: .id, isResolved: $t.isResolved, seen: ((.reactions.totalCount // 0) > 0)}];

# A Conventional Comments decoration: (l), [l], or Linear's escaped \[l\]. After
# another decoration, (x, l), only the label opening the body counts, since
# prose holds such lists too.
def has_label($l): test("[\\[(]\\s*" + $l + "\\s*\\\\*[\\]),]"; "i")
    or test("^(?:\\s|[*_]|<!--(?s:.*?)-->)*[a-z]+[*_]*\\s*\\\\*[\\[(](?:[^\\[\\](),\\n]*,)+\\s*" + $l + "\\s*\\\\*[\\]),]"; "i");

def severity: own | if has_label("blocking") then "blocking"
    elif has_label("non-blocking") then "non-blocking" else null end;

# What the Conventional Comments label opening the body asks for: "decision"
# (a question or design challenge the owner settles), "fix", or null when it
# opens with none of these. Only the opening label counts ('question:',
# '**issue (blocking):**', Linear's 'todo \(blocking\):'), after any HTML
# comment and emphasis; a label word later in the body is prose.
def class: own
    | [match("^(?:\\s|[*_]|<!--(?s:.*?)-->)*([a-z]+)[*_]*\\s*(?:\\\\*[\\[(][^\\])]*[\\])])?[*_]*\\s*:"; "i").captures[0].string
        | ascii_downcase] | first // ""
    | if IN("question", "thought", "discussion") then "decision"
      elif IN("issue", "todo", "chore", "nitpick", "suggestion") then "fix"
      else null end;

# Where the talk on an item stands, from its responses in time order:
#   awaiting  "owner" when an agent's reply is the latest one, else null
#   answer    the owner's latest response after the agent's latest reply, or null
# The agent marker, never the login, tells the two apart. Another login's
# comment settles nothing, a resolved reply is a closing note rather than a
# question, and an empty body is the review GitHub wraps around a thread reply.
# Markers are read without quotes, so the owner quoting an agent still answers.
def agent_post: (.body // "") | own | agent;
def followup($owner): reduce (.[] | select(by($owner) and ((.body // "") | test("\\S") and (own | resolved_reply | not)))) as $c
    ({replied: false, answer: null};
     if ($c | agent_post) then {replied: true, answer: null}
     elif .replied then .answer = $c.body else . end)
    | {awaiting: (if .replied and .answer == null then "owner" else null end), answer};

# Whether the body holds $url, and not as the front of a longer comment id.
def names_url($url): ($url // "") as $u | $u != "" and ((.body // "") | split($u)[1:] | any(test("^[0-9]") | not));

# How many of blocking_items' items await the owner.
def awaiting_count: map(select(.awaiting == "owner")) | length;

# A comment {author: {login}, body} by $owner that applies the blocking label.
def blocking($owner): by($owner) and (agent_post | not)
    and ((.body // "") | severity == "blocking");

# The node ids cleared by clear markers, '<!-- review-blocking: clear <id> -->',
# in the top-level comments of {comments}: only a body by $owner that opens
# with an agent marker counts, read without quotes and code, so another
# login's marker or the owner quoting an agent reply clears nothing.
def clear_marks($owner): [(.comments // [])[]
    | select(by($owner) and agent_post)
    | .body | own | match("<!--[ \\t]*review-blocking:[ \\t]*clear[ \\t]+([A-Za-z0-9_-]+)[ \\t]*-->"; "g")
    | .captures[0].string] | unique;

# The blocking items of {threads: [{id, isResolved, comments}], comments,
# reviews}: an unresolved thread holding a blocking comment by $owner, and a
# top-level comment or review body by $owner that is neither hidden nor named
# by a clear marker. Each carries its class and followup: a thread's responses
# are its comments from the blocking one on; a top-level item's are the agent
# comments naming its URL and every owner comment or review, by created_at. A
# thread's item covers all its blocking comments: body joins them, and one
# decision among them makes the item a decision, one unlabelled makes it null.
def blocking_items($owner):
    def item($kind; $id; $bodies; $followup): {kind: $kind, id: $id, url: (.url // null), body: ($bodies | join("\n\n")),
        class: ($bodies | map(class) | if any(. == "decision") then "decision" elif any(. == null) then null else "fix" end)} + $followup;
    clear_marks($owner) as $cleared
    | ([(.comments // [])[], (.reviews // [])[]] | sort_by(.created_at // "")) as $log
    | def top($kind): .url as $u
        | item($kind; .id; [.body // ""]; $log | map(select((agent_post | not) or names_url($u))) | followup($owner));
      .
    | def open: (.isMinimized | not) and (.id as $i | any($cleared[]; . == $i) | not);
    [((.threads // [])[] | select(.isResolved | not) | . as $t
        | [(.comments // []) | to_entries[] | select(.value | blocking($owner))] | select(length > 0)
        | .[0].key as $from | map(.value.body) as $bodies
        | .[0].value | item("thread"; $t.id; $bodies; $t.comments[$from:] | followup($owner))),
     ((.comments // [])[] | select(open and blocking($owner)) | top("comment")),
     ((.reviews // [])[] | select(open and blocking($owner)) | top("review"))];
