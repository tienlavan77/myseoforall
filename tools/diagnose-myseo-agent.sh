#!/usr/bin/env bash
# Business purpose: diagnose the local My SEO For All Node, PHP CLI, agent CLI, service, and runtime seams.
# Technical behavior: run bounded read-only checks, redact command output, aggregate failures, and never install or reconfigure services.

set -u

START_REQUESTED=0
PLUGIN_DIR=""
POSITIONAL_COUNT=0

for arg in "$@"; do
    case "$arg" in
        --start)
            START_REQUESTED=1
            ;;
        -*)
            echo "ERROR=unknown_option"
            echo "EXIT_CODE=2"
            exit 2
            ;;
        *)
            POSITIONAL_COUNT=$((POSITIONAL_COUNT + 1))
            if [ "$POSITIONAL_COUNT" -gt 1 ]; then
                echo "ERROR=too_many_arguments"
                echo "EXIT_CODE=2"
                exit 2
            fi
            PLUGIN_DIR=$arg
            ;;
    esac
done

if [ -z "$PLUGIN_DIR" ]; then
    PLUGIN_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
fi

if [ ! -d "$PLUGIN_DIR" ]; then
    echo "ERROR=invalid_plugin_directory"
    echo "EXIT_CODE=2"
    exit 2
fi

if [ "$START_REQUESTED" -eq 1 ]; then
    echo "WARNING=--start requested; the script will attempt a bounded start"
fi

TMP_OUTPUT="$(mktemp)"
cleanup() {
    rm -f "$TMP_OUTPUT"
}
trap cleanup EXIT

FAIL=0
NODE_OK=0
NPM_OK=0
PHP_OK=0
CLI_OK=0
SERVICE_OK=1
DEPENDENCIES_OK=1
STATUS_OK=0

echo "My SEO For All Agent diagnostic"
echo "PLUGIN_DIR=$PLUGIN_DIR"
printf 'USER='
whoami 2>/dev/null || echo "unknown"
printf 'UID='
id -u 2>/dev/null || echo "unknown"
printf 'PWD='
pwd 2>/dev/null || echo "unknown"
printf 'UNAME='
uname -a 2>/dev/null || echo "unknown"

NODE_PATH=""
if NODE_PATH="$(command -v node 2>/dev/null)"; then
    echo "NODE_PATH=$NODE_PATH"
    if node --version >"$TMP_OUTPUT" 2>&1; then
        NODE_VERSION="$(head -n 1 "$TMP_OUTPUT" | tr -cd '[:print:]')"
        echo "NODE_VERSION=$NODE_VERSION"
        NODE_OK=1
    else
        echo "NODE_VERSION=unavailable"
    fi
else
    echo "NODE_PATH=missing"
    echo "NODE_VERSION=missing"
fi

NPM_PATH=""
if NPM_PATH="$(command -v npm 2>/dev/null)"; then
    echo "NPM_PATH=$NPM_PATH"
    if npm --version >"$TMP_OUTPUT" 2>&1; then
        NPM_VERSION="$(head -n 1 "$TMP_OUTPUT" | tr -cd '[:print:]')"
        echo "NPM_VERSION=$NPM_VERSION"
        NPM_OK=1
    else
        echo "NPM_VERSION=unavailable"
    fi
else
    echo "NPM_PATH=missing"
    echo "NPM_VERSION=missing"
fi

if [ -n "${MYSEO_NODE_BINARY-}" ]; then
    echo "MYSEO_NODE_BINARY=$MYSEO_NODE_BINARY"
    case "$MYSEO_NODE_BINARY" in
        /*)
            if [ -x "$MYSEO_NODE_BINARY" ]; then
                echo "MYSEO_NODE_BINARY_EXECUTABLE=yes"
                if "$MYSEO_NODE_BINARY" --version >"$TMP_OUTPUT" 2>&1; then
                    echo "MYSEO_NODE_BINARY_VERSION=$(head -n 1 "$TMP_OUTPUT" | tr -cd '[:print:]')"
                else
                    echo "MYSEO_NODE_BINARY_VERSION=unavailable"
                    FAIL=1
                fi
            else
                echo "MYSEO_NODE_BINARY_EXECUTABLE=no"
                FAIL=1
            fi
            ;;
        *)
            if command -v "$MYSEO_NODE_BINARY" >/dev/null 2>&1; then
                echo "MYSEO_NODE_BINARY_EXECUTABLE=yes"
            else
                echo "MYSEO_NODE_BINARY_EXECUTABLE=no"
                FAIL=1
            fi
            ;;
    esac
else
    echo "MYSEO_NODE_BINARY=<unset>"
fi

case ":${PATH-}:" in
    *:/usr/local/bin:*) PATH_USR_LOCAL_BIN=yes ;;
    *) PATH_USR_LOCAL_BIN=no ;;
esac
case ":${PATH-}:" in
    *:/usr/bin:*) PATH_USR_BIN=yes ;;
    *) PATH_USR_BIN=no ;;
esac
case ":${PATH-}:" in
    *:/bin:*) PATH_BIN=yes ;;
    *) PATH_BIN=no ;;
esac
echo "PATH_HAS_USR_LOCAL_BIN=$PATH_USR_LOCAL_BIN"
echo "PATH_HAS_USR_BIN=$PATH_USR_BIN"
echo "PATH_HAS_BIN=$PATH_BIN"

PHP_PATH=""
if PHP_PATH="$(command -v php 2>/dev/null)"; then
    echo "PHP_PATH=$PHP_PATH"
    if php --version >"$TMP_OUTPUT" 2>&1; then
        echo "PHP_VERSION=$(head -n 1 "$TMP_OUTPUT" | tr -cd '[:print:]')"
    else
        echo "PHP_VERSION=unavailable"
        FAIL=1
    fi
    PHP_SAPI="$(php -r 'echo PHP_SAPI;' 2>/dev/null || true)"
    echo "PHP_SAPI=${PHP_SAPI:-unknown}"
    if php -r 'exit(function_exists("proc_open") ? 0 : 1);' >/dev/null 2>&1; then
        echo "PROC_OPEN=enabled"
        PHP_OK=1
    else
        echo "PROC_OPEN=disabled"
        FAIL=1
    fi
else
    echo "PHP_PATH=missing"
    echo "PHP_SAPI=missing"
    echo "PROC_OPEN=unknown"
    FAIL=1
fi

CLI="$PLUGIN_DIR/bin/myseo-agent"
if [ -x "$CLI" ]; then
    echo "CLI_EXECUTABLE=yes"
    CLI_OK=1
else
    echo "CLI_EXECUTABLE=no"
    FAIL=1
fi

if [ -d "$PLUGIN_DIR/agent-service" ]; then
    echo "AGENT_SERVICE_DIR=yes"
else
    echo "AGENT_SERVICE_DIR=no"
    SERVICE_OK=0
    FAIL=1
fi
if [ -f "$PLUGIN_DIR/agent-service/package.json" ]; then
    echo "AGENT_SERVICE_PACKAGE=yes"
else
    echo "AGENT_SERVICE_PACKAGE=no"
    FAIL=1
fi
if [ -f "$PLUGIN_DIR/agent-service/server.mjs" ]; then
    echo "AGENT_SERVICE_SERVER=yes"
else
    echo "AGENT_SERVICE_SERVER=no"
    FAIL=1
fi

if [ -d "$PLUGIN_DIR/agent-service/node_modules" ]; then
    echo "AGENT_DEPENDENCIES=present"
    if (cd "$PLUGIN_DIR/agent-service" && npm ls --depth=0 >"$TMP_OUTPUT" 2>&1); then
        DEPENDENCIES_OK=1
    else
        DEPENDENCIES_OK=0
        FAIL=1
    fi
else
    echo "AGENT_DEPENDENCIES=missing"
    DEPENDENCIES_OK=0
    FAIL=1
fi
if [ "$DEPENDENCIES_OK" -eq 1 ]; then
    echo "AGENT_DEPENDENCIES_STATUS=ok"
else
    echo "AGENT_DEPENDENCIES_STATUS=failed"
fi

if [ "$CLI_OK" -eq 1 ]; then
    if "$CLI" status >"$TMP_OUTPUT" 2>&1; then
        STATUS_OK=1
        echo "AGENT_STATUS=status_ok"
        echo "AGENT_STATUS_REASON=status_ok"
    else
        echo "AGENT_STATUS=failed"
        if [ "$NODE_OK" -eq 0 ]; then
            echo "AGENT_STATUS_REASON=node_missing"
        elif [ "$PHP_OK" -eq 0 ]; then
            echo "AGENT_STATUS_REASON=proc_open_disabled"
        else
            echo "AGENT_STATUS_REASON=process_failed"
        fi
        FAIL=1
    fi
else
    echo "AGENT_STATUS=failed"
    echo "AGENT_STATUS_REASON=process_failed"
fi

if [ "$START_REQUESTED" -eq 1 ] && [ "$CLI_OK" -eq 1 ]; then
    echo "START_ATTEMPTED=yes"
    if command -v timeout >/dev/null 2>&1; then
        if timeout 10s "$CLI" start >"$TMP_OUTPUT" 2>&1; then
            echo "START_RESULT=started_or_detached"
        else
            echo "START_RESULT=failed_or_timeout"
            FAIL=1
        fi
    else
        echo "START_RESULT=not_run_timeout_unavailable"
        FAIL=1
    fi
else
    echo "START_ATTEMPTED=no"
fi

echo "MYSEO_AGENT_PORT=${MYSEO_AGENT_PORT-<unset>}"
RUNTIME_DIR="${MYSEO_AGENT_RUNTIME_DIR-}"
if [ -n "$RUNTIME_DIR" ]; then
    echo "MYSEO_AGENT_RUNTIME_DIR=$RUNTIME_DIR"
    if [ -d "$RUNTIME_DIR" ]; then
        echo "RUNTIME_DIR_EXISTS=yes"
        if [ -r "$RUNTIME_DIR" ] && [ -w "$RUNTIME_DIR" ]; then
            echo "RUNTIME_DIR_WRITABLE=yes"
        else
            echo "RUNTIME_DIR_WRITABLE=no"
            FAIL=1
        fi
        case "$RUNTIME_DIR" in
            "$PLUGIN_DIR"/*)
                echo "RUNTIME_DIR_IN_PLUGIN=yes"
                ;;
            *)
                echo "RUNTIME_DIR_IN_PLUGIN=no"
                ;;
        esac
    else
        echo "RUNTIME_DIR_EXISTS=no"
        FAIL=1
    fi
else
    echo "MYSEO_AGENT_RUNTIME_DIR=<unset>"
fi

echo "WARNING=PHP CLI environment is not PHP-FPM environment"
if [ "$NODE_OK" -eq 1 ] && [ "$NPM_OK" -eq 1 ] && [ "$PHP_OK" -eq 1 ] && [ "$CLI_OK" -eq 1 ] && [ "$SERVICE_OK" -eq 1 ] && [ "$DEPENDENCIES_OK" -eq 1 ] && [ "$STATUS_OK" -eq 1 ] && [ "$FAIL" -eq 0 ]; then
    echo "SUMMARY=PASS"
    echo "EXIT_CODE=0"
    exit 0
fi

echo "SUMMARY=FAIL"
echo "EXIT_CODE=1"
exit 1
