#!/usr/bin/env bash
# changed-scopes.sh [base] [head]: prints which parts of the pipeline the commits base...head can affect,
# as key=true|false lines. Without a usable base (new branch, forced push, manual or scheduled run) all of them run.
set -euo pipefail

base=${1:-}
head=${2:-HEAD}

everything() {
    printf 'code=true\njs=true\nsystem=true\n'
    exit 0
}

if [ -z "$base" ] || ! git cat-file -e "${base}^{commit}" 2>/dev/null; then
    everything
fi

files=$(git diff --name-only "${base}...${head}" 2>/dev/null) || everything

pipeline='^\.github/(workflows|actions|scripts)/'
docs='(\.md$|^LICENSE$|^\.github/(CODEOWNERS|dependabot\.yml)$)'
js="(\\.(js|cjs|mjs|ts|css)\$|\\.blade\\.php\$|(^|/)(tsconfig[^/]*|jsconfig|package|package-lock)\\.json\$|${pipeline})"
system="(^docker/|^compose[^/]*\\.yaml\$|^\\.dockerignore\$|^\\.env\\.example\$|^install\\.sh\$|^composer\\.(json|lock)\$|^packages/|${pipeline})"

matches() {
    if grep -qE "$1" <<< "$files"; then echo true; else echo false; fi
}

if [ -n "$files" ] && grep -qvE "$docs" <<< "$files"; then
    echo code=true
else
    echo code=false
fi

echo "js=$(matches "$js")"
echo "system=$(matches "$system")"
