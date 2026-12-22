#!/usr/bin/env bash
# The local-setup.md journey: the documented start, seed and test commands, run at HEAD in a throwaway worktree.
set -euo pipefail

if [ "$#" -ne 2 ] || [ "$1" != --evidence ] || [[ "$2" != /* ]]; then
    echo 'Usage (cwd = the repo checkout): .agents/skills/verify/features/local-setup.sh --evidence <abs dir>' >&2
    exit 64
fi
OUT="$2/local-setup"
CHECKOUT="$OUT/checkout"
REPO="$(git rev-parse --show-toplevel)"
mkdir -p "$2"
! git -C "$2" rev-parse --is-inside-work-tree >/dev/null 2>&1 || { echo "local-setup: the evidence dir is inside a git work tree: $2" >&2; exit 64; }
docker info >/dev/null 2>&1 || { echo 'local-setup: docker daemon not reachable' >&2; exit 75; }
mkdir "$OUT" 2>/dev/null || { echo "local-setup: $OUT exists; use a fresh evidence dir" >&2; exit 64; }

# intentional: a value the caller exports would replace the database and port a worktree chooses for itself.
unset DB_URL DB_HOST DB_PORT ALZ_ADMIN ALZ_STACK_PORT CI

clean_up() {
    local rc=$?
    trap - EXIT
    if [ -d "$CHECKOUT" ]; then
        # The stack's containers write files into the checkout, so it goes only once they are gone.
        if make -C "$CHECKOUT" stack-down >"$OUT/stack-down.log" 2>&1 && git -C "$REPO" worktree remove --force "$CHECKOUT"; then
            echo 'ok clean-up'
        else
            echo "FAIL clean-up: see $OUT/stack-down.log; the worktree is $CHECKOUT"
            rc=1
        fi
    fi
    exit "$rc"
}
trap clean_up EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

step() {
    local name="$1" rc=0 started
    shift
    started="$(date +%s)"
    (cd "$CHECKOUT" && "$@") </dev/null >"$OUT/$name.log" 2>&1 || rc=$?
    echo "$([ "$rc" -eq 0 ] && echo ok || echo FAIL) $name: $* exit=$rc in $(($(date +%s) - started))s ($OUT/$name.log)" | tee -a "$OUT/result.txt"
    return "$rc"
}

git -C "$REPO" worktree add --detach "$CHECKOUT" HEAD >"$OUT/worktree.log" 2>&1
echo "sha $(git -C "$CHECKOUT" rev-parse HEAD)" | tee "$OUT/result.txt"
step install make install
step start make serve
step seed make seed-fake ARGS=--fresh
step test make test
