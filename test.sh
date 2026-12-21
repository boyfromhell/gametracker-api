#!/usr/bin/env bash
# Runs the tests of the languages named, for example: ./test.sh python go
set -euo pipefail
cd "$(dirname "$0")"
port=${GAMETRACKER_TEST_PORT:-8900}
python3 testing/fake_api.py "$port" &
trap 'kill $!' EXIT
export GAMETRACKER_TEST_URL="http://127.0.0.1:$port"
for _ in $(seq 50); do
    (exec 3<>"/dev/tcp/127.0.0.1/$port") 2>/dev/null && break
    sleep 0.1
done
for language in "$@"; do
    echo "== $language"
    case $language in
        php) (cd php && vendor/bin/phpunit) ;;
        javascript) (cd javascript && node --test) ;;
        python) (cd python && python3 -m unittest -v) ;;
        go) (cd go && go vet ./... && go test -count=1 ./...) ;;
        rust) (cd rust && cargo test) ;;
        csharp) (cd csharp && dotnet run --project tests) ;;
        java) (cd java && mvn -q -B test) ;;
        *) echo "Unknown language: $language" >&2; exit 2 ;;
    esac
done
